<?php
/**
 * Tests for completing a Stripe checkout.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.2
 */

namespace EDD\Tests\Stripe;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Tests\Helpers\EDD_Helper_Download as Download;
use EDD\Gateways\Stripe\Checkout\Complete;
use EDD\Tests\Discounts\DiscountFixtures;

/**
 * Checkout Complete tests.
 *
 * @since 3.7.2
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Checkout\Complete
 */
class CheckoutComplete extends EDD_UnitTestCase {

	use DiscountFixtures;
	use SettledStatuses;
	use IntentOrders;

	/**
	 * Pending Stripe order fixture.
	 *
	 * @var int
	 */
	private $pending_order_id;

	/**
	 * Pending transaction belonging to the order fixture.
	 *
	 * @var int
	 */
	private $pending_transaction_id;

	/**
	 * Order transaction lookups by object_id captured from the `query` filter.
	 *
	 * @var string[]
	 */
	private $transaction_lookups = array();

	/**
	 * Creates a pending Stripe order with one pending transaction.
	 */
	public function set_up() {
		parent::set_up();
		$this->forget_cached_claims();

		$this->pending_order_id = parent::edd()->order->create(
			array(
				'status'  => 'pending',
				'gateway' => 'stripe',
			)
		);

		$this->pending_transaction_id = parent::edd()->order_transaction->create(
			array(
				'object_id'      => $this->pending_order_id,
				'object_type'    => 'order',
				'transaction_id' => 'pi_test',
				'gateway'        => 'stripe',
				'status'         => 'pending',
				'total'          => 120,
			)
		);
	}

	/**
	 * Removes the query spy.
	 */
	public function tear_down() {
		remove_filter( 'query', array( $this, 'capture_transaction_lookup' ) );
		remove_filter( 'edd_is_debug_mode', '__return_true' );
		EDD()->debug_log->clear_log_file();
		$this->transaction_lookups = array();

		parent::tear_down();
	}

