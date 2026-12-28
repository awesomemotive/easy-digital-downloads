<?php
/**
 * Tests for repeated and overlapping Stripe checkout completion requests.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Stripe\Checkout\Complete;
use EDD\Gateways\Stripe\Checkout\CompletionLock;
use EDD\Gateways\Stripe\Checkout\Order;
use EDD\Tests\Discounts\DiscountFixtures;
use EDD\Tests\PHPUnit\Ajax_UnitTestCase;

/**
 * Checkout Complete repeated request tests.
 *
 * @since 3.7.4
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Checkout\Complete
 * @covers \EDD\Gateways\Stripe\Checkout\Complete
 * @covers \EDD\Gateways\Stripe\Checkout\CompletionLock
 */
class CheckoutCompleteRepeated extends Ajax_UnitTestCase {

	use CompletionRequest;
	use SettledStatuses;
	use DiscountFixtures;
	use FreeTrialDownloads;
	use IntentOrders;

	/**
	 * The payment key of the order the session purchase data builds.
	 *
	 * @var string
	 */
	private $payment_key = 'repeated-completion-key';

	/**
	 * The locks a test acquired, so they can be released.
	 *
	 * @var \EDD\Gateways\Stripe\Checkout\CompletionLock[]
	 */
	private $held_locks = array();

	/**
	 * The completion handler, whose lock wait a test can change.
	 *
	 * @var \EDD\Gateways\Stripe\Checkout\Complete
	 */
	private $completion_handler;

	/**
	 * Seeds the session purchase data and answers the completion request without waiting for a held lock.
	 *
	 * @since 3.7.4
	 */
	public function set_up() {
		parent::set_up();

		$purchase_data                 = $this->get_checkout_order_data( null, 'repeated@example.com', 'stripe' );
		$purchase_data['purchase_key'] = $this->payment_key;
		edd_set_purchase_session( $purchase_data );

		$this->set_up_completion_request();

		// WordPress puts the default callback back in tear_down().
		$this->completion_handler = new class() extends Complete {

			/**
			 * Seconds to wait for a held lock, a single attempt by default.
			 *
			 * @var int
			 */
			public $lock_wait = 0;

			/**
			 * Waits for the lock as long as the test asks.
			 *
			 * @return int
			 */
			protected function get_lock_wait(): int {
				return $this->lock_wait;
			}
		};
		remove_action( 'wp_ajax_edds_create_and_complete_order', 'edds_create_and_complete_order' );
		add_action( 'wp_ajax_edds_create_and_complete_order', array( $this->completion_handler, 'process' ) );
	}

	/**
	 * Releases the locks, and restores the HTTP client, the secret key, the session, the posted keys and the card error count.
	 *
	 * @since 3.7.4
	 */
	public function tear_down() {
		foreach ( $this->held_locks as $lock ) {
			$lock->release();
		}
		$this->held_locks = array();

		$this->tear_down_completion_request();

		edd_empty_cart();
		EDD()->session->set( 'edd_purchase', null );
		edd_stripe()->rate_limiting->remove_log_entry( edd_stripe()->rate_limiting->get_card_error_id() );

		parent::tear_down();
	}

