<?php
/**
 * Tests for rendering the CAPTCHA on checkout forms.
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
 * Tests that every checkout form renders the CAPTCHA input.
 *
 * @group edd_captcha
 * @group edd_pro
 */
class CheckoutRender extends EDD_UnitTestCase {

	use ConfiguresTurnstile;

	private const INPUT = 'name="edd-blocks-recaptcha"';

	public function set_up() {
		parent::set_up();

		$this->configure_turnstile();
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		wp_dequeue_script( 'edd-captcha' );
		edd_empty_cart();
		$this->reset_turnstile();

		parent::tear_down();
	}

	public function test_checkout_form_bottom_renders_captcha_input_when_enabled() {
		ob_start();
		do_action( 'edd_checkout_form_bottom' );
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
	}

	public function test_captcha_input_renders_after_other_checkout_form_bottom_output() {
		$other_output = function () {
			echo '<span id="other-bottom-output"></span>';
		};
		add_action( 'edd_checkout_form_bottom', $other_output );

		ob_start();
		do_action( 'edd_checkout_form_bottom' );
		$output = ob_get_clean();

		$this->assertGreaterThan( strpos( $output, 'other-bottom-output' ), strpos( $output, self::INPUT ) );
	}

	public function test_checkout_form_bottom_skips_captcha_input_when_disabled() {
		edd_update_option( 'recaptcha_checkout', '' );

		ob_start();
		do_action( 'edd_checkout_form_bottom' );
		$output = ob_get_clean();

		$this->assertStringNotContainsString( self::INPUT, $output );
	}

	public function test_shortcode_checkout_form_renders_captcha_input() {
		$download = EDD_Helper_Download::create_simple_download();
		edd_add_to_cart( $download->ID );

		$output = edd_checkout_form();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
		$this->assertMatchesRegularExpression( '/<form id="edd_purchase_form".*' . preg_quote( self::INPUT, '/' ) . '.*<\/form>/s', $output );
	}

	public function test_captcha_script_is_registered_on_enqueue_scripts() {
		wp_deregister_script( 'edd-captcha' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertTrue( wp_script_is( 'edd-captcha', 'registered' ) );
	}

	public function test_checkout_form_bottom_enqueues_captcha_script() {
		do_action( 'wp_enqueue_scripts' );

		ob_start();
		do_action( 'edd_checkout_form_bottom' );
		ob_end_clean();

		$this->assertTrue( wp_script_is( 'edd-captcha', 'enqueued' ) );
	}

	public function test_registration_form_renders_captcha_input_once() {
		ob_start();
		do_action( 'edd_register_form_fields_after' );
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
	}

	public function test_lost_password_form_renders_captcha_input_once() {
		ob_start();
		do_action( 'edd_lost_password_fields_after' );
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
	}

	public function test_register_shortcode_form_renders_captcha_input_once() {
		ob_start();
		do_action( 'edd_register_form_fields_top' );
		do_action( 'edd_register_form_fields_after' );
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
	}

	public function test_captcha_input_is_a_hidden_field() {
		ob_start();
		do_action( 'edd_lost_password_fields_after' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'type="hidden"', $output );
	}

	public function test_captcha_input_is_not_required() {
		ob_start();
		do_action( 'edd_lost_password_fields_after' );
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'required', $output );
	}

	public function test_captcha_script_is_registered_from_the_build_directory() {
		wp_deregister_script( 'edd-captcha' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertSame( edd_get_assets_url( 'js/frontend/' ) . 'captcha.js', wp_scripts()->registered['edd-captcha']->src );
	}

	public function test_captcha_script_depends_on_jquery() {
		wp_deregister_script( 'edd-captcha' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertContains( 'jquery', wp_scripts()->registered['edd-captcha']->deps );
	}

	public function test_captcha_script_loads_in_footer_when_scripts_load_in_header() {
		add_filter( 'edd_load_scripts_in_footer', '__return_false' );
		wp_deregister_script( 'edd-captcha' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertSame( 1, wp_scripts()->get_data( 'edd-captcha', 'group' ) );
	}

	public function test_captcha_provider_handler_loads_in_footer_when_scripts_load_in_header() {
		add_filter( 'edd_load_scripts_in_footer', '__return_false' );
		wp_deregister_script( 'edd-captcha-turnstile' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertSame( 1, wp_scripts()->get_data( 'edd-captcha-turnstile', 'group' ) );
	}

	public function test_deprecated_register_script_is_not_hooked_on_enqueue_scripts() {
		$this->assertFalse( has_action( 'wp_enqueue_scripts', 'EDD\Blocks\Recaptcha\register_script' ) );
	}

	public function test_deprecated_initialize_is_not_hooked_on_registration_form() {
		$this->assertFalse( has_action( 'edd_register_form_fields_after', 'EDD\Blocks\Recaptcha\initialize' ) );
	}

	public function test_deprecated_initialize_is_not_hooked_on_lost_password_form() {
		$this->assertFalse( has_action( 'edd_lost_password_fields_after', 'EDD\Blocks\Recaptcha\initialize' ) );
	}

	public function test_deprecated_initialize_renders_captcha_input() {
		$this->setExpectedDeprecated( 'EDD\Blocks\Recaptcha\initialize' );

		ob_start();
		\EDD\Blocks\Recaptcha\initialize();
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
	}

	public function test_deprecated_do_inputs_prints_only_captcha_input() {
		$this->setExpectedDeprecated( 'EDD\Blocks\Recaptcha\do_inputs' );

		ob_start();
		\EDD\Blocks\Recaptcha\do_inputs();
		$output = ob_get_clean();

		$this->assertSame( 1, substr_count( $output, self::INPUT ) );
		$this->assertFalse( wp_script_is( 'edd-captcha', 'enqueued' ) );
	}

	public function test_deprecated_enqueue_enqueues_captcha_script() {
		$this->setExpectedDeprecated( 'EDD\Blocks\Recaptcha\enqueue' );
		do_action( 'wp_enqueue_scripts' );

		\EDD\Blocks\Recaptcha\enqueue();

		$this->assertTrue( wp_script_is( 'edd-captcha', 'enqueued' ) );
	}
}
