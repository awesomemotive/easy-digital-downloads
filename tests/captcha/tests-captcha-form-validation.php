<?php
/**
 * Tests for the CAPTCHA enforcement on the registration and lost password forms.
 *
 * @package     EDD\Tests\Captcha
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Captcha;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests that registration and lost password submissions require a valid CAPTCHA token.
 *
 * @group edd_captcha
 * @group edd_pro
 */
class FormValidation extends EDD_UnitTestCase {

	use ConfiguresTurnstile;

	/**
	 * The request keys the tests set.
	 *
	 * @var string[]
	 */
	private const POST_KEYS = array( 'edd-blocks-recaptcha', 'user_login', 'edd_lost-password_nonce' );

	/**
	 * The original values of the request keys the tests set; absent keys are left out.
	 *
	 * @var array
	 */
	private $original_post = array();

	/**
	 * The original request method, or null when it was unset.
	 *
	 * @var string|null
	 */
	private $original_request_method;

	/**
	 * Number of requests sent to the provider.
	 *
	 * @var int
	 */
	private $provider_requests = 0;

	/**
	 * The callback that counts and answers requests to the provider.
	 *
	 * @var callable
	 */
	private $provider_response_mock;

	public function set_up() {
		parent::set_up();

		foreach ( self::POST_KEYS as $key ) {
			if ( array_key_exists( $key, $_POST ) ) {
				$this->original_post[ $key ] = $_POST[ $key ];
			}
			unset( $_POST[ $key ] );
		}
		$this->original_request_method = $_SERVER['REQUEST_METHOD'] ?? null;

		$this->provider_requests      = 0;
		$this->provider_response_mock = function () {
			++$this->provider_requests;

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'success' => true ) ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $this->provider_response_mock );

		$this->configure_turnstile();

		EDD()->session->set( 'captcha_validated_tokens', array() );
		edd_clear_errors();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		foreach ( self::POST_KEYS as $key ) {
			if ( array_key_exists( $key, $this->original_post ) ) {
				$_POST[ $key ] = $this->original_post[ $key ];
			} else {
				unset( $_POST[ $key ] );
			}
		}
		$this->original_post = array();

		if ( is_null( $this->original_request_method ) ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->original_request_method;
		}

		EDD()->session->set( 'captcha_validated_tokens', array() );
		edd_clear_errors();

		$this->reset_turnstile();

		parent::tear_down();
	}

	public function test_registration_without_token_sets_missing_error() {
		do_action( 'edd_pre_process_register_form' );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
	}

	public function test_registration_without_provider_sets_no_captcha_error() {
		edd_update_option( 'captcha_provider', 'none' );

		do_action( 'edd_pre_process_register_form' );

		$this->assertEmpty( $this->get_captcha_errors() );
	}

	public function test_registration_with_validated_token_is_not_sent_to_provider_again() {
		$_POST['edd-blocks-recaptcha'] = 'validated-token';
		EDD()->session->set(
			'captcha_validated_tokens',
			array(
				md5( 'validated-token' ) => array(
					'result'    => true,
					'timestamp' => time(),
				),
			)
		);

		do_action( 'edd_pre_process_register_form' );

		$this->assertEmpty( $this->get_captcha_errors() );
		$this->assertSame( 0, $this->provider_requests );
	}

	public function test_lost_password_request_without_token_is_refused() {
		$user                             = self::factory()->user->create_and_get();
		$_SERVER['REQUEST_METHOD']        = 'POST';
		$_POST['user_login']              = $user->user_login;
		$_POST['edd_lost-password_nonce'] = wp_create_nonce( 'edd-lost-password-nonce' );
		reset_phpmailer_instance();

		do_action( 'edd_user_lost_password', $_POST );

		$this->assertArrayHasKey( 'invalid_captcha_missing', edd_get_errors() );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );
	}

	public function test_lost_password_request_adds_only_captcha_errors_to_reset_errors() {
		$user                             = self::factory()->user->create_and_get();
		$_SERVER['REQUEST_METHOD']        = 'POST';
		$_POST['user_login']              = $user->user_login;
		$_POST['edd_lost-password_nonce'] = wp_create_nonce( 'edd-lost-password-nonce' );
		edd_set_error( 'earlier_error', 'Earlier error.' );
		$reset_error_codes = array();
		add_action(
			'lostpassword_post',
			function ( $errors ) use ( &$reset_error_codes ) {
				$reset_error_codes = $errors->get_error_codes();
			},
			11
		);

		do_action( 'edd_user_lost_password', $_POST );

		$this->assertSame( array( 'invalid_captcha_missing' ), $reset_error_codes );
	}

	public function test_lost_password_post_outside_edd_request_adds_no_error() {
		$errors = new \WP_Error();

		do_action( 'lostpassword_post', $errors, false );

		$this->assertFalse( $errors->has_errors() );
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
}
