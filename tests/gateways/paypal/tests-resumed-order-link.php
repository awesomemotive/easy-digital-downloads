<?php
/**
 * Resumed PayPal order link tests.
 *
 * @package     EDD\Tests\Gateways\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways\PayPal;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\REST\Controllers\Fastlane;
use EDD\REST\Controllers\UnbrandedCard;
use EDD\REST\Security;
use EDD\Tests\PHPUnit\Ajax_UnitTestCase;

/**
 * Tests that a resumed order is linked only to a PayPal order created for its current cart.
 *
 * @group gateways
 * @group paypal
 */
class ResumedOrderLinkTest extends Ajax_UnitTestCase {

	use PayPalOrders;
	use PayPalRequestLog;
	use PayPalSandbox;

	/**
	 * The PayPal order created for the order's earlier cart.
	 *
	 * @var string
	 */
	const EARLIER_PAYPAL_ORDER_ID = 'PAYPAL-ORDER-EARLIER';

	/**
	 * The order's payment key, kept when the order is resumed.
	 *
	 * @var string
	 */
	const PAYMENT_KEY = 'resumed-order-payment-key';

	/**
	 * Connects PayPal in sandbox and answers order creation with an error.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->connect_paypal_sandbox();

		$this->paypal_requests = array();
		add_filter( 'pre_http_request', array( $this, 'answer_paypal_request' ), 10, 3 );
	}

	/**
	 * Restores the PayPal connection.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->disconnect_paypal_sandbox();

		parent::tear_down();
	}

	public function test_resumed_order_is_unlinked_when_paypal_refuses_its_new_order() {
		$order = $this->resumable_order_linked_to_an_earlier_paypal_order();

		$this->rebuild_with_a_refused_paypal_order( $order, 501.00 );

		$this->assertSame( '', edd_get_order_meta( $order->id, 'paypal_order_id', true ) );
	}

	public function test_earlier_paypal_order_is_not_captured_after_paypal_refuses_the_new_order() {
		$order = $this->resumable_order_linked_to_an_earlier_paypal_order();
		$this->rebuild_with_a_refused_paypal_order( $order, 501.00 );

		$response = $this->request_capture( self::EARLIER_PAYPAL_ORDER_ID );

		$this->assertFalse( $response['success'] );
		$this->assertSame( array(), $this->capture_requests() );
	}

	public function test_resumed_card_fields_order_is_unlinked_when_paypal_refuses_its_new_order() {
		$order = $this->resumable_order_linked_to_an_earlier_paypal_order();
		edd_add_to_cart( $this->create_ajax_download( 501.00 ) );
		$this->post(
			array(
				'edd_email' => 'buyer@edd.test',
				'edd_first' => 'Pat',
				'edd_last'  => 'Buyer',
			)
		);

		$result = ( new UnbrandedCard( new Security() ) )->create( $this->rest_request( array() ) );

		$this->assertWPError( $result );
		$this->assertSame( '501.00', edd_format_amount( edd_get_order( $order->id )->total ) );
		$this->assertCount( 1, edd_get_orders( array( 'email' => 'buyer@edd.test' ) ) );
		$this->assertSame( '', edd_get_order_meta( $order->id, 'paypal_order_id', true ) );
	}

	public function test_resumed_fastlane_order_is_unlinked_when_paypal_refuses_its_new_order() {
		$order = $this->resumable_order_linked_to_an_earlier_paypal_order();
		edd_add_to_cart( $this->create_ajax_download( 501.00 ) );
		$this->post(
			array(
				'edd_email' => 'buyer@edd.test',
				'edd_first' => 'Pat',
				'edd_last'  => 'Buyer',
			)
		);

		$result = ( new Fastlane( new Security() ) )->process_payment( $this->rest_request( array( 'payment_token' => 'TOKEN' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( '501.00', edd_format_amount( edd_get_order( $order->id )->total ) );
		$this->assertCount( 1, edd_get_orders( array( 'email' => 'buyer@edd.test' ) ) );
		$this->assertSame( '', edd_get_order_meta( $order->id, 'paypal_order_id', true ) );
	}

	/**
	 * Records each PayPal request, refusing order creation and completing any capture.
	 *
	 * @param false|array $preempt Whether to preempt the request.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 * @return array
	 */
	public function answer_paypal_request( $preempt, $args, $url ) {
		$this->paypal_requests[] = $url;

		if ( false === strpos( $url, '/capture' ) ) {
			return array(
				'response' => array( 'code' => 422 ),
				'body'     => wp_json_encode(
					array(
						'error' => array(
							'code'    => 'UNPROCESSABLE_ENTITY',
							'message' => 'The requested action could not be performed.',
						),
					)
				),
			);
		}

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'id'             => self::EARLIER_PAYPAL_ORDER_ID,
					'status'         => 'COMPLETED',
					'purchase_units' => array(
						array(
							'reference_id' => self::PAYMENT_KEY,
							'payments'     => array(
								'captures' => array(
									array(
										'id'     => 'CAPTURE-EARLIER',
										'status' => 'COMPLETED',
										'amount' => array(
											'currency_code' => 'USD',
											'value'         => '1.00',
										),
									),
								),
							),
						),
					),
				)
			),
		);
	}

	/**
	 * Creates a pending order for an earlier cart, linked to its PayPal order, that the session will resume.
	 *
	 * @return \EDD\Orders\Order
	 */
	private function resumable_order_linked_to_an_earlier_paypal_order() {
		$order_id = static::edd()->order->create(
			array(
				'status'      => 'pending',
				'gateway'     => 'paypal_commerce',
				'mode'        => 'test',
				'user_id'     => 0,
				'email'       => 'buyer@edd.test',
				'currency'    => 'USD',
				'subtotal'    => 1.00,
				'tax'         => 0,
				'discount'    => 0,
				'total'       => 1.00,
				'payment_key' => self::PAYMENT_KEY,
			)
		);
		edd_update_order_meta( $order_id, 'paypal_order_id', self::EARLIER_PAYPAL_ORDER_ID );
		EDD()->session->set( 'edd_resume_payment', $order_id );

		$order = edd_get_order( $order_id );
		$this->assertSame( 'pending', $order->status );
		$this->assertSame( '1.00', edd_format_amount( $order->total ) );
		$this->assertSame( '', $order->get_transaction_id() );
		$this->assertSame( self::EARLIER_PAYPAL_ORDER_ID, edd_get_order_meta( $order_id, 'paypal_order_id', true ) );

		return $order;
	}

	/**
	 * Resumes the order for a new cart through the PayPal button's create step, which PayPal refuses.
	 *
	 * @param \EDD\Orders\Order $order The order the session resumes.
	 * @param float             $price The new cart's total.
	 * @return array The decoded AJAX response.
	 */
	private function rebuild_with_a_refused_paypal_order( $order, $price ) {
		$purchase_data = $this->checkout_purchase_data( $this->create_ajax_download( $price ), $price, self::PAYMENT_KEY );
		add_action(
			'wp_ajax_edd_test_paypal_create_order',
			function () use ( $purchase_data ) {
				\EDD\Gateways\PayPal\create_order( $purchase_data );
			}
		);

		$response = json_decode( $this->_handleAjax( 'edd_test_paypal_create_order' ), true );
		$this->assertFalse( $response['success'] );
		$this->assertNotEmpty( $this->paypal_requests );
		$this->assertCount( 1, edd_get_orders( array( 'email' => 'buyer@edd.test' ) ) );
		$this->assertSame( edd_format_amount( $price ), edd_format_amount( edd_get_order( $order->id )->total ) );

		return $response;
	}


	/**
	 * Builds a JSON REST request.
	 *
	 * @param array $body The request body.
	 * @return \WP_REST_Request
	 */
	private function rest_request( $body ) {
		$request = new \WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return $request;
	}
}
