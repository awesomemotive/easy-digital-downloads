<?php
/**
 * Gateway amount.
 *
 * @package     EDD\Gateways
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Gateways;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Compares an amount a gateway reports with the order it belongs to.
 *
 * @since 3.7.4
 */
class Amount {

	/**
	 * Whether an amount reported by a gateway, paid or refunded, covers the order total.
	 *
	 * Both values are compared at the order currency's precision.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order  The order.
	 * @param float             $amount The amount the gateway reported.
	 * @return bool
	 */
	public static function covers_order_total( \EDD\Orders\Order $order, float $amount ): bool {
		$decimals = edd_currency_decimal_filter( 2, $order->currency );

		return round( $amount, $decimals ) >= round( (float) $order->total, $decimals );
	}

	/**
	 * Whether an amount reported by a gateway is in the order's currency and covers the order total.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order    The order.
	 * @param float             $amount   The amount the gateway reported.
	 * @param string            $currency The currency code the gateway reported.
	 * @return bool
	 */
	public static function covers_order( \EDD\Orders\Order $order, float $amount, string $currency ): bool {
		if ( strtoupper( $currency ) !== strtoupper( $order->currency ) ) {
			return false;
		}

		return self::covers_order_total( $order, $amount );
	}
}
