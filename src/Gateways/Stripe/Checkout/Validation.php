<?php
/**
 * Shared validation utilities for Stripe checkout flows.
 *
 * @package EDD\Gateways\Stripe\Checkout
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since 3.6.6
 */

namespace EDD\Gateways\Stripe\Checkout;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Validation class.
 *
 * Consolidates common Stripe checkout validation checks.
 *
 * @since 3.6.6
 */
class Validation {

	/**
	 * Validate that an intent has an acceptable status.
	 *
	 * @since 3.6.6
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent         The Stripe Intent object.
	 * @param array                                     $valid_statuses Acceptable statuses.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If the intent status is invalid.
	 */
	public static function intent_status( $intent, $valid_statuses = array( 'succeeded', 'requires_capture' ) ) {
		if ( in_array( $intent->status, $valid_statuses, true ) ) {
			return;
		}

		throw new \EDD_Stripe_Gateway_Exception(
			esc_html( self::get_payment_may_have_completed_message() ),
			'Invalid Intent status ' . $intent->status . ' during payment processing.'
		);
	}

	/**
	 * Determine whether an intent has already been paid.
	 *
	 * @since 3.7.1
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @return bool
	 */
	public static function is_intent_paid( $intent ): bool {
		if ( empty( $intent->status ) ) {
			return false;
		}

		return in_array( $intent->status, array( 'succeeded', 'requires_capture' ), true );
	}

	/**
	 * Validate that the intent amount matches the expected price.
	 *
	 * Skips validation for SetupIntents which have no amount.
	 *
	 * @since 3.6.6
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent         The Stripe Intent object.
	 * @param float|string                              $expected_price The expected price in standard currency units.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If the amounts do not match.
	 */
	public static function intent_amount( $intent, $expected_price ) {
		if ( \EDD\Gateways\Stripe\Intents::is_setup_intent( (string) $intent->id ) ) {
			return;
		}

		self::verify_amount( (int) $intent->amount, $expected_price, $intent->id );
	}

	/**
	 * Validate that a SetupIntent only builds an order for a purchase charged later.
	 *
	 * A SetupIntent takes no payment, so it may build an order only for a purchase made of
	 * Recurring free trials, or a preapproved payment.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent        The Stripe Intent object.
	 * @param array                                     $purchase_data The purchase data the order is built from.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If a SetupIntent is given for a purchase charged at checkout.
	 */
	public static function setup_intent_purchase( $intent, $purchase_data ) {
		if ( ! \EDD\Gateways\Stripe\Intents::is_setup_intent( (string) $intent->id ) ) {
			return;
		}

		if ( edds_is_preapprove_enabled() || Recurring::is_free_trial_purchase( $purchase_data ) ) {
			return;
		}

		self::refuse_setup_intent( $intent );
	}

	/**
	 * Validate that a SetupIntent only builds a card elements order for a preapproved payment.
	 *
	 * Card elements charges a free trial with a PaymentIntent, so preapproval is the only
	 * purchase it sets up rather than charges.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If a SetupIntent is given without preapproval.
	 */
	public static function setup_intent_preapproval( $intent ) {
		if ( ! \EDD\Gateways\Stripe\Intents::is_setup_intent( (string) $intent->id ) || edds_is_preapprove_enabled() ) {
			return;
		}

		self::refuse_setup_intent( $intent );
	}

	/**
	 * Validate that a charge amount matches the expected price.
	 *
	 * @since 3.6.6
	 *
	 * @param \Stripe\Charge $charge         The Stripe Charge object.
	 * @param float|string   $expected_price The expected price in standard currency units.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If the amounts do not match.
	 */
	public static function charge_amount( $charge, $expected_price ) {
		self::verify_amount( (int) $charge->amount, $expected_price, $charge->id );
	}

	/**
	 * Validate that no order other than the given one has settled the intent.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent   The Stripe Intent object.
	 * @param int                                       $order_id The order the intent is for; 0 when none exists yet.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If another order has settled the intent.
	 */
	public static function intent_unsettled( $intent, int $order_id = 0 ) {
		$settled_order = Order::get_settled_order_for_intent( (string) $intent->id, self::get_earliest_order_time( $intent ), $order_id );
		if ( ! $settled_order ) {
			return;
		}

		$log_message = sprintf( 'Intent %1$s is already settled by order %2$d.', esc_html( $intent->id ), absint( $settled_order->id ) );
		if ( $order_id > 0 ) {
			$log_message = sprintf( 'Intent %1$s is already settled by order %2$d, so order %3$d was left pending.', esc_html( $intent->id ), absint( $settled_order->id ), $order_id );
		}

		throw new \EDD_Stripe_Gateway_Exception( esc_html( self::get_payment_may_have_completed_message() ), esc_html( $log_message ) );
	}

