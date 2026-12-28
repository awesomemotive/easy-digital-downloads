<?php
/**
 * A named, atomic lock.
 *
 * @package     EDD\Utils
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Utils;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * A short-lived, atomic lock, so only one concurrent request can hold a given name.
 *
 * The lock is a row in the options table written with direct queries, not through the options
 * API. `get_transient()` then `set_transient()` and `add_option()` alike answer "does it already
 * exist" from a cacheable read before writing, so two concurrent requests can both believe they
 * hold the lock. A plain `INSERT IGNORE` guarded by the options table's unique key on
 * `option_name` can only affect a row for one of them. Reads and deletes are direct too, so the
 * options caches can never serve a stale lock state, and they are invalidated after every write
 * to keep other options-API readers coherent.
 *
 * A token inside the value is what identifies the holder, and every write that removes or replaces
 * the row is additionally conditional on the exact value it read, so a reclaim landing partway
 * through leaves the new holder's lock alone rather than being undone by the request it displaced.
 *
 * @since 3.7.4
 */
class Lock {

	/**
	 * The lock option key.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	private $option_key;

	/**
	 * Seconds the lock is held before another request may reclaim it.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	private $timeout;

	/**
	 * The token this instance holds while the lock is acquired.
	 *
	 * @since 3.7.4
	 * @var string|null
	 */
	private $token = null;

	/**
	 * Constructor.
	 *
	 * @since 3.7.4
	 *
	 * @param string $name    Identifies what the lock guards, unique among locks.
	 * @param int    $timeout Seconds before an unreleased lock may be reclaimed.
	 */
	public function __construct( string $name, int $timeout = 30 ) {
		$this->option_key = 'edd_lock_' . $name;
		$this->timeout    = $timeout;

		// option_name is varchar(191), and INSERT IGNORE would truncate a longer key without failing.
		if ( strlen( $this->option_key ) > 191 ) {
			$this->option_key = 'edd_lock_' . md5( $name );
		}
	}

	/**
	 * Acquires the lock atomically.
	 *
	 * The expiry is stored inside the lock value so a lock left behind by a request that died
	 * without releasing it can be reclaimed without a companion option.
	 *
	 * A database fault and a contended lock both answer false, because a caller turned away has
	 * the same work to do either way: stop, and leave the lock to whoever holds it. The fault is
	 * logged rather than reported, so the two can be told apart after the fact.
	 *
	 * @since 3.7.4
	 * @return bool False when another request already holds the lock.
	 */
	public function acquire(): bool {
		global $wpdb;

		$this->reclaim_expired();

		$token = wp_generate_uuid4();

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )",
				$this->option_key,
				$token . '|' . ( time() + $this->timeout )
			)
		);

		if ( false === $inserted ) {
			edd_debug_log( 'The lock ' . $this->option_key . ' could not be written, so the request was turned away as though the lock were held. ' . $wpdb->last_error, true );

			return false;
		}

		if ( 1 !== $inserted ) {
			return false;
		}

		$this->flush_option_caches();
		$this->token = $token;

		return true;
	}

	/**
	 * Pushes the expiry of a held lock out by another full timeout.
	 *
	 * Work which outlasts the timeout would otherwise have the lock reclaimed from under it, so a
	 * holder which is still making progress says so, rather than every caller having to pick a
	 * timeout covering its own worst case.
	 *
	 * A caller about to block on something slower than its own timeout passes the time that work
	 * can take, since renewing again is not possible until it returns.
	 *
	 * @since 3.7.4
	 *
	 * @param int|null $timeout Seconds to hold the lock for, defaulting to the lock's own.
	 * @return bool False when this instance no longer holds the lock.
	 */
	public function renew( ?int $timeout = null ): bool {
		global $wpdb;

		if ( is_null( $this->token ) ) {
			return false;
		}

		$value = $this->read_raw();

		if ( is_null( $value ) || ! hash_equals( $this->parse_lock( $value )['token'], $this->token ) ) {
			return false;
		}

		$renewed_value = $this->token . '|' . ( time() + ( $timeout ?? $this->timeout ) );

		// MySQL counts an unchanged row as unaffected, so a same-second renewal would read as lost.
		if ( $renewed_value === $value ) {
			return true;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				$renewed_value,
				$this->option_key,
				$value
			)
		);

		$this->flush_option_caches();

		return 1 === $updated;
	}

	/**
	 * Releases the lock.
	 *
	 * The token says whether the lock is still this instance's; the value carried into the delete
	 * is what makes the removal atomic, so a reclaim landing between the two leaves the new
	 * holder's lock in place. The value is read rather than remembered from `acquire()`, because
	 * `renew()` replaces it while the same token goes on holding the lock.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function release(): void {
		if ( is_null( $this->token ) ) {
			return;
		}

		$value = $this->read_raw();

		if ( ! is_null( $value ) && hash_equals( $this->parse_lock( $value )['token'], $this->token ) ) {
			$this->delete_lock( $value );
		}

		$this->token = null;
	}

	/**
	 * Reclaims a lock whose timeout has lapsed.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	private function reclaim_expired(): void {
		$value = $this->read_raw();

		if ( is_null( $value ) ) {
			return;
		}

		// A corrupt value parses to an expiry of 0, so it is reclaimed rather than held forever.
		if ( $this->parse_lock( $value )['expires'] >= time() ) {
			return;
		}

		$this->delete_lock( $value );
	}

	/**
	 * Reads the raw lock value, bypassing the options caches.
	 *
	 * @since 3.7.4
	 * @return string|null The stored value, or null when the lock is not held.
	 */
	private function read_raw(): ?string {
		global $wpdb;

		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
				$this->option_key
			)
		);

		return is_null( $value ) ? null : (string) $value;
	}

	/**
	 * Parses a raw lock value into its token and expiry.
	 *
	 * @since 3.7.4
	 *
	 * @param string $value The stored value.
	 * @return array The token and expiry.
	 */
	private function parse_lock( string $value ): array {
		list( $token, $expires ) = array_pad( explode( '|', $value, 2 ), 2, '0' );

		return array(
			'token'   => (string) $token,
			'expires' => (int) $expires,
		);
	}

	/**
	 * Deletes the lock row, but only while it still holds the given value.
	 *
	 * @since 3.7.4
	 *
	 * @param string $value The exact row value the delete is conditional on.
	 * @return void
	 */
	private function delete_lock( string $value ): void {
		global $wpdb;

		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => $this->option_key,
				'option_value' => $value,
			)
		);

		$this->flush_option_caches();
	}

	/**
	 * Invalidates the options caches for the lock key after a direct write.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	private function flush_option_caches(): void {
		wp_cache_delete( $this->option_key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
