<?php
/**
 * Dashboard Sales Summary widget escaping tests.
 *
 * The widget's "Recent Orders" list must show each customer's stored name as text. New names
 * are sanitized on the way in, so the markup fixture here is written straight to the column to
 * stand in for a row stored before that input sanitization.
 *
 * @package     EDD\Tests\Ajax
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Ajax;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\Ajax_UnitTestCase;

/**
 * Dashboard Sales Summary widget escaping tests.
 *
 * @since 3.7.4
 * @group edd_reports
 */
class DashboardSalesWidgetEscaping extends Ajax_UnitTestCase {

	/**
	 * A name holding markup, as a row stored before name sanitization could.
	 *
	 * @var string
	 */
	const NAME_WITH_MARKUP = '< a href=#>Wren';

	/**
	 * A legitimate name carrying characters `esc_html()` encodes.
	 *
	 * @var string
	 */
	const LEGITIMATE_NAME = "Jos\xc3\xa9 O'Brien & Sons";

	public function set_up() {
		parent::set_up();

		require_once EDD_PLUGIN_DIR . 'includes/admin/dashboard-widgets.php';

		// The file's own add_action() only runs on first load, and _restore_hooks() strips it
		// after the first test, so the AJAX handler is re-registered per test here.
		add_action( 'wp_ajax_edd_load_dashboard_widget', 'edd_load_dashboard_sales_widget' );

		// The widget handler requires view_shop_reports, which the administrator role carries.
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * The widget shows a stored name as text, never as a live element.
	 */
	public function test_the_widget_renders_a_stored_name_as_text() {
		$customer_id = $this->add_customer_with_sale( 'Wren Halloway' );

		// Plant the markup last: creating the order re-saves the customer through the column
		// sanitizer, so the raw value is written after that and read straight back by the widget.
		$this->store_raw_name( $customer_id, self::NAME_WITH_MARKUP );

		// Guard the fixture: the row really holds the markup the assertion is about.
		$this->assertStringContainsString( '< a', edd_get_customer( $customer_id )->name );

		$html = $this->_handleAjax( 'edd_load_dashboard_widget' );

		$this->assertStringNotContainsString(
			'<a href="#">Wren',
			$html,
			'The stored name must not become a live element in the widget.'
		);
		$this->assertStringContainsString(
			'&lt; a',
			$html,
			'The stored name must appear as escaped text.'
		);
	}

	/**
	 * A legitimate name still reads correctly and adds no element.
	 */
	public function test_the_widget_renders_a_legitimate_name() {
		$this->add_customer_with_sale( self::LEGITIMATE_NAME );

		$html = $this->_handleAjax( 'edd_load_dashboard_widget' );

		$this->assertStringContainsString( 'Sons', $html, 'A legitimate name must still render.' );
		$this->assertStringNotContainsString( '<a href="#">', $html, 'A legitimate name adds no element.' );
	}

	/**
	 * The translated order total keeps its bold markup.
	 */
	public function test_the_widget_keeps_the_total_bold() {
		$this->add_customer_with_sale( self::LEGITIMATE_NAME );

		$html = $this->_handleAjax( 'edd_load_dashboard_widget' );

		$this->assertStringContainsString( '<strong>', $html, 'The translated total must stay bold.' );
	}

	/**
	 * Creates a customer with one completed sale.
	 *
	 * @param string $name The customer name.
	 * @return int The customer ID.
	 */
	private function add_customer_with_sale( $name ) {
		$customer_id = parent::edd()->customer->create( array( 'name' => $name ) );

		parent::edd()->order->create(
			array(
				'customer_id' => $customer_id,
				'email'       => edd_get_customer( $customer_id )->email,
			)
		);

		return $customer_id;
	}

	/**
	 * Writes a name straight to the customer column, bypassing the column sanitizer.
	 *
	 * The sanitizer strips markup on write, so a row holding markup (one stored before the
	 * sanitizer existed) is reproduced by writing the value directly.
	 *
	 * @param int    $customer_id The customer ID.
	 * @param string $name        The raw name to store.
	 */
	private function store_raw_name( $customer_id, $name ) {
		global $wpdb;

		$wpdb->update( $wpdb->edd_customers, array( 'name' => $name ), array( 'id' => $customer_id ) );
		wp_cache_flush();
	}
}