	/**
	 * The order's pending transaction is completed with the charge ID.
	 *
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_updates_the_order_transaction() {
		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$transaction = edd_get_order_transaction( $this->pending_transaction_id );

		$this->assertSame( 'complete', $transaction->status );
		$this->assertSame( 'ch_test', $transaction->transaction_id );
		$this->assertSame( 'complete', edd_get_order( $this->pending_order_id )->status );
	}

	/**
	 * The transaction lookup includes object_type so it can use the object_type_object_id index.
	 *
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_scopes_the_transaction_lookup_by_object_type() {
		add_filter( 'query', array( $this, 'capture_transaction_lookup' ) );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertNotEmpty( $this->transaction_lookups );
		foreach ( $this->transaction_lookups as $query ) {
			$this->assertStringContainsString( 'object_type', $query );
		}
	}

	/**
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_records_the_charge_on_an_order_held_for_its_discount() {
		$this->hold_pending_order_for_its_discount();

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$transaction = edd_get_order_transaction( $this->pending_transaction_id );
		$this->assertSame( 'on_hold', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( 'ch_test', $transaction->transaction_id );
	}

	/**
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_skips_completion_listeners_on_an_order_held_for_its_discount() {
		$this->hold_pending_order_for_its_discount();
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}

	/**
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_adds_a_charge_note_when_a_webhook_already_set_the_charge_id() {
		edd_update_order_transaction( $this->pending_transaction_id, array( 'transaction_id' => 'ch_test' ) );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * @covers ::mark_complete
	 */
	public function test_repeated_mark_complete_adds_one_charge_note_to_an_order_held_for_its_discount() {
		$this->hold_pending_order_for_its_discount();

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );
		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertCount( 1, array_keys( $this->get_note_contents(), 'Stripe Charge ID: ch_test', true ) );
	}

	/**
	 * @covers ::mark_complete_from_charge
	 */
	public function test_mark_complete_from_charge_records_the_charge_on_an_order_held_for_its_discount() {
		$this->hold_pending_order_for_its_discount();
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete_from_charge(
			edd_get_order( $this->pending_order_id ),
			\EDD\Vendor\Stripe\Charge::constructFrom(
				array(
					'id'             => 'ch_test',
					'object'         => 'charge',
					'payment_intent' => 'pi_test',
				)
			)
		);

		$this->assertContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}

	/**
	 * A succeeded intent leaves an order refunded or revoked after payment in that status.
	 *
	 * @covers ::mark_complete
	 * @covers ::is_order_reversed
	 * @dataProvider reversed_status_provider
	 *
	 * @param string $status An order status set after payment.
	 */
	public function test_mark_complete_leaves_a_refunded_or_revoked_order_unchanged( $status ) {
		$this->set_pending_order_status( $status );
		$this->assertSame( $status, edd_get_order( $this->pending_order_id )->status );
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertSame( $status, edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
		$this->assertNotContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * A payment retried on the same intent completes an order a declined card left failed.
	 *
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_completes_a_failed_order() {
		$this->set_pending_order_status( 'failed' );
		$this->assertSame( 'failed', edd_get_order( $this->pending_order_id )->status );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertSame( 'complete', edd_get_order( $this->pending_order_id )->status );
		$this->assertContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * A succeeded charge leaves an order refunded or revoked after payment in that status.
	 *
	 * @covers ::mark_complete_from_charge
	 * @covers ::is_order_reversed
	 * @dataProvider reversed_status_provider
	 *
	 * @param string $status An order status set after payment.
	 */
	public function test_mark_complete_from_charge_leaves_a_refunded_or_revoked_order_unchanged( $status ) {
		$this->set_pending_order_status( $status );
		$this->assertSame( $status, edd_get_order( $this->pending_order_id )->status );
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete_from_charge( edd_get_order( $this->pending_order_id ), $this->get_charge() );

		$this->assertSame( $status, edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
		$this->assertNotContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * A succeeded charge completes an order a declined card left failed.
	 *
	 * @covers ::mark_complete_from_charge
	 */
	public function test_mark_complete_from_charge_completes_a_failed_order() {
		$this->set_pending_order_status( 'failed' );
		$this->assertSame( 'failed', edd_get_order( $this->pending_order_id )->status );

		Complete::mark_complete_from_charge( edd_get_order( $this->pending_order_id ), $this->get_charge() );

		$this->assertSame( 'complete', edd_get_order( $this->pending_order_id )->status );
		$this->assertContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * A succeeded intent leaves an order on hold for a dispute in that status.
	 *
	 * @covers ::mark_complete
	 * @covers ::is_order_reversed
	 */
	public function test_mark_complete_leaves_a_disputed_order_on_hold() {
		$this->dispute_pending_order();
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertSame( 'on_hold', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
		$this->assertNotContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * A succeeded charge leaves an order on hold for a dispute in that status.
	 *
	 * @covers ::mark_complete_from_charge
	 * @covers ::is_order_reversed
	 */
	public function test_mark_complete_from_charge_leaves_a_disputed_order_on_hold() {
		$this->dispute_pending_order();
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete_from_charge( edd_get_order( $this->pending_order_id ), $this->get_charge() );

		$this->assertSame( 'on_hold', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
		$this->assertNotContains( 'Stripe Charge ID: ch_test', $this->get_note_contents() );
	}

	/**
	 * A succeeded intent leaves an order on hold when another request disputed it after this one loaded it.
	 *
	 * @covers ::mark_complete
	 * @covers ::is_stored_order_reversed
	 */
	public function test_mark_complete_leaves_an_order_disputed_after_it_was_loaded_on_hold() {
		$order     = $this->load_order_then_store_status_elsewhere( 'on_hold', 'dp_test' );
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete( $order, $this->get_succeeded_intent() );

		$this->assertSame( 'on_hold', $this->get_stored_order_status() );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}

	/**
	 * A succeeded charge leaves an order on hold when another request disputed it after this one loaded it.
	 *
	 * @covers ::mark_complete_from_charge
	 * @covers ::is_stored_order_reversed
	 */
	public function test_mark_complete_from_charge_leaves_an_order_disputed_after_it_was_loaded_on_hold() {
		$order     = $this->load_order_then_store_status_elsewhere( 'on_hold', 'dp_test' );
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete_from_charge( $order, $this->get_charge() );

		$this->assertSame( 'on_hold', $this->get_stored_order_status() );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}

	/**
	 * A hold recorded without a dispute ID, as PayPal IPN records one, stays completable.
	 *
	 * @covers ::mark_complete
	 * @covers ::is_order_reversed
	 */
	public function test_mark_complete_completes_an_order_held_without_a_dispute_id() {
		edd_record_order_dispute( $this->pending_order_id, '', 'fraudulent' );
		$this->assertSame( 'on_hold', edd_get_order( $this->pending_order_id )->status );
		$this->assertEmpty( edd_get_order_dispute_id( $this->pending_order_id ) );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertSame( 'complete', edd_get_order( $this->pending_order_id )->status );
	}

	/**
	 * Each order completion leaves alone is written to the debug log.
	 *
	 * @covers ::is_order_reversed
	 */
	public function test_is_order_reversed_logs_the_order_it_leaves_alone() {
		add_filter( 'edd_is_debug_mode', '__return_true' );
		EDD()->debug_log->clear_log_file();
		$this->set_pending_order_status( 'refunded' );

		$this->assertTrue( Complete::is_order_reversed( $this->pending_order_id, 'refunded' ) );

		$this->assertStringContainsString(
			sprintf( 'Stripe completion left order %d with its refunded status.', $this->pending_order_id ),
			EDD()->debug_log->get_file_contents()
		);
	}

	/**
	 * Order statuses set after payment was refunded or revoked.
	 *
	 * @return array<string, array{string}>
	 */
	public function reversed_status_provider() {
		return array(
			'refunded'           => array( 'refunded' ),
			'partially refunded' => array( 'partially_refunded' ),
			'revoked'            => array( 'revoked' ),
		);
	}

	/**
	 * An order stays pending when another order already settled its intent.
	 *
	 * @covers ::mark_complete
	 * @dataProvider settled_status_provider
	 *
	 * @param string $status The status of the order that settled the intent.
	 */
	public function test_mark_complete_leaves_an_order_pending_when_another_order_settled_its_intent( $status ) {
		$this->add_order_for_intent( 'pi_test', $status );
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertSame( 'pending', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}

	/**
	 * An order stays pending on a successful charge when another order already settled its intent.
	 *
	 * @covers ::mark_complete_from_charge
	 * @dataProvider settled_status_provider
	 *
	 * @param string $status The status of the order that settled the intent.
	 */
	public function test_mark_complete_from_charge_leaves_an_order_pending_when_another_order_settled_its_intent( $status ) {
		$this->add_order_for_intent( 'pi_test', $status );
		$completed = did_action( 'edds_order_complete' );

		Complete::mark_complete_from_charge(
			edd_get_order( $this->pending_order_id ),
			\EDD\Vendor\Stripe\Charge::constructFrom(
				array(
					'id'             => 'ch_test',
					'object'         => 'charge',
					'payment_intent' => 'pi_test',
				)
			)
		);

		$this->assertSame( 'pending', edd_get_order( $this->pending_order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}

	/**
	 * The cart is emptied when another order already completed the intent.
	 *
	 * @covers ::mark_complete
	 */
	public function test_mark_complete_empties_the_cart_when_another_order_completed_its_intent() {
		$this->add_order_for_intent( 'pi_test' );
		edd_add_to_cart( Download::create_simple_download()->ID );
		$this->assertNotEmpty( edd_get_cart_contents() );

		Complete::mark_complete( edd_get_order( $this->pending_order_id ), $this->get_succeeded_intent() );

		$this->assertEmpty( edd_get_cart_contents() );
	}

	/**
	 * An order stays pending on a successful charge that arrives long after the orders were created.
	 *
	 * @covers ::mark_complete_from_charge
	 */
	public function test_mark_complete_from_charge_finds_the_settled_order_when_the_charge_is_much_later_than_the_orders() {
		$created = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$this->add_order_for_intent( 'pi_test', 'complete', $created );
		edd_update_order( $this->pending_order_id, array( 'date_created' => $created ) );

		Complete::mark_complete_from_charge(
			edd_get_order( $this->pending_order_id ),
			\EDD\Vendor\Stripe\Charge::constructFrom(
				array(
					'id'             => 'ch_test',
					'object'         => 'charge',
					'payment_intent' => 'pi_test',
					'created'        => time(),
				)
			)
		);

		$this->assertSame( 'pending', edd_get_order( $this->pending_order_id )->status );
	}

	/**
	 * Collects SELECT queries that look up order transactions by object_id.
	 *
	 * @param string $query SQL query.
	 * @return string
	 */
	public function capture_transaction_lookup( $query ) {
		if (
			0 === stripos( ltrim( $query ), 'SELECT' )
			&& false !== strpos( $query, 'edd_order_transactions' )
			&& false !== strpos( $query, 'object_id' )
		) {
			$this->transaction_lookups[] = $query;
		}

		return $query;
	}

	/**
	 * Puts a used-up discount on the pending order without claiming it, as a payment taken before the order was built does.
	 *
	 * @return void
	 */
	private function hold_pending_order_for_its_discount() {
		$this->add_discount_adjustment( $this->pending_order_id, $this->create_used_up_discount() );
	}

	/**
	 * Records a dispute on the pending order, which puts it on hold.
	 *
	 * @return void
	 */
	private function dispute_pending_order() {
		edd_record_order_dispute( $this->pending_order_id, 'dp_test', 'fraudulent' );
	}

	/**
	 * Gets the contents of the pending order's notes.
	 *
	 * @return string[]
	 */
	private function get_note_contents() {
		return wp_list_pluck(
			edd_get_notes(
				array(
					'object_id'   => $this->pending_order_id,
					'object_type' => 'order',
				)
			),
			'content'
		);
	}

	/**
	 * Sets the status of the pending order fixture.
	 *
	 * @param string $status The order status.
	 * @return void
	 */
	private function set_pending_order_status( $status ) {
		edd_update_order_status( $this->pending_order_id, $status );
	}

	/**
	 * Builds a Charge for the pending order's intent.
	 *
	 * @return \EDD\Vendor\Stripe\Charge
	 */
	private function get_charge() {
		return \EDD\Vendor\Stripe\Charge::constructFrom(
			array(
				'id'             => 'ch_test',
				'object'         => 'charge',
				'payment_intent' => 'pi_test',
			)
		);
	}

	/**
	 * Builds a succeeded PaymentIntent without calling the Stripe API.
	 *
	 * @return \EDD\Vendor\Stripe\PaymentIntent
	 */
	private function get_succeeded_intent() {
		return \EDD\Vendor\Stripe\PaymentIntent::constructFrom(
			array(
				'id'            => 'pi_test',
				'object'        => 'payment_intent',
				'status'        => 'succeeded',
				'latest_charge' => 'ch_test',
			)
		);
	}

	/**
	 * Loads the pending order and its meta into the cache, then writes a new status (and dispute ID) to the tables
	 * the way another request does, leaving this request's cache stale.
	 *
	 * @param string $status     The status another request stores.
	 * @param string $dispute_id The dispute ID another request stores, if any.
	 * @return \EDD\Orders\Order The order as this request loaded it.
	 */
	private function load_order_then_store_status_elsewhere( $status, $dispute_id = '' ) {
		global $wpdb;

		$order = edd_get_order( $this->pending_order_id );
		edd_get_order_meta( $this->pending_order_id );

		$wpdb->update( $wpdb->edd_orders, array( 'status' => $status ), array( 'id' => $this->pending_order_id ) );
		if ( $dispute_id ) {
			$wpdb->insert(
				$wpdb->edd_ordermeta,
				array(
					'edd_order_id' => $this->pending_order_id,
					'meta_key'     => 'dispute_id',
					'meta_value'   => $dispute_id,
				)
			);
		}

		$this->assertSame( 'pending', edd_get_order( $this->pending_order_id )->status );
		$this->assertEmpty( edd_get_order_dispute_id( $this->pending_order_id ) );
		$this->assertSame( $status, $this->get_stored_order_status() );

		return $order;
	}

	/**
	 * Gets the pending order's status from the orders table rather than the cache.
	 *
	 * @return string
	 */
	private function get_stored_order_status() {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->edd_orders} WHERE id = %d", $this->pending_order_id ) );
	}
}
