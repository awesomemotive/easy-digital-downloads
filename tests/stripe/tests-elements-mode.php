<?php
/**
 * Tests for the Stripe elements mode a request resolves to.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Actions\Router;
use EDD\Gateways\Stripe\ElementsMode as Elements_Mode;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Elements mode tests.
 *
 * @group edd_stripe
 */
class ElementsMode extends EDD_UnitTestCase {

	/**
	 * Settings global as it stood before the test ran.
	 *
	 * @var array
	 */
	private $original_options;

	/**
	 * The request keys a test sets, with their values before it ran.
	 *
	 * @var array
	 */
	private $original_request = array();

	public function set_up(): void {
		parent::set_up();

		global $edd_options;

		$this->original_options = $edd_options;

		$request_keys = array(
			'_POST'    => array( 'elements_mode', 'action', Router::FRONTEND_PARAM, Router::ADMIN_PARAM ),
			'_REQUEST' => array( 'elements_mode', 'action' ),
			'_GET'     => array( 'action', 'subscription_id', Router::FRONTEND_PARAM, Router::ADMIN_PARAM ),
			'_SERVER'  => array( 'REQUEST_METHOD' ),
		);
		foreach ( $request_keys as $superglobal => $keys ) {
			foreach ( $keys as $key ) {
				$this->original_request[ $superglobal ][ $key ] = $GLOBALS[ $superglobal ][ $key ] ?? null;
			}
		}

		edd_update_option( 'stripe_elements_mode', 'payment-elements' );
	}

	public function tear_down(): void {
		global $edd_options;

		foreach ( $this->original_request as $superglobal => $keys ) {
			foreach ( $keys as $key => $value ) {
				if ( is_null( $value ) ) {
					unset( $GLOBALS[ $superglobal ][ $key ] );
				} else {
					$GLOBALS[ $superglobal ][ $key ] = $value;
				}
			}
		}

		$edd_options = $this->original_options;

		parent::tear_down();
	}

	/**
	 * @dataProvider checkout_action_provider
	 */
	public function test_card_elements_flag_leaves_a_payment_elements_store_on_payment_elements_for_checkout( $action ) {
		$this->assertSame( 'payment-elements', edds_get_elements_mode() );

		$this->post_card_elements_flag( $action );

		$this->assertSame( 'payment-elements', edds_get_elements_mode() );
	}

	/**
	 * @dataProvider intent_action_provider
	 */
	public function test_card_elements_flag_leaves_a_payment_elements_store_on_payment_elements_for_intents_without_legacy_recurring( $action ) {
		$this->assertFalse( $this->call_private( 'has_legacy_update_form' ) );
		add_filter( 'wp_doing_ajax', '__return_true' );

		$this->post_card_elements_flag( $action );

		$this->assertSame( 'payment-elements', edds_get_elements_mode() );
	}

	public function test_store_using_its_own_keys_stays_on_card_elements() {
		edd_update_option( 'test_secret_key', 'sk_test_own_keys' );
		edd_update_option( 'live_secret_key', 'sk_live_own_keys' );
		$this->assertTrue( edds_stripe_connect_can_manage_keys() );

		$this->post_card_elements_flag( 'edds_create_payment' );

		$this->assertSame( 'card-elements', edds_get_elements_mode() );
	}

	public function test_card_elements_setting_stays_on_card_elements() {
		edd_update_option( 'stripe_elements_mode', 'card-elements' );
		$this->post_card_elements_flag( 'edds_create_payment' );

		$this->assertSame( 'card-elements', edds_get_elements_mode() );
	}

	/**
	 * @dataProvider intent_action_provider
	 */
	public function test_legacy_recurring_flagged_intent_request_resolves_to_card_elements( $action ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->post_card_elements_flag( $action );

		$this->assertSame( 'card-elements', $this->call_private( 'resolve', 'payment-elements', true ) );
	}

	public function test_legacy_recurring_update_form_page_view_resolves_to_card_elements_without_split_fields() {
		$this->request_update_form( 'GET', '23' );

		$this->assertSame( 'card-elements', $this->call_private( 'resolve', 'payment-elements', true ) );
		$this->assertSame( 10, has_filter( 'edd_get_option_stripe_split_payment_fields', '__return_false' ) );
	}

	public function test_legacy_recurring_card_elements_store_update_form_page_view_keeps_split_fields() {
		$this->request_update_form( 'GET', '23' );

		$this->assertSame( 'card-elements', $this->call_private( 'resolve', 'card-elements', true ) );
		$this->assertFalse( has_filter( 'edd_get_option_stripe_split_payment_fields', '__return_false' ) );
	}

	/**
	 * @dataProvider checkout_action_provider
	 */
	public function test_legacy_recurring_flagged_checkout_request_resolves_to_store_mode( $action ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->post_card_elements_flag( $action );

		$this->assertSame( 'payment-elements', $this->call_private( 'resolve', 'payment-elements', true ) );
		$this->assertFalse( has_filter( 'edd_get_option_stripe_split_payment_fields', '__return_false' ) );
	}

