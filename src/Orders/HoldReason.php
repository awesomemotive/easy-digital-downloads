<?php
/**
 * Order hold reasons.
 *
 * @package     EDD\Orders
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Orders;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Reads the reason an order was put on hold.
 *
 * @since 3.7.4
 */
class HoldReason {

	/**
	 * Gets the labels of an order's recorded hold reasons, comma-separated.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return string An empty string when no reason was recorded.
	 */
	public static function get_label( $order_id ): string {
		$reason = edd_get_order_hold_reason( $order_id );
		if ( empty( $reason ) ) {
			return '';
		}

		return implode( ', ', array_map( 'edd_get_order_hold_reason_label', (array) $reason ) );
	}

	/**
	 * Whether a dispute can be recorded on an order: it is not on hold, or is held only for a discount.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order|false $order The order.
	 * @return bool
	 */
	public static function can_record_dispute( $order ): bool {
		if ( empty( $order ) ) {
			return false;
		}

		return 'on_hold' !== $order->status || \EDD\Discounts\CompletionHold::has_discount_hold_reason( $order->id );
	}
}
