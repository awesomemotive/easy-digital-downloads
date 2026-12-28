<?php
/**
 * Tests for Buy Now availability while the checkout CAPTCHA applies.
 *
 * @package     EDD\Tests\Captcha
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Captcha;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\Helpers\EDD_Helper_Download;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests purchase buttons outside the checkout form while the checkout CAPTCHA applies.
 *
 * @group edd_captcha
 * @group edd_pro
 */
class BuyNow extends EDD_UnitTestCase {

	use ConfiguresTurnstile;

	private const GATEWAY_REACHED = 'The purchase reached the gateway.';

	/**
	 * The original values of the options the tests change, null when unset.
	 *
	 * @var array
	 */
	private $original_options = array();

	/**
	 * The original posted gateway in the request, or null when it was unset.
	 *
	 * @var string|null
	 */
	private $original_requested_gateway;

	/**
	 * The original posted button behavior, or null when it was unset.
	 *
	 * @var string|null
	 */
	private $original_posted_button_behavior;

	/**
	 * The callback hooked on the PayPal gateway action, if any.
	 *
	 * @var callable|null
	 */
	private $gateway_spy;

	/**
	 * Number of times the purchase reached the PayPal gateway.
	 *
	 * @var int
	 */
	private $gateway_requests = 0;

	public function set_up() {
		parent::set_up();

		foreach ( array( 'gateways', 'enable_taxes', 'logged_in_only', 'stripe_elements_mode', 'stripe_prb' ) as $option ) {
			$this->original_options[ $option ] = edd_get_option( $option, null );
		}
		$this->original_requested_gateway      = $_REQUEST['edd-gateway'] ?? null;
		$this->original_posted_button_behavior = $_POST['_edd_button_behavior'] ?? null;

		edd_update_option( 'gateways', array( 'stripe' => 1 ) );
		edd_delete_option( 'enable_taxes' );
		edd_delete_option( 'logged_in_only' );

		$this->configure_turnstile();
		wp_set_current_user( 0 );
		edd_empty_cart();
	}

	public function tear_down() {
		edd_empty_cart();
		edd_set_purchase_session( null );

		if ( is_null( $this->original_requested_gateway ) ) {
			unset( $_REQUEST['edd-gateway'] );
		} else {
			$_REQUEST['edd-gateway'] = $this->original_requested_gateway;
		}

		if ( is_null( $this->original_posted_button_behavior ) ) {
			unset( $_POST['_edd_button_behavior'] );
		} else {
			$_POST['_edd_button_behavior'] = $this->original_posted_button_behavior;
		}

		wp_set_current_user( 0 );

		$this->reset_turnstile();

		foreach ( $this->original_options as $option => $value ) {
			if ( is_null( $value ) ) {
				edd_delete_option( $option );
			} else {
				edd_update_option( $option, $value );
			}
		}

		parent::tear_down();
	}

	public function test_buy_now_is_disabled_when_checkout_captcha_applies() {
		$this->assertFalse( edds_buy_now_is_enabled() );
	}

	public function test_buy_now_is_enabled_when_checkout_captcha_is_never_required() {
		edd_update_option( 'recaptcha_checkout', '' );

		$this->assertTrue( edds_buy_now_is_enabled() );
	}

	public function test_shop_does_not_support_buy_now_when_checkout_captcha_applies() {
		$this->assertFalse( edd_shop_supports_buy_now() );
	}

	public function test_shop_supports_buy_now_when_checkout_captcha_is_never_required() {
		edd_update_option( 'recaptcha_checkout', '' );

		$this->assertTrue( edd_shop_supports_buy_now() );
	}

	public function test_paypal_buy_now_is_disabled_when_checkout_captcha_applies() {
		edd_update_option( 'gateways', array( 'paypal_commerce' => 1 ) );

		$this->assertFalse( \EDD\Gateways\PayPal\is_buy_now_enabled() );
	}

	public function test_paypal_buy_now_is_enabled_when_checkout_captcha_is_never_required() {
		edd_update_option( 'gateways', array( 'paypal_commerce' => 1 ) );
		edd_update_option( 'recaptcha_checkout', '' );

		$this->assertTrue( \EDD\Gateways\PayPal\is_buy_now_enabled() );
	}

	public function test_straight_to_gateway_purchase_does_not_reach_gateway_when_checkout_captcha_applies() {
		$download = $this->set_up_straight_to_gateway_purchase();

		edd_process_straight_to_gateway( array( 'download_id' => $download->ID ) );

		$this->assertSame( 0, $this->gateway_requests );
	}

