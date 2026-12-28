<?php
/**
 * PayPal Dispute Created Webhook Tests
 *
 * @package     EDD\Tests\Gateways\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways\PayPal;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Cron\Schedulers\Handler as Schedulers;
use EDD\Discounts\CompletionHold;
use EDD\Emails\Triggers;
use EDD\Gateways\PayPal\Webhooks\Events\Customer_Dispute_Created;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests for the CUSTOMER.DISPUTE.CREATED webhook.
 *
 * @group gateways
 * @group paypal
 * @group paypal-webhook-dispute-created
 */
class WebhookDisputeCreated extends EDD_UnitTestCase {

	use PayPalOrders;

	const CAPTURE_ID = '27M47624FP291604U';

	const DISPUTE_ID = 'PP-D-27803';

	const REASON = 'MERCHANDISE_OR_SERVICE_NOT_RECEIVED';

	/**
	 * The order the dispute is raised against.
	 *
	 * @var \EDD\Orders\Order
	 */
	private $order;

	/**
	 * Sets up an order paid through PayPal that is on hold for a discount.
	 */
	public function set_up() {
		parent::set_up();

		$this->order = $this->create_paypal_order( self::CAPTURE_ID, 'on_hold' );
		edd_update_order_meta( $this->order->id, 'hold_reason', CompletionHold::HOLD_REASON );
		Schedulers::get_scheduler()->unschedule_all( Triggers::ORDER_ON_HOLD_HOOK );
	}

	/**
	 * Clears the scheduled email.
	 */
	public function tear_down() {
		Schedulers::get_scheduler()->unschedule_all( Triggers::ORDER_ON_HOLD_HOOK );

		parent::tear_down();
	}

	/**
	 * @covers \EDD\Gateways\PayPal\Webhooks\Events\Customer_Dispute_Created::process_event
	 */
	public function test_dispute_keeps_discount_held_order_on_hold() {
		$this->handle_dispute_webhook();

		$this->assertSame( 'on_hold', edd_get_order( $this->order->id )->status );
	}

	/**
	 * @covers \EDD\Gateways\PayPal\Webhooks\Events\Customer_Dispute_Created::process_event
	 */
	public function test_dispute_stores_dispute_id_on_discount_held_order() {
		$this->handle_dispute_webhook();

		$this->assertSame( self::DISPUTE_ID, edd_get_order_dispute_id( $this->order->id ) );
	}

	/**
	 * @covers \EDD\Gateways\PayPal\Webhooks\Events\Customer_Dispute_Created::process_event
	 */
	public function test_dispute_replaces_discount_hold_reason_with_dispute_reasons() {
		$this->handle_dispute_webhook();

		$this->assertSame( array( self::REASON ), edd_get_order_hold_reason( $this->order->id ) );
	}

	/**
	 * @covers \EDD\Gateways\PayPal\Webhooks\Events\Customer_Dispute_Created::process_event
	 */
	public function test_dispute_on_discount_held_order_schedules_on_hold_email() {
		$this->handle_dispute_webhook();

		$this->assertNotFalse( Schedulers::get_scheduler()->next_scheduled( Triggers::ORDER_ON_HOLD_HOOK, array( (int) $this->order->id ) ) );
	}

	/**
	 * @covers \EDD\Gateways\PayPal\Webhooks\Events\Customer_Dispute_Created::process_event
	 */
	public function test_dispute_leaves_order_held_for_another_dispute_alone() {
		edd_update_order_meta( $this->order->id, 'hold_reason', 'fraudulent' );

		$this->handle_dispute_webhook();

		$this->assertSame( 'fraudulent', edd_get_order_hold_reason( $this->order->id ) );
	}

	/**
	 * Runs the dispute webhook against the order.
	 *
	 * @return void
	 */
	private function handle_dispute_webhook() {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param( 'event_type', 'CUSTOMER.DISPUTE.CREATED' );
		$request->set_param( 'resource_type', 'dispute' );
		$request->set_param(
			'resource',
			array(
				'dispute_id'            => self::DISPUTE_ID,
				'messages'              => array(),
				'disputed_transactions' => array(
					array(
						'seller_transaction_id' => self::CAPTURE_ID,
						'items'                 => array(
							array( 'reason' => self::REASON ),
						),
					),
				),
			)
		);

		( new Customer_Dispute_Created( $request ) )->handle();
	}
}
