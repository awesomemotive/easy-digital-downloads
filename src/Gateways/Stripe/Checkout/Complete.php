<?php
/**
 * Handle completing the checkout process for the Stripe Gateway.
 *
 * @package EDD\Gateways\Stripe\Checkout
 * @since 3.3.5
 */

namespace EDD\Gateways\Stripe\Checkout;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Checkout Complete
 */
class Complete {

	/**
	 * Order statuses that completion leaves unchanged once payment was refunded or revoked.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const REVERSED_STATUSES = array( 'partially_refunded', 'refunded', 'revoked' );

	/**
	 * Order meta recording that edds_payment_complete ran for a card elements order.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const LEGACY_HOOK_META = '_edds_payment_complete_ran';

	/**
	 * Process the checkout completion.
	 *
	 * Requests for one intent are serialized on a lock, so repeated or overlapping completions
	 * resolve to the one order built for it.
	 *
	 * @since 3.3.5
	 * @since 3.7.4 Serializes completion per intent and reuses the order already built for it.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If an error occurs.
	 */
	public function process() {
		// Map and merge serialized `form_data` to $_POST so it's accessible to other functions.
		_edds_map_form_data_to_request( $_POST );

		// Simulate being in an `edd_process_purchase_form()` request.
		_edds_fake_process_purchase_step();

		$lock     = null;
		$response = array();
		$error    = null;

		try {
			if ( edd_stripe()->rate_limiting->has_hit_card_error_limit() ) {
				throw new \EDD_Stripe_Gateway_Exception(
					esc_html__(
						'Error 1001: An error occurred, but your payment may have gone through. Please contact the site administrator.',
						'easy-digital-downloads'
					),
					'Rate limit reached during order completion.'
				);
			}

			// This must happen in the Checkout flow, so validate the Checkout nonce.
			if ( false === edds_verify() ) {
				throw new \EDD_Stripe_Gateway_Exception(
					esc_html__(
						'Error 1002: An error occurred, but your payment may have gone through. Please contact the site administrator.',
						'easy-digital-downloads'
					),
					'Nonce verification failed during order completion.'
				);
			}

			$intent_id = $this->get_intent_id();
			$lock      = new CompletionLock( $intent_id );

			$response = $this->complete_or_answer_for_existing_order( $intent_id, $lock );

			// Catch gateway processing errors.
		} catch ( \EDD_Stripe_Gateway_Exception $e ) {
			// Increase the rate limit count when something goes wrong mid-process.
			edd_stripe()->rate_limiting->increment_card_error_count();

			if ( true === $e->hasLogMessage() ) {
				edd_record_gateway_error(
					esc_html__( 'Stripe Error', 'easy-digital-downloads' ),
					$e->getLogMessage(),
					0
				);
			}

			$error = $e->getMessage();

			// Catch any remaining error.
		} catch ( \Exception $e ) {
			$error = $e->getMessage();
		} finally {
			// Released before the response is sent, since sending it exits.
			if ( $lock ) {
				$lock->release();
			}
		}

		// Sent outside the try so a die handler that throws is not caught as a failed checkout.
		if ( null !== $error ) {
			wp_send_json_error(
				array(
					'message' => esc_html( $error ),
				)
			);
		}

		wp_send_json_success( $response );
	}

