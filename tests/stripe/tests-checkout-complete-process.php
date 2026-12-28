<?php
/**
 * Tests for the Stripe checkout completion request.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.3
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\Ajax_UnitTestCase;

/**
 * Checkout Complete process() tests.
 *
 * @since 3.7.3
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Checkout\Complete
 */
class CheckoutCompleteProcess extends Ajax_UnitTestCase {

	use CompletionRequest;

	/**
	 * Pending Stripe order the intent belongs to.
	 *
	 * @var int
	 */
	private $pending_order_id;

	/**
	 * Creates a pending Stripe order and gives the API a key to send.
	 *
	 * @since 3.7.3
	 */
	public function set_up() {
		parent::set_up();

		$this->pending_order_id = parent::edd()->order->create(
			array(
				'status'  => 'pending',
				'gateway' => 'stripe',
				'total'   => 120,
			)
		);

		$this->set_up_completion_request();
	}

	/**
	 * Restores the Stripe HTTP client, the secret key, the posted keys and the card error count.
	 *
	 * @since 3.7.3
	 */
	public function tear_down() {
		$this->tear_down_completion_request();

		edd_stripe()->rate_limiting->remove_log_entry( edd_stripe()->rate_limiting->get_card_error_id() );

		parent::tear_down();
	}

	/**
	 * A delayed method such as SEPA reports processing, and the charge.succeeded webhook completes the order later.
	 *
	 * @since 3.7.3
	 *
	 * @covers ::process
	 */
	public function test_processing_payment_intent_succeeds_and_leaves_the_order_pending() {
		$completed_orders = did_action( 'edds_order_complete' );

		$response = $this->complete_order( 'payment_intent', 'processing' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( 'pending', $response['data']['status'] );
		$this->assertSame( 'pending', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed_orders, did_action( 'edds_order_complete' ) );
	}

	/**
	 * A SetupIntent has no charge, so accepting a processing one would leave the order pending for good.
	 *
	 * @since 3.7.3
	 *
	 * @covers ::process
	 */
	public function test_processing_setup_intent_is_rejected() {
		$response = $this->complete_order( 'setup_intent', 'processing' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'pending', edd_get_order( $this->pending_order_id )->status );
	}

	/**
	 * A refunded order stays refunded when the customer's browser reports the intent as succeeded.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_succeeded_payment_intent_leaves_a_refunded_order_refunded() {
		edd_update_order_status( $this->pending_order_id, 'refunded' );
		$completed_orders = did_action( 'edds_order_complete' );

		$response = $this->complete_order( 'payment_intent', 'succeeded' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( 'refunded', $response['data']['status'] );
		$this->assertSame( 'refunded', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed_orders, did_action( 'edds_order_complete' ) );
	}

	/**
	 * Dispatches the completion request for an intent Stripe reports in the given status.
	 *
	 * @since 3.7.3
	 *
	 * @param string $intent_object The Stripe object type, `payment_intent` or `setup_intent`.
	 * @param string $intent_status The intent status Stripe returns.
	 * @return array The decoded JSON response.
	 */
	private function complete_order( $intent_object, $intent_status ) {
		$is_setup_intent = 'setup_intent' === $intent_object;
		$intent_id       = $is_setup_intent ? 'seti_test' : 'pi_test';
		$intent          = array(
			'id'       => $intent_id,
			'object'   => $intent_object,
			'status'   => $intent_status,
			'metadata' => array(
				'edd_payment_id' => (string) $this->pending_order_id,
			),
		);
		if ( ! $is_setup_intent ) {
			$intent['amount']   = 12000;
			$intent['currency'] = 'usd';
		}

		return $this->dispatch_completion( $intent );
	}
}
