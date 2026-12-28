<?php
/**
 * Tests for the Lite PDF receipt setting in the email editor.
 *
 * @package     EDD\Tests\Invoices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Invoices;

use EDD\Invoices\Admin\Settings;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * @covers \EDD\Invoices\Admin\Settings
 */
class PDFReceiptSettings extends EDD_UnitTestCase {

	/**
	 * The settings subscriber under test.
	 *
	 * @var Settings
	 */
	private $settings;

	public function set_up() {
		parent::set_up();

		$this->settings = new Settings();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		edd_delete_option( 'edd-invoices-attach-pdf' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_saving_the_order_receipt_with_the_toggle_on_enables_the_setting() {
		$this->settings->save_pdf_setting( $this->get_posted_data( array( 'edd-invoices-attach-pdf' => '1' ) ) );

		$this->assertTrue( (bool) edd_get_option( 'edd-invoices-attach-pdf' ) );
	}

	public function test_saving_the_order_receipt_with_the_toggle_off_disables_the_setting() {
		edd_update_option( 'edd-invoices-attach-pdf', true );

		$this->settings->save_pdf_setting( $this->get_posted_data() );

		$this->assertFalse( edd_get_option( 'edd-invoices-attach-pdf', false ) );
	}

	/**
	 * Every email editor posts to the same handler; only the order receipt owns this toggle.
	 */
	public function test_saving_another_email_leaves_the_setting_alone() {
		edd_update_option( 'edd-invoices-attach-pdf', true );

		$this->settings->save_pdf_setting( $this->get_posted_data( array( 'email_id' => 'admin_order_notice' ) ) );

		$this->assertTrue( (bool) edd_get_option( 'edd-invoices-attach-pdf' ) );
	}

	public function test_saving_with_a_mismatched_nonce_is_rejected() {
		$this->settings->save_pdf_setting(
			$this->get_posted_data(
				array(
					'edd-invoices-attach-pdf' => '1',
					'edd_save_email_nonce'    => wp_create_nonce( 'some_other_action' ),
				)
			)
		);

		$this->assertFalse( edd_get_option( 'edd-invoices-attach-pdf', false ) );
	}

	public function test_saving_requires_the_manage_shop_settings_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->settings->save_pdf_setting( $this->get_posted_data( array( 'edd-invoices-attach-pdf' => '1' ) ) );

		$this->assertFalse( edd_get_option( 'edd-invoices-attach-pdf', false ) );
	}

	public function test_toggle_renders_only_in_the_order_receipt_editor() {
		$this->assertStringContainsString( 'edd-invoices-attach-pdf', $this->render_field_for( 'order_receipt' ) );
		$this->assertSame( '', $this->render_field_for( 'admin_order_notice' ) );
	}

	/**
	 * The visible "PDF Receipt" label must point at the toggle so it names the control.
	 */
	public function test_field_label_targets_the_toggle_input() {
		$html = $this->render_field_for( 'order_receipt' );

		$this->assertStringContainsString( '<label for="edd-invoices-attach-pdf" class="edd-form-group__label">', $html );
		$this->assertStringContainsString( 'id="edd-invoices-attach-pdf"', $html );
	}

	/**
	 * Builds the data the email editor posts for the order receipt.
	 *
	 * @param array $overrides Values to change.
	 * @return array
	 */
	private function get_posted_data( $overrides = array() ) {
		return array_merge(
			array(
				'email_id'             => 'order_receipt',
				'edd_save_email_nonce' => wp_create_nonce( 'edd_save_email' ),
			),
			$overrides
		);
	}

	/**
	 * Renders the setting field for an email.
	 *
	 * @param string $email_id The email ID.
	 * @return string
	 */
	private function render_field_for( $email_id ) {
		ob_start();
		$this->settings->render_pdf_field( (object) array( 'email_id' => $email_id ) );

		return ob_get_clean();
	}
}