	/**
	 * Mark the order as complete.
	 *
	 * @since 3.3.5
	 * @since 3.7.4 Leaves the order pending when another order already settled the intent.
	 *
	 * @param \EDD\Orders\Order                         $order  The EDD Order object.
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @return void
	 * @throws \EDD_Stripe_Gateway_Exception If an error occurs.
	 */
	public static function mark_complete( $order, $intent ) {
		if ( 'succeeded' !== $intent->status ) {
			return;
		}
		$final_status = self::get_final_status();
		if ( $final_status === $order->status ) {
			return;
		}

		if ( self::is_stored_order_reversed( $order->id ) ) {
			return;
		}

		if ( self::is_intent_settled_by_another_order( (string) $intent->id, (int) ( $intent->created ?? 0 ), $order ) ) {
			edd_empty_cart();
			return;
		}

		$updated = edd_update_order_status( $order->id, $final_status );
		if ( $updated ) {

			// Refresh the order object.
			$order = edd_get_order( $order->id );

			self::record_charge( $order, $intent );

			self::do_legacy_complete_hook( $order, $intent );

			/**
			 * Allows further processing after a order is completed.
			 *
			 * Sends back just the Intent ID to avoid needing always retrieve
			 * the intent in this step, which has been transformed via JSON,
			 * and is no longer a \Stripe\PaymentIntent
			 *
			 * @since 2.9.0
			 *
			 * @param \EDD\Orders\Order $order   The EDD Order object.
			 * @param string       $intent_id Stripe Intent ID.
			 */
			do_action( 'edds_order_complete', $order, $intent['id'] );

			// Empty cart.
			edd_empty_cart();
		} elseif ( \EDD\Discounts\CompletionHold::holds( $order->id ) ) {
			// The order is paid but held for the store to review its discount; the completion that held it recorded the charge.
			if ( 'on_hold' !== $order->status ) {
				self::record_charge( edd_get_order( $order->id ), $intent );
			}
			edd_empty_cart();
		} else {
			throw self::get_order_completion_exception();
		}
	}

	/**
	 * Mark an order complete based on a successful charge. This may used for
	 * slower payment methods like bank transfers.
	 *
	 * This method does not run the legacy complete hook.
	 *
	 * @since 3.3.5
	 * @since 3.7.4 Leaves the order pending when another order already settled the intent.
	 * @param EDD\Orders\Order         $order  The EDD Order object.
	 * @param EDD\Vendor\Stripe\Charge $charge The Stripe Charge object.
	 * @return void
	 */
	public static function mark_complete_from_charge( $order, $charge ) {
		$final_status = self::get_final_status();
		if ( $final_status === $order->status ) {
			return;
		}

		if ( self::is_stored_order_reversed( $order->id ) ) {
			return;
		}

		if ( ! empty( $charge->payment_intent ) ) {
			// The order being completed predates its duplicate's takeover, so its creation bounds the lookup when the charge is much later.
			$order_created = (int) strtotime( $order->date_created );
			$created       = $order_created > 0 ? min( (int) ( $charge->created ?? 0 ), $order_created ) : (int) ( $charge->created ?? 0 );

			if ( self::is_intent_settled_by_another_order( (string) $charge->payment_intent, $created, $order ) ) {
				return;
			}
		}

		$updated = edd_update_order_status( $order->id, $final_status );
		$is_held = ! $updated && \EDD\Discounts\CompletionHold::holds( $order->id );
		if ( ! $updated && ! $is_held ) {
			return;
		}

		// Refresh the order object.
		$order = edd_get_order( $order->id );

		edd_add_note(
			array(
				'object_id'   => $order->id,
				'content'     => 'Stripe Charge ID: ' . $charge->id,
				'user_id'     => 0,
				'object_type' => 'order',
			)
		);

		if ( $is_held ) {
			return;
		}

		/**
		 * Allows further processing after an order is completed.
		 *
		 * @since 3.3.5
		 *
		 * @param \EDD\Orders\Order $order     The EDD Order object.
		 * @param string            $intent_id Stripe Payment Intent ID.
		 */
		do_action( 'edds_order_complete', $order, $charge->payment_intent );
	}

	/**
	 * Checks whether payment for the order was refunded, revoked or disputed, and logs each such order it finds.
	 *
	 * A disputed order is On Hold with a dispute ID. The hold for a discount has none, so it stays completable.
	 *
	 * @since 3.7.4
	 *
	 * @param int    $order_id The order ID.
	 * @param string $status   The order status.
	 * @return bool True when the order keeps its status.
	 */
	public static function is_order_reversed( $order_id, $status ) {
		$is_disputed = 'on_hold' === $status && edd_get_order_dispute_id( $order_id );
		if ( ! $is_disputed && ! in_array( $status, self::REVERSED_STATUSES, true ) ) {
			return false;
		}

		edd_debug_log( sprintf( 'Stripe completion left order %1$d with its %2$s status.', $order_id, $status ) );

		return true;
	}

