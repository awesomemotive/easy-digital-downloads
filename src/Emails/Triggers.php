<?php
/**
 * Class for email triggers.
 *
 * @package EDD\Emails
 * @copyright   Copyright (c) 2023, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.2.0
 */

namespace EDD\Emails;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Cron\Events\SingleEvent;
use EDD\EventManagement\SubscriberInterface;
use EDD\Orders\Order;
use EDD\Orders\StatusChange;

/**
 * Class Triggers
 *
 * @since 3.2.0
 */
class Triggers implements SubscriberInterface {
	use Traits\Preview;
	use Traits\Orders;

	/**
	 * The cron hook that sends the Order On Hold email.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const ORDER_ON_HOLD_HOOK = 'edd/emails/order_on_hold';

	/**
	 * Get the events that this subscriber is subscribed to.
	 *
	 * @since 3.2.0
	 * @return array The subscribed events.
	 */
	public static function get_subscribed_events() {
		return array(
			'edd_after_order_actions'        => array( 'send_order_emails', 9999, 3 ), // Run this late, so that other plugins can modify the order before the email is sent.
			'edd_email_links'                => array( 'resend_order_receipt', 10, 1 ),
			'edd_send_test_email'            => array( 'send_test_email', 10, 1 ),
			'edd_preview_email'              => array( 'preview_email', 10 ),
			'edd_refund_order'               => array( 'send_refund_receipt', 10, 2 ),
			'edd_insert_user'                => array( 'send_new_user_email', 10, 2 ),
			'edd_stripe_early_fraud_warning' => array( 'send_stripe_early_fraud_warning', 10, 1 ),
			'edd_transition_order_status'    => array( 'schedule_order_on_hold_email', 10, 3 ),
			'edd/orders/dispute_recorded'    => array( 'schedule_disputed_order_email', 10, 1 ),
		);
	}

