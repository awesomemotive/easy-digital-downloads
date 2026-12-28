<?php
/**
 * Users list Customer column tests.
 *
 * @package     EDD\Tests\Customers
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Customers;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Users list Customer column tests.
 *
 * @group edd_customers
 */
class UsersListCustomerColumn extends EDD_UnitTestCase {

	/**
	 * A legitimate name carrying characters `esc_html()` encodes.
	 *
	 * @var string
	 */
	const LEGITIMATE_NAME = "Jos\xc3\xa9 O'Brien & Sons";

	/**
	 * The user linked to the customer.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * The customer ID.
	 *
	 * @var int
	 */
	protected $customer_id;

	public function set_up() {
		parent::set_up();

		require_once EDD_PLUGIN_DIR . 'includes/admin/customers/customer-functions.php';

		$user            = self::factory()->user->create_and_get();
		$this->user_id     = $user->ID;
		$this->customer_id = parent::edd()->customer->create(
			array(
				'user_id' => $user->ID,
				'email'   => $user->user_email,
				'name'    => self::LEGITIMATE_NAME,
			)
		);
	}

	public function tear_down() {
		parent::tear_down();
	}

	public function test_the_customer_column_renders_a_stored_name_as_text() {
		$this->store_raw_name( '<a href="#">Wren</a>' );

		// Guard the fixture: the row really holds the markup the assertion is about.
		$this->assertStringContainsString( '<a href="#">', edd_get_customer( $this->customer_id )->name );

		$column = edd_render_customer_column( '', 'edd_customer', $this->user_id );

		$this->assertStringNotContainsString( '<a href="#">', $column, 'The stored name must not become a live element.' );
		$this->assertStringContainsString( '&lt;a href=', $column, 'The stored name must appear as escaped text.' );
	}

	public function test_the_customer_column_links_to_the_customer() {
		$column = edd_render_customer_column( '', 'edd_customer', $this->user_id );

		$this->assertStringContainsString( 'Sons', $column, 'A legitimate name must still render.' );
		$this->assertSame( 1, substr_count( $column, '<a ' ), 'The column holds only the customer link.' );
		$this->assertStringContainsString( 'page=edd-customers', $column );
	}

	/**
	 * Writes a name straight to the customer column, bypassing the column sanitizer.
	 *
	 * @param string $name The raw name to store.
	 */
	private function store_raw_name( $name ) {
		global $wpdb;

		$wpdb->update( $wpdb->edd_customers, array( 'name' => $name ), array( 'id' => $this->customer_id ) );
		wp_cache_flush();
	}
}
