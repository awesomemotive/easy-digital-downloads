<?php
/**
 * PayPal capture amount verification.
 *
 * @package     EDD\Gateways\PayPal\V3
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Gateways\PayPal\V3;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Amount;

/**
 * Compares what a PayPal capture took with the order it settles.
 *
 * @since 3.7.4
 */
class CaptureAmount {

	/**
	 * Whether a capture took at least the order's total, in the order's currency.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order  The order the capture settles.
	 * @param array|object|null $amount The capture's `amount`, with `value` and `currency_code`.
	 * @return bool
	 */
	public static function covers( $order, $amount ): bool {
		$amount = (array) $amount;

		return Amount::covers_order( $order, (float) ( $amount['value'] ?? 0 ), (string) ( $amount['currency_code'] ?? '' ) );
	}

	/**
	 * Gets the message shown to the buyer when a capture did not cover the order.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	public static function get_unconfirmed_message(): string {
		return __( 'Your payment could not be confirmed. Please contact the store for help.', 'easy-digital-downloads' );
	}

	/**
	 * Notes a capture that did not cover its order, which stays processing for the store owner to refund.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order          The order.
	 * @param string            $transaction_id The PayPal capture ID.
	 * @param array|object|null $amount         The capture's `amount`, with `value` and `currency_code`.
	 * @return void
	 */
	public static function note_shortfall( $order, $transaction_id, $amount ) {
		edd_add_note(
			array(
				'object_id'   => $order->id,
				'object_type' => 'order',
				'content'     => self::get_shortfall_note( $order, $transaction_id, (array) $amount ),
			)
		);
	}

	/**
	 * Gets the note for a capture that did not cover its order.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order          The order.
	 * @param string            $transaction_id The PayPal capture ID.
	 * @param array             $amount         The capture's `amount`, with `value` and `currency_code`.
	 * @return string
	 */
	private static function get_shortfall_note( $order, $transaction_id, array $amount ): string {
		$order_total = edd_format_amount( $order->total, true, $order->currency );

		if ( ! isset( $amount['value'] ) ) {
			return sprintf(
				/* translators: 1: PayPal capture ID, 2: order total, 3: order currency code */
				__( 'PayPal capture %1$s did not report an amount, so it could not be checked against the order total of %2$s %3$s. Refund capture %1$s in PayPal, then update this order\'s status.', 'easy-digital-downloads' ),
				esc_html( $transaction_id ),
				$order_total,
				$order->currency
			);
		}

		return sprintf(
			/* translators: 1: PayPal capture ID, 2: captured amount, 3: captured currency code, 4: order total, 5: order currency code */
			__( 'PayPal capture %1$s took %2$s %3$s, which does not cover the order total of %4$s %5$s. Refund capture %1$s in PayPal, then update this order\'s status.', 'easy-digital-downloads' ),
			esc_html( $transaction_id ),
			esc_html( (string) $amount['value'] ),
			esc_html( (string) ( $amount['currency_code'] ?? '' ) ),
			$order_total,
			$order->currency
		);
	}
}
