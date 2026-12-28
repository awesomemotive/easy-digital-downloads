<?php
namespace EDD\Tests\REST;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\REST\Security;
use EDD\Gateways\PayPal\Gateway;
use EDD\Gateways\PayPal\CommerceVersion;
use EDD\Gateways\PayPal\PaymentMethods;

/**
 * PayPal payment REST routes: card fields and Fastlane.
 *
 * @group edd_rest
 * @group paypal
 */
class PayPalPaymentRoutes extends EDD_UnitTestCase {

	/**
	 * The gateways setting before the test.
	 *
	 * @var mixed
	 */
	private $original_gateways;

	/**
	 * The PayPal payment methods setting before the test.
	 *
	 * @var mixed
	 */
	private $original_payment_methods;

	/**
	 * The PayPal mode the capability options are keyed by.
	 *
	 * @var string
	 */
	private $mode;

	public function set_up() {
		parent::set_up();

		$this->original_gateways        = edd_get_option( 'gateways', null );
		$this->original_payment_methods = edd_get_option( 'paypal_payment_methods', null );
		$this->mode                     = Gateway::get_paypal_mode();

		edd_update_option( 'gateways', array( 'paypal_commerce' => 1 ) );
		edd_delete_option( 'paypal_payment_methods' );
		update_option( "edd_paypal_{$this->mode}_commerce_version", 'v3' );
		edd_clear_errors();

		$this->assertEmpty( edd_get_cart_contents() );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;

		$this->restore_setting( 'gateways', $this->original_gateways );
		$this->restore_setting( 'paypal_payment_methods', $this->original_payment_methods );
		delete_option( "edd_paypal_{$this->mode}_vaulting_available" );
		delete_option( "edd_paypal_{$this->mode}_advanced_card_available" );
		delete_option( "edd_paypal_{$this->mode}_commerce_version" );
		edd_clear_errors();

		parent::tear_down();
	}

