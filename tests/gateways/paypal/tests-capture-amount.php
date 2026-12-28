<?php
/**
 * PayPal capture amount tests.
 *
 * @package     EDD\Tests\Gateways\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways\PayPal;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\REST\Controllers\UnbrandedCard;
use EDD\REST\Security;
use EDD\Tests\PHPUnit\Ajax_UnitTestCase;

/**
 * Tests that a PayPal capture completes an order only when it covers the order's total.
 *
 * @group gateways
 * @group paypal
 */
class CaptureAmountTest extends Ajax_UnitTestCase {

	use PayPalOrders;
	use PayPalRequestLog;
	use PayPalSandbox;

	/**
	 * The PayPal order ID stamped on the pending order.
	 *
	 * @var string
	 */
	const PAYPAL_ORDER_ID = 'PAYPAL-ORDER-AMOUNT';

	/**
	 * The capture ID PayPal answers with.
	 *
	 * @var string
	 */
	const CAPTURE_ID = 'CAPTURE-AMOUNT-1';

	/**
	 * The amount PayPal answers the capture with, or null to leave it out.
	 *
	 * @var array|null
	 */
	private $captured_amount;

	/**
	 * The amount PayPal reports for the PayPal order before capture, or null for the order's own total.
	 *
	 * @var array|null
	 */
	private $ordered_amount;

	/**
	 * The status PayPal answers the capture with.
	 *
	 * @var string
	 */
	private $capture_status;