	/**
	 * Whether an order in this status already took the payment for its intent, whatever the store's preapproval setting is now.
	 *
	 * @since 3.7.4
	 *
	 * @param string $status The order status.
	 * @return bool
	 */
	public static function is_settled_status( string $status ): bool {
		return in_array( $status, array( 'complete', 'preapproval', 'on_hold' ), true );
	}

	/**
	 * Gets how many seconds a completion request waits for another request completing the same intent.
	 *
	 * @since 3.7.4
	 * @return int
	 */
	protected function get_lock_wait(): int {
		return CompletionLock::WAIT;
	}

	/**
	 * Completes the order when the lock is free, otherwise waits for it and answers for the existing order.
	 *
	 * @since 3.7.4
	 *
	 * @param string                                       $intent_id The Stripe Intent ID.
	 * @param \EDD\Gateways\Stripe\Checkout\CompletionLock $lock      The intent's lock, not yet held.
	 * @return array The response data.
	 * @throws \EDD_Stripe_Gateway_Exception If an error occurs.
	 */
	private function complete_or_answer_for_existing_order( $intent_id, CompletionLock $lock ) {
		if ( ! $lock->acquire_within( 0 ) ) {
			// An ID Stripe does not know fails here, before the request queues behind the lock.
			$intent = $this->get_intent( $intent_id );
			Validation::intent_status( $intent, $this->get_valid_statuses( $intent ) );

			if ( ! $lock->acquire_within( $this->get_lock_wait() ) ) {
				return $this->get_response_for_existing_order( $intent_id );
			}
		}

		// A request that dies mid-completion skips the finally block, so release the lock at shutdown too.
		register_shutdown_function( array( $lock, 'release' ) );

		return $this->complete_intent( $intent_id, $lock );
	}

	/**
	 * Completes the order for an intent while holding its lock.
	 *
	 * @since 3.7.4
	 *
	 * @param string                                       $intent_id The Stripe Intent ID.
	 * @param \EDD\Gateways\Stripe\Checkout\CompletionLock $lock      The held lock.
	 * @return array The response data.
	 * @throws \EDD_Stripe_Gateway_Exception If an error occurs.
	 */
	private function complete_intent( $intent_id, CompletionLock $lock ) {
		// A Stripe request can block for its 80 second client timeout, longer than the lock's own.
		$lock->renew( 90 );

		$intent = $this->get_intent( $intent_id );
		Validation::intent_status( $intent, $this->get_valid_statuses( $intent ) );

		// Get the existing order if one was created, otherwise create a new one.
		$order = Order::get_for_intent( $intent );
		if ( $order ) {
			Validation::intent_amount( $intent, Validation::get_expected_price( $intent, $order ) );
		} else {
			// An intent naming an order that no longer exists must not build a second one.
			if ( ! empty( $intent->metadata->edd_payment_id ) ) {
				throw self::get_order_completion_exception();
			}

			Validation::intent_amount( $intent, Validation::get_expected_price( $intent ) );

			$order_builder = new Order();
			$order         = edd_get_order( $order_builder->create( $intent ) );
		}

		// Completion can outlast the lock's timeout, so keep it until the order is marked complete.
		// A vanished lock row has no holder, so retake it; a held one belongs to the request that completes the order.
		if ( ! $lock->renew() && ! $lock->acquire() ) {
			edd_debug_log( sprintf( 'Stripe completion for intent %1$s left order %2$d to another request: the lock could not be renewed.', $intent->id, $order->id ), true );

			return $this->get_response( $intent, edd_get_order( $order->id ) );
		}

		// The order may already be complete, or another order may have settled the intent, while the lock row was gone.
		self::mark_complete( edd_get_order( $order->id ), $intent );

		return $this->get_response( $intent, edd_get_order( $order->id ) );
	}

