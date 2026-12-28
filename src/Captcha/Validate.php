<?php

namespace EDD\Captcha;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\EventManagement\SubscriberInterface;
use EDD\Captcha\Providers\Provider;

/**
 * Validate class.
 *
 * @since 3.5.3
 */
class Validate implements SubscriberInterface {

	/**
	 * The session key for the validated tokens.
	 *
	 * @since 3.5.3
	 * @var string
	 */
	private const SESSION_KEY = 'captcha_validated_tokens';

	/**
	 * Gets the subscribed events.
	 *
	 * @since 3.5.3
	 * @return array
	 */
	public static function get_subscribed_events() {
		return array(
			'wp_ajax_edd_captcha_validate'          => 'validate',
			'wp_ajax_nopriv_edd_captcha_validate'   => 'validate',
			// Backwards compatibility for old AJAX action name.
			'wp_ajax_edd_recaptcha_validate'        => 'validate',
			'wp_ajax_nopriv_edd_recaptcha_validate' => 'validate',
			'edd_pre_process_purchase'              => array( 'validate', 4 ),
			'edd_checkout_error_checks'             => array( 'validate_rest_checkout', 4 ),
			'edd_pre_process_register_form'         => 'validate_register',
			'lostpassword_post'                     => 'validate_lost_password',
		);
	}

	/**
	 * Validates the CAPTCHA response.
	 *
	 * @since 3.5.3
	 * @since 3.7.4 Validates the token posted with checkout, registration, and lost password forms.
	 * @return void
	 */
	public function validate() {
		$doing_form = $this->is_form_submission();
		if ( $this->is_checkout_request() && ! Utility::can_do_captcha() ) {
			return;
		}

		$token = $this->get_token( $doing_form );
		if ( ! $token ) {
			$this->set_error( 'invalid_captcha_missing', $doing_form );
			return;
		}

		$token_hash       = md5( $token );
		$validated_tokens = $this->get_validated_tokens();
		if ( isset( $validated_tokens[ $token_hash ] ) ) {
			$cached_result = $validated_tokens[ $token_hash ]['result'];
			if ( ! $doing_form ) {
				$this->send_json_result( $cached_result );
			} elseif ( true !== $cached_result ) {
				edd_set_error( 'captcha_invalid', $cached_result['message'] );
			}
			return;
		}

		try {
			$provider = \EDD\Captcha\Providers\Provider::get_active_provider();
			if ( ! $provider ) {
				$this->set_error( 'invalid_captcha_bad', $doing_form );
				return;
			}

			$validated = $provider->validate( $token );

			// Store the validation result in the session.
			$validated_tokens[ $token_hash ] = array(
				'result'    => $validated,
				'timestamp' => time(),
			);
			EDD()->session->set( self::SESSION_KEY, $validated_tokens );

			if ( $doing_form ) {
				if ( true !== $validated ) {
					edd_set_error( 'captcha_invalid', $validated['message'] );
				}
				return;
			}

			$this->send_json_result( $validated );
		} catch ( \Exception $e ) {
			$this->set_error( 'invalid_captcha_bad', $doing_form );
		}
	}