	/**
	 * Two completion requests for one PaymentIntent build one order.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_repeated_completion_for_one_payment_intent_creates_one_order() {
		$this->complete_order( 'payment_intent' );
		$this->complete_order( 'payment_intent' );

		$this->assertCount( 1, $this->get_orders_for_payment_key() );
	}

	/**
	 * Two completion requests for one PaymentIntent complete the order once.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_repeated_completion_for_one_payment_intent_completes_the_order_once() {
		$completed_orders = did_action( 'edds_order_complete' );

		$this->complete_order( 'payment_intent' );
		$this->complete_order( 'payment_intent' );

		$this->assertSame( $completed_orders + 1, did_action( 'edds_order_complete' ) );
	}

	/**
	 * The second of two completion requests answers with the order the first one built.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_repeated_completion_returns_the_first_order() {
		$first_response  = $this->complete_order( 'payment_intent' );
		$second_response = $this->complete_order( 'payment_intent' );

		$this->assertTrue( $first_response['success'], $first_response['data']['message'] ?? '' );
		$this->assertTrue( $second_response['success'], $second_response['data']['message'] ?? '' );
		$this->assertSame( $first_response['data']['order_id'], $second_response['data']['order_id'] );
	}

	/**
	 * Two completion requests for one SetupIntent build one order, which both answer with.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_repeated_completion_for_one_setup_intent_creates_one_order() {
		$this->add_free_trial_to_cart();

		$first_response  = $this->complete_order( 'setup_intent' );
		$second_response = $this->complete_order( 'setup_intent' );

		$this->assertTrue( $first_response['success'], $first_response['data']['message'] ?? '' );
		$this->assertTrue( $second_response['success'], $second_response['data']['message'] ?? '' );
		$this->assertCount( 1, $this->get_orders_for_payment_key() );
		$this->assertSame( $first_response['data']['order_id'], $second_response['data']['order_id'] );
	}

	/**
	 * A repeated completion leaves the order with a single charge note.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_repeated_completion_adds_one_charge_note() {
		$response = $this->complete_order( 'payment_intent' );
		$this->complete_order( 'payment_intent' );

		$this->assertSame( 1, $this->count_charge_notes( $response['data']['order_id'] ) );
	}

	/**
	 * A repeated completion leaves an order held for its discount with a single charge note.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_repeated_completion_on_a_held_order_adds_one_charge_note() {
		$purchase_data                 = $this->get_checkout_order_data( $this->create_used_up_discount(), 'repeated@example.com', 'stripe' );
		$purchase_data['purchase_key'] = $this->payment_key;
		edd_set_purchase_session( $purchase_data );

		$response = $this->complete_order( 'payment_intent' );
		$this->complete_order( 'payment_intent' );

		$this->assertSame( 'on_hold', edd_get_order( $response['data']['order_id'] )->status );
		$this->assertSame( 1, $this->count_charge_notes( $response['data']['order_id'] ) );
	}

	/**
	 * A finished order is left alone by a repeated completion.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_finished_order_is_not_updated_again() {
		$created_orders = did_action( 'edds_order_created' );

		$this->complete_order( 'payment_intent' );
		$this->complete_order( 'payment_intent' );

		$this->assertSame( $created_orders + 1, did_action( 'edds_order_created' ) );
		$this->assertSame( 0, $this->count_metadata_updates() );
	}

	/**
	 * A request whose lock was taken over leaves the order for the new holder to complete.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_leaves_the_order_to_the_request_that_took_over_the_lock() {
		$completed_orders = did_action( 'edds_order_complete' );

		add_action(
			'edds_order_created',
			function () {
				global $wpdb;

				// The Lock API cannot take a lock from its holder, so the holder's row is deleted directly.
				$wpdb->delete( $wpdb->options, array( 'option_name' => 'edd_lock_stripe_completion_pi_test_repeated' ) );

				$this->assertTrue( $this->acquire_lock( 'pi_test_repeated' ) );
			}
		);

		$response = $this->complete_order( 'payment_intent' );

		$orders = $this->get_orders_for_payment_key();

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( $completed_orders, did_action( 'edds_order_complete' ) );
		$this->assertSame( 'pending', edd_get_order( $orders[0]->id )->status );
	}

	/**
	 * A request whose lock row vanished retakes the lock and completes the order.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_retakes_a_lock_whose_row_vanished() {
		$completed_orders = did_action( 'edds_order_complete' );

		add_action(
			'edds_order_created',
			function () {
				global $wpdb;

				$wpdb->delete( $wpdb->options, array( 'option_name' => 'edd_lock_stripe_completion_pi_test_repeated' ) );
			}
		);

		$response = $this->complete_order( 'payment_intent' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( $completed_orders + 1, did_action( 'edds_order_complete' ) );
		$this->assertSame( 'complete', edd_get_order( $response['data']['order_id'] )->status );
	}

	/**
	 * A request that retakes a vanished lock answers for an order another request completed meanwhile.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_answers_for_an_order_another_request_completed_before_the_lock_was_retaken() {
		$completed_orders = did_action( 'edds_order_complete' );

		$order_id = 0;

		add_action(
			'edds_order_created',
			function ( $order ) use ( &$order_id ) {
				$order_id = $order->id;
			}
		);

		// The first lock read after the order is created is the renewal, so the other request finishes just before it.
		add_filter(
			'query',
			function ( $query ) use ( &$order_id ) {
				global $wpdb;

				if ( $order_id && false !== strpos( $query, "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'edd_lock_stripe_completion_pi_test_repeated'" ) ) {
					$completed_id = $order_id;
					$order_id     = 0;

					edd_update_order_status( $completed_id, 'complete' );
					$wpdb->delete( $wpdb->options, array( 'option_name' => 'edd_lock_stripe_completion_pi_test_repeated' ) );
				}

				return $query;
			}
		);

		$response = $this->complete_order( 'payment_intent' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( 'complete', edd_get_order( $response['data']['order_id'] )->status );
		$this->assertSame( $completed_orders, did_action( 'edds_order_complete' ) );
	}

	/**
	 * A request leaves its order pending when another request completed a second order for the intent meanwhile.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_leaves_its_order_pending_when_another_request_completed_the_intent() {
		$completed_orders = did_action( 'edds_order_complete' );

		$order_id           = 0;
		$other_order_id     = 0;
		$lock_row_condition = function () {
			global $wpdb;

			return "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'edd_lock_stripe_completion_pi_test_repeated'";
		};

		add_action(
			'edds_order_created',
			function ( $order ) use ( &$order_id ) {
				$order_id = $order->id;
			}
		);

		// The first lock read after the order is created is the renewal, so the other request settles the intent just before it.
		add_filter(
			'query',
			function ( $query ) use ( &$order_id, &$other_order_id, $lock_row_condition ) {
				global $wpdb;

				if ( $order_id && false !== strpos( $query, $lock_row_condition() ) ) {
					$order_id = 0;

					$other_order_id = $this->add_order_for_intent( 'pi_test_repeated', 'complete' );
					$wpdb->delete( $wpdb->options, array( 'option_name' => 'edd_lock_stripe_completion_pi_test_repeated' ) );
				}

				return $query;
			}
		);

		$response = $this->complete_order( 'payment_intent' );

		$orders = $this->get_orders_for_payment_key();

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertNotEmpty( $other_order_id );
		$this->assertCount( 1, $orders );
		$this->assertSame( 'pending', edd_get_order( $orders[0]->id )->status );
		$this->assertSame( 'complete', edd_get_order( $other_order_id )->status );
		$this->assertSame( $completed_orders, did_action( 'edds_order_complete' ) );
	}

	/**
	 * A request that waited for the lock completes the order once the holder lets go.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_waiting_completion_completes_the_order_once_the_lock_is_released() {
		global $wpdb;

		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );
		$holder   = new CompletionLock( 'pi_test_repeated' );
		$this->assertTrue( $holder->acquire() );
		$this->held_locks[] = $holder;

		$this->completion_handler->lock_wait = 5;
		$released                            = false;

		// The holder lets go on the first lock read after the waiter has retrieved the intent.
		add_filter(
			'query',
			function ( $query ) use ( &$released, $holder, $wpdb ) {
				if ( ! $released && ! empty( $this->stub_client->requests ) && false !== strpos( $query, "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'edd_lock_stripe_completion_pi_test_repeated'" ) ) {
					$released = true;
					$holder->release();
				}

				return $query;
			}
		);

		$response = $this->complete_order( 'payment_intent' );

		$retrievals = array_filter(
			$this->stub_client->requests,
			function ( $request ) {
				return 'GET' === strtoupper( $request[0] ) && false !== strpos( $request[1], '/v1/payment_intents/' );
			}
		);

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertTrue( $released );
		$this->assertSame( $order_id, (int) $response['data']['order_id'] );
		$this->assertSame( 'complete', edd_get_order( $order_id )->status );
		$this->assertCount( 2, $retrievals );
	}

	/**
	 * A request turned away by the lock builds no order and answers with Error 1010.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_builds_no_order_while_the_intent_is_held() {
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent' );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1010', $response['data']['message'] );
		$this->assertCount( 0, $this->get_orders_for_payment_key() );
	}

	/**
	 * Being turned away by the lock is not a card error, so it must not move the buyer toward the lockout.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_does_not_count_toward_the_card_error_limit() {
		$this->hold_lock( 'pi_test_repeated' );

		$this->complete_order( 'payment_intent' );

		$this->assertEmpty( edd_stripe()->rate_limiting->get_rate_limiting_entry( edd_stripe()->rate_limiting->get_card_error_id() ) );
	}

	/**
	 * A turned-away request answers with the order the lock holder already completed.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_returns_a_completed_order() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'complete' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( $order_id, (int) $response['data']['order_id'] );
	}

	/**
	 * A turned-away request for an intent Stripe does not know fails after a single Stripe request.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_fails_after_one_request_for_an_intent_stripe_does_not_know() {
		$this->hold_lock( 'pi_test_repeated' );
		$this->completion_handler->lock_wait = 2;

		$started  = microtime( true );
		$response = $this->complete_order( 'payment_intent', 'succeeded', array( 'missing' => true ) );
		$elapsed  = microtime( true ) - $started;

		$this->assertFalse( $response['success'] );
		$this->assertLessThan( 1, $elapsed );
		$this->assertCount( 1, $this->stub_client->requests );
		$this->assertCount( 0, $this->get_orders_for_payment_key() );
	}

	/**
	 * An order preapproved before the store turned preapproval off is still settled, so a turned-away request answers with it.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_returns_an_order_preapproved_while_preapproval_was_enabled() {
		$this->assertFalse( edds_is_preapprove_enabled() );
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'preapproval' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( $order_id, (int) $response['data']['order_id'] );
	}

	/**
	 * An order held for a discount review has nothing left for the lock holder to do, so a turned-away request answers with it.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_returns_an_order_held_for_review() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'on_hold' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( $order_id, (int) $response['data']['order_id'] );
	}

	/**
	 * A processing intent leaves its order pending until the webhook, so a turned-away request answers with it.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_returns_a_pending_order_for_a_processing_intent() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent', 'processing' );

		$this->assertTrue( $response['success'], $response['data']['message'] ?? '' );
		$this->assertSame( $order_id, (int) $response['data']['order_id'] );
	}

	/**
	 * A pending order for a paid intent still has completion work, which only the lock holder may do.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_is_rejected_for_a_pending_order_on_a_paid_intent() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent' );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1010', $response['data']['message'] );
		$this->assertSame( 'pending', edd_get_order( $order_id )->status );
	}

	/**
	 * An order in a status that is neither final nor pending is not answered for by a turned-away request.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_is_rejected_for_an_order_in_an_unsettled_status() {
		$this->add_order_for_intent( 'pi_test_repeated', 'failed' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent' );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1010', $response['data']['message'] );
	}

	/**
	 * A turned-away request for an unpaid intent never answers with success.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_held_completion_is_rejected_for_an_unpaid_intent() {
		$this->add_order_for_intent( 'pi_test_repeated', 'complete' );
		$this->hold_lock( 'pi_test_repeated' );

		$response = $this->complete_order( 'payment_intent', 'requires_payment_method' );

		$this->assertFalse( $response['success'] );
	}

	/**
	 * An intent that names an order which no longer exists fails with Error 1007 instead of building another.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_is_rejected_when_the_intent_names_a_missing_order() {
		$response = $this->complete_order( 'payment_intent', 'succeeded', array( 'metadata' => array( 'edd_payment_id' => '99999999' ) ) );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1007', $response['data']['message'] );
		$this->assertCount( 0, $this->get_orders_for_payment_key() );
	}

	/**
	 * An intent amount that differs from the existing order's total is rejected before the order completes.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_completion_is_rejected_when_the_intent_amount_differs_from_the_existing_order_total() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );

		$response = $this->complete_order( 'payment_intent', 'succeeded', array( 'amount' => 2000 ) );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'pending', edd_get_order( $order_id )->status );
	}

	/**
	 * A SetupIntent builds no order for a session purchase that is charged at checkout.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_setup_intent_builds_no_order_for_a_purchase_charged_at_checkout() {
		$this->assertGreaterThan( 0, \EDD\Sessions\PurchaseData::get( false )['price'] );
		$this->assertFalse( edds_is_preapprove_enabled() );
		$this->assertFalse( function_exists( 'edd_recurring' ) && edd_recurring()->cart_has_free_trial() );

		$response = $this->complete_order( 'setup_intent' );

		$this->assertFalse( $response['success'] );
		$this->assertCount( 0, $this->get_orders_for_payment_key() );
		$this->assertSame( 1, $this->count_gateway_errors( 'SetupIntent seti_test_repeated cannot build an order for a purchase charged at checkout.' ) );
	}

	/**
	 * A SetupIntent builds no order for a charged session purchase while the cart holds a free trial.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_setup_intent_builds_no_order_for_a_charged_session_purchase_beside_a_trial_cart() {
		$paid_purchase_data = \EDD\Sessions\PurchaseData::get( false );
		edd_add_to_cart( $this->create_free_trial_download()->ID );
		edd_set_purchase_session( $paid_purchase_data );
		$this->assertTrue( edd_recurring()->cart_has_free_trial() );

		$response = $this->complete_order( 'setup_intent' );

		$this->assertFalse( $response['success'] );
		$this->assertCount( 0, $this->get_orders_for_payment_key() );
		$this->assertSame( 1, $this->count_gateway_errors( 'SetupIntent seti_test_repeated cannot build an order for a purchase charged at checkout.' ) );
	}

	/**
	 * An intent ID that is not a bare Stripe ID fails before the lock and before any Stripe request.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_intent_id_with_an_unexpected_format_is_rejected() {
		$response = $this->complete_order( 'payment_intent', 'succeeded', array(), array( 'intent_id' => 'pi_test extra' ) );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1003', $response['data']['message'] );
		$this->assertCount( 0, $this->stub_client->requests );
	}

	/**
	 * A trailing newline is not part of a Stripe ID, so the completion fails before any Stripe request.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_intent_id_with_a_trailing_newline_is_rejected() {
		$response = $this->complete_order( 'payment_intent', 'succeeded', array(), array( 'intent_id' => "pi_test_repeated\n" ) );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1003', $response['data']['message'] );
		$this->assertCount( 0, $this->stub_client->requests );
	}

	/**
	 * A posted intent ID that is an array is rejected as a malformed ID instead of reaching a string function.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_intent_id_posted_as_an_array_is_rejected() {
		$response = $this->complete_order( 'payment_intent', 'succeeded', array(), array( 'intent_id' => array( 'x' ) ) );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '1003', $response['data']['message'] );
		$this->assertCount( 0, $this->stub_client->requests );
	}

	/**
	 * The intent ID prefix decides which Stripe object is retrieved, whatever type the request posts.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_setup_intent_type_is_taken_from_the_intent_id() {
		$this->complete_order( 'setup_intent', 'succeeded', array(), array( 'intent_type' => 'PaymentIntent' ) );

		$this->assertStringContainsString( '/v1/setup_intents/seti_test_repeated', $this->stub_client->requests[0][1] );
	}

	/**
	 * The order is found from its stored intent ID when Stripe has no order ID in the intent metadata.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_for_intent
	 */
	public function test_order_is_found_by_local_meta_when_stripe_metadata_is_missing() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );

		$known_intent   = (object) array(
			'id'       => 'pi_test_repeated',
			'object'   => 'payment_intent',
			'metadata' => (object) array(),
		);
		$unknown_intent = (object) array(
			'id'       => 'pi_test_unknown',
			'object'   => 'payment_intent',
			'metadata' => (object) array(),
		);

		$this->assertSame( $order_id, (int) Order::get_for_intent( $known_intent )->id );
		$this->assertNull( Order::get_for_intent( $unknown_intent ) );
	}

	/**
	 * An order created before the intent cannot belong to it, however its meta reads.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_for_intent
	 */
	public function test_order_lookup_ignores_orders_created_before_the_intent() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );
		edd_update_order(
			$order_id,
			array( 'date_created' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) )
		);

		$intent = (object) array(
			'id'       => 'pi_test_repeated',
			'object'   => 'payment_intent',
			'created'  => time(),
			'metadata' => (object) array(),
		);

		$this->assertNull( Order::get_for_intent( $intent ) );
	}

	/**
	 * An order stamped a few minutes before the intent is still found, since the two clocks can disagree.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_for_intent
	 */
	public function test_order_lookup_allows_five_minutes_of_clock_skew() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );
		edd_update_order(
			$order_id,
			array( 'date_created' => gmdate( 'Y-m-d H:i:s', time() - ( 4 * MINUTE_IN_SECONDS ) ) )
		);

		$intent = (object) array(
			'id'       => 'pi_test_repeated',
			'object'   => 'payment_intent',
			'created'  => time(),
			'metadata' => (object) array(),
		);

		$this->assertSame( $order_id, (int) Order::get_for_intent( $intent )->id );
	}

	/**
	 * An order created after the intent is found through the bounded lookup.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_for_intent
	 */
	public function test_order_lookup_finds_orders_created_after_the_intent() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'pending' );

		$intent = (object) array(
			'id'       => 'pi_test_repeated',
			'object'   => 'payment_intent',
			'created'  => time() - MINUTE_IN_SECONDS,
			'metadata' => (object) array(),
		);

		$this->assertSame( $order_id, (int) Order::get_for_intent( $intent )->id );
	}

	/**
	 * The settled lookup finds another order that settled the intent.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_settled_order_for_intent
	 * @dataProvider settled_status_provider
	 *
	 * @param string $status The status of the order that settled the intent.
	 */
	public function test_settled_order_lookup_finds_a_settled_order_for_the_intent( $status ) {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', $status );

		$settled_order = Order::get_settled_order_for_intent( 'pi_test_repeated', time() - HOUR_IN_SECONDS, 0 );

		$this->assertSame( $order_id, (int) $settled_order->id );
	}

	/**
	 * The settled lookup ignores the order it is asked to exclude.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_settled_order_for_intent
	 */
	public function test_settled_order_lookup_ignores_the_excluded_order() {
		$order_id = $this->add_order_for_intent( 'pi_test_repeated', 'complete' );

		$this->assertNull( Order::get_settled_order_for_intent( 'pi_test_repeated', time() - HOUR_IN_SECONDS, $order_id ) );
	}

	/**
	 * The settled lookup ignores a pending order for the same intent.
	 *
	 * @since 3.7.4
	 *
	 * @covers \EDD\Gateways\Stripe\Checkout\Order::get_settled_order_for_intent
	 */
	public function test_settled_order_lookup_ignores_a_pending_order() {
		$this->add_order_for_intent( 'pi_test_repeated', 'pending' );

		$this->assertNull( Order::get_settled_order_for_intent( 'pi_test_repeated', time() - HOUR_IN_SECONDS, 0 ) );
	}

	/**
	 * The lock is free once a completion has answered.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_lock_is_released_after_a_successful_completion() {
		$this->complete_order( 'payment_intent' );

		$this->assertTrue( $this->acquire_lock( 'pi_test_repeated' ) );
	}

	/**
	 * The lock is free once a failed completion has answered.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::process
	 */
	public function test_lock_is_released_after_a_failed_completion() {
		$response = $this->complete_order( 'payment_intent', 'requires_payment_method' );

		$this->assertFalse( $response['success'] );
		$this->assertTrue( $this->acquire_lock( 'pi_test_repeated' ) );
	}

	/**
	 * Takes the completion lock for an intent and tracks it for release in `tear_down()`.
	 *
	 * @since 3.7.4
	 *
	 * @param string $intent_id The intent ID.
	 * @return bool Whether the lock was acquired.
	 */
	private function acquire_lock( $intent_id ) {
		$lock               = new CompletionLock( $intent_id );
		$this->held_locks[] = $lock;

		return $lock->acquire();
	}

	/**
	 * Holds the completion lock for an intent, as an overlapping request would.
	 *
	 * @since 3.7.4
	 *
	 * @param string $intent_id The intent ID.
	 */
	private function hold_lock( $intent_id ) {
		$this->assertTrue( $this->acquire_lock( $intent_id ) );
	}

	/**
	 * Gets the orders carrying the payment key the session purchase data builds.
	 *
	 * @since 3.7.4
	 *
	 * @return \EDD\Orders\Order[]
	 */
	private function get_orders_for_payment_key() {
		return edd_get_orders(
			array(
				'payment_key' => $this->payment_key,
				'number'      => 0, // Berlin's no-limit value.
			)
		);
	}

	/**
	 * Puts a Recurring free trial in the cart, the purchase Stripe sets up rather than charges.
	 *
	 * @since 3.7.4
	 */
	private function add_free_trial_to_cart() {
		edd_add_to_cart( $this->create_free_trial_download()->ID );

		$this->assertTrue( edd_recurring()->cart_has_free_trial() );

		// Adding to the cart resets the purchase session, so build it again for the trial.
		$purchase_data                 = $this->get_checkout_order_data( null, 'repeated@example.com', 'stripe' );
		$purchase_data['purchase_key'] = $this->payment_key;
		$purchase_data['downloads']    = edd_get_cart_contents();
		$purchase_data['cart_details'] = edd_get_cart_content_details();
		edd_set_purchase_session( $purchase_data );
	}

	/**
	 * Counts the gateway error logs carrying a message.
	 *
	 * @since 3.7.4
	 *
	 * @param string $message The logged message.
	 * @return int
	 */
	private function count_gateway_errors( $message ) {
		$logs = edd_get_logs(
			array(
				'type'   => 'gateway_error',
				'number' => 0, // Berlin's no-limit value.
			)
		);

		return count(
			array_filter(
				$logs,
				function ( $log ) use ( $message ) {
					return $message === $log->content;
				}
			)
		);
	}

	/**
	 * Counts the charge notes on an order.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return int
	 */
	private function count_charge_notes( $order_id ) {
		$notes = edd_get_notes(
			array(
				'object_id'   => $order_id,
				'object_type' => 'order',
				'number'      => 0, // Berlin's no-limit value.
			)
		);

		return count( wp_list_filter( $notes, array( 'content' => 'Stripe Charge ID: ch_test_repeated' ) ) );
	}

	/**
	 * Dispatches the completion request for an intent Stripe reports in the given status.
	 *
	 * Stripe's retrieve answer carries no `edd_payment_id` unless the test adds it, as for a request that
	 * reads the intent before the first request has written it.
	 *
	 * @since 3.7.4
	 *
	 * @param string $intent_object    The Stripe object type, `payment_intent` or `setup_intent`.
	 * @param string $intent_status    The intent status Stripe returns.
	 * @param array  $intent_overrides Values that replace the stubbed intent's own, such as `metadata` or `amount`.
	 * @param array  $posted           Request values that replace the intent's own `intent_id` and `intent_type`.
	 * @return array The decoded JSON response.
	 */
	private function complete_order( $intent_object, $intent_status = 'succeeded', array $intent_overrides = array(), array $posted = array() ) {
		$is_setup_intent = 'setup_intent' === $intent_object;
		$intent          = array(
			'id'       => $is_setup_intent ? 'seti_test_repeated' : 'pi_test_repeated',
			'object'   => $intent_object,
			'status'   => $intent_status,
			'customer' => 'cus_test_repeated',
			'metadata' => array(),
		);
		if ( ! $is_setup_intent ) {
			$intent['amount']        = 1000;
			$intent['currency']      = 'usd';
			$intent['latest_charge'] = 'ch_test_repeated';
		}

		return $this->dispatch_completion( array_merge( $intent, $intent_overrides ), $posted );
	}
}
