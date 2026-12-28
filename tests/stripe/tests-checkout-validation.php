<?php
/**
 * Tests for Stripe Checkout Validation.
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Checkout\Validation
 */

namespace EDD\Tests\Stripe;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Gateways\Stripe\Checkout\Validation;
use EDD\Tests\Helpers\EDD_Helper_Download as Download;

/**
 * @group edd_stripe
 * @group edd_stripe_validation
 */
class CheckoutValidation extends EDD_UnitTestCase {

	use FreeTrialDownloads;
	use IntentOrders;
	use SettledStatuses;

	/**
	 * The user logged in before the test.
	 *
	 * @var int
	 */
	private $original_user_id;

	public function set_up() {
		parent::set_up();

		$this->original_user_id = get_current_user_id();
	}

	public function tear_down() {
		edd_empty_cart();
		edd_delete_option( 'recurring_one_time_trials' );
		wp_set_current_user( $this->original_user_id );

		parent::tear_down();
	}

	/**
	 * @covers ::intent_status
	 */
	public function test_intent_status_succeeds_for_succeeded() {
		$intent         = new \stdClass();
		$intent->status = 'succeeded';

		// Should not throw.
		Validation::intent_status( $intent );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_status
	 */
	public function test_intent_status_succeeds_for_requires_capture() {
		$intent         = new \stdClass();
		$intent->status = 'requires_capture';

		Validation::intent_status( $intent );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_status
	 */
	public function test_intent_status_throws_for_invalid_status() {
		$intent         = new \stdClass();
		$intent->status = 'requires_payment_method';

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_status( $intent );
	}

	/**
	 * @covers ::intent_status
	 */
	public function test_intent_status_accepts_custom_valid_statuses() {
		$intent         = new \stdClass();
		$intent->status = 'processing';

		Validation::intent_status( $intent, array( 'processing' ) );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::is_intent_paid
	 */
	public function test_is_intent_paid_true_for_succeeded() {
		$intent         = new \stdClass();
		$intent->status = 'succeeded';

		$this->assertTrue( Validation::is_intent_paid( $intent ) );
	}

	/**
	 * @covers ::is_intent_paid
	 */
	public function test_is_intent_paid_true_for_requires_capture() {
		$intent         = new \stdClass();
		$intent->status = 'requires_capture';

		$this->assertTrue( Validation::is_intent_paid( $intent ) );
	}

	/**
	 * An abandoned 3D Secure challenge has taken no money, so the customer must be able to confirm again.
	 *
	 * @covers ::is_intent_paid
	 */
	public function test_is_intent_paid_false_for_requires_action() {
		$intent         = new \stdClass();
		$intent->status = 'requires_action';

		$this->assertFalse( Validation::is_intent_paid( $intent ) );
	}

	/**
	 * A processing intent's funds have not settled yet, so it is not paid.
	 *
	 * @covers ::is_intent_paid
	 */
	public function test_is_intent_paid_false_for_processing() {
		$intent         = new \stdClass();
		$intent->status = 'processing';

		$this->assertFalse( Validation::is_intent_paid( $intent ) );
	}

	/**
	 * @covers ::is_intent_paid
	 */
	public function test_is_intent_paid_false_for_requires_payment_method() {
		$intent         = new \stdClass();
		$intent->status = 'requires_payment_method';

		$this->assertFalse( Validation::is_intent_paid( $intent ) );
	}

	/**
	 * @covers ::is_intent_paid
	 */
	public function test_is_intent_paid_false_for_missing_status() {
		$this->assertFalse( Validation::is_intent_paid( new \stdClass() ) );
	}

	/**
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_passes_for_matching_amount() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 9999;
		$intent->id     = 'pi_test123';

		// $99.99 * 100 = 9999
		Validation::intent_amount( $intent, 99.99 );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_throws_for_mismatched_amount() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 5000;
		$intent->id     = 'pi_test_mismatch';

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_amount( $intent, 99.99 );
	}

	/**
	 * A paid intent replayed against an inflated cart must be refused rather than completed.
	 *
	 * This is the only thing standing between a recovered payment and the cart manipulation
	 * described in easy-digital-downloads-pro#2287, so every path which can create an order from a
	 * pre-existing intent has to run it.
	 *
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_throws_for_replayed_intent_with_mutated_cart() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->status = 'succeeded';
		$intent->amount = 1000;
		$intent->id     = 'pi_test_replay';

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_amount( $intent, 199.99 );
	}

	/**
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_skips_for_setup_intent() {
		$intent         = new \stdClass();
		$intent->object = 'setup_intent';
		$intent->id     = 'seti_test123';

		// Should not throw — SetupIntents have no amount.
		Validation::intent_amount( $intent, 99.99 );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::setup_intent_purchase
	 */
	public function test_setup_intent_purchase_throws_for_a_purchase_charged_at_checkout() {
		$this->assertFalse( edds_is_preapprove_enabled() );

		$paid_purchase_data = $this->get_purchase_data_for( Download::create_simple_download() );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $paid_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 */
	public function test_setup_intent_purchase_throws_for_a_charged_purchase_while_the_cart_holds_a_trial() {
		$paid_purchase_data = $this->get_purchase_data_for( Download::create_simple_download() );
		$this->get_purchase_data_for( $this->create_free_trial_download() );
		$this->assertTrue( edd_recurring()->cart_has_free_trial() );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $paid_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 */
	public function test_setup_intent_purchase_throws_for_a_one_time_trial_already_taken() {
		$trial_download      = $this->create_free_trial_download();
		$trial_purchase_data = $this->get_purchase_data_for( $trial_download );
		$this->add_trialed_customer( $trial_purchase_data['user_email'], $trial_download->ID );
		edd_update_option( 'recurring_one_time_trials', true );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $trial_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_throws_for_a_logged_in_buyer_who_trialed_under_another_email() {
		$trial_download = $this->create_free_trial_download();
		$user_id        = self::factory()->user->create( array( 'user_email' => 'trialed-user@example.com' ) );
		$this->add_trialed_customer( 'trialed-user@example.com', $trial_download->ID, $user_id );
		edd_update_option( 'recurring_one_time_trials', true );

		$trial_purchase_data                    = $this->get_purchase_data_for( $trial_download );
		$trial_purchase_data['user_info']['id'] = $user_id;

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $trial_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_passes_for_a_logged_in_buyer_whose_email_belongs_to_a_trialed_customer() {
		$trial_download      = $this->create_free_trial_download();
		$trial_purchase_data = $this->get_purchase_data_for( $trial_download );
		$this->add_trialed_customer( $trial_purchase_data['user_email'], $trial_download->ID );
		$user_id = self::factory()->user->create( array( 'user_email' => 'new-trial-user@example.com' ) );
		edd_add_customer(
			array(
				'email'   => 'new-trial-user@example.com',
				'user_id' => $user_id,
			)
		);
		edd_update_option( 'recurring_one_time_trials', true );

		$trial_purchase_data['user_info']['id'] = $user_id;

		$intent         = new \stdClass();
		$intent->object = 'setup_intent';
		$intent->id     = 'seti_test_trial';

		Validation::setup_intent_purchase( $intent, $trial_purchase_data );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::setup_intent_purchase
	 */
	public function test_setup_intent_purchase_passes_for_a_payment_intent() {
		$this->assertFalse( edds_is_preapprove_enabled() );

		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->id     = 'pi_test_charged_now';

		Validation::setup_intent_purchase( $intent, $this->get_purchase_data_for( Download::create_simple_download() ) );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::setup_intent_purchase
	 */
	public function test_setup_intent_purchase_passes_for_a_free_trial_purchase() {
		$trial_purchase_data = $this->get_purchase_data_for( $this->create_free_trial_download() );

		$intent         = new \stdClass();
		$intent->object = 'setup_intent';
		$intent->id     = 'seti_test_trial';

		Validation::setup_intent_purchase( $intent, $trial_purchase_data );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_throws_when_a_taken_trial_comes_before_an_eligible_one() {
		$taken_trial_download = $this->create_free_trial_download();
		$mixed_purchase_data  = $this->get_logged_in_purchase_data_for_trialed( $taken_trial_download, $taken_trial_download, $this->create_free_trial_download() );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $mixed_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_throws_when_a_taken_trial_comes_after_an_eligible_one() {
		$taken_trial_download = $this->create_free_trial_download();
		$mixed_purchase_data  = $this->get_logged_in_purchase_data_for_trialed( $taken_trial_download, $this->create_free_trial_download(), $taken_trial_download );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $mixed_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_throws_for_a_trial_between_two_charged_downloads() {
		$mixed_purchase_data = $this->get_purchase_data_for(
			Download::create_simple_download(),
			$this->create_free_trial_download(),
			Download::create_simple_download()
		);

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $mixed_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_passes_for_two_eligible_trials() {
		$trial_purchase_data = $this->get_purchase_data_for( $this->create_free_trial_download(), $this->create_free_trial_download() );

		$intent         = new \stdClass();
		$intent->object = 'setup_intent';
		$intent->id     = 'seti_test_trial';

		Validation::setup_intent_purchase( $intent, $trial_purchase_data );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_passes_for_a_trial_beside_a_free_download() {
		$free_download = Download::create_simple_download();
		update_post_meta( $free_download->ID, 'edd_price', '0.00' );
		$trial_purchase_data = $this->get_purchase_data_for( $this->create_free_trial_download(), $free_download );
		$this->assertEquals( 0, $trial_purchase_data['cart_details'][1]['price'] );

		$intent         = new \stdClass();
		$intent->object = 'setup_intent';
		$intent->id     = 'seti_test_trial';

		Validation::setup_intent_purchase( $intent, $trial_purchase_data );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::setup_intent_purchase
	 * @covers \EDD\Gateways\Stripe\Checkout\Recurring::is_free_trial_purchase
	 */
	public function test_setup_intent_purchase_throws_for_a_guest_purchase_completed_by_a_user_who_trialed() {
		$trial_download = $this->create_free_trial_download();
		$user_id        = self::factory()->user->create( array( 'user_email' => 'trialed-user@example.com' ) );
		$this->add_trialed_customer( 'trialed-user@example.com', $trial_download->ID, $user_id );
		edd_update_option( 'recurring_one_time_trials', true );

		$guest_purchase_data = $this->get_purchase_data_for( $trial_download );
		wp_set_current_user( $user_id );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_purchase( $intent, $guest_purchase_data ) );
	}

	/**
	 * @covers ::setup_intent_preapproval
	 */
	public function test_setup_intent_preapproval_throws_for_a_setup_intent_without_preapproval() {
		$this->assertFalse( edds_is_preapprove_enabled() );

		$this->assert_setup_intent_refused( fn( $intent ) => Validation::setup_intent_preapproval( $intent ) );
	}

	/**
	 * @covers ::setup_intent_preapproval
	 */
	public function test_setup_intent_preapproval_passes_for_a_payment_intent() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->id     = 'pi_test_charged_now';

		Validation::setup_intent_preapproval( $intent );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_allows_one_unit_rounding_tolerance() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 10000;
		$intent->id     = 'pi_test_rounding';

		// Expected = 99.99 * 100 = 9999, actual = 10000, diff = 1 (within tolerance).
		Validation::intent_amount( $intent, 99.99 );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_fails_beyond_rounding_tolerance() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 10001;
		$intent->id     = 'pi_test_beyond';

		// Expected = 99.99 * 100 = 9999, actual = 10001, diff = 2 (exceeds tolerance).
		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_amount( $intent, 99.99 );
	}

	/**
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_with_zero_decimal_currency() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 500;
		$intent->id     = 'pi_test_jpy';

		// Simulate zero-decimal currency (e.g. JPY) by setting the EDD currency.
		$original_currency = edd_get_option( 'currency', 'USD' );
		edd_update_option( 'currency', 'JPY' );

		Validation::intent_amount( $intent, 500 );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );

		edd_update_option( 'currency', $original_currency );
	}

	/**
	 * The order the completion request already resolved decides the price, whatever the intent's metadata says.
	 *
	 * @covers ::get_expected_price
	 */
	public function test_get_expected_price_prefers_the_passed_order_total_over_metadata() {
		$order_id = edd_add_order(
			array(
				'status'   => 'pending',
				'currency' => 'USD',
				'gateway'  => 'stripe',
				'subtotal' => 99.99,
				'total'    => 99.99,
			)
		);

		$intent           = new \stdClass();
		$intent->metadata = (object) array(
			'edd_payment_total' => '40.68',
		);

		$this->assertEquals( 99.99, Validation::get_expected_price( $intent, edd_get_order( $order_id ) ) );
	}

	/**
	 * A free-trial order total is zeroed after the intent is created, so the completion
	 * check must validate the fixed intent amount against the immutable creation-time
	 * total stored in the metadata (a string such as "40.68"). See easy-digital-downloads-pro#2673.
	 *
	 * Pass condition: no exception thrown for a matching string metadata total.
	 *
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_passes_for_string_metadata_total() {
		$this->expectNotToPerformAssertions();

		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 4068;
		$intent->id     = 'pi_test_trial';

		// Metadata total arrives from Stripe as a string. 40.68 * 100 = 4068.
		Validation::intent_amount( $intent, '40.68' );
	}

	/**
	 * The string-metadata path must still enforce the amount. A mismatched string total
	 * has to throw, so the guard fails loudly if it is ever removed. See easy-digital-downloads-pro#2673.
	 *
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_throws_for_mismatched_string_metadata_total() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';
		$intent->amount = 4068;
		$intent->id     = 'pi_test_trial_mismatch';

		// 99.99 * 100 = 9999, actual 4068 (far beyond tolerance) must throw.
		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_amount( $intent, '99.99' );
	}

	/**
	 * @covers ::charge_amount
	 */
	public function test_charge_amount_passes_for_matching_amount() {
		$charge         = new \stdClass();
		$charge->amount = 2500;
		$charge->id     = 'ch_test123';

		// $25.00 * 100 = 2500
		Validation::charge_amount( $charge, 25.00 );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::charge_amount
	 */
	public function test_charge_amount_throws_for_mismatched_amount() {
		$charge         = new \stdClass();
		$charge->amount = 5000;
		$charge->id     = 'ch_test_mismatch';

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::charge_amount( $charge, 25.00 );
	}

	/**
	 * @covers ::purchase_data
	 */
	public function test_purchase_data_passes_for_valid_data() {
		$purchase_data = array(
			'price'      => 99.99,
			'user_email' => 'test@example.com',
		);

		Validation::purchase_data( $purchase_data );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::purchase_data
	 */
	public function test_purchase_data_throws_for_empty_data() {
		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::purchase_data( array() );
	}

	/**
	 * @covers ::purchase_data
	 */
	public function test_purchase_data_throws_for_null() {
		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::purchase_data( null );
	}

	/**
	 * @covers ::intent_exists
	 */
	public function test_intent_exists_passes_for_array_with_id() {
		$intent = array( 'id' => 'pi_test123' );

		Validation::intent_exists( $intent );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_exists
	 */
	public function test_intent_exists_passes_for_object_with_id() {
		$intent     = new \stdClass();
		$intent->id = 'pi_test123';

		Validation::intent_exists( $intent );
		// Intentional pointless assertion to satisfy PHPUnit.
		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_exists
	 */
	public function test_intent_exists_throws_for_empty_array() {
		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_exists( array() );
	}

	/**
	 * @covers ::intent_exists
	 */
	public function test_intent_exists_throws_for_array_without_id() {
		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_exists( array( 'object' => 'payment_intent' ) );
	}

	/**
	 * @covers ::intent_exists
	 */
	public function test_intent_exists_throws_for_object_without_id() {
		$intent         = new \stdClass();
		$intent->object = 'payment_intent';

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_exists( $intent );
	}

	/**
	 * @covers ::intent_unsettled
	 * @dataProvider settled_status_provider
	 *
	 * @param string $status The status of the order that settled the intent.
	 */
	public function test_intent_unsettled_throws_for_an_intent_another_order_settled( $status ) {
		$this->add_order_for_intent( 'pi_test_settled', $status );

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_unsettled( $this->get_intent_for_orders() );
	}

	/**
	 * A preapproved order is charged later with a new intent that names it in its metadata.
	 *
	 * @covers ::intent_unsettled
	 * @dataProvider settled_status_provider
	 *
	 * @param string $status The status of the order that settled the intent.
	 */
	public function test_intent_unsettled_throws_for_an_order_created_before_the_intent_that_names_it( $status ) {
		$preapproved_order_id = $this->add_order_for_intent( 'pi_test_settled', $status, gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_unsettled( $this->get_intent_naming_order( $preapproved_order_id ) );
	}

	/**
	 * @covers ::intent_unsettled
	 */
	public function test_intent_unsettled_passes_for_the_order_created_before_the_intent_that_names_it() {
		$preapproved_order_id = $this->add_order_for_intent( 'pi_test_settled', 'complete', gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );

		Validation::intent_unsettled( $this->get_intent_naming_order( $preapproved_order_id ), $preapproved_order_id );

		$this->assertTrue( true );
	}

	/**
	 * @covers ::intent_unsettled
	 */
	public function test_intent_unsettled_throws_when_the_settled_order_is_not_the_given_order() {
		$this->add_order_for_intent( 'pi_test_settled', 'complete' );
		$pending_order_id = $this->add_order_for_intent( 'pi_test_settled', 'pending' );

		$this->expectException( \EDD_Stripe_Gateway_Exception::class );
		Validation::intent_unsettled( $this->get_intent_for_orders(), $pending_order_id );
	}

	/**
	 * @covers ::intent_unsettled
	 */
	public function test_intent_unsettled_passes_for_the_order_that_settled_the_intent() {
		$completed_order_id = $this->add_order_for_intent( 'pi_test_settled', 'complete' );

		Validation::intent_unsettled( $this->get_intent_for_orders(), $completed_order_id );

		$this->assertTrue( true );
	}

	/**
	 * A checkout abandoned before completion leaves a pending order on the intent, which settles nothing.
	 *
	 * @covers ::intent_unsettled
	 */
	public function test_intent_unsettled_passes_for_an_intent_carried_only_by_a_pending_order() {
		$pending_order_id = $this->add_order_for_intent( 'pi_test_settled', 'pending' );

		Validation::intent_unsettled( $this->get_intent_for_orders() );

		$this->assertTrue( true );
	}

	/**
	 * A paid intent replayed against an inflated cart must be caught by comparing against
	 * the live order total, not the creation-time metadata total. If the metadata total
	 * ever wins again while the order total is positive, this reopens
	 * easy-digital-downloads-pro#2287.
	 *
	 * @covers ::get_expected_price
	 */
	public function test_get_expected_price_prefers_positive_order_total_over_metadata() {
		$order_id = edd_add_order(
			array(
				'status'   => 'complete',
				'currency' => 'USD',
				'gateway'  => 'stripe',
				'subtotal' => 99.99,
				'total'    => 99.99,
			)
		);

		$intent           = new \stdClass();
		$intent->metadata = (object) array(
			'edd_payment_id'    => $order_id,
			'edd_payment_total' => '40.68',
		);

		$this->assertEquals( 99.99, Validation::get_expected_price( $intent ) );
	}

	/**
	 * A free-trial order total is zeroed after the intent is created, so the expected
	 * price must fall back to the immutable creation-time metadata total. Without that
	 * fallback the live order total (0) is compared against the fixed intent amount and
	 * the completion check throws. See easy-digital-downloads-pro#2673.
	 *
	 * @covers ::get_expected_price
	 * @covers ::intent_amount
	 */
	public function test_intent_amount_does_not_throw_for_zeroed_order_with_metadata_total() {
		$order_id = edd_add_order(
			array(
				'status'   => 'pending',
				'currency' => 'USD',
				'gateway'  => 'stripe',
				'subtotal' => 0,
				'total'    => 0,
			)
		);

		$intent           = new \stdClass();
		$intent->object   = 'payment_intent';
		$intent->amount   = 4068;
		$intent->id       = 'pi_test_trial_zeroed';
		$intent->metadata = (object) array(
			'edd_payment_id'    => $order_id,
			'edd_payment_total' => '40.68',
		);

		$expected_price = Validation::get_expected_price( $intent );

		$this->assertEquals( 40.68, $expected_price );

		// Should not throw.
		Validation::intent_amount( $intent, $expected_price );
	}

	/**
	 * Intents created before the fix carry no metadata total, so the expected price
	 * falls back to the live order total.
	 *
	 * @covers ::get_expected_price
	 */
	public function test_get_expected_price_falls_back_to_order_total_without_metadata_total() {
		$order_id = edd_add_order(
			array(
				'status'   => 'complete',
				'currency' => 'USD',
				'gateway'  => 'stripe',
				'subtotal' => 25.00,
				'total'    => 25.00,
			)
		);

		$intent           = new \stdClass();
		$intent->metadata = (object) array(
			'edd_payment_id' => $order_id,
		);

		$this->assertEquals( 25.00, Validation::get_expected_price( $intent ) );
	}

	/**
	 * Gets the test intent, created before any order that carries it.
	 *
	 * @return \stdClass
	 */
	private function get_intent_for_orders() {
		$intent          = new \stdClass();
		$intent->id      = 'pi_test_settled';
		$intent->object  = 'payment_intent';
		$intent->created = time() - HOUR_IN_SECONDS;

		return $intent;
	}

	/**
	 * Gets the test intent, created now and naming an order in its metadata.
	 *
	 * @param int $order_id The order the intent's metadata names.
	 * @return \stdClass
	 */
	private function get_intent_naming_order( $order_id ) {
		$intent           = $this->get_intent_for_orders();
		$intent->created  = time();
		$intent->metadata = (object) array(
			'edd_payment_id' => $order_id,
		);

		return $intent;
	}

	/**
	 * Puts only the downloads in the cart, in order, and gets the purchase data checkout builds from it.
	 *
	 * @param \WP_Post ...$downloads The downloads.
	 * @return array
	 */
	private function get_purchase_data_for( ...$downloads ) {
		edd_empty_cart();
		foreach ( $downloads as $download ) {
			edd_add_to_cart( $download->ID );
		}

		return array(
			'user_email'   => 'setup-intent@example.com',
			'user_info'    => array(
				'id'    => 0,
				'email' => 'setup-intent@example.com',
			),
			'cart_details' => edd_get_cart_content_details(),
		);
	}

	/**
	 * Logs in a buyer who has taken one trial and gets the purchase data for the cart.
	 *
	 * @param \WP_Post $taken_trial_download The download whose trial the buyer has taken.
	 * @param \WP_Post ...$downloads         The downloads to put in the cart, in order.
	 * @return array
	 */
	private function get_logged_in_purchase_data_for_trialed( $taken_trial_download, ...$downloads ) {
		$user_id = self::factory()->user->create( array( 'user_email' => 'setup-intent@example.com' ) );
		$this->add_trialed_customer( 'setup-intent@example.com', $taken_trial_download->ID, $user_id );
		edd_update_option( 'recurring_one_time_trials', true );
		wp_set_current_user( $user_id );

		$purchase_data                    = $this->get_purchase_data_for( ...$downloads );
		$purchase_data['user_info']['id'] = $user_id;

		return $purchase_data;
	}

	/**
	 * Adds a customer who has already taken the download's free trial.
	 *
	 * @param string $email       The customer email.
	 * @param int    $download_id The download ID.
	 * @param int    $user_id     The customer's user ID.
	 */
	private function add_trialed_customer( $email, $download_id, $user_id = 0 ) {
		$customer_id = edd_add_customer(
			array(
				'email'   => $email,
				'user_id' => $user_id,
			)
		);
		edd_add_customer_meta( $customer_id, 'edd_recurring_trials', $download_id );
	}

	/**
	 * Asserts a validator refuses a SetupIntent with the SetupIntent refusal.
	 *
	 * @param callable $validate Receives the SetupIntent and runs the validator.
	 */
	private function assert_setup_intent_refused( callable $validate ) {
		$intent         = new \stdClass();
		$intent->object = 'setup_intent';
		$intent->id     = 'seti_test_charged_now';

		try {
			$validate( $intent );
			$this->fail( 'The validator accepted a SetupIntent it should refuse.' );
		} catch ( \EDD_Stripe_Gateway_Exception $e ) {
			$this->assertSame( 'SetupIntent seti_test_charged_now cannot build an order for a purchase charged at checkout.', $e->getLogMessage() );
		}
	}
}
