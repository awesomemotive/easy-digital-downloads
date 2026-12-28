<?php
/**
 * Tests for the atomic named lock.
 *
 * The lock is what keeps a second concurrent request out of work already in flight, so these
 * prove that only one holder wins, that a release or renewal by a holder who no longer owns the
 * lock leaves it alone, that a holder still working keeps the lock past its timeout, and that a
 * lock stranded by a dead request is reclaimable.
 *
 * @link https://github.com/awesomemotive/easy-digital-downloads-pro/issues/2977
 *
 * @package EDD\Tests\Utils
 */

namespace EDD\Tests\Utils;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Utils\Lock;

/**
 * @covers \EDD\Utils\Lock
 */
class LockTests extends EDD_UnitTestCase {

	/**
	 * The name the locks under test guard.
	 *
	 * @var string
	 */
	private $name = 'testing_4242';

	/**
	 * The option key the lock is stored under.
	 *
	 * @var string
	 */
	private $option_key = 'edd_lock_testing_4242';

	/**
	 * Sets up each test.
	 */
	public function set_up() {
		parent::set_up();
	}

	/**
	 * Removes any lock a test left behind, since the lock is written outside the options API.
	 */
	public function tear_down() {
		global $wpdb;

		$wpdb->delete( $wpdb->options, array( 'option_name' => $this->option_key ) );
		wp_cache_delete( $this->option_key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		parent::tear_down();
	}

	/**
	 * An unheld lock is acquired.
	 */
	public function test_lock_is_acquired_when_not_already_held() {
		$this->assertTrue( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * A second request is refused while the first still holds the lock.
	 */
	public function test_second_request_is_refused_while_lock_is_held() {
		$first = new Lock( $this->name );
		$first->acquire();

		$this->assertFalse( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * Locks under different names do not block each other.
	 */
	public function test_lock_under_another_name_does_not_block() {
		( new Lock( $this->name ) )->acquire();

		$unrelated = new Lock( 'testing_something_else' );

		$this->assertTrue( $unrelated->acquire() );

		$unrelated->release();
	}

	/**
	 * A request that died without releasing does not hold the lock forever.
	 */
	public function test_expired_lock_is_reclaimed() {
		( new Lock( $this->name ) )->acquire();
		$this->expire_lock();

		$this->assertTrue( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * A lock value that cannot be parsed is reclaimed rather than blocking forever.
	 */
	public function test_unparseable_lock_is_reclaimed() {
		global $wpdb;

		( new Lock( $this->name ) )->acquire();
		$wpdb->update( $wpdb->options, array( 'option_value' => 'garbage' ), array( 'option_name' => $this->option_key ) );

		$this->assertTrue( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * The timeout given to the constructor is what decides when a lock may be reclaimed.
	 */
	public function test_lock_within_its_timeout_is_not_reclaimed() {
		( new Lock( $this->name, HOUR_IN_SECONDS ) )->acquire();

		$this->assertFalse( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * The lock is available again once its holder releases it.
	 */
	public function test_lock_is_available_after_release() {
		$first = new Lock( $this->name );
		$first->acquire();
		$first->release();

		$this->assertTrue( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * A name too long for the option_name column still locks, releases, and locks again.
	 *
	 * A key the column truncates is written once and then never found by the full-key reads, so
	 * the lock could never be released or reclaimed and the guarded work would be refused for good.
	 */
	public function test_lock_with_a_name_longer_than_the_option_name_column_can_be_reacquired_after_release() {
		$long_name = str_repeat( 'a', 200 );

		$first = new Lock( $long_name );
		$this->assertTrue( $first->acquire() );
		$this->assertFalse( ( new Lock( $long_name ) )->acquire(), 'A second request must be refused while the lock is held.' );

		$first->release();

		$next = new Lock( $long_name );
		$this->assertTrue( $next->acquire(), 'The lock must be available again once its holder releases it.' );

		$next->release();
	}

	/**
	 * A renewed lock is still released by its holder.
	 *
	 * The release is conditional on the row value, and a renewal replaces that value while the
	 * token goes on holding the lock. A release matching against the value written at acquire
	 * time would delete nothing here, stranding the lock until its timeout lapsed.
	 */
	public function test_renewed_lock_is_available_after_release() {
		$holder = new Lock( $this->name );
		$holder->acquire();

		// A renewal for the lock's own timeout rewrites the same value inside the same second,
		// so the longer hold is what moves the row off what acquire() wrote.
		$holder->renew( HOUR_IN_SECONDS );
		$holder->release();

		$this->assertTrue( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * Releasing a lock that has since been reclaimed leaves the new holder's lock in place.
	 *
	 * A release that deleted by name alone would remove the lock of the request that reclaimed
	 * it, letting a third request in alongside work already in flight.
	 */
	public function test_release_leaves_a_reclaimed_lock_with_its_new_holder() {
		$expired_holder = new Lock( $this->name );
		$expired_holder->acquire();
		$this->expire_lock();

		$new_holder = new Lock( $this->name );
		$new_holder->acquire();

		$expired_holder->release();

		$this->assertFalse( ( new Lock( $this->name ) )->acquire(), 'The lock must still belong to the request that reclaimed it.' );
	}

	/**
	 * A release only ever deletes the row this instance wrote.
	 *
	 * Ownership is part of the delete rather than only a check in front of it, so the reclaim it
	 * guards against is left to land at any point, including after the holder began releasing.
	 */
	public function test_release_leaves_a_row_this_instance_did_not_write() {
		global $wpdb;

		$holder = new Lock( $this->name );
		$holder->acquire();

		$wpdb->update(
			$wpdb->options,
			array( 'option_value' => wp_generate_uuid4() . '|' . ( time() + HOUR_IN_SECONDS ) ),
			array( 'option_name' => $this->option_key )
		);

		$holder->release();

		$this->assertFalse( ( new Lock( $this->name ) )->acquire(), 'The lock must still belong to the request that wrote the current row.' );
	}

	/**
	 * A reclaim landing after the release has confirmed ownership, but before it deletes, survives.
	 *
	 * Every case a single request can set up in sequence is already caught by the token check, so
	 * only a reclaim fired from inside the release distinguishes a delete matched on the value it
	 * read from one matched on the name alone.
	 */
	public function test_release_leaves_a_lock_reclaimed_before_its_delete_runs() {
		$expired_holder = new Lock( $this->name );
		$expired_holder->acquire();
		$this->expire_lock();

		$reclaimed = $this->reclaim_before_next( 'DELETE' );
		$expired_holder->release();
		remove_filter( 'query', $reclaimed->callback );

		$this->assertTrue( $reclaimed->has_fired, 'The reclaim must land inside the release for the test to prove anything.' );
		$this->assertFalse( ( new Lock( $this->name ) )->acquire(), 'The lock must still belong to the request that reclaimed it.' );
	}

	/**
	 * Renewing keeps the lock with the request holding it.
	 */
	public function test_renew_keeps_the_lock_with_its_holder() {
		$holder = new Lock( $this->name );
		$holder->acquire();

		$this->assertTrue( $holder->renew() );
		$this->assertFalse( ( new Lock( $this->name ) )->acquire() );
	}

	/**
	 * Work which outlasts the timeout keeps the lock by renewing it.
	 *
	 * Without this, a request still inside its gateway calls has the work reclaimed from under
	 * it, and the second request acts on records the first is partway through writing.
	 */
	public function test_renew_keeps_a_lapsed_lock_from_being_reclaimed() {
		$holder = new Lock( $this->name, HOUR_IN_SECONDS );
		$holder->acquire();
		$this->expire_lock();

		$holder->renew();

		$this->assertFalse( ( new Lock( $this->name ) )->acquire(), 'The renewal must put the lock back beyond its timeout.' );
	}

	/**
	 * The renewal holds the lock for the time it is given rather than the lock's own timeout.
	 *
	 * A caller blocking on something slower than its own timeout has no second chance to renew,
	 * so the time it asks for is the whole of what keeps the lock from lapsing under it.
	 */
	public function test_renew_holds_the_lock_for_the_timeout_it_is_given() {
		$holder = new Lock( $this->name, 1 );
		$holder->acquire();

		$holder->renew( HOUR_IN_SECONDS );

		list( , $expires ) = explode( '|', $this->read_lock_value(), 2 );

		$this->assertGreaterThan(
			time() + HOUR_IN_SECONDS - MINUTE_IN_SECONDS,
			(int) $expires,
			"A renewal asking for an hour must hold the lock for an hour, not for the lock's own timeout."
		);
	}

	/**
	 * A lock which has already been reclaimed cannot be renewed by its previous holder.
	 */
	public function test_renew_is_refused_once_another_request_has_reclaimed_the_lock() {
		$expired_holder = new Lock( $this->name );
		$expired_holder->acquire();
		$this->expire_lock();

		$new_holder = new Lock( $this->name );
		$new_holder->acquire();

		$this->assertFalse( $expired_holder->renew() );
		$this->assertFalse( ( new Lock( $this->name ) )->acquire(), 'The lock must still belong to the request that reclaimed it.' );
	}

	/**
	 * A reclaim landing after the renewal has confirmed ownership, but before it writes, is reported.
	 *
	 * The conditional update leaves the new holder's row alone either way; what this pins is that
	 * the displaced holder is told it lost the lock, rather than carrying on as though it still held it.
	 */
	public function test_renew_is_refused_when_the_lock_is_reclaimed_before_its_update_runs() {
		$expired_holder = new Lock( $this->name );
		$expired_holder->acquire();
		$this->expire_lock();

		$reclaimed = $this->reclaim_before_next( 'UPDATE' );
		$renewed   = $expired_holder->renew();
		remove_filter( 'query', $reclaimed->callback );

		$this->assertTrue( $reclaimed->has_fired, 'The reclaim must land inside the renewal for the test to prove anything.' );
		$this->assertFalse( $renewed, 'A renewal whose update matched nothing must not report the lock as held.' );
		$this->assertFalse( ( new Lock( $this->name ) )->acquire(), 'The lock must still belong to the request that reclaimed it.' );
	}

	/**
	 * Nothing is renewed by a request which does not hold the lock.
	 */
	public function test_renew_is_refused_without_a_held_lock() {
		$never_acquired = new Lock( $this->name );

		$this->assertFalse( $never_acquired->renew() );

		$released = new Lock( $this->name );
		$released->acquire();
		$released->release();

		$this->assertFalse( $released->renew() );
	}

	/**
	 * The lock is never autoloaded, so it does not ride along in alloptions.
	 */
	public function test_lock_is_not_autoloaded() {
		global $wpdb;

		( new Lock( $this->name ) )->acquire();

		$autoload = $wpdb->get_var(
			$wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $this->option_key )
		);

		$this->assertSame( 'off', $autoload );
	}

	/**
	 * Backdates the stored lock so it reads as abandoned.
	 */
	private function expire_lock() {
		global $wpdb;

		list( $token ) = explode( '|', $this->read_lock_value(), 2 );

		$wpdb->update(
			$wpdb->options,
			array( 'option_value' => $token . '|' . ( time() - 1 ) ),
			array( 'option_name' => $this->option_key )
		);
	}

	/**
	 * Reads the stored lock value directly.
	 *
	 * @return string|null
	 */
	private function read_lock_value() {
		global $wpdb;

		return $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $this->option_key )
		);
	}

	/**
	 * Has a second request reclaim the expired lock the moment the next matching query is issued.
	 *
	 * @param string $statement The SQL verb whose issue triggers the reclaim.
	 * @return \stdClass Whose `has_fired` says whether the reclaim ran, and `callback` is the filter to remove.
	 */
	private function reclaim_before_next( string $statement ) {
		$reclaim            = new \stdClass();
		$reclaim->has_fired = false;
		$option_key         = $this->option_key;
		$name               = $this->name;

		$reclaim->callback = function ( $query ) use ( $reclaim, $statement, $option_key, $name ) {
			if ( ! $reclaim->has_fired && 0 === strpos( ltrim( $query ), $statement ) && false !== strpos( $query, $option_key ) ) {
				$reclaim->has_fired = true;
				( new Lock( $name ) )->acquire();
			}

			return $query;
		};

		add_filter( 'query', $reclaim->callback );

		return $reclaim;
	}
}