	/**
	 * Connects PayPal v3 in sandbox and answers PayPal requests with a capture.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->connect_paypal_sandbox();

		$this->captured_amount = null;
		$this->ordered_amount  = null;
		$this->paypal_requests = array();
		$this->capture_status  = 'COMPLETED';
		add_filter( 'pre_http_request', array( $this, 'answer_with_capture' ), 10, 3 );
	}

	/**
	 * Restores the PayPal connection, the session, and the posted fields.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->disconnect_paypal_sandbox();

		parent::tear_down();
	}

	public function test_capture_less_than_the_order_total_does_not_complete_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$response = $this->capture( $order );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_capture_in_another_currency_does_not_complete_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '501.00', 'EUR' );

		$response = $this->capture( $order );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_capture_without_an_amount_does_not_complete_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );

		$response = $this->capture( $order );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_capture_that_does_not_cover_the_order_is_noted_with_its_capture_id() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture( $order );

		$this->assertTrue( $this->order_has_note_containing( $order->id, 'PayPal capture ' . self::CAPTURE_ID . ' took 1.00 USD, which does not cover' ) );
	}

	public function test_capture_that_does_not_cover_the_order_records_no_transaction() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture( $order );

		$this->assertSame( '', edd_get_order( $order->id )->get_transaction_id() );
	}

	public function test_capture_that_does_not_cover_the_order_is_noted_with_the_formatted_order_total() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture( $order );

		$this->assertTrue( $this->order_has_note_containing( $order->id, 'order total of 501.00 USD' ) );
	}

	public function test_capture_without_an_amount_is_noted_as_unreported() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );

		$this->capture( $order );

		$this->assertTrue( $this->order_has_note_containing( $order->id, 'PayPal capture ' . self::CAPTURE_ID . ' did not report an amount' ) );
	}

	public function test_capture_that_does_not_cover_the_order_is_noted_with_the_refund_step() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture( $order );

		$this->assertTrue( $this->order_has_note_containing( $order->id, 'does not cover the order total of 501.00 USD. Refund capture ' . self::CAPTURE_ID . " in PayPal, then update this order's status." ) );
	}

	public function test_capture_without_an_amount_is_noted_with_the_refund_step() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );

		$this->capture( $order );

		$this->assertTrue( $this->order_has_note_containing( $order->id, 'against the order total of 501.00 USD. Refund capture ' . self::CAPTURE_ID . " in PayPal, then update this order's status." ) );
	}

	public function test_capture_that_does_not_cover_the_order_cannot_be_recovered() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture( $order );

		$this->assertFalse( edd_get_order( $order->id )->is_recoverable() );
	}

	public function test_checkout_after_a_short_capture_builds_a_new_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture( $order );

		$this->assertNotSame( absint( $order->id ), absint( $this->build_order_from_session( 501.00 ) ) );
	}

	public function test_pending_capture_that_does_not_cover_the_order_is_not_put_on_hold() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );
		$this->capture_status = 'PENDING';

		$response = $this->capture( $order );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_capture_of_the_order_total_completes_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '501.00', 'USD' );

		$response = $this->capture( $order );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'complete', edd_get_order( $order->id )->status );
	}

	public function test_capture_in_lowercase_currency_completes_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '501.00', 'usd' );

		$response = $this->capture( $order );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'complete', edd_get_order( $order->id )->status );
	}

	public function test_capture_of_a_zero_decimal_order_total_completes_the_order() {
		$order = $this->pending_paypal_order( '500', 'JPY' );
		$this->capture_amount( '500', 'JPY' );

		$response = $this->capture( $order );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'complete', edd_get_order( $order->id )->status );
	}

	public function test_declined_capture_without_an_amount_lets_the_buyer_retry() {
		$order                = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_status = 'DECLINED';

		$response = $this->capture( $order );

		$this->assertFalse( $response['success'] );
		$this->assertTrue( $response['data']['retry'] );
		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_capture_less_than_the_order_total_does_not_complete_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$response = $this->capture_card_fields( $order );

		$this->assertWPError( $response );
		$this->assertSame( 'payment_unconfirmed', $response->get_error_code() );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_capture_in_another_currency_does_not_complete_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '501.00', 'EUR' );

		$response = $this->capture_card_fields( $order );

		$this->assertWPError( $response );
		$this->assertSame( 'payment_unconfirmed', $response->get_error_code() );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_capture_without_an_amount_does_not_complete_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );

		$response = $this->capture_card_fields( $order );

		$this->assertWPError( $response );
		$this->assertSame( 'payment_unconfirmed', $response->get_error_code() );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_pending_capture_that_does_not_cover_the_order_is_not_put_on_hold() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );
		$this->capture_status = 'PENDING';

		$response = $this->capture_card_fields( $order );

		$this->assertWPError( $response );
		$this->assertSame( 'payment_unconfirmed', $response->get_error_code() );
		$this->assertSame( 'processing', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_capture_that_does_not_cover_the_order_cannot_be_recovered() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );

		$this->capture_card_fields( $order );

		$this->assertFalse( edd_get_order( $order->id )->is_recoverable() );
	}

	public function test_checkout_after_a_short_card_fields_capture_builds_a_new_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '1.00', 'USD' );
		EDD()->session->set( 'edd_resume_payment', $order->id );

		$this->capture_card_fields( $order );

		$this->assertNotSame( absint( $order->id ), absint( $this->build_order_from_session( 501.00 ) ) );
	}

	public function test_card_fields_paypal_order_that_does_not_cover_the_order_is_not_captured() {
		$order                = $this->pending_paypal_order( '501.00', 'USD' );
		$this->ordered_amount = array(
			'currency_code' => 'USD',
			'value'         => '1.00',
		);

		$response = $this->capture_card_fields( $order );

		$this->assertWPError( $response );
		$this->assertSame( 'payment_unconfirmed', $response->get_error_code() );
		$this->assertSame( array(), $this->capture_requests() );
	}

	public function test_card_fields_paypal_order_that_does_not_cover_the_order_fails_the_order() {
		$order                = $this->pending_paypal_order( '501.00', 'USD' );
		$this->ordered_amount = array(
			'currency_code' => 'EUR',
			'value'         => '501.00',
		);

		$this->capture_card_fields( $order );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_declined_capture_without_an_amount_is_reported_as_declined() {
		$order                = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_status = 'DECLINED';

		$response = $this->capture_card_fields( $order );

		$this->assertWPError( $response );
		$this->assertSame( 'payment_declined', $response->get_error_code() );
		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
	}

	public function test_card_fields_capture_of_the_order_total_completes_the_order() {
		$order = $this->pending_paypal_order( '501.00', 'USD' );
		$this->capture_amount( '501.00', 'USD' );

		$response = $this->capture_card_fields( $order );

		$this->assertNotWPError( $response );
		$this->assertSame( 'complete', edd_get_order( $order->id )->status );
	}

	/**
	 * Answers each PayPal request with a capture for the newest order.
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 * @return array
	 */
	public function answer_with_capture( $preempt, $args, $url ) {
		$this->paypal_requests[] = $url;

		$orders = edd_get_orders(
			array(
				'number'  => 1,
				'orderby' => 'id',
				'order'   => 'DESC',
			)
		);

		$capture = array(
			'id'     => self::CAPTURE_ID,
			'status' => $this->capture_status,
		);
		if ( is_array( $this->captured_amount ) ) {
			$capture['amount'] = $this->captured_amount;
		}

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'id'             => self::PAYPAL_ORDER_ID,
					'status'         => 'COMPLETED',
					'purchase_units' => array(
						array(
							'reference_id' => ! empty( $orders ) ? $orders[0]->payment_key : '',
							'amount'       => $this->ordered_amount ?? array(
								'currency_code' => ! empty( $orders ) ? $orders[0]->currency : '',
								'value'         => ! empty( $orders ) ? (string) $orders[0]->total : '',
							),
							'payments'     => array(
								'captures' => array( $capture ),
							),
						),
					),
				)
			),
		);
	}

	/**
	 * Sets the amount PayPal answers the capture with.
	 *
	 * @param string $value         The captured amount.
	 * @param string $currency_code The captured currency.
	 * @return void
	 */
	private function capture_amount( $value, $currency_code ) {
		$this->captured_amount = array(
			'currency_code' => $currency_code,
			'value'         => $value,
		);
	}

	/**
	 * Creates a pending PayPal order linked to the PayPal order the capture answers for.
	 *
	 * @param string $total    The order total.
	 * @param string $currency The order currency.
	 * @return \EDD\Orders\Order
	 */
	private function pending_paypal_order( $total, $currency ) {
		$order_id = static::edd()->order->create(
			array(
				'status'      => 'pending',
				'gateway'     => 'paypal_commerce',
				'mode'        => 'test',
				'email'       => 'buyer@edd.test',
				'currency'    => $currency,
				'subtotal'    => $total,
				'tax'         => 0,
				'discount'    => 0,
				'total'       => $total,
				'payment_key' => md5( 'paypal-capture-amount' ),
			)
		);
		edd_update_order_meta( $order_id, 'paypal_order_id', self::PAYPAL_ORDER_ID );

		$order = edd_get_order( $order_id );
		$this->assertSame( 'pending', $order->status );
		$this->assertSame( $currency, $order->currency );
		$this->assertEquals( (float) $total, (float) $order->total );
		$this->assertSame( self::PAYPAL_ORDER_ID, edd_get_order_meta( $order_id, 'paypal_order_id', true ) );

		return $order;
	}

	/**
	 * Captures the order through the PayPal button's AJAX request, from the session that built it.
	 *
	 * @param \EDD\Orders\Order $order The order.
	 * @return array The decoded AJAX response.
	 */
	private function capture( $order ) {
		EDD()->session->set( 'edd_resume_payment', $order->id );

		return $this->request_capture( self::PAYPAL_ORDER_ID );
	}

	/**
	 * Captures the order through the card fields REST controller.
	 *
	 * @param \EDD\Orders\Order $order The order.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function capture_card_fields( $order ) {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'paypal_order_id' => self::PAYPAL_ORDER_ID,
					'edd_order_id'    => $order->id,
				)
			)
		);

		return ( new UnbrandedCard( new Security() ) )->capture( $request );
	}

	/**
	 * Builds an order through checkout's order builder for a one-item cart, as the session's next checkout would.
	 *
	 * @param float $price The cart total.
	 * @return int The built order ID.
	 */
	private function build_order_from_session( $price ) {
		$purchase_data = $this->checkout_purchase_data( $this->create_ajax_download( $price ), $price, md5( 'paypal-capture-amount-retry' ) );
		unset( $purchase_data['gateway_nonce'] );

		return edd_build_order(
			array_merge(
				$purchase_data,
				array(
					'date'    => EDD()->utils->date( 'now' )->toDateTimeString(),
					'status'  => 'pending',
					'gateway' => 'paypal_commerce',
				)
			)
		);
	}

	/**
	 * Whether any note on the order contains the text.
	 *
	 * @param int    $order_id The order ID.
	 * @param string $text     The text.
	 * @return bool
	 */
	private function order_has_note_containing( $order_id, $text ) {
		$notes = edd_get_notes(
			array(
				'object_id'   => $order_id,
				'object_type' => 'order',
				// Berlin's no-limit value.
				'number'      => 0,
			)
		);

		foreach ( $notes as $note ) {
			if ( false !== strpos( $note->content, $text ) ) {
				return true;
			}
		}

		return false;
	}
}