	public function test_card_fields_create_is_refused_when_card_fields_are_turned_off() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'unbranded_card', false );

		$this->assert_refused( $this->dispatch( '/edd/v3/unbranded-card/create' ) );
	}

	public function test_card_fields_capture_is_refused_when_card_fields_are_turned_off() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'unbranded_card', false );

		$this->assert_refused( $this->dispatch( '/edd/v3/unbranded-card/capture' ) );
	}

	public function test_card_fields_create_is_refused_when_paypal_is_not_an_active_gateway() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		edd_update_option( 'gateways', array( 'manual' => 1 ) );
		$this->set_payment_method( 'unbranded_card', true );

		$this->assert_refused( $this->dispatch( '/edd/v3/unbranded-card/create' ) );
	}

	public function test_card_fields_create_is_refused_on_paypal_commerce_v2() {
		$this->use_commerce_v2();
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'unbranded_card', true );

		$this->assert_refused( $this->dispatch( '/edd/v3/unbranded-card/create' ) );
	}

	public function test_card_fields_create_is_refused_by_default_without_advanced_card_processing() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", false );

		$this->assert_refused( $this->dispatch( '/edd/v3/unbranded-card/create' ) );
	}

	public function test_card_fields_create_is_refused_without_advanced_card_processing_even_when_turned_on() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", false );
		$this->set_payment_method( 'unbranded_card', true );

		$this->assert_refused( $this->dispatch( '/edd/v3/unbranded-card/create' ) );
	}

	public function test_card_fields_create_reaches_checkout_by_default_with_advanced_card_processing() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );

		$this->assert_reached_controller( $this->dispatch( '/edd/v3/unbranded-card/create' ), 'empty_cart' );
	}

	public function test_card_fields_create_reaches_checkout_when_card_fields_are_turned_on() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'unbranded_card', true );

		$this->assert_reached_controller( $this->dispatch( '/edd/v3/unbranded-card/create' ), 'empty_cart' );
	}

	public function test_card_fields_capture_reaches_checkout_when_card_fields_are_turned_on() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'unbranded_card', true );

		$this->assert_reached_controller( $this->dispatch( '/edd/v3/unbranded-card/capture' ), 'missing_order' );
	}

	public function test_card_fields_create_still_requires_a_cart_token_when_card_fields_are_turned_on() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'unbranded_card', true );

		$request  = new \WP_REST_Request( 'POST', '/edd/v3/unbranded-card/create' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 'missing_token', $response->as_error()->get_error_code() );
	}

	public function test_fastlane_is_refused_when_fastlane_is_turned_off() {
		update_option( "edd_paypal_{$this->mode}_vaulting_available", true );
		$this->set_payment_method( 'fastlane', false );

		$this->assert_refused( $this->dispatch( '/edd/v3/fastlane/process-payment', array( 'payment_token' => 'card-token' ) ) );
	}

	public function test_fastlane_is_refused_without_vaulting_even_when_turned_on() {
		update_option( "edd_paypal_{$this->mode}_vaulting_available", false );
		$this->set_payment_method( 'fastlane', true );

		$this->assert_refused( $this->dispatch( '/edd/v3/fastlane/process-payment', array( 'payment_token' => 'card-token' ) ) );
	}

	public function test_fastlane_is_refused_when_paypal_is_not_an_active_gateway() {
		edd_update_option( 'gateways', array( 'manual' => 1 ) );
		update_option( "edd_paypal_{$this->mode}_vaulting_available", true );
		$this->set_payment_method( 'fastlane', true );

		$this->assert_refused( $this->dispatch( '/edd/v3/fastlane/process-payment', array( 'payment_token' => 'card-token' ) ) );
	}

	public function test_fastlane_is_refused_on_paypal_commerce_v2() {
		$this->use_commerce_v2();
		update_option( "edd_paypal_{$this->mode}_vaulting_available", true );
		$this->set_payment_method( 'fastlane', true );

		$this->assert_refused( $this->dispatch( '/edd/v3/fastlane/process-payment', array( 'payment_token' => 'card-token' ) ) );
	}

	public function test_fastlane_reaches_checkout_by_default_with_vaulting() {
		update_option( "edd_paypal_{$this->mode}_vaulting_available", true );

		$this->assert_reached_controller( $this->dispatch( '/edd/v3/fastlane/process-payment', array( 'payment_token' => 'card-token' ) ), 'empty_cart' );
	}

	public function test_fastlane_reaches_checkout_when_turned_on_with_vaulting() {
		update_option( "edd_paypal_{$this->mode}_vaulting_available", true );
		$this->set_payment_method( 'fastlane', true );

		$this->assert_reached_controller( $this->dispatch( '/edd/v3/fastlane/process-payment', array( 'payment_token' => 'card-token' ) ), 'empty_cart' );
	}

	public function test_card_slug_is_not_treated_as_a_capability_method_with_advanced_card_processing() {
		update_option( "edd_paypal_{$this->mode}_advanced_card_available", true );
		$this->set_payment_method( 'card', true );

		$this->assertFalse( PaymentMethods::is_capability_method_active( 'card' ) );
	}

	/**
	 * Dispatches a request carrying a cart token this store signed.
	 *
	 * @param string $route Route path.
	 * @param array  $body  JSON body.
	 * @return \WP_REST_Response
	 */
	private function dispatch( $route, $body = array() ) {
		$this->assertArrayHasKey( $route, rest_get_server()->get_routes() );

		$timestamp = time();
		$request   = new \WP_REST_Request( 'POST', $route );
		$request->set_header( 'X-EDD-Cart-Token', Security::generate_token( $timestamp ) );
		$request->set_header( 'X-EDD-Cart-Timestamp', (string) $timestamp );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		$this->assertTrue( ( new Security() )->validate_cart_token( $request ) );

		return rest_get_server()->dispatch( $request );
	}

	private function assert_refused( $response ) {
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'payment_method_unavailable', $response->as_error()->get_error_code() );
		$this->assertTrue( $response->as_error()->get_error_data()['refresh'] );
		$this->assertArrayHasKey( 'payment_method_unavailable', (array) edd_get_errors() );
	}

	private function assert_reached_controller( $response, $expected_code ) {
		$this->assertSame( $expected_code, $response->as_error()->get_error_code() );
	}

	private function use_commerce_v2() {
		update_option( "edd_paypal_{$this->mode}_commerce_version", 'v2' );

		$this->assertSame( 'v2', CommerceVersion::get_version() );
	}

	private function set_payment_method( $method, $is_enabled ) {
		edd_update_option( 'paypal_payment_methods', array( $method => $is_enabled ? 1 : 0 ) );
	}

	private function restore_setting( $key, $value ) {
		if ( is_null( $value ) ) {
			edd_delete_option( $key );
		} else {
			edd_update_option( $key, $value );
		}
	}
}
