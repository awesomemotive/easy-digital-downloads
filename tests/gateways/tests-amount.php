<?php
/**
 * Gateway amount tests.
 *
 * @package   EDD\Tests\Gateways
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Gateways;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Amount as GatewayAmount;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * @coversDefaultClass \EDD\Gateways\Amount
 * @group gateways
 */
class Amount extends EDD_UnitTestCase {

	public function set_up() {
		parent::set_up();
	}

	public function tear_down() {
		parent::tear_down();
	}

	public function test_amount_below_a_four_figure_total_does_not_cover_it() {
		$order = $this->create_order( 1500 );

		$this->assertFalse( GatewayAmount::covers_order_total( $order, 9.00 ) );
	}

	public function test_amount_one_cent_below_a_four_figure_total_does_not_cover_it() {
		$order = $this->create_order( 1000 );

		$this->assertFalse( GatewayAmount::covers_order_total( $order, 999.99 ) );
	}

	public function test_amount_below_a_three_figure_total_does_not_cover_it() {
		$order = $this->create_order( 999 );

		$this->assertFalse( GatewayAmount::covers_order_total( $order, 9.00 ) );
	}

	public function test_amount_equal_to_the_total_covers_it() {
		$order = $this->create_order( 1500 );

		$this->assertTrue( GatewayAmount::covers_order_total( $order, 1500.00 ) );
	}

	public function test_amount_above_the_total_covers_it() {
		$order = $this->create_order( 1500 );

		$this->assertTrue( GatewayAmount::covers_order_total( $order, 1500.01 ) );
	}

	public function test_zero_decimal_currency_is_compared_in_whole_units() {
		$order = $this->create_order( 1500.4, 'JPY' );

		$this->assertTrue( GatewayAmount::covers_order_total( $order, 1500.0 ) );
	}

	public function test_amount_in_the_order_currency_covers_the_order() {
		$order = $this->create_order( 1500 );

		$this->assertTrue( GatewayAmount::covers_order( $order, 1500.00, 'USD' ) );
	}

	public function test_amount_in_another_currency_does_not_cover_the_order() {
		$order = $this->create_order( 1500 );

		$this->assertFalse( GatewayAmount::covers_order( $order, 1500.00, 'EUR' ) );
	}

	public function test_currency_code_is_compared_without_regard_to_case() {
		$order = $this->create_order( 1500 );

		$this->assertTrue( GatewayAmount::covers_order( $order, 1500.00, 'usd' ) );
	}

	public function test_amount_below_the_total_in_the_order_currency_does_not_cover_the_order() {
		$order = $this->create_order( 1500 );

		$this->assertFalse( GatewayAmount::covers_order( $order, 9.00, 'USD' ) );
	}

	/**
	 * Creates an order with a given total.
	 *
	 * @param float  $total    Order total.
	 * @param string $currency Order currency.
	 * @return \EDD\Orders\Order
	 */
	private function create_order( $total, $currency = 'USD' ) {
		$order = edd_get_order(
			static::edd()->order->create(
				array(
					'total'    => $total,
					'currency' => $currency,
				)
			)
		);

		$this->assertSame( (float) $total, (float) $order->total );
		$this->assertSame( $currency, $order->currency );

		return $order;
	}
}
