<?php
/**
 * PayPal Standard Gateway Tests
 *
 * @package   easy-digital-downloads
 * @copyright Copyright (c) 2024, Sandhills Development, LLC
 * @license   GPL2+
 * @since     3.6.1
 */

namespace EDD\Tests\Gateways;

use EDD\Tests\Helpers;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests for PayPal Standard gateway functionality.
 *
 * @group gateways
 * @group paypal-standard
 */
class PayPalStandard extends EDD_UnitTestCase {

	/**
	 * Test order ID.
	 *
	 * @var int
	 */
	protected $order_id;

	/**
	 * Test order object.
	 *
	 * @var \EDD\Orders\Order
	 */
	protected $order;

	/**
	 * The PayPal email setting before the test changed it.
	 *
	 * @var string|false|null
	 */
	private $original_paypal_email;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();

		// Create a test order.
		$this->order_id = Helpers\EDD_Helper_Payment::create_simple_payment();
		$this->order    = edd_get_order( $this->order_id );

		// Clear any existing session.
		edd_set_purchase_session( array() );
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clear session.
		edd_set_purchase_session( array() );

		// Clear GET parameters.
		unset( $_GET['payment-id'], $_GET['payment-confirmation'], $_GET['order'] );

		if ( null !== $this->original_paypal_email ) {
			if ( false === $this->original_paypal_email ) {
				edd_delete_option( 'paypal_email' );
			} else {
				edd_update_option( 'paypal_email', $this->original_paypal_email );
			}
			$this->original_paypal_email = null;
		}

