<?php
/**
 * Tests for the Stripe checkout completion lock.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Stripe\Checkout\CompletionLock;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Checkout completion lock tests.
 *
 * @since 3.7.4
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Checkout\CompletionLock
 */
class CheckoutCompletionLock extends EDD_UnitTestCase {

	/**
	 * The intent the locks under test guard.
	 *
	 * @var string
	 */
	private $intent_id = 'pi_test_lock';

	/**
	 * The locks a test acquired, so they can be released.
	 *
	 * @var \EDD\Gateways\Stripe\Checkout\CompletionLock[]
	 */
	private $locks = array();

	/**
	 * Releases the locks the test took.
	 *
	 * @since 3.7.4
	 */
	public function tear_down() {
		foreach ( $this->locks as $lock ) {
			$lock->release();
		}
		$this->locks = array();

		parent::tear_down();
	}

	/**
	 * A waiter with no time to spare gives up while another instance holds the lock.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::acquire_within
	 */
	public function test_acquire_within_gives_up_when_the_lock_stays_held() {
		$holder = $this->get_lock();
		$this->assertTrue( $holder->acquire() );

		$waiter = $this->get_lock();

		$this->assertFalse( $waiter->acquire_within( 0 ) );
	}

	/**
	 * A waiter acquires the lock after the holder releases it.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::acquire_within
	 */
	public function test_acquire_within_succeeds_once_the_lock_is_released() {
		$holder = $this->get_lock();
		$this->assertTrue( $holder->acquire() );
		$holder->release();

		$waiter = $this->get_lock();

		$this->assertTrue( $waiter->acquire_within( 0 ) );
	}

	/**
	 * A waiter gives up once its wait is over while the holder keeps the lock.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::acquire_within
	 */
	public function test_acquire_within_gives_up_after_waiting_while_the_lock_stays_held() {
		$holder = $this->get_lock();
		$this->assertTrue( $holder->acquire() );

		$waiter = $this->get_lock();

		$this->assertFalse( $waiter->acquire_within( 1 ) );
	}

	/**
	 * A waiter takes the lock once the holder's lock expires during the wait.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::acquire_within
	 */
	public function test_acquire_within_takes_the_lock_once_it_expires_during_the_wait() {
		global $wpdb;

		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => 'edd_lock_stripe_completion_' . $this->intent_id,
				'option_value' => 'abandoned-token|' . ( time() + 1 ),
				'autoload'     => 'off',
			)
		);

		$waiter = $this->get_lock();

		$this->assertTrue( $waiter->acquire_within( 3 ) );
	}

	/**
	 * Creates a lock for the intent and tracks it for release in `tear_down()`.
	 *
	 * @since 3.7.4
	 *
	 * @return \EDD\Gateways\Stripe\Checkout\CompletionLock
	 */
	private function get_lock() {
		$lock          = new CompletionLock( $this->intent_id );
		$this->locks[] = $lock;

		return $lock;
	}
}