	public function test_straight_to_gateway_purchase_reaches_gateway_when_checkout_captcha_is_never_required() {
		$download = $this->set_up_straight_to_gateway_purchase();
		edd_update_option( 'recaptcha_checkout', '' );

		try {
			edd_process_straight_to_gateway( array( 'download_id' => $download->ID ) );
			$this->fail( 'The purchase did not reach the gateway.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( self::GATEWAY_REACHED, $e->getMessage() );
		}

		$this->assertSame( 1, $this->gateway_requests );
	}

	public function test_straight_to_gateway_purchase_adds_download_to_cart_when_checkout_captcha_applies() {
		$download = $this->set_up_straight_to_gateway_purchase();

		edd_process_straight_to_gateway( array( 'download_id' => $download->ID ) );

		$this->assertTrue( edd_item_in_cart( $download->ID ) );
	}

	public function test_straight_to_gateway_purchase_adds_download_to_cart_when_taxes_apply() {
		$download = $this->set_up_straight_to_gateway_purchase();
		edd_update_option( 'recaptcha_checkout', '' );
		edd_update_option( 'enable_taxes', true );

		edd_process_straight_to_gateway( array( 'download_id' => $download->ID ) );

		$this->assertTrue( edd_item_in_cart( $download->ID ) );
		$this->assertSame( 0, $this->gateway_requests );
	}

	public function test_straight_to_gateway_purchase_keeps_one_cart_entry_when_download_is_already_in_cart() {
		$download = $this->set_up_straight_to_gateway_purchase();
		edd_add_to_cart( $download->ID );

		edd_process_straight_to_gateway( array( 'download_id' => $download->ID ) );

		$this->assertCount( 1, edd_get_cart_contents() );
	}

	public function test_download_save_keeps_button_behavior_when_field_is_not_posted() {
		$download_id = $this->set_up_download_save();

		edd_download_meta_box_fields_save( $download_id, get_post( $download_id ) );

		$this->assertSame( 'direct', get_post_meta( $download_id, '_edd_button_behavior', true ) );
	}

	public function test_download_save_updates_button_behavior_when_field_is_posted() {
		$download_id                   = $this->set_up_download_save();
		$_POST['_edd_button_behavior'] = 'add_to_cart';

		edd_download_meta_box_fields_save( $download_id, get_post( $download_id ) );

		$this->assertSame( 'add_to_cart', get_post_meta( $download_id, '_edd_button_behavior', true ) );
	}

	public function test_payment_request_is_disabled_on_product_pages_when_checkout_captcha_applies() {
		$this->enable_payment_request();

		$this->assertFalse( edds_prb_is_enabled( 'single' ) );
	}

	public function test_payment_request_stays_enabled_on_checkout_when_checkout_captcha_applies() {
		$this->enable_payment_request();

		$this->assertTrue( edds_prb_is_enabled( 'checkout' ) );
	}

	public function test_payment_request_is_enabled_on_product_pages_when_checkout_captcha_is_never_required() {
		$this->enable_payment_request();
		edd_update_option( 'recaptcha_checkout', '' );

		$this->assertTrue( edds_prb_is_enabled( 'single' ) );
	}

	/**
	 * Makes PayPal the only gateway and stops the purchase where it reaches the gateway.
	 *
	 * @since 3.7.4
	 *
	 * @return \EDD_Download The download to purchase.
	 */
	private function set_up_straight_to_gateway_purchase() {
		edd_update_option( 'gateways', array( 'paypal_commerce' => 1 ) );

		$this->gateway_spy = function () {
			++$this->gateway_requests;
			throw new \RuntimeException( self::GATEWAY_REACHED );
		};
		add_action( 'edd_gateway_paypal_commerce', $this->gateway_spy, -1 );

		return EDD_Helper_Download::create_simple_download();
	}

	/**
	 * Creates a Buy Now download and a user who can edit it.
	 *
	 * @since 3.7.4
	 *
	 * @return int The download ID.
	 */
	private function set_up_download_save(): int {
		// The metabox file is only loaded in the admin.
		require_once EDD_PLUGIN_DIR . 'includes/admin/downloads/metabox.php';

		$editor_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor    = new \WP_User( $editor_id );
		foreach ( array( 'edit_product', 'edit_products', 'edit_others_products', 'edit_published_products' ) as $cap ) {
			$editor->add_cap( $cap );
		}
		wp_set_current_user( $editor_id );

		$download = EDD_Helper_Download::create_simple_download();
		update_post_meta( $download->ID, '_edd_button_behavior', 'direct' );

		return $download->ID;
	}

	/**
	 * Enables the Stripe Payment Request button on product pages and checkout.
	 *
	 * @since 3.7.4
	 */
	private function enable_payment_request(): void {
		// Stripe loads this file only when card elements are active at boot.
		require_once EDDS_PLUGIN_DIR . '/includes/payment-methods/payment-request/functions.php';

		edd_update_option( 'stripe_elements_mode', 'card-elements' );
		edd_update_option(
			'stripe_prb',
			array(
				'single'   => 1,
				'checkout' => 1,
			)
		);
	}
}
