<?php
/**
 * Per-intent lock for the Stripe checkout completion request.
 *
 * @package     EDD\Gateways\Stripe\Checkout
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Gateways\Stripe\Checkout;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Utils\Lock;

/**
 * A short-lived, atomic lock so one Stripe intent is completed by one request at a time.
 *
 * @since 3.7.4
 */
class CompletionLock extends Lock {

	/**
	 * Seconds a lock is held before another request can reclaim it.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	const TIMEOUT = 60;

	/**
	 * Default seconds a turned-away request waits for the lock.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	const WAIT = 25;

	/**
	 * Constructor.
	 *
	 * @since 3.7.4
	 *
	 * @param string $intent_id The Stripe intent ID the lock guards.
	 */
	public function __construct( string $intent_id ) {
		parent::__construct( 'stripe_completion_' . $intent_id, self::TIMEOUT );
	}

	/**
	 * Tries to acquire the lock, retrying until it is free or the time is up.
	 *
	 * @since 3.7.4
	 *
	 * @param int $seconds Seconds to keep trying; 0 makes a single attempt.
	 * @return bool False when another request still holds the lock after the wait.
	 */
	public function acquire_within( int $seconds ): bool {
		$deadline = microtime( true ) + $seconds;

		while ( ! $this->acquire() ) {
			if ( microtime( true ) >= $deadline ) {
				return false;
			}

			usleep( 250000 );
		}

		return true;
	}
}
