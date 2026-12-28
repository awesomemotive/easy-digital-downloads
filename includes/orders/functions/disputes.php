<?php
/**
 * Order Dispute Functions
 *
 * @package     EDD
 * @subpackage  Orders
 * @copyright   Copyright (c) 2023, Easy Digital Downloads, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.2.0
 */
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Records an order dispute by changing the order status to on hold
 * and adding the dispute ID and reason to the order meta.
 *
 * @since 3.2.0
 * @param int          $order_id   The ID of the order to add the dispute ID to.
 * @param string       $dispute_id The ID of the dispute.
 * @param string|array $reason     The reason for the dispute.
 * @return void
 */
function edd_record_order_dispute( $order_id, $dispute_id = '', $reason = '' ) {
	$order = edd_get_order( $order_id );

	// A redelivered dispute is already recorded, so it must not announce itself again.
	$is_redelivery = ! empty( $order )
		&& ! empty( $dispute_id )
		&& 'on_hold' === $order->status
		&& ! \EDD\Discounts\CompletionHold::has_discount_hold_reason( $order_id )
		&& (string) edd_get_order_dispute_id( $order_id ) === (string) sanitize_text_field( $dispute_id );

	// The dispute replaces a discount hold as the reason the order is on hold.
	if ( \EDD\Discounts\CompletionHold::has_discount_hold_reason( $order_id ) ) {
		edd_delete_order_meta( $order_id, 'hold_reason' );
	}

	// Status change listeners need the dispute stored before the order goes on hold.
	if ( ! empty( $dispute_id ) ) {
		edd_update_order_meta( $order_id, 'dispute_id', sanitize_text_field( $dispute_id ) );
	}

	if ( ! empty( $reason ) ) {
		$reason = is_array( $reason ) ? array_map( 'sanitize_text_field', $reason ) : sanitize_text_field( $reason );
		edd_update_order_meta( $order_id, 'hold_reason', $reason );
	}

	edd_update_order_status( $order_id, 'on_hold' );

	if ( ! $is_redelivery ) {
		/**
		 * Fires after a dispute is recorded, unless the order was already held for that dispute.
		 *
		 * @since 3.7.4
		 *
		 * @param int          $order_id   The order ID.
		 * @param string       $dispute_id The dispute ID.
		 * @param string|array $reason     The reason for the dispute.
		 */
		do_action( 'edd/orders/dispute_recorded', $order_id, $dispute_id, $reason );
	}
}

/**
 * Gets the dispute ID for an order.
 *
 * @since 3.2.0
 * @param int $order_id The ID of the order for which to get the dispute ID.
 * @return string|false The dispute ID.
 */
function edd_get_order_dispute_id( $order_id ) {
	return edd_get_order_meta( $order_id, 'dispute_id', true );
}

/**
 * Gets the hold reason for an order.
 *
 * @since 3.2.0
 * @param int $order_id The ID of the order for which to get the hold reason.
 * @return string|array|false The hold reason.
 */
function edd_get_order_hold_reason( $order_id ) {
	return edd_get_order_meta( $order_id, 'hold_reason', true );
}

/**
 * Gets the label for a hold reason.
 *
 * @since 3.2.0
 * @param string $reason The reason for the hold.
 * @return string The label for the hold reason.
 */
function edd_get_order_hold_reason_label( $reason ) {
	$reasons = apply_filters( 'edd_order_hold_reasons', array() );

	return isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : $reason;
}