	/**
	 * Answers for an intent another request is still completing.
	 *
	 * @since 3.7.4
	 *
	 * @param string $intent_id The Stripe Intent ID.
	 * @return array The response data.
	 * @throws \EDD\Gateways\Stripe\Exceptions\CompletionInProgress If the order for the intent is not settled yet.
	 */
	private function get_response_for_existing_order( $intent_id ) {
		$intent = $this->get_intent( $intent_id );
		Validation::intent_status( $intent, $this->get_valid_statuses( $intent ) );

		$order = Order::get_for_intent( $intent );

		// A paid intent whose order is pending, or in any other unsettled status, has work left that only the lock holder may answer for.
		if ( $order && $this->is_settled_for_waiter( $intent, $order ) ) {
			return $this->get_response( $intent, $order );
		}

		// Not a gateway exception, so a turned-away request never counts toward the card error limit.
		throw new \EDD\Gateways\Stripe\Exceptions\CompletionInProgress(
			esc_html__(
				'Error 1010: Your payment is still being processed. Please wait a moment, then submit your purchase again without leaving or reloading this page.',
				'easy-digital-downloads'
			)
		);
	}

	/**
	 * Builds the response data.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @param \EDD\Orders\Order                         $order  The EDD Order object.
	 * @return array
	 */
	private function get_response( $intent, $order ) {
		return array(
			'intent'   => $intent,
			'nonce'    => wp_create_nonce( 'edd-process-checkout' ),
			'status'   => $order->status,
			'order_id' => $order->id,
		);
	}

	/**
	 * Whether a turned-away request may answer success for the order.
	 *
	 * Only an order that needs no more work qualifies: completed, held for a discount review, or
	 * still pending while the intent has not succeeded.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @param \EDD\Orders\Order                         $order  The EDD Order object.
	 * @return bool
	 */
	private function is_settled_for_waiter( $intent, $order ): bool {
		if ( self::is_settled_status( $order->status ) ) {
			return true;
		}

		return 'pending' === $order->status && 'succeeded' !== $intent->status;
	}

	/**
	 * Retrieve the Intent ID.
	 *
	 * @since 3.3.5
	 * @since 3.7.4 Rejects an ID that is not a Stripe PaymentIntent or SetupIntent ID.
	 * @return string
	 * @throws \EDD_Stripe_Gateway_Exception If an error occurs.
	 */
	private function get_intent_id() {
		$intent_id = isset( $_REQUEST['intent_id'] ) ? wp_unslash( $_REQUEST['intent_id'] ) : '';
		if ( ! is_string( $intent_id ) || ! preg_match( '/^(pi|seti)_\w+\z/', $intent_id ) ) {
			throw new \EDD_Stripe_Gateway_Exception(
				esc_html__(
					'Error 1003: An error occurred, but your payment may have gone through. Please contact the site administrator.',
					'easy-digital-downloads'
				),
				'Unable to retrieve Intent data during payment completion.'
			);
		}

		return $intent_id;
	}

	/**
	 * Retrieve the Intent.
	 *
	 * @since 3.3.5
	 * @since 3.7.4 Takes the validated Intent ID.
	 *
	 * @param string $intent_id The Stripe Intent ID.
	 * @return \Stripe\PaymentIntent|\Stripe\SetupIntent
	 * @throws \EDD_Stripe_Gateway_Exception If the Intent cannot be retrieved.
	 */
	private function get_intent( $intent_id ) {
		$request = \EDD\Gateways\Stripe\Intents::is_setup_intent( $intent_id ) ? 'SetupIntent' : 'PaymentIntent';
		$intent  = edds_api_request( $request, 'retrieve', $intent_id );

		if ( ! $intent ) {
			throw new \EDD_Stripe_Gateway_Exception(
				esc_html__(
					'Error 1005: An error occurred, but your payment may have gone through. Please contact the site administrator.',
					'easy-digital-downloads'
				),
				'Missing PaymentIntent ' . $intent_id . ' during order completion.'
			);
		}

		return $intent;
	}

	/**
	 * Gets the intent statuses a completion request accepts.
	 *
	 * @since 3.7.4
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @return string[]
	 */
	private function get_valid_statuses( $intent ) {
		$valid_statuses = array( 'succeeded', 'requires_capture' );
		// A SetupIntent has no charge, so no webhook would ever complete a processing one.
		if ( 'setup_intent' !== $intent->object ) {
			$valid_statuses[] = 'processing';
		}

		return $valid_statuses;
	}

