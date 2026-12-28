<?php
/**
 * Order Status Tests.
 */
namespace EDD\Tests\Orders;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * @group edd_orders
 * @group database
 */
class Order_Status_Tests extends EDD_UnitTestCase {

	/**
	 * @covers edd_get_complete_order_statuses()
	 */
	public function test_get_complete_order_statuses() {
		$expected = array( 'publish', 'complete', 'completed', 'partially_refunded', 'revoked', 'refunded' );

		$this->assertEquals( $expected, edd_get_complete_order_statuses() );
	}

	/**
	 * @covers edd_get_complete_order_statuses()
	 */
	public function test_get_complete_order_statuses_label() {
		$statuses = edd_get_complete_order_statuses( true );

		$this->assertEquals( 'Completed', $statuses['complete'] );
	}

	/**
	 * @covers edd_get_incomplete_order_statuses()
	 */
	public function test_get_incomplete_order_statuses() {
		$expected = array( 'pending', 'abandoned', 'processing', 'failed', 'cancelled' );

		$this->assertEquals( $expected, edd_get_incomplete_order_statuses() );
	}

	/**
	 * @covers edd_get_incomplete_order_statuses()
	 */
	public function test_get_incomplete_order_statuses_label() {
		$statuses = edd_get_incomplete_order_statuses( true );

		$this->assertEquals( 'Abandoned', $statuses['abandoned'] );
	}

	/**
	 * @covers edd_recoverable_order_statuses()
	 */
	public function test_recoverable_order_statuses() {
		$expected = array( 'pending', 'abandoned', 'failed' );

		$this->assertEquals( $expected, edd_recoverable_order_statuses() );
	}

	/**
	 * @covers edd_recoverable_order_statuses()
	 */
	public function test_recoverable_order_statuses_label() {
		$statuses = edd_recoverable_order_statuses( true );

		$this->assertEquals( 'Failed', $statuses['failed'] );
	}

	/**
	 * @covers edd_get_complete_order_statuses()
	 */
	public function test_order_status_complete_should_be_in_complete_status_array() {
		$order = parent::edd()->order->create_and_get();

		$this->assertTrue( in_array( $order->status, edd_get_complete_order_statuses(), true ) );
	}

	/**
	 * @covers edd_get_incomplete_order_statuses()
	 */
	public function test_order_status_complete_should_not_be_in_incomplete_status_array() {
		$order = parent::edd()->order->create_and_get();

		$this->assertFalse( in_array( $order->status, edd_get_incomplete_order_statuses(), true ) );
	}

	/**
	 * @covers \EDD\Orders\Order::is_recoverable()
	 */
	public function test_order_status_pending_is_recoverable() {
		$order = parent::edd()->order->create_and_get();
		edd_update_order( $order->id, array( 'status' => 'pending' ) );
		$order = edd_get_order( $order->id );

		$this->assertTrue( $order->is_recoverable() );
	}

	public function test_order_status_on_hold_is_not_complete() {
		$order = parent::edd()->order->create_and_get();
		edd_update_order( $order->id, array( 'status' => 'on_hold' ) );
		$order = edd_get_order( $order->id );

		$this->assertFalse( $order->is_complete() );
	}

	public function test_recording_dispute_sets_status_on_hold() {
		$order = parent::edd()->order->create_and_get();
		edd_record_order_dispute( $order->id, 'dispute_id_1', 'dispute_reason_1' );
		$order = edd_get_order( $order->id );

		$this->assertEquals( 'on_hold', $order->status );
		$this->assertEquals( 'dispute_id_1', edd_get_order_dispute_id( $order->id ) );
		$this->assertEquals( 'dispute_reason_1', edd_get_order_hold_reason( $order->id ) );

		foreach ( $order->get_items() as $item ) {
			$this->assertEquals( 'on_hold', $item->status );
			$this->assertFalse( $item->is_deliverable() );
		}
	}

	public function test_recording_dispute_stores_the_dispute_before_the_hold_status_change() {
		$order = parent::edd()->order->create_and_get( array( 'status' => 'complete' ) );
		$this->assertSame( 'complete', $order->status );

		$dispute_seen = null;
		add_action(
			'edd_transition_order_status',
			function ( $old_status, $new_status, $order_id ) use ( $order, &$dispute_seen ) {
				if ( 'on_hold' === $new_status && (int) $order->id === (int) $order_id ) {
					$dispute_seen = array(
						'dispute_id'  => edd_get_order_dispute_id( $order_id ),
						'hold_reason' => edd_get_order_hold_reason( $order_id ),
					);
				}
			},
			10,
			3
		);

		edd_record_order_dispute( $order->id, 'dispute_id_1', 'dispute_reason_1' );

		$this->assertSame(
			array(
				'dispute_id'  => 'dispute_id_1',
				'hold_reason' => 'dispute_reason_1',
			),
			$dispute_seen
		);
	}
}