		parent::tearDown();
	}

	/**
	 * Test that session is restored for completed orders when session is empty.
	 *
	 * This is the main fix for issue #2052 - ensuring completed orders
	 * can retrieve receipts even when the session was lost.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_session_restored_for_completed_order_when_session_empty() {
		// Set order status to complete.
		edd_update_order_status( $this->order_id, 'complete' );
		$this->order = edd_get_order( $this->order_id );

		// Ensure session is empty.
		edd_set_purchase_session( array() );

		// Set GET parameters to simulate PayPal return.
		$_GET['payment-id']            = $this->order_id;
		$_GET['payment-confirmation']   = 'paypal';
		$_GET['order']             = $this->order->get_receipt_hash();

		// Call the function
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify session was restored
		$session = edd_get_purchase_session();
		$this->assertNotEmpty( $session, 'Session should not be empty. Session value: ' . var_export( $session, true ) );
		$this->assertArrayHasKey( 'purchase_key', $session );
		$this->assertEquals( $this->order->payment_key, $session['purchase_key'] );

		// Verify content is returned (allows receipt shortcode to work).
		$this->assertEquals( 'Test content', $result );
	}

	/**
	 * Test that session is restored for completed orders when session doesn't match.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_session_restored_for_completed_order_when_session_mismatch() {
		// Set order status to complete.
		edd_update_order_status( $this->order_id, 'complete' );
		$this->order = edd_get_order( $this->order_id );

		// Set session with different purchase key.
		edd_set_purchase_session( array(
			'purchase_key' => 'wrong-key-12345',
		) );

		// Set GET parameters.
		$_GET['payment-id']            = $this->order_id;
		$_GET['payment-confirmation']   = 'paypal';
		$_GET['order']             = $this->order->get_receipt_hash();

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify session was restored with correct key.
		$session = edd_get_purchase_session();
		$this->assertNotEmpty( $session );
		$this->assertEquals( $this->order->payment_key, $session['purchase_key'] );

		// Verify content is returned
		$this->assertEquals( 'Test content', $result );
	}

	/**
	 * Test that session is NOT restored when it already matches the order.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_session_not_restored_when_already_matches() {
		// Set order status to complete.
		edd_update_order_status( $this->order_id, 'complete' );
		$this->order = edd_get_order( $this->order_id );

		// Set session with correct purchase key.
		$original_session = array(
			'purchase_key' => $this->order->payment_key,
		);
		edd_set_purchase_session( $original_session );

		// Set GET parameters.
		$_GET['payment-id']            = $this->order_id;
		$_GET['payment-confirmation']   = 'paypal';

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify session still matches (wasn't unnecessarily overwritten).
		$session = edd_get_purchase_session();
		$this->assertEquals( $this->order->payment_key, $session['purchase_key'] );

		// Verify content is returned.
		$this->assertEquals( 'Test content', $result );
	}

	/**
	 * Test that pending orders still show processing indicator.
	 *
	 * This verifies existing behavior is maintained.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_pending_order_shows_processing_indicator() {
		// Ensure order is pending.
		edd_update_order_status( $this->order_id, 'pending' );
		$this->order = edd_get_order( $this->order_id );

		// Set session.
		edd_set_purchase_session( array(
			'purchase_key' => $this->order->payment_key,
		) );

		// Set GET parameters.
		$_GET['payment-id']            = $this->order_id;
		$_GET['payment-confirmation']   = 'paypal';

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify processing template is returned (not the original content).
		$this->assertNotEquals( 'Test content', $result );
		$this->assertNotEmpty( $result );
	}

	/**
	 * Test that session is restored for pending orders when session is empty.
	 *
	 * This verifies session restoration works for pending orders too.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_session_restored_for_pending_order_when_session_empty() {
		// Ensure order is pending.
		edd_update_order_status( $this->order_id, 'pending' );
		$this->order = edd_get_order( $this->order_id );

		// Ensure session is empty.
		edd_set_purchase_session( array() );

		// Set GET parameters.
		$_GET['payment-id']            = $this->order_id;
		$_GET['payment-confirmation']   = 'paypal';
		$_GET['order']             = $this->order->get_receipt_hash();

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify session was restored.
		$session = edd_get_purchase_session();
		$this->assertNotEmpty( $session );
		$this->assertEquals( $this->order->payment_key, $session['purchase_key'] );

		// Verify processing template is returned.
		$this->assertNotEquals( 'Test content', $result );
	}

	/**
	 * Test that function returns content when order doesn't exist.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_returns_content_when_order_not_found() {
		// Set GET parameters with non-existent order ID.
		$_GET['payment-id']            = 99999;
		$_GET['payment-confirmation']   = 'paypal';

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify original content is returned.
		$this->assertEquals( 'Test content', $result );

		// Verify session was not modified.
		$session = edd_get_purchase_session();
		$this->assertEmpty( $session );
	}

	/**
	 * Test that function returns content when payment-confirmation is not 'paypal'.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_returns_content_when_payment_confirmation_not_paypal() {
		// Set order status to complete.
		edd_update_order_status( $this->order_id, 'complete' );
		$this->order = edd_get_order( $this->order_id );

		// Set GET parameters with wrong confirmation.
		$_GET['payment-id']            = $this->order_id;
		$_GET['payment-confirmation']   = 'stripe';

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify original content is returned.
		$this->assertEquals( 'Test content', $result );

		// Verify session was not modified.
		$session = edd_get_purchase_session();
		$this->assertEmpty( $session );
	}

	/**
	 * Test that function uses session purchase_key when payment-id is not provided.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_uses_session_purchase_key_when_payment_id_missing() {
		// Set order status to complete.
		edd_update_order_status( $this->order_id, 'complete' );
		$this->order = edd_get_order( $this->order_id );

		// Set session with purchase key (but no payment-id in GET).
		edd_set_purchase_session( array(
			'purchase_key' => $this->order->payment_key,
		) );

		// Set only payment-confirmation (no payment-id).
		$_GET['payment-confirmation'] = 'paypal';

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify session was maintained.
		$session = edd_get_purchase_session();
		$this->assertEquals( $this->order->payment_key, $session['purchase_key'] );

		// Verify content is returned.
		$this->assertEquals( 'Test content', $result );
	}

	/**
	 * Test that function returns content when both order_id and session are missing.
	 *
	 * @covers ::edd_paypal_success_page_content()
	 */
	public function test_returns_content_when_no_order_id_and_no_session() {
		// Ensure session is empty.
		edd_set_purchase_session( array() );

		// Set only payment-confirmation (no payment-id, no session).
		$_GET['payment-confirmation'] = 'paypal';

		// Call the function.
		$result = edd_paypal_success_page_content( 'Test content' );

		// Verify original content is returned.
		$this->assertEquals( 'Test content', $result );
	}

	/**
	 * Test that IPN processing halts when PayPal returns INVALID.
	 */
	public function test_invalid_ipn_response_stops_processing() {
		$order_id = Helpers\EDD_Helper_Payment::create_simple_payment();

		// Ensure IPN verification is enabled (the default).
		edd_delete_option( 'disable_paypal_verification' );

		// Mock PayPal's verification endpoint to return INVALID.
		$mock_invalid = static function ( $preempt, $parsed_args, $url ) {
			if ( false !== strpos( $url, 'paypal.com' ) ) {
				return array(
					'body'     => 'INVALID',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'headers'  => array(),
					'cookies'  => array(),
					'filename' => null,
				);
			}
			return $preempt;
		};
		add_filter( 'pre_http_request', $mock_invalid, 10, 3 );

		// Simulate an incoming IPN POST.
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'payment_status' => 'Completed',
			'txn_id'         => 'FORGED_TXN_' . $order_id,
			'custom'         => $order_id,
			'payer_email'    => 'attacker@example.com',
		);

		edd_process_paypal_ipn();

		// Order must still be pending — not completed.
		$order = edd_get_order( $order_id );
		$this->assertSame( 'pending', $order->status, 'Order should remain pending when PayPal returns INVALID.' );

		// Clean up.
		remove_filter( 'pre_http_request', $mock_invalid, 10 );
		unset( $_POST, $_SERVER['REQUEST_METHOD'] );
	}

	public function test_ipn_amount_below_a_four_figure_total_fails_the_order() {
		$order = $this->create_paypal_order( 1500, 'pending' );

		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, '9.00' ), $order->id );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
		$this->assertContains( 'Payment failed due to invalid amount in PayPal IPN.', $this->get_order_note_contents( $order->id ) );
	}

	public function test_ipn_amount_one_unit_into_a_four_figure_total_fails_the_order() {
		$order = $this->create_paypal_order( 1000, 'pending' );

		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, '1.00' ), $order->id );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
		$this->assertContains( 'Payment failed due to invalid amount in PayPal IPN.', $this->get_order_note_contents( $order->id ) );
	}

	public function test_ipn_amount_below_a_three_figure_total_fails_the_order() {
		$order = $this->create_paypal_order( 999, 'pending' );

		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, '9.00' ), $order->id );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
		$this->assertContains( 'Payment failed due to invalid amount in PayPal IPN.', $this->get_order_note_contents( $order->id ) );
	}

	public function test_non_numeric_ipn_amount_fails_the_order() {
		$order = $this->create_paypal_order( 1500, 'pending' );

		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, 'not-an-amount' ), $order->id );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
		$this->assertContains( 'Payment failed due to invalid amount in PayPal IPN.', $this->get_order_note_contents( $order->id ) );
	}

	public function test_ipn_amount_matching_a_four_figure_total_completes_the_order() {
		$order = $this->create_paypal_order( 1500, 'pending' );

		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, '1500.00' ), $order->id );

		$this->assertSame( 'complete', edd_get_order( $order->id )->status );
	}

	public function test_ipn_records_the_full_four_figure_amount_on_the_transaction() {
		$order = $this->create_paypal_order( 1500, 'pending' );

		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, '1500.00' ), $order->id );

		$transactions = edd_get_order_transactions(
			array(
				'object_id'   => $order->id,
				'object_type' => 'order',
			)
		);
		$this->assertCount( 1, $transactions );
		$this->assertSame( 1500.0, (float) $transactions[0]->total );
	}

	public function test_refund_below_a_four_figure_total_is_recorded_as_partial() {
		$order = $this->create_paypal_order( 1500, 'complete' );

		edd_process_paypal_web_accept_and_cart( $this->get_refund_ipn_data( $order, '-9.00' ), $order->id );

		$this->assertSame( 'complete', edd_get_order( $order->id )->status );
		$this->assertContains( 'Partial PayPal refund processed: PARENT_TXN', $this->get_order_note_contents( $order->id ) );
	}

	public function test_refund_of_a_four_figure_total_refunds_the_order() {
		$order = $this->create_paypal_order( 1500, 'complete' );

		edd_process_paypal_web_accept_and_cart( $this->get_refund_ipn_data( $order, '-1500.00' ), $order->id );

		$this->assertSame( 'refunded', edd_get_order( $order->id )->status );
	}

	public function test_ipn_failing_the_amount_check_prints_nothing() {
		$order = $this->create_paypal_order( 1500, 'pending' );

		$this->expectOutputString( '' );
		edd_process_paypal_web_accept_and_cart( $this->get_ipn_data( $order, '9.00' ), $order->id );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
		$this->assertContains( 'Payment failed due to invalid amount in PayPal IPN.', $this->get_order_note_contents( $order->id ) );
	}

	public function test_ipn_failing_the_purchase_key_check_prints_nothing() {
		$order    = $this->create_paypal_order( 1500, 'pending' );
		$ipn_data = array_merge( $this->get_ipn_data( $order, '1500.00' ), array( 'invoice' => 'another-purchase-key' ) );

		$this->expectOutputString( '' );
		edd_process_paypal_web_accept_and_cart( $ipn_data, $order->id );

		$this->assertSame( 'failed', edd_get_order( $order->id )->status );
		$this->assertContains( 'Payment failed due to invalid purchase key in PayPal IPN.', $this->get_order_note_contents( $order->id ) );
	}

	public function test_refund_for_a_missing_order_is_ignored() {
		$missing_order_id = 999999;
		$this->assertFalse( edd_get_order( $missing_order_id ) );

		edd_process_paypal_refund(
			array(
				'mc_gross'      => '-9.00',
				'parent_txn_id' => 'PARENT_TXN',
				'txn_id'        => 'REFUND_TXN',
				'reason_code'   => 'refund',
			),
			$missing_order_id
		);

		$this->assertEmpty( $this->get_order_note_contents( $missing_order_id ) );
	}

	/**
	 * Creates a PayPal Standard order, and sets the store's PayPal email to the IPN's business.
	 *
	 * @param float  $total  Order total.
	 * @param string $status Order status.
	 * @return \EDD\Orders\Order
	 */
	private function create_paypal_order( $total, $status ) {
		if ( null === $this->original_paypal_email ) {
			$this->original_paypal_email = edd_get_option( 'paypal_email', false );
		}
		edd_update_option( 'paypal_email', 'merchant@edd.test' );

		// The factory's fixed order item would leave a refund of the whole total unbalanced.
		$order_id = edd_add_order(
			array(
				'status'      => $status,
				'gateway'     => 'paypal',
				'email'       => 'customer@edd.test',
				'currency'    => 'USD',
				'payment_key' => 'paypal-key-' . wp_generate_password( 8, false ),
				'subtotal'    => $total,
				'total'       => $total,
			)
		);
		edd_add_order_item(
			array(
				'order_id'     => $order_id,
				'product_id'   => 1,
				'product_name' => 'Simple Download',
				'status'       => $status,
				'amount'       => $total,
				'subtotal'     => $total,
				'total'        => $total,
				'quantity'     => 1,
			)
		);
		$order = edd_get_order( $order_id );

		$this->assertSame( 'paypal', $order->gateway );
		$this->assertSame( $status, $order->status );
		$this->assertSame( (float) $total, (float) edd_get_payment_amount( $order->id ) );
		$this->assertSame( 'merchant@edd.test', edd_get_option( 'paypal_email' ) );

		return $order;
	}

	/**
	 * Builds a completed web_accept IPN for an order.
	 *
	 * @param \EDD\Orders\Order $order    The order.
	 * @param string            $mc_gross The amount PayPal received.
	 * @return array
	 */
	private function get_ipn_data( $order, $mc_gross ) {
		return array(
			'txn_type'       => 'web_accept',
			'payment_status' => 'Completed',
			'txn_id'         => 'TXN_' . $order->id,
			'mc_gross'       => $mc_gross,
			'mc_currency'    => $order->currency,
			'business'       => 'merchant@edd.test',
			'invoice'        => $order->payment_key,
		);
	}

	/**
	 * Builds a refund IPN for an order.
	 *
	 * @param \EDD\Orders\Order $order    The order.
	 * @param string            $mc_gross The refunded amount, negative as PayPal sends it.
	 * @return array
	 */
	private function get_refund_ipn_data( $order, $mc_gross ) {
		return array_merge(
			$this->get_ipn_data( $order, $mc_gross ),
			array(
				'payment_status' => 'Refunded',
				'txn_id'         => 'REFUND_TXN',
				'parent_txn_id'  => 'PARENT_TXN',
				'reason_code'    => 'refund',
			)
		);
	}

	/**
	 * Gets the content of every note on an order.
	 *
	 * @param int $order_id Order ID.
	 * @return string[]
	 */
	private function get_order_note_contents( $order_id ) {
		return wp_list_pluck(
			edd_get_notes(
				array(
					'object_id'   => $order_id,
					'object_type' => 'order',
					// Berlin's no-limit value.
					'number'      => 0,
				)
			),
			'content'
		);
	}
}
