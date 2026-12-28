<?php
/**
 * Stripe Elements Mode.
 *
 * @package     EDD\Gateways\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Gateways\Stripe;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Actions\Router;

/**
 * Resolves which Stripe elements a request uses: card elements or Payment Elements.
 *
 * @since 3.7.4
 */
class ElementsMode {

	/**
	 * The AJAX actions Recurring's legacy update form sends the card elements flag with.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	private const LEGACY_UPDATE_FORM_INTENT_ACTIONS = array(
		'edds_get_intent',
		'edds_confirm_intent',
		'edds_capture_intent',
		'edds_update_intent',
	);

	/**
	 * Gets the elements mode for the current request.
	 *
	 * On the legacy update form's page view, also turns off split payment fields.
	 *
	 * @since 3.7.4
	 *
	 * @return string `card-elements` or `payment-elements`.
	 */
	public static function get(): string {
		// Only connected accounts can use the deferred payment intents beta that Payment Elements needs.
		if ( edds_stripe_connect_can_manage_keys() ) {
			return 'card-elements';
		}

		return self::resolve( self::get_store_mode(), self::has_legacy_update_form() );
	}

	/**
	 * Resolves the elements mode for the store's mode and whether Recurring has the legacy update form.
	 *
	 * @since 3.7.4
	 *
	 * @param string $store_mode             The elements mode the store is set to.
	 * @param bool   $has_legacy_update_form Whether Recurring's legacy update form is active.
	 * @return string `card-elements` or `payment-elements`.
	 */
	private static function resolve( string $store_mode, bool $has_legacy_update_form ): string {
		if ( 'card-elements' === $store_mode || ! $has_legacy_update_form ) {
			return $store_mode;
		}

		if ( self::is_legacy_update_form_intent_request() ) {
			return 'card-elements';
		}

		if ( self::is_legacy_update_form_page_view() ) {
			add_filter( 'edd_get_option_stripe_split_payment_fields', '__return_false' );

			return 'card-elements';
		}

		return $store_mode;
	}

	/**
	 * Whether Recurring is active in a version before its update form supported Payment Elements (2.13.0).
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	private static function has_legacy_update_form(): bool {
		return function_exists( 'edd_recurring' ) && ! class_exists( '\\EDD\\Recurring\\Gateways\\Stripe\\Update\\Form' );
	}

	/**
	 * Whether the request is one of the legacy update form's intent AJAX requests.
	 *
	 * The update form's AJAX requests lose the context of its page, so they post
	 * `elements_mode=card-elements` instead.
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	private static function is_legacy_update_form_intent_request(): bool {
		if ( ! wp_doing_ajax() || self::has_router_action() ) {
			return false;
		}

		return isset( $_POST['elements_mode'], $_POST['action'] ) &&
			'card-elements' === $_POST['elements_mode'] &&
			in_array( $_POST['action'], self::LEGACY_UPDATE_FORM_INTENT_ACTIONS, true );
	}

	/**
	 * Whether the request carries an EDD action, which the routers dispatch before admin-ajax routes the request.
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	private static function has_router_action(): bool {
		foreach ( array( Router::FRONTEND_PARAM, Router::ADMIN_PARAM ) as $param ) {
			if ( isset( $_POST[ $param ] ) || isset( $_GET[ $param ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the request is the legacy update form's page view.
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	private static function is_legacy_update_form_page_view(): bool {
		return ! wp_doing_ajax() &&
			isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'] &&
			isset( $_GET['action'] ) && 'update' === $_GET['action'] &&
			isset( $_GET['subscription_id'] ) && is_numeric( $_GET['subscription_id'] );
	}

	/**
	 * Gets the elements mode the store is set to.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	private static function get_store_mode(): string {
		$default = _edds_legacy_elements_enabled() ? 'card-elements' : 'payment-elements';

		return (string) edd_get_option( 'stripe_elements_mode', $default );
	}
}
