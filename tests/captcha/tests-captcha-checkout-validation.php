<?php
/**
 * Tests for the CAPTCHA enforcement on checkout submissions.
 *
 * @package     EDD\Tests\Captcha
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Captcha;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Captcha\Validate;
use EDD\REST\Security;
use EDD\Tests\Helpers\EDD_Helper_Download;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests that checkout submissions require a valid CAPTCHA token.
 *
 * @group edd_captcha
 * @group edd_pro
 */
class CheckoutValidation extends EDD_UnitTestCase {

	use ConfiguresTurnstile;

	/**
	 * The request keys the tests set.
	 *
	 * @var string[]
	 */
	private const POST_KEYS = array( 'edd-blocks-recaptcha', 'token', 'edd_ajax', 'edd_email', 'edd_first', 'edd_last', 'edd-process-checkout-nonce' );

	/**
	 * Number of requests sent to the provider.
	 *
	 * @var int
	 */
	private $provider_requests = 0;

	/**
	 * The tokens the provider was asked to verify.
	 *
	 * @var string[]
	 */
	private $verified_tokens = array();

	/**
	 * Whether the test connected PayPal.
	 *
	 * @var bool
	 */
	private $paypal_connected = false;

	/**
	 * The gateways setting before connect_paypal() changed it.
	 *
	 * @var mixed
	 */
	private $original_gateways;

	/**
	 * The original values of the request keys the tests set; absent keys are left out.
	 *
	 * @var array
	 */
	private $original_post = array();

	/**
	 * The callback that marks the request as AJAX.
	 *
	 * @var callable
	 */
	private $doing_ajax;

	/**
	 * The original values of the request keys in $_REQUEST; absent keys are left out.
	 *
	 * @var array
	 */
	private $original_request = array();

	/**
	 * The original login cookie, or null when the test started without one.
	 *
	 * @var string|null
	 */
	private $original_logged_in_cookie;

	/**
	 * The callback that marks the request as a REST endpoint request.
	 *
	 * @var callable
	 */
	private $rest_endpoint;

	/**
	 * The callback that puts PayPal in test mode.
	 *
	 * @var callable
	 */
	private $test_mode;

	/**
	 * The callback that answers the provider's verification request, if any.
	 *
	 * @var callable|null
	 */
	private $provider_response_mock;

	public function set_up() {
		parent::set_up();

		foreach ( self::POST_KEYS as $key ) {
			if ( array_key_exists( $key, $_POST ) ) {
				$this->original_post[ $key ] = $_POST[ $key ];
			}
			unset( $_POST[ $key ] );

			if ( array_key_exists( $key, $_REQUEST ) ) {
				$this->original_request[ $key ] = $_REQUEST[ $key ];
			}
			unset( $_REQUEST[ $key ] );
		}

		$this->original_logged_in_cookie = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );

		$this->provider_requests = 0;
		$this->verified_tokens   = array();
		$this->doing_ajax        = static function () {
			return true;
		};
		$this->rest_endpoint     = static function () {
			return true;
		};
		$this->test_mode         = static function () {
			return true;
		};

		$this->configure_turnstile();

		EDD()->session->set( 'captcha_validated_tokens', array() );
		edd_clear_errors();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		if ( $this->paypal_connected ) {
			$this->disconnect_paypal();
		}

		foreach ( self::POST_KEYS as $key ) {
			if ( array_key_exists( $key, $this->original_post ) ) {
				$_POST[ $key ] = $this->original_post[ $key ];
			} else {
				unset( $_POST[ $key ] );
			}

			if ( array_key_exists( $key, $this->original_request ) ) {
				$_REQUEST[ $key ] = $this->original_request[ $key ];
			} else {
				unset( $_REQUEST[ $key ] );
			}
		}
		$this->original_request = array();
		$this->original_post    = array();

		if ( is_null( $this->original_logged_in_cookie ) ) {
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		} else {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $this->original_logged_in_cookie;
		}

		edd_empty_cart();
		edd_set_purchase_session( null );
		EDD()->session->set( 'captcha_validated_tokens', array() );
		edd_clear_errors();
		wp_set_current_user( 0 );

		$this->reset_turnstile();