	/**
	 * Whether another order already settled the intent, which leaves this one pending.
	 *
	 * @since 3.7.4
	 *
	 * @param string            $intent_id The Stripe Intent ID.
	 * @param int               $created   The earliest creation time of the intent or its orders, as a Unix timestamp.
	 * @param \EDD\Orders\Order $order     The order about to be completed.
	 * @return bool
	 */
	private static function is_intent_settled_by_another_order( string $intent_id, int $created, $order ): bool {
		$settled_order = Order::get_settled_order_for_intent( $intent_id, $created, (int) $order->id );
		if ( ! $settled_order ) {
			return false;
		}

		edd_debug_log( sprintf( 'Stripe intent %1$s is already settled by order %2$d, so order %3$d was left pending.', $intent_id, $settled_order->id, $order->id ), true );

		return true;
	}

	/**
	 * Gets the status a completed intent moves its order to.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	private static function get_final_status(): string {
		return edds_is_preapprove_enabled() ? 'preapproval' : 'complete';
	}

	/**
	 * Records the Stripe charge on an order.
	 *
	 * @since 3.7.2
	 *
	 * @param \EDD\Orders\Order                         $order  The EDD Order object.
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent The Stripe Intent object.
	 * @return void
	 */
	private static function record_charge( $order, $intent ) {
		if ( 'setup_intent' !== $intent['object'] ) {
			// Use latest_charge instead of charges->data for API version compatibility.
			$charge_id = ! empty( $intent['latest_charge'] ) ? sanitize_text_field( $intent['latest_charge'] ) : '';

			if ( ! empty( $charge_id ) ) {
				edd_add_note(
					array(
						'object_id'   => $order->id,
						'content'     => 'Stripe Charge ID: ' . $charge_id,
						'user_id'     => is_admin() ? get_current_user_id() : 0,
						'object_type' => 'order',
					)
				);
			}

			$order_transaction = $order->get_transaction();
			if ( ! empty( $order_transaction ) ) {
				edd_update_order_transaction(
					$order_transaction->id,
					array(
						'transaction_id' => sanitize_text_field( $charge_id ),
						'status'         => 'complete',
					)
				);
			}
		}
	}

	/**
	 * Performs the legacy complete hook for the Stripe checkout.
	 *
	 * @param object $order The order object.
	 * @param object $intent The intent object.
	 * @return void
	 */
	private static function do_legacy_complete_hook( $order, $intent ) {
		if ( ! has_action( 'edds_payment_complete' ) ) {
			return;
		}

		// Load up an EDD Payment record here, in the event there is something hooking into it.
		$payment = new \EDD_Payment( $order->id );

		/**
		 * Allows further processing after a payment is completed.
		 *
		 * Sends back just the Intent ID to avoid needing always retrieve
		 * the intent in this step, which has been transformed via JSON,
		 * and is no longer a \Stripe\PaymentIntent
		 *
		 * NOTE TO DEVELOPERS: Only hook into one of these complete hooks. Using both will result in
		 * unexpected double processing.
		 *
		 * @since 2.7.0
		 *
		 * @param \EDD_Payment $payment   EDD Payment.
		 * @param string       $intent_id Stripe Intent ID.
		 */
		do_action( 'edds_payment_complete', $payment, $intent['id'] );
	}

	/**
	 * Builds the exception for an order that could not be completed.
	 *
	 * @since 3.7.4
	 * @return \EDD_Stripe_Gateway_Exception
	 */
	private static function get_order_completion_exception(): \EDD_Stripe_Gateway_Exception {
		return new \EDD_Stripe_Gateway_Exception(
			esc_html__(
				'Error 1007: An error occurred completing the order, but your payment may have gone through. Please contact the site administrator.',
				'easy-digital-downloads'
			),
			'Unable to complete order. (1007)'
		);
	}

	/**
	 * Checks whether the order as stored was refunded, revoked or disputed.
	 *
	 * The order a completion request holds can be older than another request's write, so the status and meta are read again.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return bool True when the order keeps its status.
	 */
	private static function is_stored_order_reversed( $order_id ) {
		global $wpdb;

		wp_cache_delete( absint( $order_id ), 'edd_order_meta' );
		$stored_status = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->edd_orders} WHERE id = %d", $order_id ) );

		return self::is_order_reversed( $order_id, $stored_status );
	}
}
