<?php
/**
 * Recurring class.
 *
 * @package EDD\Gateways\Stripe\Checkout
 */

namespace EDD\Gateways\Stripe\Checkout;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Stripe\Intents;

/**
 * Recurring class.
 */
class Recurring {

	/**
	 * Process the purchase form.
	 *
	 * @param \EDD\Orders\Order $order          EDD Order Object.
	 * @param string            $intent_id The PaymentIntent ID.
	 */
	public static function process( $order, $intent_id ) {
		global $edd_recurring_stripe;
		if ( ! $edd_recurring_stripe ) {
			return;
		}

		$purchase_data = edd_get_purchase_session();
		if ( ! $purchase_data || ! edd_recurring()->is_purchase_recurring( $purchase_data ) ) {
			return;
		}

		$intent = Intents::get(
			$intent_id,
			array(
				'expand' => array( 'latest_charge' ),
			)
		);
		if ( ! $intent ) {
			return;
		}

		self::maybe_filter_subscription_args( $intent, $order );

		$edd_recurring_stripe->process_purchase_form( $order, $intent );
		self::activate_subscriptions( $order );
	}

	/**
	 * Complete the EDD subscriptions.
	 *
	 * @since 3.3.5
	 * @param \EDD\Orders\Order $order The order object.
	 */
	public static function activate_subscriptions( $order ) {
		if ( 'complete' !== $order->status ) {
			return;
		}
		if ( ! class_exists( '\\EDD_Subscriptions_DB' ) ) {
			return;
		}
		$subscription_db = new \EDD_Subscriptions_DB();
		$subscriptions   = $subscription_db->get_subscriptions(
			array(
				'parent_payment_id' => $order->id,
				'status'            => 'pending',
			)
		);

		if ( empty( $subscriptions ) ) {
			return;
		}

		foreach ( $subscriptions as $subscription ) {
			$subscription->update(
				array(
					'status' => empty( $subscription->trial_period ) ? 'active' : 'trialling',
				)
			);
			$subscription->add_note( __( 'Subscription activated via EDD Stripe Checkout.', 'easy-digital-downloads' ) );
		}
	}

	/**
	 * Determine whether the purchase is made of free trials, which Recurring charges nothing for at checkout.
	 *
	 * True only when every item with a price is a free trial the buyer can take. Eligibility
	 * must match EDD_Recurring_Gateway::maybe_update_subscription_for_trial(), and the buyer
	 * EDD_Recurring_Gateway::setup_customer_subscriber().
	 *
	 * @since 3.7.4
	 *
	 * @param array $purchase_data The purchase data the order is built from.
	 * @return bool
	 */
	public static function is_free_trial_purchase( $purchase_data ): bool {
		if ( ! function_exists( 'edd_recurring' ) || empty( $purchase_data['cart_details'] ) ) {
			return false;
		}

		$subscriber     = edd_get_option( 'recurring_one_time_trials', false ) ? self::get_subscriber( $purchase_data ) : null;
		$has_free_trial = false;
		foreach ( $purchase_data['cart_details'] as $item ) {
			if ( self::is_free_trial_item( $item, $subscriber ) ) {
				$has_free_trial = true;
			} elseif ( (float) ( $item['price'] ?? 0 ) > 0 ) {
				return false;
			}
		}

		return $has_free_trial;
	}

	/**
	 * Maybe filter the subscription args.
	 *
	 * @since 3.3.5
	 * @param \EDD\Vendor\Stripe\PaymentIntent $intent The PaymentIntent object.
	 * @param \EDD\Orders\Order                $order  The order object.
	 */
	private static function maybe_filter_subscription_args( $intent, $order ) {
		if ( empty( $intent->latest_charge ) || ! $intent->latest_charge instanceof \EDD\Vendor\Stripe\Charge ) {
			return;
		}

		$custom_payment_method_id = self::get_custom_payment_method( $intent->latest_charge, $order );
		if ( ! $custom_payment_method_id ) {
			return;
		}

		add_filter(
			'edd_recurring_create_subscription_args',
			function ( $args ) use ( $custom_payment_method_id ) {
				$args['default_payment_method'] = $custom_payment_method_id;

				return $args;
			}
		);
	}

	/**
	 * Try to get the custom payment method that was attached to the customer.
	 *
	 * @since 3.3.5
	 * @param \EDD\Vendor\Stripe\Charge $charge The charge object.
	 * @param \EDD\Orders\Order         $order  The order object.
	 * @return false|string
	 */
	private static function get_custom_payment_method( $charge, $order ) {
		if ( empty( $charge->payment_method_details ) ) {
			return false;
		}
		$payment_method_type = edd_get_order_meta( $order->id, 'stripe_payment_method_type', true );
		if ( in_array( $payment_method_type, array( 'card', 'link' ), true ) ) {
			return false;
		}

		if ( empty( $charge->payment_method_details->{$payment_method_type} ) ) {
			return false;
		}

		$payment_method = false;
		// Try to get the custom payment method ID from the charge.
		if ( ! empty( $charge->payment_method_details->{$payment_method_type}->generated_sepa_debit ) ) {
			return $charge->payment_method_details->{$payment_method_type}->generated_sepa_debit;
		}

		return $payment_method;
	}

	/**
	 * Determine whether a purchase item is a free trial the buyer can take.
	 *
	 * @since 3.7.4
	 *
	 * @param array                          $item       The purchase cart item.
	 * @param \EDD_Recurring_Subscriber|null $subscriber The buyer, when one-time trials are on.
	 * @return bool
	 */
	private static function is_free_trial_item( $item, $subscriber ): bool {
		$trial_period = $item['item_number']['options']['recurring']['trial_period'] ?? array();
		if ( empty( $trial_period['unit'] ) || empty( $trial_period['quantity'] ) ) {
			return false;
		}

		return ! $subscriber || ! $subscriber->has_trialed( $item['id'] );
	}

	/**
	 * Get the Recurring subscriber for the buyer: by user when there is one, by email for a guest.
	 *
	 * @since 3.7.4
	 *
	 * @param array $purchase_data The purchase data the order is built from.
	 * @return \EDD_Recurring_Subscriber
	 */
	private static function get_subscriber( $purchase_data ) {
		$user_id = (int) ( $purchase_data['user_info']['id'] ?? 0 );
		if ( $user_id < 1 ) {
			$user_id = get_current_user_id();
		}

		if ( $user_id ) {
			return new \EDD_Recurring_Subscriber( $user_id, true );
		}

		return new \EDD_Recurring_Subscriber( $purchase_data['user_info']['email'] ?? '' );
	}
}
