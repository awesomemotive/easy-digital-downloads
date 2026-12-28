<?php
/**
 * Tests for the Stripe checkout form processing.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Nonce;
use EDD\Tests\PHPUnit\Ajax_UnitTestCase;
use EDD\Gateways\Stripe\Checkout\Form;

/**
 * Stripe checkout form tests.
 *
 * @group edd_stripe
 */
class CheckoutForm extends Ajax_UnitTestCase {

	/**
	 * The requested payment method before the test.
	 *
	 * @var mixed
	 */
	private $original_payment_method;

	public function set_up() {
		parent::set_up();

		$this->original_payment_method = $_REQUEST['payment_method'] ?? null;
		$_REQUEST['payment_method']    = array(
			'id'   => 'pm_test',
			'type' => 'card',
		);
	}

	public function tear_down() {
		if ( is_null( $this->original_payment_method ) ) {
			unset( $_REQUEST['payment_method'] );
		} else {
			$_REQUEST['payment_method'] = $this->original_payment_method;
		}

		parent::tear_down();
	}

	/**
	 * @dataProvider gateway_nonces_not_from_checkout
	 *
	 * @param string|null $gateway_nonce The gateway nonce, or null to leave it out.
	 */
	public function test_process_requires_gateway_nonce( $gateway_nonce ) {
		$intent_started = false;
		$this->listen_for_intent_builder( $intent_started );

		$purchase_data = $this->get_purchase_data();
		if ( is_null( $gateway_nonce ) ) {
			unset( $purchase_data['gateway_nonce'] );
		} else {
			$purchase_data['gateway_nonce'] = $gateway_nonce;
		}

		$response = $this->process( $purchase_data );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Error processing purchase. Please reload the page and try again.', $response['data']['message'] ?? null );
		$this->assertFalse( $intent_started, 'Purchase data that skipped checkout validation reached the intent builder.' );
	}

	public function test_process_with_gateway_nonce_reaches_the_intent_builder() {
		$intent_started = false;
		$this->listen_for_intent_builder( $intent_started );

		$response = $this->process( $this->get_purchase_data() );

		$this->assertTrue( $intent_started );
		$this->assertSame( 'Stopped after the nonce check.', $response['data']['message'] ?? null );
	}

	/**
	 * Gateway nonces that did not come from checkout validation.
	 *
	 * @return array
	 */
	public function gateway_nonces_not_from_checkout() {
		return array(
			'missing'                  => array( null ),
			'created for other action' => array( wp_create_nonce( 'edd-other-action' ) ),
		);
	}

	/**
	 * Runs the form and returns the decoded JSON response.
	 *
	 * @param array $purchase_data The purchase data handed to the gateway.
	 * @return array
	 */
	private function process( $purchase_data ) {
		$this->_last_response = '';
		$level                = ob_get_level();
		ob_start();
		try {
			( new Form( $purchase_data ) )->process();
		} catch ( \WPAjaxDieContinueException $e ) {
			// Every response ends the request through wp_die().
		}

		if ( ob_get_level() > $level ) {
			$this->_last_response .= ob_get_clean();
		}

		$this->assertJson( $this->_last_response );

		return json_decode( $this->_last_response, true );
	}

	/**
	 * Records whether the form reached the intent builder, then stops it before any Stripe request.
	 *
	 * @param bool $intent_started Set to true when the intent builder is reached.
	 */
	private function listen_for_intent_builder( &$intent_started ) {
		add_action(
			'edds_pre_process_purchase_form',
			function () use ( &$intent_started ) {
				$intent_started = true;

				throw new \EDD_Stripe_Gateway_Exception( 'Stopped after the nonce check.' );
			}
		);
	}

	/**
	 * Gets purchase data as checkout validation hands it to the gateway.
	 *
	 * @return array
	 */
	private function get_purchase_data() {
		return array(
			'gateway'       => 'stripe',
			'gateway_nonce' => Nonce::create(),
			'price'         => 20,
			'purchase_key'  => 'stripe-checkout-form-key',
			'user_email'    => 'stripe-checkout-form@edd.test',
			'user_info'     => array(
				'email'      => 'stripe-checkout-form@edd.test',
				'first_name' => 'Stripe',
				'last_name'  => 'Buyer',
			),
			'cart_details'  => array(),
			'downloads'     => array(),
			'post_data'     => array(),
		);
	}

}