	/**
	 * Resend the order receipt.
	 *
	 * @since 3.2.0
	 *
	 * @param array $data The $_POST data.
	 *
	 * @return void
	 */
	public function resend_order_receipt( $data ) {
		$order_id = ! empty( $data['purchase_id'] ) ? absint( $data['purchase_id'] ) : 0;

		if ( empty( $order_id ) ) {
			return;
		}

		if ( empty( $data['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( $data['_wpnonce'] ), 'edd-resend-receipt' ) ) {
			wp_die( __( 'Nonce verification failed.', 'easy-digital-downloads' ), __( 'Error', 'easy-digital-downloads' ), array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'edit_shop_payments' ) ) {
			wp_die( __( 'You do not have permission to edit this payment record', 'easy-digital-downloads' ), __( 'Error', 'easy-digital-downloads' ), array( 'response' => 403 ) );
		}

		$order = edd_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// The store owner may resend to another address belonging to this customer, so the
		// requested recipient is validated against the order's own list rather than trusted.
		$allowed_emails = $order->get_receipt_emails();
		if ( empty( $allowed_emails ) ) {
			return;
		}

		$email = ! empty( $data['email'] ) ? sanitize_email( $data['email'] ) : '';

		if ( empty( $email ) ) {
			$email = reset( $allowed_emails );
		} elseif ( ! in_array( $email, $allowed_emails, true ) ) {
			wp_die(
				__( 'That email address is not associated with this order.', 'easy-digital-downloads' ),
				__( 'Error', 'easy-digital-downloads' ),
				array( 'response' => 403 )
			);
		}

		$order_receipt          = Registry::get( 'order_receipt', array( $order ) );
		$order_receipt->send_to = $email;
		$sent                   = $order_receipt->send();

		// Allow filtering this as extensions like Per Product Emails may disable sending the main receipt.
		$sent = apply_filters( 'edd_resend_order_receipt_was_sent', $sent, $order, $email );

		// If the email was sent, reset the file download limits.
		if ( false !== $sent ) {
			if ( is_array( $order->order_items ) ) {
				foreach ( $order->order_items as $order_item ) {
					$limit = edd_get_file_download_limit( $order_item->product_id );
					if ( ! empty( $limit ) ) {
						edd_set_file_download_limit_override( $order_item->product_id, $order_id );
					}
				}
			}
		}

		switch ( $sent ) {
			case true:
				$edd_message = 'email_sent';
				break;
			case false:
				$edd_message = 'email_send_failed';
				break;
			case null:
				$edd_message = 'email_possibly_not_sent';
				break;
		}

		edd_redirect(
			add_query_arg(
				array(
					'edd-message' => $edd_message,
					'edd-action'  => false,
					'purchase_id' => false,
					'email'       => false,
				)
			)
		);
	}

	/**
	 * Send the refund receipt.
	 *
	 * @since 3.3.0
	 * @param int $order_id  The order ID.
	 * @param int $refund_id The refund ID.
	 *
	 * @return void
	 */
	public function send_refund_receipt( $order_id, $refund_id ) {
		if ( ! $refund_id ) {
			return;
		}
		$refund = edd_get_order( $refund_id );
		if ( $refund && 'refund' === $refund->type ) {
			$refund_notice = Registry::get( 'order_refund', array( $refund, $order_id ) );
			$refund_notice->send();

			$admin_notice = Registry::get( 'admin_order_refund', array( $refund, $order_id ) );
			$admin_notice->send();
		}
	}

	/**
	 * Send the new user email.
	 *
	 * @since 3.3.0
	 * @param int   $user_id   The user ID.
	 * @param array $user_data The user data.
	 *
	 * @return void
	 */
	public function send_new_user_email( $user_id, $user_data = array() ) {
		if ( empty( $user_id ) || empty( $user_data ) ) {
			return;
		}

		$legacy_filters = array(
			'edd_user_registration_email_message',
			'edd_user_registration_email_subject',
			'edd_user_registration_email_heading',
		);

		foreach ( $legacy_filters as $filter ) {
			if ( has_filter( $filter ) ) {
				$user_email = Registry::get( 'new_user', array( $user_id, $user_data ) );
				$user_email->send();
				$admin_email = Registry::get( 'new_user_admin', array( $user_id, $user_data ) );
				$admin_email->send();

				return;
			}
		}

		\EDD\Cron\Events\SingleEvent::add(
			time() + 30,
			'edd_send_new_user_email',
			array( $user_id )
		);
	}

	/**
	 * Schedules the Order On Hold email when an order is put on hold.
	 *
	 * Sending later lets a dispute record its hold reason, which it writes after the status.
	 *
	 * @since 3.7.4
	 *
	 * @param string $old_status The previous order status.
	 * @param string $new_status The new order status.
	 * @param int    $order_id   The order ID.
	 * @return void
	 */
	public function schedule_order_on_hold_email(
		$old_status = '', // NOSONAR Unused, but the hook passes it first.
		$new_status = '',
		$order_id = 0
	) {
		if ( 'on_hold' !== $new_status || StatusChange::is_admin_decision() ) {
			return;
		}

		$this->schedule_on_hold_email( absint( $order_id ) );
	}

	/**
	 * Schedules the Order On Hold email when a dispute is recorded.
	 *
	 * Covers an order already on hold, whose status does not change, so the transition listener never runs.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return void
	 */
	public function schedule_disputed_order_email( $order_id ) {
		$this->schedule_on_hold_email( absint( $order_id ) );
	}

	/**
	 * Register the emails.
	 *
	 * @since 3.2.0
	 * @deprecated 3.3.0
	 * @return void
	 */
	public function register_emails() {}

	/**
	 * Send the Stripe Early Fraud Warning email.
	 *
	 * @since 3.3.0
	 *
	 * @param \EDD\Orders\Order $order The order object.
	 *
	 * @return void
	 */
	public function send_stripe_early_fraud_warning( $order ) {
		if ( ! $order instanceof Order ) {
			return;
		}

		$early_fraud_warning = Registry::get( 'stripe_early_fraud_warning', array( $order ) );
		$early_fraud_warning->send();
	}

	/**
	 * Schedules the Order On Hold email for an order, if the email is enabled.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return void
	 */
	private function schedule_on_hold_email( int $order_id ) {
		$template = edd_get_email_registry()->get_email_by_id( 'order_on_hold' );
		if ( ! $template || ! $template->get_email()->is_enabled() ) {
			return;
		}

		SingleEvent::add( time() + MINUTE_IN_SECONDS, self::ORDER_ON_HOLD_HOOK, array( $order_id ) );
	}
}
