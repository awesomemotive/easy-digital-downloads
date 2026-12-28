<?php
/**
 * PayPal Payment Method Permission Trait
 *
 * Refuses REST requests for a PayPal payment method that cannot take a payment.
 *
 * @package     EDD\REST\Routes\Traits\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\REST\Routes\Traits\PayPal;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\PayPal\PaymentMethods;

/**
 * Trait PaymentMethod
 *
 * @since 3.7.4
 */
trait PaymentMethod {

	/**
	 * Allows a request only while the payment method is active, and with a valid cart token.
	 *
	 * A refusal stores its message for the checkout, which the client reloads.
	 *
	 * @since 3.7.4
	 *
	 * @param string           $slug    Payment method slug.
	 * @param \WP_REST_Request $request Request object.
	 * @return bool|\WP_Error True if allowed, WP_Error otherwise.
	 */
	protected function check_payment_method_permission( string $slug, $request ) {
		if ( ! PaymentMethods::is_capability_method_active( $slug ) ) {
			$message = __( 'This payment method is no longer available. Please choose another payment method.', 'easy-digital-downloads' );
			edd_set_error( 'payment_method_unavailable', $message );

			return new \WP_Error(
				'payment_method_unavailable',
				$message,
				array(
					'status'  => 403,
					'refresh' => true,
				)
			);
		}

		return $this->security->validate_cart_token( $request );
	}
}
