<?php
/**
 * Order dispute recording tests.
 *
 * @package     EDD\Tests\Orders
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Orders;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Discounts\CompletionHold;
use EDD\Orders\HoldReason;
use EDD\Tests\Helpers\HeldOrders;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests when recording a dispute announces it.
 *
 * @group edd_orders
 */
class Order_Dispute extends EDD_UnitTestCase {

	use HeldOrders;

	/**
	 * The number of times the dispute recorded action has fired.
	 *
	 * @var int
	 */
	private $announced = 0;

	/**
	 * Sets up each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->announced = 0;
		add_action( 'edd/orders/dispute_recorded', array( $this, 'count_announcement' ) );
	}

	/**
	 * Tears down each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		parent::tear_down();
	}

	public function test_dispute_on_complete_order_is_announced() {
		$order = static::edd()->order->create_and_get( array( 'status' => 'complete' ) );

		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		$this->assertSame( 1, $this->announced );
	}

	public function test_dispute_on_discount_held_order_is_announced() {
		$order = $this->create_held_order( CompletionHold::HOLD_REASON );

		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		$this->assertSame( 1, $this->announced );
	}

	public function test_redelivered_dispute_is_not_announced_again() {
		$order = static::edd()->order->create_and_get( array( 'status' => 'complete' ) );
		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		$this->assertSame( 1, $this->announced );
	}

	public function test_different_dispute_on_disputed_order_is_announced() {
		$order = static::edd()->order->create_and_get( array( 'status' => 'complete' ) );
		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		edd_record_order_dispute( $order->id, 'dp_2', 'fraudulent' );

		$this->assertSame( 2, $this->announced );
	}

	public function test_redelivered_dispute_on_completed_order_is_announced() {
		$order = static::edd()->order->create_and_get( array( 'status' => 'complete' ) );
		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );
		edd_update_order_status( $order->id, 'complete' );

		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		$this->assertSame( 2, $this->announced );
	}

	public function test_redelivered_dispute_on_discount_held_order_is_not_announced_again() {
		$order = $this->create_held_order( CompletionHold::HOLD_REASON );
		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		$this->assertSame( 1, $this->announced );
	}

	public function test_dispute_can_be_recorded_on_order_that_is_not_on_hold() {
		$order = static::edd()->order->create_and_get( array( 'status' => 'complete' ) );

		$this->assertTrue( HoldReason::can_record_dispute( $order ) );
	}

	public function test_dispute_can_be_recorded_on_order_held_only_for_a_discount() {
		$order = $this->create_held_order( CompletionHold::HOLD_REASON );

		$this->assertTrue( HoldReason::can_record_dispute( $order ) );
	}

	public function test_dispute_cannot_be_recorded_on_order_already_held_for_a_dispute() {
		$order = $this->create_held_order( 'fraudulent' );

		$this->assertFalse( HoldReason::can_record_dispute( $order ) );
	}

	public function test_dispute_cannot_be_recorded_on_a_missing_order() {
		$this->assertFalse( HoldReason::can_record_dispute( edd_get_order( 0 ) ) );
	}

	/**
	 * Counts each time the dispute recorded action fires.
	 *
	 * @return void
	 */
	public function count_announcement() {
		++$this->announced;
	}
}