	/**
	 * @dataProvider update_form_non_page_view_provider
	 */
	public function test_legacy_recurring_update_form_non_page_view_resolves_to_store_mode( $method, $is_ajax ) {
		if ( $is_ajax ) {
			add_filter( 'wp_doing_ajax', '__return_true' );
		}
		$this->request_update_form( $method, '23' );

		$this->assertSame( 'payment-elements', $this->call_private( 'resolve', 'payment-elements', true ) );
		$this->assertFalse( has_filter( 'edd_get_option_stripe_split_payment_fields', '__return_false' ) );
	}

	/**
	 * @dataProvider intent_action_provider
	 */
	public function test_legacy_update_form_intent_request_accepts_flagged_intent_ajax_request( $action ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->post_card_elements_flag( $action );

		$this->assertTrue( $this->call_private( 'is_legacy_update_form_intent_request' ) );
	}

	/**
	 * @dataProvider checkout_action_provider
	 */
	public function test_legacy_update_form_intent_request_rejects_checkout_actions( $action ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->post_card_elements_flag( $action );

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_intent_request' ) );
	}

	public function test_legacy_update_form_intent_request_rejects_intent_posting_payment_elements() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_POST['elements_mode'] = 'payment-elements';
		$_POST['action']        = 'edds_get_intent';

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_intent_request' ) );
	}

	public function test_legacy_update_form_intent_request_rejects_non_ajax_request() {
		$this->post_card_elements_flag( 'edds_get_intent' );

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_intent_request' ) );
	}

	/**
	 * @dataProvider router_key_provider
	 */
	public function test_legacy_update_form_intent_request_rejects_request_with_router_action( $superglobal, $param ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->post_card_elements_flag( 'edds_get_intent' );
		$GLOBALS[ $superglobal ][ $param ] = 'purchase';

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_intent_request' ) );
	}

	public function test_legacy_update_form_page_view_accepts_update_form_get() {
		$this->request_update_form( 'GET', '23' );

		$this->assertTrue( $this->call_private( 'is_legacy_update_form_page_view' ) );
	}

	public function test_legacy_update_form_page_view_rejects_post() {
		$this->request_update_form( 'POST', '23' );

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_page_view' ) );
	}

	public function test_legacy_update_form_page_view_rejects_ajax() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->request_update_form( 'GET', '23' );

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_page_view' ) );
	}

	public function test_legacy_update_form_page_view_rejects_non_numeric_subscription_id() {
		$this->request_update_form( 'GET', 'abc' );

		$this->assertFalse( $this->call_private( 'is_legacy_update_form_page_view' ) );
	}

	public function checkout_action_provider() {
		return array(
			'create payment'   => array( 'edds_create_payment' ),
			'complete payment' => array( 'edds_complete_payment' ),
			'no action'        => array( null ),
		);
	}

	public function intent_action_provider() {
		return array(
			'get intent'     => array( 'edds_get_intent' ),
			'confirm intent' => array( 'edds_confirm_intent' ),
			'capture intent' => array( 'edds_capture_intent' ),
			'update intent'  => array( 'edds_update_intent' ),
		);
	}

	public function update_form_non_page_view_provider() {
		return array(
			'POST'     => array( 'POST', false ),
			'AJAX GET' => array( 'GET', true ),
		);
	}

	public function router_key_provider() {
		return array(
			'edd_action in POST' => array( '_POST', Router::FRONTEND_PARAM ),
			'edd_action in GET'  => array( '_GET', Router::FRONTEND_PARAM ),
			'edd-action in POST' => array( '_POST', Router::ADMIN_PARAM ),
			'edd-action in GET'  => array( '_GET', Router::ADMIN_PARAM ),
		);
	}

	/**
	 * Calls one of the elements mode's private static methods.
	 *
	 * @param string $method  The method name.
	 * @param mixed  ...$args The method's arguments.
	 * @return mixed
	 */
	private function call_private( $method, ...$args ) {
		$reflection = new \ReflectionMethod( Elements_Mode::class, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( null, $args );
	}

	/**
	 * Sets up a request for the legacy update form's URL.
	 *
	 * @param string $method          The HTTP method.
	 * @param string $subscription_id The subscription ID in the query string.
	 */
	private function request_update_form( $method, $subscription_id ) {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_GET['action']            = 'update';
		$_GET['subscription_id']   = $subscription_id;
	}

	/**
	 * Posts the card elements flag the card elements intents module sends, with an AJAX action.
	 *
	 * @param string|null $action The AJAX action, or null for none.
	 */
	private function post_card_elements_flag( $action ) {
		$_POST['elements_mode']    = 'card-elements';
		$_REQUEST['elements_mode'] = 'card-elements';

		if ( $action ) {
			$_POST['action']    = $action;
			$_REQUEST['action'] = $action;
		}
	}
}
