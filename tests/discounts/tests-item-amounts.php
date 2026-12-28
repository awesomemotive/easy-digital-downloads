<?php
namespace EDD\Tests\Discounts;

use EDD\Tests\Helpers;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests for Discounts API.
 * @group edd_discounts
 *
 * @coversDefaultClass \EDD_Discount
 */
class ItemAmounts extends EDD_UnitTestCase {
	/**
	 * Discount ID.
	 *
	 * @var int
	 * @static
	 */
	protected static $discount_id;

	/**
	 * Discount object test fixture.
	 *
	 * @var \EDD_Discount
	 * @static
	 */
	protected static $discount;

	/**
	 * Downloads
	 *
	 * @var array
	 * @static
	 */
	protected static $downloads;

	/**
	 * IDs of the discounts a test creates, deleted in tearDown().
	 *
	 * @var int[]
	 */
	protected $discount_ids = array();

	/**
	 * Runs before each test method, this helps avoid test pollution.
	 */
	public function setUp(): void {
		parent::setUp();

		self::$discount_id = Helpers\EDD_Helper_Discount::create_simple_flat_discount();
		self::$discount = edd_get_discount( self::$discount_id );

		self::$downloads = array(
			Helpers\EDD_Helper_Download::create_simple_download(),
			Helpers\EDD_Helper_Download::create_simple_download(),
			Helpers\EDD_Helper_Download::create_simple_download(),
		);
	}

	public function tearDown(): void {
		parent::tearDown();

		Helpers\EDD_Helper_Discount::delete_discount( self::$discount_id );

		foreach ( $this->discount_ids as $discount_id ) {
			edd_delete_discount( $discount_id );
		}

		edd_unset_all_cart_discounts();

		foreach ( self::$downloads as $download ) {
			Helpers\EDD_Helper_Download::delete_download( $download->ID );
		}
	}