		parent::tear_down();
	}

	public function test_checkout_validation_listener_is_registered() {
		$this->assertInstanceOf( Validate::class, $this->get_listener() );
	}

	public function test_regular_submission_without_token_sets_missing_error() {
		do_action( 'edd_pre_process_purchase' );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
	}

	public function test_ajax_submission_without_token_sets_missing_error() {
		$this->start_ajax_request();

		do_action( 'edd_pre_process_purchase' );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
	}

	public function test_regular_submission_with_accepted_token_sets_no_error() {
		$this->mock_provider_response( true );
		$_POST['edd-blocks-recaptcha'] = 'accepted-regular-token';

		do_action( 'edd_pre_process_purchase' );

		$this->assertEmpty( $this->get_captcha_errors() );
		$this->assertSame( array( 'accepted-regular-token' ), $this->verified_tokens );
	}

	public function test_cached_rejected_token_sets_invalid_error() {
		$_POST['edd-blocks-recaptcha'] = 'previously-rejected-token';
		$this->cache_token_result(
			'previously-rejected-token',
			array(
				'error'   => 'invalid_captcha_failed',
				'message' => 'CAPTCHA verification failed.',
			)
		);

		do_action( 'edd_pre_process_purchase' );

		$this->assertArrayHasKey( 'captcha_invalid', edd_get_errors() );
		$this->assertSame( 0, $this->provider_requests );
	}

	public function test_ajax_submission_with_accepted_token_sets_no_error() {
		$this->start_ajax_request();
		$this->mock_provider_response( true );
		$_POST['edd-blocks-recaptcha'] = 'accepted-ajax-token';

		do_action( 'edd_pre_process_purchase' );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_rejected_token_sets_invalid_error() {
		$this->mock_provider_response( false );
		$_POST['edd-blocks-recaptcha'] = 'rejected-token';

		do_action( 'edd_pre_process_purchase' );

		$this->assertArrayHasKey( 'captcha_invalid', edd_get_errors() );
	}

	public function test_cached_token_is_not_sent_to_provider_again() {
		$this->mock_provider_response( true );
		$_POST['edd-blocks-recaptcha'] = 'single-use-token';

		$this->start_ajax_request();
		do_action( 'edd_pre_process_purchase' );
		$this->end_ajax_request();
		do_action( 'edd_pre_process_purchase' );

		$this->assertSame( 1, $this->provider_requests );
		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_never_setting_sets_no_error() {
		edd_update_option( 'recaptcha_checkout', '' );

		do_action( 'edd_pre_process_purchase' );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_guests_setting_with_logged_in_customer_sets_no_error() {
		edd_update_option( 'recaptcha_checkout', 'guests' );
		wp_set_current_user( self::factory()->user->create() );

		do_action( 'edd_pre_process_purchase' );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_never_setting_under_ajax_sets_no_error() {
		$this->start_ajax_request();
		edd_update_option( 'recaptcha_checkout', '' );

		do_action( 'edd_pre_process_purchase' );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_ajax_rejected_token_sets_invalid_error_without_json_response() {
		$this->start_ajax_request();
		$this->mock_provider_response( false );
		$_POST['edd-blocks-recaptcha'] = 'rejected-ajax-token';

		ob_start();
		do_action( 'edd_pre_process_purchase' );
		$output = ob_get_clean();

		$this->assertArrayHasKey( 'captcha_invalid', edd_get_errors() );
		$this->assertSame( '', $output );
	}

	public function test_regular_purchase_form_without_token_is_refused() {
		edd_add_to_cart( EDD_Helper_Download::create_simple_download()->ID );
		$_POST['edd_email'] = 'guest@edd.local';
		$_POST['edd_first'] = 'Guest';
		$_POST['edd_last']  = 'Customer';

		$result = edd_process_purchase_form();

		$this->assertFalse( $result );
		$this->assertSame( array( 'invalid_captcha_missing' ), array_keys( edd_get_errors() ) );
	}

	public function test_checkout_error_checks_outside_rest_sets_no_error() {
		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_checkout_error_checks_outside_rest_does_not_contact_provider() {
		$this->mock_provider_response( true );
		$_POST['edd-blocks-recaptcha'] = 'outside-rest-token';

		do_action( 'edd_checkout_error_checks', array(), $_POST );

		$this->assertSame( 0, $this->provider_requests );
	}

	public function test_rest_checkout_without_token_sets_missing_error() {
		$this->start_rest_request();

		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
	}

	public function test_rest_checkout_with_accepted_token_sets_no_error() {
		$this->start_rest_request();
		$this->mock_provider_response( true );
		$_POST['edd-blocks-recaptcha'] = 'accepted-rest-token';

		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertEmpty( $this->get_captcha_errors() );
		$this->assertSame( array( 'accepted-rest-token' ), $this->verified_tokens );
	}

	public function test_rest_checkout_with_rejected_token_sets_invalid_error() {
		$this->start_rest_request();
		$this->mock_provider_response( false );
		$_POST['edd-blocks-recaptcha'] = 'rejected-rest-token';

		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertArrayHasKey( 'captcha_invalid', edd_get_errors() );
	}

	public function test_guests_setting_with_logged_in_cookie_on_rest_checkout_sets_no_error() {
		$this->start_rest_request();
		edd_update_option( 'recaptcha_checkout', 'guests' );
		$this->set_logged_in_cookie( self::factory()->user->create() );

		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_guests_setting_without_login_cookie_on_rest_checkout_sets_missing_error() {
		$this->start_rest_request();
		edd_update_option( 'recaptcha_checkout', 'guests' );

		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
	}

	public function test_always_setting_with_logged_in_cookie_on_rest_checkout_sets_missing_error() {
		$this->start_rest_request();
		$this->set_logged_in_cookie( self::factory()->user->create() );

		do_action( 'edd_checkout_error_checks', array( 'gateway' => 'paypal_commerce' ), $_POST );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
	}

	public function test_token_checked_on_purchase_and_rest_hooks_is_sent_to_provider_once() {
		$this->start_rest_request();
		$this->mock_provider_response( true );
		$_POST['edd-blocks-recaptcha'] = 'both-hooks-token';

		do_action( 'edd_pre_process_purchase' );
		do_action( 'edd_checkout_error_checks', array(), $_POST );

		$this->assertSame( 1, $this->provider_requests );
		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_card_fields_order_without_token_is_refused() {
		$this->connect_paypal();
		edd_add_to_cart( EDD_Helper_Download::create_simple_download()->ID );

		$response = rest_get_server()->dispatch( $this->get_card_fields_request() );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'checkout_validation_failed', $response->get_data()['code'] );
		$this->assertSame( 'CAPTCHA validation missing.', $response->get_data()['message'] );
		$this->assertSame( array(), edd_get_orders( array( 'email' => 'guest@edd.local' ) ) );
	}

	public function test_stripe_purchase_form_without_token_stops_with_captcha_error() {
		if ( ! function_exists( '_edds_process_purchase_form' ) ) {
			$this->markTestSkipped( 'The Stripe gateway is not loaded.' );
		}

		$this->start_ajax_request();
		edd_add_to_cart( EDD_Helper_Download::create_simple_download()->ID );
		$_POST['edd-process-checkout-nonce'] = wp_create_nonce( 'edd-process-checkout' );
		$_POST['edd_email']                  = 'guest@edd.local';
		$_POST['edd_first']                  = 'Guest';
		$_POST['edd_last']                   = 'Customer';

		$buffer_level = ob_get_level();
		ob_start();
		try {
			_edds_process_purchase_form();
			$this->fail( 'The purchase form did not stop.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( 'CAPTCHA validation missing.', ob_get_clean() );
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}
	}

	public function test_validate_endpoint_without_token_sends_json_error() {
		$this->assertStringContainsString( 'invalid_captcha_missing', $this->get_endpoint_response() );
	}

	public function test_validate_endpoint_with_cached_accepted_token_sends_json_success() {
		$_POST['token'] = 'previously-accepted-token';
		$this->cache_token_result( 'previously-accepted-token', true );

		$response = json_decode( $this->get_endpoint_response(), true );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 0, $this->provider_requests );
	}

	public function test_validate_endpoint_with_cached_rejected_token_sends_json_error() {
		$_POST['token'] = 'previously-rejected-token';
		$this->cache_token_result(
			'previously-rejected-token',
			array(
				'error'   => 'invalid_captcha_failed',
				'message' => 'CAPTCHA verification failed.',
			)
		);

		$response = json_decode( $this->get_endpoint_response(), true );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'invalid_captcha_failed', $response['data']['error'] );
	}

	/**
	 * Gets a die handler that throws, so the JSON endpoint can be tested.
	 *
	 * @since 3.7.4
	 *
	 * @return callable
	 */
	public function get_throwing_die_handler() {
		return function ( $message ) {
			throw new \WPDieException( is_scalar( $message ) ? (string) $message : '' );
		};
	}

	/**
	 * Marks the request as AJAX and makes a JSON response throw instead of ending the process.
	 *
	 * @since 3.7.4
	 */
	private function start_ajax_request(): void {
		add_filter( 'wp_doing_ajax', $this->doing_ajax );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_throwing_die_handler' ) );
	}

	/**
	 * Restores the request to non-AJAX.
	 *
	 * @since 3.7.4
	 */
	private function end_ajax_request(): void {
		remove_filter( 'wp_doing_ajax', $this->doing_ajax );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'get_throwing_die_handler' ) );
	}

	/**
	 * Marks the request as a REST endpoint request.
	 *
	 * @since 3.7.4
	 */
	private function start_rest_request(): void {
		add_filter( 'wp_is_rest_endpoint', $this->rest_endpoint );
	}

	/**
	 * Sends a valid login cookie for a user, as a browser would on a REST request without a nonce.
	 *
	 * @since 3.7.4
	 *
	 * @param int $user_id The user ID.
	 */
	private function set_logged_in_cookie( int $user_id ): void {
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in' );
	}

	/**
	 * Connects PayPal v3 in sandbox, with the gateway and card fields on, so the REST routes accept the request.
	 *
	 * @since 3.7.4
	 */
	private function connect_paypal(): void {
		$this->paypal_connected  = true;
		$this->original_gateways = edd_get_option( 'gateways', null );

		add_filter( 'edd_is_test_mode', $this->test_mode );
		edd_update_option( 'gateways', array( 'paypal_commerce' => 1 ) );
		update_option( 'edd_paypal_sandbox_commerce_version', 'v3' );
		update_option( 'edd_paypal_sandbox_store_id', 'test-store-id' );
		update_option( 'edd_paypal_sandbox_hmac_key', str_repeat( 'a', 64 ) );
		update_option( 'edd_paypal_sandbox_merchant_id', 'MERCHANT_ID' );
		update_option( 'edd_paypal_sandbox_advanced_card_available', true );
	}

	/**
	 * Removes the PayPal connection connect_paypal() made.
	 *
	 * @since 3.7.4
	 */
	private function disconnect_paypal(): void {
		delete_option( 'edd_paypal_sandbox_commerce_version' );
		delete_option( 'edd_paypal_sandbox_store_id' );
		delete_option( 'edd_paypal_sandbox_hmac_key' );
		delete_option( 'edd_paypal_sandbox_merchant_id' );
		delete_option( 'edd_paypal_sandbox_advanced_card_available' );

		if ( is_null( $this->original_gateways ) ) {
			edd_delete_option( 'gateways' );
		} else {
			edd_update_option( 'gateways', $this->original_gateways );
		}

		$this->paypal_connected = false;
	}

	/**
	 * Gets a card fields create request with a valid cart token, valid customer details and no CAPTCHA token.
	 *
	 * @since 3.7.4
	 *
	 * @return \WP_REST_Request
	 */
	private function get_card_fields_request(): \WP_REST_Request {
		$timestamp = time();
		$request   = new \WP_REST_Request( 'POST', '/edd/v3/unbranded-card/create' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'X-EDD-Cart-Token', Security::generate_token( $timestamp ) );
		$request->set_header( 'X-EDD-Cart-Timestamp', (string) $timestamp );
		$request->set_body(
			wp_json_encode(
				array(
					'form_data' => array(
						'edd_email' => 'guest@edd.local',
						'edd_first' => 'Guest',
						'edd_last'  => 'Customer',
					),
				)
			)
		);

		return $request;
	}

	/**
	 * Gets the Validate instance registered on the checkout hook.
	 *
	 * @since 3.7.4
	 *
	 * @return Validate
	 */
	private function get_listener(): Validate {
		global $wp_filter;

		foreach ( $wp_filter['edd_pre_process_purchase'][4] ?? array() as $callback ) {
			if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Validate ) {
				return $callback['function'][0];
			}
		}

		$this->fail( 'Captcha\Validate is not listening on edd_pre_process_purchase.' );
	}

	/**
	 * Mocks the provider's verification request.
	 *
	 * @since 3.7.4
	 *
	 * @param bool $accepted Whether the provider accepts the token.
	 */
	private function mock_provider_response( bool $accepted ) {
		$this->provider_response_mock = function ( $preempt, $args ) use ( $accepted ) {
			++$this->provider_requests;
			$this->verified_tokens[] = $args['body']['response'] ?? '';

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					$accepted ?
						array( 'success' => true ) :
						array(
							'success'     => false,
							'error-codes' => array( 'invalid-input-response' ),
						)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $this->provider_response_mock, 10, 2 );
	}

	/**
	 * Gets the CAPTCHA errors currently set.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	private function get_captcha_errors(): array {
		return array_filter(
			(array) edd_get_errors(),
			function ( $code ) {
				return false !== strpos( $code, 'captcha' );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Stores a validation result for a token in the session cache.
	 *
	 * @since 3.7.4
	 *
	 * @param string     $token  The token.
	 * @param true|array $result The cached provider result.
	 */
	private function cache_token_result( string $token, $result ): void {
		EDD()->session->set(
			'captcha_validated_tokens',
			array(
				md5( $token ) => array(
					'result'    => $result,
					'timestamp' => time(),
				),
			)
		);
	}

	/**
	 * Runs the AJAX validation endpoint and returns the JSON it sent.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	private function get_endpoint_response(): string {
		$this->start_ajax_request();

		$buffer_level = ob_get_level();
		ob_start();
		try {
			( new Validate() )->validate();
			$this->fail( 'The endpoint did not end the request.' );
		} catch ( \WPDieException $e ) {
			return (string) ob_get_clean();
		} finally {
			if ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}
	}
}
