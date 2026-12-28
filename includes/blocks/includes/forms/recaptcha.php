<?php
/**
 * reCAPTCHA handling for blocks.
 *
 * @package   edd-blocks
 * @copyright 2022 Easy Digital Downloads
 * @license   GPL2+
 * @since 2.0
 */

namespace EDD\Blocks\Recaptcha;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Registers the CAPTCHA script.
 *
 * @since 2.0
 * @deprecated 3.7.4 Use \EDD\Captcha\Handler::register() instead.
 * @return void
 */
function register_script() {
	_edd_deprecated_function( __FUNCTION__, '3.7.4', \EDD\Captcha\Handler::class . '::register' );
	( new \EDD\Captcha\Handler() )->register();
}

/**
 * Initialize reCAPTCHA scripts and fields.
 *
 * @since 2.0
 * @deprecated 3.7.4 Use \EDD\Captcha\Handler::render() instead.
 * @return void
 */
function initialize() {
	_edd_deprecated_function( __FUNCTION__, '3.7.4', \EDD\Captcha\Handler::class . '::render' );
	( new \EDD\Captcha\Handler() )->render();
}

/**
 * Renders the hidden inputs needed for reCAPTCHA validation.
 *
 * @since 2.0
 * @deprecated 3.7.4 Use \EDD\Captcha\Handler::render_input() instead.
 * @return void
 */
function do_inputs() {
	_edd_deprecated_function( __FUNCTION__, '3.7.4', \EDD\Captcha\Handler::class . '::render_input' );
	( new \EDD\Captcha\Handler() )->render_input();
}

/**
 * Enqueues the script.
 *
 * @since 2.0
 * @deprecated 3.7.4 Use wp_enqueue_script( 'edd-captcha' ) instead.
 * @return void
 */
function enqueue() {
	_edd_deprecated_function( __FUNCTION__, '3.7.4', "wp_enqueue_script( 'edd-captcha' )" );
	wp_enqueue_script( 'edd-captcha' );
}

/**
 * Checks for the reCAPTCHA validation.
 *
 * @since 2.0
 * @return void
 */
function validate() {
	_edd_deprecated_function( __FUNCTION__, '3.5.3', 'EDD\Captcha\Validate::validate' );
	$validate = new \EDD\Captcha\Validate();
	$validate->validate();
}

/**
 * Evaluates the reCAPTCHA response.
 *
 * @since 2.0
 * @deprecated 3.5.3 This function is no longer used.
 * @param array|\WP_Error $response The response from the reCAPTCHA API.
 * @return bool
 */
function validate_recaptcha( $response ) {
	if ( is_wp_error( $response ) ) {
		return set_error( 'invalid_recaptcha_bad' );
	}

	$verify = json_decode( wp_remote_retrieve_body( $response ) );
	if ( true !== $verify->success ) {
		return set_error( 'invalid_recaptcha_failed' );
	}

	if ( isset( $verify->score ) && (float) $verify->score < 0.5 ) {
		return set_error( 'invalid_recaptcha_low_score' );
	}

	return true;
}

/**
 * Gets the array of localized parameters for the CAPTCHA.
 *
 * @since 2.0
 * @deprecated 3.7.4 Use \EDD\Captcha\Handler::get_localize_args() instead.
 * @param \EDD\Captcha\Providers\Provider|null $provider The active provider.
 * @return array
 */
function get_localize_args( $provider = null ) {
	_edd_deprecated_function( __FUNCTION__, '3.7.4', \EDD\Captcha\Handler::class . '::get_localize_args' );

	return ( new \EDD\Captcha\Handler() )->get_localize_args( $provider );
}

/**
 * Gets the CAPTCHA site key if a provider is configured.
 *
 * @since 2.0
 * @deprecated 3.7.4 Use \EDD\Captcha\Handler::get_site_key() instead.
 * @return false|string
 */
function get_site_key() {
	_edd_deprecated_function( __FUNCTION__, '3.7.4', \EDD\Captcha\Handler::class . '::get_site_key' );

	return ( new \EDD\Captcha\Handler() )->get_site_key();
}
