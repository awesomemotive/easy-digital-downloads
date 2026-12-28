<?php
/**
 * Text column sanitizer tests.
 *
 * The customer, customer-address, and order-address `name` columns run their value through the
 * text sanitizer, which keeps stored values free of markup as defense in depth behind output
 * escaping.
 *
 * @package     EDD\Tests\Database
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Database;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Database\Column;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Text column sanitizer tests.
 *
 * @since 3.7.4
 */
class TextSanitizer extends EDD_UnitTestCase {

	/**
	 * A tag with a space after its opening bracket is removed.
	 */
	public function test_removes_a_tag_with_a_space_after_the_bracket() {
		$this->assertSame( 'Wren', Column::validate_text( '< a href=#>Wren' ) );
	}

	/**
	 * A well-formed tag is removed.
	 */
	public function test_removes_a_well_formed_tag() {
		$this->assertSame( 'Jane', Column::validate_text( '<b>Jane</b>' ) );
	}

	/**
	 * A less-than sign that opens no tag keeps the text after it.
	 */
	public function test_keeps_the_text_after_a_less_than_sign_that_opens_no_tag() {
		$this->assertSame( 'I &lt;3 you', Column::validate_text( 'I <3 you' ) );
	}

	/**
	 * An unclosed less-than sign before a letter keeps the text after it.
	 */
	public function test_keeps_the_text_after_an_unclosed_less_than_sign_before_a_letter() {
		$this->assertSame( 'Ben &lt;Jerry &amp; Co', Column::validate_text( 'Ben <Jerry & Co' ) );
	}

	/**
	 * An unclosed less-than sign followed by a space keeps the text after it.
	 */
	public function test_keeps_the_text_after_an_unclosed_less_than_sign_before_a_space() {
		$this->assertSame( 'Unit 3 &lt; Floor 2', Column::validate_text( 'Unit 3 < Floor 2' ) );
	}

	/**
	 * A legitimate value keeps its accents, apostrophe, and ampersand.
	 */
	public function test_keeps_a_legitimate_value() {
		$value = "Jos\xc3\xa9 O'Brien & Sons";

		$this->assertSame( $value, Column::validate_text( $value ) );
	}

	/**
	 * A non-string value passes through untouched, since columns may hold null.
	 */
	public function test_passes_a_non_string_through() {
		$this->assertNull( Column::validate_text( null ) );
	}

	/**
	 * A customer name is stored without markup.
	 */
	public function test_a_customer_name_is_stored_without_markup() {
		$customer_id = parent::edd()->customer->create(
			array(
				'name' => '< a href=#>Wren',
			)
		);

		$this->assertSame( 'Wren', edd_get_customer( $customer_id )->name );
	}

	/**
	 * A customer address name is stored without markup.
	 */
	public function test_a_customer_address_name_is_stored_without_markup() {
		$address_id = edd_add_customer_address(
			array(
				'customer_id' => parent::edd()->customer->create(),
				'name'        => '< a href=#>Wren',
				'city'        => 'Durham',
			)
		);

		$this->assertSame( 'Wren', edd_get_customer_address_by( 'id', $address_id )->name );
	}

	/**
	 * An order address name is stored without markup.
	 */
	public function test_an_order_address_name_is_stored_without_markup() {
		$order_id = parent::edd()->order->create();

		// The order already has a billing address, so this updates that row.
		edd_add_order_address(
			array(
				'order_id' => $order_id,
				'name'     => '< a href=#>Wren',
				'city'     => 'Durham',
			)
		);

		$this->assertSame( 'Wren', edd_get_order_address_by( 'order_id', $order_id )->name );
	}
}
