<?php
/**
 * CAPTCHA scripts and token input.
 *
 * @package     EDD\Captcha
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Captcha;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\EventManagement\SubscriberInterface;
use EDD\Captcha\Providers\Provider;

/**
 * Registers the CAPTCHA scripts and renders the token input for every form that uses it.
 *
 * @since 3.7.4
 */
class Handler implements SubscriberInterface {

	/**
	 * Gets the subscribed events.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public static function get_subscribed_events() {
		return array(
			'wp_enqueue_scripts'             => 'register',
			'edd_checkout_form_bottom'       => array( 'render_checkout', 999 ),
			'edd_register_form_fields_after' => 'render',
			'edd_lost_password_fields_after' => 'render',
		);
	}

	/**
	 * Registers the provider API, provider handler, and core CAPTCHA scripts.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function register() {
		$provider = Provider::get_active_provider();
		if ( ! $provider || ! $provider->get_key() ) {
			return;
		}

		$provider_handle = $provider->get_script_handle();
		wp_register_script(
			$provider_handle,
			esc_url_raw( $provider->get_script_url() ),
			array(),
			$provider->get_script_version(),
			true
		);

		$handler_handle = 'edd-captcha-' . $provider->get_id();
		wp_register_script(
			$handler_handle,
			esc_url_raw( $provider->get_handler_script_url() ),
			array( $provider_handle ),
			EDD_VERSION,
			true
		);

		wp_register_script(
			'edd-captcha',
			edd_get_assets_url( 'js/frontend/' ) . 'captcha.js',
			array( $handler_handle, 'jquery' ),
			EDD_VERSION,
			true
		);

		wp_localize_script(
			'edd-captcha',
			'EDDreCAPTCHA',
			$this->get_localize_args( $provider )
		);
	}

	/**
	 * Renders the CAPTCHA inside the checkout purchase form when the CAPTCHA applies.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function render_checkout() {
		if ( ! Utility::can_do_captcha() ) {
			return;
		}

		$this->render();
	}

	/**
	 * Enqueues the CAPTCHA script and renders the token input when a provider is configured.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function render() {
		if ( ! $this->get_site_key() ) {
			return;
		}

		wp_enqueue_script( 'edd-captcha' );
		$this->render_input();
	}

	/**
	 * Renders the hidden input the CAPTCHA script fills with the token.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function render_input() {
		?>
		<input type="hidden" name="edd-blocks-recaptcha" id="edd-blocks-recaptcha" value="" />
		<?php
	}

	/**
	 * Gets the parameters localized into the CAPTCHA script.
	 *
	 * @since 3.7.4
	 * @param \EDD\Captcha\Providers\Provider|null $provider The active provider.
	 * @return array
	 */
	public function get_localize_args( $provider = null ) {
		if ( ! $provider ) {
			$provider = Provider::get_active_provider();
		}

		return array(
			'ajaxurl'         => edd_get_ajax_url(),
			'sitekey'         => $provider ? $provider->get_key() : '',
			'provider'        => $provider ? $provider->get_id() : '',
			'context'         => edd_is_checkout() ? 'checkout' : 'form',
			'ajaxDisabled'    => edd_is_ajax_disabled(),
			'action'          => 'edd_form_submit',
			'error'           => __( 'Error', 'easy-digital-downloads' ),
			'error_message'   => __( 'There was an error validating the form. Please contact support.', 'easy-digital-downloads' ),
			'checkoutFailure' => __( 'Unable to verify purchase session. Please try again.', 'easy-digital-downloads' ),
		);
	}

	/**
	 * Gets the active provider's site key.
	 *
	 * @since 3.7.4
	 * @return false|string
	 */
	public function get_site_key() {
		$provider = Provider::get_active_provider();

		return $provider ? $provider->get_key() : false;
	}
}