	/**
	 * Get the expected price for validation.
	 *
	 * Prefers the live order total. Falls back to the creation-time intent metadata
	 * total when the order total is zero, such as when Recurring zeroes a free-trial
	 * order after the intent has already been created.
	 *
	 * @since 3.7.1
	 * @since 3.7.4 Accepts the order already resolved for the intent.
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @param \EDD\Orders\Order|null                    $order  The order resolved for the intent, if any.
	 * @return float The expected price.
	 */
	public static function get_expected_price( $intent, $order = null ): float {
		if ( ! $order && ! empty( $intent->metadata->edd_payment_id ) ) {
			$order = edd_get_order( $intent->metadata->edd_payment_id );
		}

		if ( $order && $order->total > 0 ) {
			return (float) $order->total;
		}

		if ( ! empty( $intent->metadata->edd_payment_total ) ) {
			return (float) $intent->metadata->edd_payment_total;
		}

		$purchase_data = \EDD\Sessions\PurchaseData::get( false );
		if ( ! empty( $purchase_data['price'] ) ) {
			return (float) $purchase_data['price'];
		}

		return 0.0;
	}

	/**
	 * Validate that purchase data is present and non-empty.
	 *
	 * @since 3.6.6
	 *
	 * @param mixed $purchase_data The purchase data to validate.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If purchase data is empty.
	 */
	public static function purchase_data( $purchase_data ) {
		if ( ! empty( $purchase_data ) ) {
			return;
		}

		throw new \EDD_Stripe_Gateway_Exception(
			esc_html( self::get_payment_may_have_completed_message() ),
			'Unable to retrieve purchase data during payment creation.'
		);
	}

	/**
	 * Validate that an intent object or array has an ID.
	 *
	 * @since 3.6.6
	 *
	 * @param mixed $intent The intent data (object or array).
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If the intent has no ID.
	 */
	public static function intent_exists( $intent ) {
		$has_id = is_object( $intent )
			? ! empty( $intent->id )
			: ( is_array( $intent ) && isset( $intent['id'] ) );

		if ( $has_id ) {
			return;
		}

		throw new \EDD_Stripe_Gateway_Exception(
			esc_html( self::get_payment_may_have_completed_message() ),
			'Unable to retrieve Intent data during payment processing.'
		);
	}

	/**
	 * Verify that a Stripe amount (in smallest currency unit) matches the expected price.
	 *
	 * @since 3.6.6
	 *
	 * @param int          $actual_amount The amount from Stripe in smallest currency unit (e.g. cents).
	 * @param float|string $expected_price The expected price in standard currency units (e.g. dollars).
	 * @param string       $reference_id   The Stripe object ID for logging.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If the amounts do not match.
	 */
	private static function verify_amount( $actual_amount, $expected_price, $reference_id ) {
		if ( edds_is_zero_decimal_currency() ) {
			$expected = round( (float) $expected_price, 0 );
		} else {
			$expected = round( (float) $expected_price * 100, 0 );
		}

		if ( abs( $actual_amount - $expected ) <= 1 ) {
			return; // Within rounding tolerance.
		}

		edd_record_gateway_error(
			'Stripe Gateway Error',
			sprintf(
				'Payment amount validation failed. Expected: %d, Received: %d. Reference: %s',
				$expected,
				$actual_amount,
				$reference_id
			)
		);

		throw new \EDD_Stripe_Gateway_Exception(
			esc_html( self::get_processing_error_message() ),
			sprintf( 'Amount validation failed: expected %d, received %d for %s', $expected, $actual_amount, $reference_id )
		);
	}

	/**
	 * Get the customer-facing message for a payment that failed validation.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	private static function get_processing_error_message(): string {
		return __(
			'An error occurred processing your payment. Please try again or contact support.',
			'easy-digital-downloads'
		);
	}

	/**
	 * Refuse a SetupIntent for a purchase charged at checkout.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\SetupIntent $intent The Stripe SetupIntent object.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception Always.
	 */
	private static function refuse_setup_intent( $intent ) {
		throw new \EDD_Stripe_Gateway_Exception(
			esc_html( self::get_processing_error_message() ),
			sprintf( 'SetupIntent %s cannot build an order for a purchase charged at checkout.', $intent->id )
		);
	}

	/**
	 * Get the customer-facing message for a failure after the payment may have been taken.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	private static function get_payment_may_have_completed_message(): string {
		return __(
			'An error occurred, but your payment may have gone through. Please contact the site administrator.',
			'easy-digital-downloads'
		);
	}

	/**
	 * Get the earliest time an order settling the intent can have been created.
	 *
	 * A preapproved order is charged with an intent created after it, and that intent names it in its metadata.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @return int Unix timestamp.
	 */
	private static function get_earliest_order_time( $intent ): int {
		$created = (int) ( $intent->created ?? 0 );
		if ( empty( $intent->metadata->edd_payment_id ) ) {
			return $created;
		}

		$named_order = edd_get_order( $intent->metadata->edd_payment_id );
		if ( ! $named_order ) {
			return $created;
		}

		$named_order_created = (int) strtotime( $named_order->date_created );

		return $named_order_created > 0 ? min( $created, $named_order_created ) : $created;
	}
}