	public function test_get_item_discount_amount_single_item() {
		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = reset( $cart_contents );

		$this->assertEquals( 10, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_two_items() {
		edd_add_to_cart( self::$downloads[0]->ID );
		edd_add_to_cart( self::$downloads[1]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = reset( $cart_contents );
		$second_item   = end( $cart_contents );

		$this->assertEquals( 5, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 5, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_three_items() {
		edd_add_to_cart( self::$downloads[0]->ID );
		edd_add_to_cart( self::$downloads[1]->ID );
		edd_add_to_cart( self::$downloads[2]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];
		$third_item    = $cart_contents[2];

		$this->assertEquals( 3.33, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 3.33, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 3.34, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_three_items_with_product_exclusion() {
		edd_update_discount( self::$discount_id, array( 'excluded_products' => array( self::$downloads[1]->ID ) ) );

		edd_add_to_cart( self::$downloads[0]->ID );
		edd_add_to_cart( self::$downloads[1]->ID );
		edd_add_to_cart( self::$downloads[2]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];
		$third_item    = $cart_contents[2];

		$this->assertEquals( 5, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 0, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 5, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_two_variations() {
		$variable_download = Helpers\EDD_Helper_Download::create_variable_download();
		edd_add_to_cart(
			$variable_download->ID,
			array(
				'price_id' => array( 0, 1 ),
			)
		);

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];


		$this->assertEquals( 1.67, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 8.33, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_two_identical_items() {

		edd_add_to_cart( self::$downloads[0]->ID );
		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];

		$this->assertEquals( 5, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 5, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_percentage_discount() {
		$percentage_discount_id = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses();
		$percentage_discount    = edd_get_discount( $percentage_discount_id );

		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$this->assertEquals( 4.0, edd_get_item_discount_amount( $first_item, $cart_contents, array( $percentage_discount->code ) ) );
	}

	public function test_get_item_discount_amount_empty_item() {

		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();

		$this->assertEquals( 0, edd_get_item_discount_amount( array(), $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_no_discounts() {

		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$this->assertEquals( 0, edd_get_item_discount_amount( $first_item, $cart_contents, array() ) );
	}

	public function test_percentage_discount_product_requirements() {
		$percentage_discount_id = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
			array(
				'product_reqs' => array( self::$downloads[0]->ID ),
				'scope'        => 'not_global',
			)
		);
		$percentage_discount    = edd_get_discount( $percentage_discount_id );

		edd_add_to_cart( self::$downloads[0]->ID );
		edd_add_to_cart( self::$downloads[1]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];

		$this->assertEquals( 4.0, edd_get_item_discount_amount( $first_item, $cart_contents, array( $percentage_discount->code ) ) );
		$this->assertEquals( 0, edd_get_item_discount_amount( $second_item, $cart_contents, array( $percentage_discount->code ) ) );
	}

	public function test_get_item_discount_amount_single_item_discount_more_than_item() {

		$discount_id = Helpers\EDD_Helper_Discount::create_simple_flat_discount(
			array(
				'amount' => 25,
			)
		);
		$discount = edd_get_discount( $discount_id );

		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = reset( $cart_contents );

		$this->assertEquals( 20, edd_get_item_discount_amount( $first_item, $cart_contents, array( $discount ) ) );
	}

	public function test_get_item_discount_amount_single_item_invalid_discount() {
		edd_add_to_cart( self::$downloads[0]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = reset( $cart_contents );

		$this->assertEquals( 0, edd_get_item_discount_amount( $first_item, $cart_contents, array( 'not_a_valid_code' ) ) );
	}

	public function test_get_item_discount_price_id_requirements() {
		$variable_download = Helpers\EDD_Helper_Download::create_variable_download();

		edd_update_discount( self::$discount_id, array( 'product_reqs' => array( $variable_download->ID . '_' . 0 ) ) );

		edd_add_to_cart( $variable_download->ID, array( 'price_id' => array( 0, 1 ), ) );

		$cart_contents = edd_get_cart_contents();
		$first_item    = reset( $cart_contents );
		$second_item   = end( $cart_contents );

		$this->assertEquals( 10, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 0, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_price_id_requirements_all_variations() {
		$variable_download = Helpers\EDD_Helper_Download::create_variable_download();

		edd_update_discount( self::$discount_id, array( 'product_reqs' => array( $variable_download->ID ) ) );

		edd_add_to_cart( $variable_download->ID, array( 'price_id' => 0 ) );

		$cart_contents = edd_get_cart_contents();
		$first_item    = reset( $cart_contents );

		$this->assertEquals( 10, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_get_item_discount_amount_product_required_and_excluded() {
		edd_update_discount(
			self::$discount_id,
			array(
				'excluded_products' => array( self::$downloads[1]->ID ),
				'product_reqs'      => array( self::$downloads[1]->ID ),
			)
		);

		edd_add_to_cart( self::$downloads[1]->ID );

		$cart_contents = edd_get_cart_contents();

		$this->assertFalse( self::$discount->is_valid() );
		$this->assertEquals( 0, edd_get_item_discount_amount( $cart_contents[0], $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_single_item() {
		// Create a flat discount with product requirements
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( self::$downloads[0]->ID ),
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID );
		edd_add_to_cart( self::$downloads[1]->ID );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];  // Should get the discount
		$second_item   = $cart_contents[1]; // Should NOT get the discount

		// First item should get the full $10 discount since it's the only eligible item
		$this->assertEquals( 10, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		// Second item should get no discount since it's not in the requirements
		$this->assertEquals( 0, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_multiple_items() {
		// Create a flat discount with product requirements for two products
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( self::$downloads[0]->ID, self::$downloads[1]->ID ),
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20 item
		edd_add_to_cart( self::$downloads[1]->ID ); // $20 item
		edd_add_to_cart( self::$downloads[2]->ID ); // $20 item (not eligible)

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];  // Should get proportional discount
		$second_item   = $cart_contents[1]; // Should get proportional discount
		$third_item    = $cart_contents[2]; // Should NOT get discount

		// $10 discount should be split evenly between first two items ($5 each)
		// since they're both $20 items (equal proportions)
		$this->assertEquals( 5, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 5, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 0, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_variable_pricing() {
		$variable_download = Helpers\EDD_Helper_Download::create_variable_download();

		// Create flat discount for specific price ID
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( $variable_download->ID . '_' . 1 ), // Only price ID 1
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( $variable_download->ID, array( 'price_id' => 0 ) ); // $20 - not eligible
		edd_add_to_cart( $variable_download->ID, array( 'price_id' => 1 ) ); // $100 - eligible

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0]; // Price ID 0 - should get no discount
		$second_item   = $cart_contents[1]; // Price ID 1 - should get full discount

		$this->assertEquals( 0, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 10, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_proportional_distribution() {
		// Create variable download with different prices to test proportional distribution
		$variable_download = Helpers\EDD_Helper_Download::create_variable_download(); // Has $20 and $100 options

		// Create flat discount for the entire variable product (all price IDs)
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( $variable_download->ID ),
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( $variable_download->ID, array( 'price_id' => 0 ) ); // $20 item
		edd_add_to_cart( $variable_download->ID, array( 'price_id' => 1 ) ); // $100 item
		edd_add_to_cart( self::$downloads[0]->ID ); // $20 item - not eligible

		$cart_contents = edd_get_cart_contents();
		$cheaper_item    = $cart_contents[0]; // $20 - should get smaller portion
		$expensive_item = $cart_contents[1]; // $100 - should get larger portion
		$ineligible_item = $cart_contents[2]; // $20 - should get nothing

		// Total eligible amount: $20 + $100 = $120
		// $20 item should get: $10 * (20/120) = $1.67
		// $100 item should get: $10 * (100/120) = $8.33
		$this->assertEquals( 1.67, edd_get_item_discount_amount( $cheaper_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 8.33, edd_get_item_discount_amount( $expensive_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 0, edd_get_item_discount_amount( $ineligible_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_rounding_adjustment() {
		// Test that the last eligible item gets rounding adjustments
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( self::$downloads[0]->ID, self::$downloads[1]->ID, self::$downloads[2]->ID ),
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20
		edd_add_to_cart( self::$downloads[1]->ID ); // $20
		edd_add_to_cart( self::$downloads[2]->ID ); // $20

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];
		$third_item    = $cart_contents[2]; // Last item - should get rounding adjustment

		// $10 discount across 3 equal $20 items
		// Should be $3.33, $3.33, $3.34 (last item gets extra penny)
		$this->assertEquals( 3.33, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 3.33, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 3.34, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_global_scope() {
		// Test that flat discounts with product requirements but GLOBAL scope
		// should distribute across ALL cart items, not just the required ones
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( self::$downloads[0]->ID, self::$downloads[1]->ID ),
				'scope'        => 'global', // This is the key difference
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20 - required (but discount applies globally)
		edd_add_to_cart( self::$downloads[1]->ID ); // $20 - required (but discount applies globally)
		edd_add_to_cart( self::$downloads[2]->ID ); // $20 - not required but gets discount due to global scope

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];  // Should get proportional discount
		$second_item   = $cart_contents[1]; // Should get proportional discount
		$third_item    = $cart_contents[2]; // Should ALSO get proportional discount (global scope)

		// $10 discount should be distributed across ALL three $20 items
		// Total cart: $60, so each $20 item gets: $10 * (20/60) = $3.33, $3.33, $3.34
		$this->assertEquals( 3.33, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 3.33, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 3.34, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_flat_discount_with_product_requirements_global_scope_mixed_prices() {
		// Test with different item prices to ensure proper proportional distribution
		edd_update_discount(
			self::$discount_id,
			array(
				'product_reqs' => array( self::$downloads[0]->ID ), // Only one required
				'scope'        => 'global',
				'amount'       => 6, // Use $6 for easier math
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20 - required
		edd_add_to_cart( self::$downloads[1]->ID ); // $20 - not required but gets discount
		edd_add_to_cart( self::$downloads[2]->ID ); // $20 - not required but gets discount

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];
		$third_item    = $cart_contents[2];

		// $6 discount across $60 total = 10% discount for each item
		// Each $20 item should get: $6 * (20/60) = $2.00
		$this->assertEquals( 2.00, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 2.00, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 2.00, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_product_flat_discount_larger_than_item_is_capped_at_item_amount() {
		edd_update_discount(
			self::$discount_id,
			array(
				'amount'       => 50,
				'product_reqs' => array( self::$downloads[0]->ID ),
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$this->assertEquals( 20, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( self::$discount->code ) );

		$this->assertEquals( 20, $breakdown['amount'] );
		$this->assertEquals( 20, $breakdown['discounts'][ self::$discount->code ] );
	}

	public function test_product_flat_discount_larger_than_eligible_items_is_capped_per_item() {
		// The $50 discount is split across two eligible $20 items, so each is capped at $20.
		edd_update_discount(
			self::$discount_id,
			array(
				'amount'       => 50,
				'product_reqs' => array( self::$downloads[0]->ID, self::$downloads[1]->ID ),
				'scope'        => 'not_global',
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20
		edd_add_to_cart( self::$downloads[1]->ID ); // $20
		edd_add_to_cart( self::$downloads[2]->ID ); // $20 (not eligible)

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];
		$second_item   = $cart_contents[1];
		$third_item    = $cart_contents[2];

		$this->assertEquals( 20, edd_get_item_discount_amount( $first_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 20, edd_get_item_discount_amount( $second_item, $cart_contents, array( self::$discount->code ) ) );
		$this->assertEquals( 0, edd_get_item_discount_amount( $third_item, $cart_contents, array( self::$discount->code ) ) );
	}

	public function test_product_flat_discount_before_percent_discount_keeps_shares_non_negative() {
		edd_update_discount(
			self::$discount_id,
			array(
				'amount'       => 50,
				'product_reqs' => array( self::$downloads[0]->ID ),
				'scope'        => 'not_global',
			)
		);

		$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
			array(
				'code'   => 'PCT50',
				'amount' => '50',
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( self::$discount->code, 'PCT50' ) );

		$this->assertEquals( 20, $breakdown['amount'] );
		$this->assertEquals( 20, $breakdown['discounts'][ self::$discount->code ] );
		$this->assertEquals( 0, $breakdown['discounts']['PCT50'] );
		foreach ( $breakdown['discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
		$this->assertEquals( $breakdown['amount'], array_sum( $breakdown['discounts'] ) );
	}

	public function test_product_flat_discount_before_flat_discount_keeps_shares_non_negative() {
		edd_update_discount(
			self::$discount_id,
			array(
				'amount'       => 50,
				'product_reqs' => array( self::$downloads[0]->ID ),
				'scope'        => 'not_global',
			)
		);

		$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_flat_discount(
			array(
				'code'              => 'FLAT10B',
				'min_charge_amount' => 0,
			)
		);

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( self::$discount->code, 'FLAT10B' ) );

		$this->assertEquals( 20, $breakdown['amount'] );
		$this->assertEquals( 20, $breakdown['discounts'][ self::$discount->code ] );
		$this->assertEquals( 0, $breakdown['discounts']['FLAT10B'] );
		foreach ( $breakdown['discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
		$this->assertEquals( $breakdown['amount'], array_sum( $breakdown['discounts'] ) );
	}

	public function test_percent_discounts_over_one_hundred_percent_keep_shares_non_negative() {
		foreach ( array( 'PCTA60', 'PCTB60', 'PCTC60' ) as $code ) {
			$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
				array(
					'code'   => $code,
					'amount' => '60',
				)
			);
		}

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( 'PCTA60', 'PCTB60', 'PCTC60' ) );

		$this->assertEquals( 20, $breakdown['amount'] );
		foreach ( $breakdown['discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
		$this->assertEquals( $breakdown['amount'], array_sum( $breakdown['discounts'] ) );
	}

	public function test_percent_discounts_on_odd_cent_item_keep_shares_non_negative() {
		foreach ( array( 'ODDA50' => '50', 'ODDB50' => '50', 'ODDC10' => '10' ) as $code => $amount ) {
			$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
				array(
					'code'   => $code,
					'amount' => $amount,
				)
			);
		}

		$download_id = Helpers\EDD_Helper_Download::create_simple_download()->ID;
		update_post_meta( $download_id, 'edd_price', '19.99' );
		edd_add_to_cart( $download_id );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( 'ODDA50', 'ODDB50', 'ODDC10' ) );

		$this->assertEquals( 19.99, $breakdown['amount'] );
		foreach ( $breakdown['discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
		$this->assertEqualsWithDelta( (float) $breakdown['amount'], array_sum( $breakdown['discounts'] ), 0.001 );
	}

	public function test_percent_discounts_on_one_dollar_item_keep_item_discount_total() {
		foreach ( array( 'EIGHTHA' => '12.5', 'EIGHTHB' => '12.5' ) as $code => $amount ) {
			$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
				array(
					'code'   => $code,
					'amount' => $amount,
				)
			);
		}

		$download_id = Helpers\EDD_Helper_Download::create_simple_download()->ID;
		update_post_meta( $download_id, 'edd_price', '1.00' );
		edd_add_to_cart( $download_id );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( 'EIGHTHA', 'EIGHTHB' ) );

		$this->assertEquals( 0.25, $breakdown['amount'] );
		foreach ( $breakdown['discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
		$this->assertEqualsWithDelta( 0.25, array_sum( $breakdown['discounts'] ), 0.001 );
	}

	public function test_applied_discount_amount_filter_changes_stored_percent_share() {
		$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
			array(
				'code'   => 'FILTER50',
				'amount' => '50',
			)
		);

		$download_id = Helpers\EDD_Helper_Download::create_simple_download()->ID;
		update_post_meta( $download_id, 'edd_price', '10.00' );
		edd_add_to_cart( $download_id );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$fixed_applied_amount = function () {
			return 0.5;
		};
		add_filter( 'edd_applied_discount_amount', $fixed_applied_amount );

		try {
			$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( 'FILTER50' ) );
		} finally {
			remove_filter( 'edd_applied_discount_amount', $fixed_applied_amount );
		}

		$this->assertEquals( 0.5, $breakdown['discounts']['FILTER50'] );
	}

	public function test_stacked_percent_discounts_over_one_hundred_percent_cap_cart_item_discount() {
		add_filter( 'edd_multiple_discounts_allowed', '__return_true' );

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		foreach ( array( 'CARTA60', 'CARTB60', 'CARTC60' ) as $code ) {
			$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
				array(
					'code'   => $code,
					'amount' => '60',
				)
			);
			edd_set_cart_discount( $code );
		}

		$details   = edd_get_cart_content_details();
		$cart_item = reset( $details );

		$this->assertEquals( 20, $cart_item['subtotal'] );
		$this->assertLessThanOrEqual( (float) $cart_item['subtotal'], (float) $cart_item['discount'] );
		foreach ( $cart_item['applied_discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
		$this->assertEqualsWithDelta( (float) $cart_item['discount'], array_sum( $cart_item['applied_discounts'] ), 0.001 );
	}

	public function test_product_percent_discounts_over_one_hundred_percent_keep_shares_capped() {
		foreach ( array( 'PRODA60', 'PRODB60' ) as $code ) {
			$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
				array(
					'code'         => $code,
					'amount'       => '60',
					'product_reqs' => array( self::$downloads[0]->ID ),
					'scope'        => 'not_global',
				)
			);
		}

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( 'PRODA60', 'PRODB60' ) );

		$this->assertEquals( 20, $breakdown['amount'] );
		$this->assertEquals( 12, $breakdown['discounts']['PRODA60'] );
		$this->assertEquals( 8, $breakdown['discounts']['PRODB60'] );
		$this->assertEquals( $breakdown['amount'], array_sum( $breakdown['discounts'] ) );
	}

	public function test_order_discount_adjustments_match_capped_item_discount() {
		$this->set_up_stacked_flat_and_percent_cart();

		$order      = $this->build_order_from_cart( self::$downloads[0]->ID, self::$discount->code . ',PCT50' );
		$adjustment = $this->get_order_discount_totals( $order );

		$items = $order->get_items();
		$item  = reset( $items );

		$this->assertEquals( 20, $adjustment[ self::$discount->code ] );
		$this->assertEquals( 0, $adjustment['PCT50'] );
		$this->assertEquals( (float) $item->discount, array_sum( $adjustment ) );
	}

	public function test_cart_discounts_html_lists_capped_amounts() {
		$this->set_up_stacked_flat_and_percent_cart();

		$html = edd_get_cart_discounts_html();

		$this->assertStringContainsString( self::$discount->code . '&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 20 ) ), $html );
		$this->assertStringContainsString( 'PCT50&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 0 ) ), $html );
	}

	public function test_order_discount_adjustments_split_three_sixty_percent_codes_within_item() {
		$download_id = $this->set_up_percent_stack_cart( '20.00', array( 'P60A' => '60', 'P60B' => '60', 'P60C' => '60' ) );

		$order  = $this->build_order_from_cart( $download_id, 'P60A,P60B,P60C' );
		$totals = $this->get_order_discount_totals( $order );

		$items = $order->get_items();
		$item  = reset( $items );

		$this->assertEquals( 12, $totals['P60A'] );
		$this->assertEquals( 8, $totals['P60B'] );
		$this->assertEquals( 0, $totals['P60C'] );
		$this->assertEquals( 20, (float) $item->discount );
		$this->assertEqualsWithDelta( (float) $item->discount, array_sum( $totals ), 0.001 );
	}

	public function test_cart_discounts_html_splits_three_sixty_percent_codes_within_item() {
		$this->set_up_percent_stack_cart( '20.00', array( 'P60A' => '60', 'P60B' => '60', 'P60C' => '60' ) );

		$html = edd_get_cart_discounts_html();

		$this->assertStringContainsString( 'P60A&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 12 ) ), $html );
		$this->assertStringContainsString( 'P60B&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 8 ) ), $html );
		$this->assertStringContainsString( 'P60C&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 0 ) ), $html );
	}

	public function test_order_discount_adjustments_take_odd_cent_from_last_fifty_percent_code() {
		$download_id = $this->set_up_percent_stack_cart( '19.99', array( 'P50A' => '50', 'P50B' => '50' ) );

		$order  = $this->build_order_from_cart( $download_id, 'P50A,P50B' );
		$totals = $this->get_order_discount_totals( $order );

		$items = $order->get_items();
		$item  = reset( $items );

		$this->assertEquals( 10, $totals['P50A'] );
		$this->assertEquals( 9.99, $totals['P50B'] );
		$this->assertEquals( 19.99, (float) $item->discount );
		$this->assertEqualsWithDelta( (float) $item->discount, array_sum( $totals ), 0.001 );
	}

	public function test_cart_discounts_html_takes_odd_cent_from_last_fifty_percent_code() {
		$this->set_up_percent_stack_cart( '19.99', array( 'P50A' => '50', 'P50B' => '50' ) );

		$html = edd_get_cart_discounts_html();

		$this->assertStringContainsString( 'P50A&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 10 ) ), $html );
		$this->assertStringContainsString( 'P50B&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 9.99 ) ), $html );
	}

	public function test_order_discount_adjustments_sum_code_shares_across_items() {
		$this->set_up_two_item_flat_and_percent_cart();

		$order  = $this->build_order_from_cart( self::$downloads[0]->ID, 'FLAT15,PCT30' );
		$totals = $this->get_order_discount_totals( $order );

		$item_discounts = array();
		foreach ( $order->get_items() as $item ) {
			$item_discounts[ (int) $item->product_id ] = (float) $item->discount;
		}

		$this->assertEqualsWithDelta( 15, $totals['FLAT15'], 0.001 );
		$this->assertEqualsWithDelta( 17.99, $totals['PCT30'], 0.001 );
		$this->assertEqualsWithDelta( 11, $item_discounts[ self::$downloads[0]->ID ], 0.001 );
		$this->assertEqualsWithDelta( 21.99, $item_discounts[ self::$downloads[1]->ID ], 0.001 );
		$this->assertEqualsWithDelta( array_sum( $item_discounts ), array_sum( $totals ), 0.001 );
	}

	public function test_cart_discounts_html_sums_code_shares_across_items() {
		$this->set_up_two_item_flat_and_percent_cart();

		$html = edd_get_cart_discounts_html();

		$this->assertStringContainsString( 'FLAT15&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 15 ) ), $html );
		$this->assertStringContainsString( 'PCT30&nbsp;&ndash;&nbsp;' . edd_currency_filter( edd_format_amount( 17.99 ) ), $html );
	}

	public function test_filtered_percent_stack_trims_excess_from_last_code() {
		$this->set_up_percent_stack_cart( '20.00', array( 'P60A' => '60', 'P60B' => '60', 'P60C' => '60' ) );

		$cart_contents = edd_get_cart_contents();
		$first_item    = $cart_contents[0];

		$lower_first_share = function ( $amount, $discount ) {
			return 'P60A' === $discount->code ? 6 : $amount;
		};
		add_filter( 'edd_applied_discount_amount', $lower_first_share, 10, 2 );

		try {
			$breakdown = edd_get_item_discount_breakdown( $first_item, $cart_contents, array( 'P60A', 'P60B', 'P60C' ) );
		} finally {
			remove_filter( 'edd_applied_discount_amount', $lower_first_share, 10 );
		}

		$this->assertEquals( 20, $breakdown['amount'] );
		$this->assertEquals( 6, $breakdown['discounts']['P60A'] );
		$this->assertEquals( 12, $breakdown['discounts']['P60B'] );
		$this->assertEquals( 2, $breakdown['discounts']['P60C'] );
		$this->assertEqualsWithDelta( 20, array_sum( $breakdown['discounts'] ), 0.001 );

		foreach ( $breakdown['discounts'] as $share ) {
			$this->assertGreaterThanOrEqual( 0, $share );
		}
	}

	/**
	 * Sets up the $20 item with a product flat code followed by a 50% code.
	 */
	private function set_up_stacked_flat_and_percent_cart() {
		edd_update_discount(
			self::$discount_id,
			array(
				'amount'       => 50,
				'product_reqs' => array( self::$downloads[0]->ID ),
				'scope'        => 'not_global',
			)
		);

		$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
			array(
				'code'   => 'PCT50',
				'amount' => '50',
			)
		);

		add_filter( 'edd_multiple_discounts_allowed', '__return_true' );

		edd_add_to_cart( self::$downloads[0]->ID ); // $20

		edd_set_cart_discount( self::$discount->code );
		edd_set_cart_discount( 'PCT50' );
	}

	/**
	 * Builds an order from the current cart and returns it.
	 *
	 * @param int    $download_id    The ID of the download in the cart.
	 * @param string $discount_codes Comma-separated codes, as the order's user info stores them.
	 * @return \EDD\Orders\Order
	 */
	private function build_order_from_cart( $download_id, $discount_codes ) {
		$cart_details = edd_get_cart_content_details();

		$order_id = edd_build_order(
			array(
				'price'        => 0.0,
				'user_email'   => 'capped@example.org',
				'purchase_key' => md5( 'capped' . wp_rand() ),
				'currency'     => 'USD',
				'downloads'    => array(
					array(
						'id'       => $download_id,
						'quantity' => 1,
					),
				),
				'user_info'    => array(
					'id'         => 0,
					'email'      => 'capped@example.org',
					'first_name' => 'Capped',
					'last_name'  => 'Tester',
					'discount'   => $discount_codes,
					'address'    => array(),
				),
				'cart_details' => $cart_details,
				'gateway'      => 'manual',
				'status'       => 'pending',
			)
		);

		$this->assertNotEmpty( $order_id );

		return edd_get_order( $order_id );
	}

	/**
	 * Gets the total of each discount adjustment on an order, keyed by code.
	 *
	 * @param \EDD\Orders\Order $order The order.
	 * @return float[]
	 */
	private function get_order_discount_totals( $order ) {
		$totals = array();
		foreach ( $order->get_discounts() as $discount ) {
			$totals[ $discount->description ] = (float) $discount->total;
		}

		return $totals;
	}

	/**
	 * Sets up a cart with one item and percentage codes applied in order.
	 *
	 * @param string   $price Item price.
	 * @param string[] $codes Percentages keyed by code, in the order they apply.
	 * @return int The ID of the download added to the cart.
	 */
	private function set_up_percent_stack_cart( $price, $codes ) {
		$download_id = Helpers\EDD_Helper_Download::create_simple_download()->ID;
		update_post_meta( $download_id, 'edd_price', $price );

		foreach ( $codes as $code => $percent ) {
			$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
				array(
					'code'   => $code,
					'amount' => $percent,
				)
			);
		}

		add_filter( 'edd_multiple_discounts_allowed', '__return_true' );

		edd_add_to_cart( $download_id );

		foreach ( array_keys( $codes ) as $code ) {
			edd_set_cart_discount( $code );
		}

		return $download_id;
	}

	/**
	 * Sets up a $20 item and two $19.99 items with a store-wide $15 flat code followed by a 30% code.
	 */
	private function set_up_two_item_flat_and_percent_cart() {
		update_post_meta( self::$downloads[1]->ID, 'edd_price', '19.99' );

		$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_flat_discount(
			array(
				'name'              => '$15 Off',
				'code'              => 'FLAT15',
				'amount'            => '15',
				'min_charge_amount' => 0,
			)
		);
		$this->discount_ids[] = Helpers\EDD_Helper_Discount::create_simple_percent_discount_nodates_nouses(
			array(
				'code'   => 'PCT30',
				'amount' => '30',
			)
		);

		add_filter( 'edd_multiple_discounts_allowed', '__return_true' );
		add_filter( 'edd_item_quantities_enabled', '__return_true' );

		edd_add_to_cart( self::$downloads[0]->ID ); // $20
		edd_add_to_cart( self::$downloads[1]->ID, array( 'quantity' => 2 ) ); // 2 x $19.99

		edd_set_cart_discount( 'FLAT15' );
		edd_set_cart_discount( 'PCT30' );
	}
}