	/**
	 * Validates the CAPTCHA on the REST checkout routes, which skip `edd_pre_process_purchase`.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function validate_rest_checkout() {
		if ( ! wp_is_rest_endpoint() ) {
			return;
		}

		// REST requests without a nonce run as user 0, so the login cookie decides "Only for guests".
		if ( 'guests' === edd_get_option( 'recaptcha_checkout', '' ) && wp_validate_auth_cookie( '', 'logged_in' ) ) {
			return;
		}

		$this->validate();
	}

	/**
	 * Validates the CAPTCHA on the registration form, which renders it whenever a provider is configured.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function validate_register() {
		if ( ! Provider::get_active_provider() ) {
			return;
		}

		$this->validate();
	}

	/**
	 * Validates the CAPTCHA on the EDD lost password form.
	 *
	 * Errors go on the `WP_Error`, since `retrieve_password()` sends the reset email unless it holds one.
	 *
	 * @since 3.7.4
	 * @param \WP_Error $errors The lost password errors.
	 * @return void
	 */
	public function validate_lost_password( $errors ) {
		// wp-login.php fires this hook too, and its form has no CAPTCHA token.
		if ( ! doing_action( 'edd_user_lost_password' ) || ! Provider::get_active_provider() ) {
			return;
		}

		$previous_errors = (array) edd_get_errors();

		$this->validate();

		$captcha_errors = array_diff_key( (array) edd_get_errors(), $previous_errors );
		foreach ( $captcha_errors as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	/**
	 * Gets the validated tokens from the session.
	 * The session is used to cache the validation results to prevent duplicate requests.
	 *
	 * @since 3.5.3
	 * @return array
	 */
	protected function get_validated_tokens(): array {
		$validated_tokens = EDD()->session->get( self::SESSION_KEY );
		if ( ! is_array( $validated_tokens ) ) {
			return array();
		}

		// Clean up expired tokens (older than 2 minutes - reCAPTCHA tokens expire after 2 minutes).
		$current_time     = time();
		$validated_tokens = array_filter(
			$validated_tokens,
			function ( $data ) use ( $current_time ) {
				return isset( $data['timestamp'] ) && ( $current_time - $data['timestamp'] ) < 120;
			}
		);

		return $validated_tokens;
	}

	/**
	 * Determines whether a form submission hook is running, as opposed to the AJAX validation request.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	private function is_form_submission(): bool {
		return $this->is_checkout_request() || doing_action( 'edd_pre_process_register_form' ) || doing_action( 'lostpassword_post' );
	}

	/**
	 * Determines whether a checkout hook is running.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	private function is_checkout_request(): bool {
		return doing_action( 'edd_pre_process_purchase' ) || doing_action( 'edd_checkout_error_checks' );
	}

	/**
	 * Gets the CAPTCHA token from the request.
	 *
	 * @since 3.5.3
	 * @param bool $doing_form Whether a form submission is being validated.
	 * @return string|false
	 */
	private function get_token( $doing_form ) {
		if ( $doing_form ) {
			return ! empty( $_POST['edd-blocks-recaptcha'] ) ? trim( sanitize_text_field( $_POST['edd-blocks-recaptcha'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification
		}

		if ( ! empty( $_POST['token'] ) ) {
			return trim( sanitize_text_field( $_POST['token'] ) );
		}

		return false;
	}

	/**
	 * Set up the CAPTCHA error.
	 *
	 * @since 3.5.3
	 * @since 3.7.4 Form submission errors are always set through `edd_set_error()`.
	 * @param string $error_code The error code.
	 * @param bool   $doing_form Whether a form submission is being validated.
	 * @return void|false
	 */
	private function set_error( string $error_code, bool $doing_form ) {
		if ( ! $doing_form && edd_doing_ajax() ) {
			wp_send_json_error(
				array(
					'error'   => $error_code,
					'message' => $this->get_error_message( $error_code ),
				)
			);
		}

		edd_set_error( $error_code, $this->get_error_message( $error_code ) );
		return false;
	}

	/**
	 * Answers the AJAX validation request with a provider result.
	 *
	 * @since 3.7.4
	 * @param true|array $result True when the token passed, or the provider's error data.
	 * @return void
	 */
	private function send_json_result( $result ) {
		if ( true === $result ) {
			wp_send_json_success( array( 'success' => true ) );
		}

		wp_send_json_error( $result );
	}

	/**
	 * Gets the error message from the error code.
	 *
	 * @since 3.5.3
	 * @param string $error_code The error code.
	 * @return string
	 */
	private function get_error_message( $error_code ) {
		switch ( $error_code ) {
			case 'invalid_captcha_missing':
			case 'invalid_recaptcha_missing': // Backwards compatibility.
				$message = __( 'CAPTCHA validation missing.', 'easy-digital-downloads' );
				break;

			case 'invalid_captcha_bad':
			case 'invalid_recaptcha_bad': // Backwards compatibility.
				$message = __( 'Unexpected CAPTCHA error. Please try again.', 'easy-digital-downloads' );
				break;

			case 'invalid_captcha_failed':
			case 'invalid_recaptcha_failed': // Backwards compatibility.
				$message = __( 'CAPTCHA verification failed. Please contact a site administrator.', 'easy-digital-downloads' );
				break;

			case 'invalid_captcha_low_score':
			case 'invalid_recaptcha_low_score': // Backwards compatibility.
				$message = __( 'CAPTCHA verification failed with low score. Please contact a site administrator.', 'easy-digital-downloads' );
				break;

			default:
				$message = __( 'There was an error validating the CAPTCHA. Please try again.', 'easy-digital-downloads' );
		}

		return $message;
	}
}
