<?php

/**
 * Determines if the Stripe API keys can be managed manually.
 *
 * @since 2.8.0
 *
 * @return bool
 */
function edds_stripe_connect_can_manage_keys() {

	$secret = edd_is_test_mode() ? edd_get_option( 'test_secret_key' ) : edd_get_option( 'live_secret_key' );

	return $secret && empty( edd_stripe()->connect()->get_connect_id() );
}

/**
 * Get the current elements mode.
 *
 * @since 2.9.0
 * @since 2.9.5.1 We're now listening for an elements_mode flag in POST requests.
 * @since 3.7.4 Resolved by `\EDD\Gateways\Stripe\ElementsMode::get()`.
 *
 * @return string The elements mode string.
 */
function edds_get_elements_mode() {
	return \EDD\Gateways\Stripe\ElementsMode::get();
}

/**
 * INTERNAL ONLY: Determines if the user is gated into using the legacy card-elements.
 *
 * This is a transitionary function, intentded to allow us to later remove it. Do not
 * use this function in any extending of EDD or Stripe.
 *
 * @since 2.9.0
 *
 * @return bool If the user is gated into using the legacy card-elements.
 */
function _edds_legacy_elements_enabled() {
	return get_option( '_edds_legacy_elements_enabled', false );
}
