<?php

namespace EDD\Tests\Cart;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\Helpers\EDD_Helper_Download;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Add to cart request options tests.
 *
 * @group edd_cart
 */
class AddToCartOptions extends EDD_UnitTestCase {

	public function set_up() {
		parent::set_up();
		edd_empty_cart();
	}

	public function tear_down() {
		edd_empty_cart();

		parent::tear_down();
	}

	public function test_add_to_cart_options_are_unslashed() {
		$download = EDD_Helper_Download::create_simple_download();

		edd_process_add_to_cart(
			wp_slash(
				array(
					'download_id' => $download->ID,
					'edd_options' => array( 'note' => "O'Brien" ),
				)
			)
		);

		$cart_item = current( edd_get_cart_contents() );

		$this->assertSame( "O'Brien", $cart_item['options']['note'] );
	}

	public function test_add_to_cart_options_text_is_sanitized() {
		$download = EDD_Helper_Download::create_simple_download();

		edd_process_add_to_cart(
			array(
				'download_id' => $download->ID,
				'edd_options' => array( 'note' => '<b>Gift</b> wrap' ),
			)
		);

		$cart_item = current( edd_get_cart_contents() );

		$this->assertSame( 'Gift wrap', $cart_item['options']['note'] );
	}

	public function test_add_to_cart_variable_price_ids_are_kept() {
		$download  = EDD_Helper_Download::create_variable_download_with_multi_price_purchase();
		$price_ids = array_map( 'strval', array_slice( array_keys( edd_get_variable_prices( $download->ID ) ), 0, 2 ) );

		edd_process_add_to_cart(
			array(
				'download_id' => $download->ID,
				'edd_options' => array( 'price_id' => $price_ids ),
			)
		);

		$cart_price_ids = wp_list_pluck( wp_list_pluck( edd_get_cart_contents(), 'options' ), 'price_id' );

		$this->assertEquals( $price_ids, array_values( $cart_price_ids ) );
	}
}
