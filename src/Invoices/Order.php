<?php
/**
 * Invoice rules for an order.
 *
 * @package     EDD\Invoices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Invoices;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Decides which orders get an invoice, in Lite and Pro alike.
 *
 * @since 3.7.4
 */
class Order {

	/**
	 * Whether an invoice can be generated for an order.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return bool
	 */
	public static function has_invoice( $order_id ): bool {
		$order       = edd_get_order( $order_id );
		$has_invoice = $order && 'refund' !== $order->type && in_array( $order->status, self::get_invoiceable_statuses(), true );

		if ( $has_invoice && edd_get_option( 'edd-invoices-disable-free', false ) ) {
			$has_invoice = 0.00 !== (float) $order->total;
		}

		/**
		 * Allow devs to filter this result.
		 *
		 * @since 3.5.0
		 * @param bool $has_invoice Whether an invoice can be generated for the order.
		 * @param int  $order_id    The order ID.
		 */
		return (bool) apply_filters( 'edd_invoices_order_has_invoice', $has_invoice, $order_id );
	}

	/**
	 * Gets the order statuses that support invoice generation.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	public static function get_invoiceable_statuses() {
		/**
		 * Filters the order statuses that support invoice generation.
		 *
		 * @since 3.5.0
		 * @param array $statuses
		 */
		return apply_filters( 'edd_invoices_acceptable_payment_statuses', edd_get_complete_order_statuses() );
	}
}
