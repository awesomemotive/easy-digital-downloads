<?php
/**
 * Tests for which orders get an invoice.
 *
 * @package     EDD\Tests\Invoices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Invoices;

use EDD\Invoices\Order;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * @covers \EDD\Invoices\Order
 */
class InvoiceOrder extends EDD_UnitTestCase {

	public function set_up() {
		parent::set_up();
	}

	public function tear_down() {
		edd_delete_option( 'edd-invoices-disable-free' );

		parent::tear_down();
	}

	public function test_completed_sale_has_an_invoice() {
		$sale = parent::edd()->order->create_and_get();

		$this->assertTrue( Order::has_invoice( $sale->id ) );
	}

	public function test_pending_order_has_no_invoice() {
		$pending_order = parent::edd()->order->create_and_get( array( 'status' => 'pending' ) );

		$this->assertFalse( Order::has_invoice( $pending_order->id ) );
	}

	/**
	 * The refund record is not a purchase; the original sale carries the invoice.
	 */
	public function test_refund_record_has_no_invoice() {
		$refund = parent::edd()->order->create_and_get( array( 'type' => 'refund' ) );

		$this->assertFalse( Order::has_invoice( $refund->id ) );
	}

	public function test_free_order_has_no_invoice_when_free_invoices_are_disabled() {
		edd_update_option( 'edd-invoices-disable-free', true );
		$free_order = parent::edd()->order->create_and_get(
			array(
				'subtotal' => 0,
				'tax'      => 0,
				'discount' => 0,
				'total'    => 0,
			)
		);

		$this->assertFalse( Order::has_invoice( $free_order->id ) );
	}

	public function test_free_order_has_an_invoice_while_free_invoices_are_allowed() {
		$free_order = parent::edd()->order->create_and_get(
			array(
				'subtotal' => 0,
				'tax'      => 0,
				'discount' => 0,
				'total'    => 0,
			)
		);

		$this->assertTrue( Order::has_invoice( $free_order->id ) );
	}

	public function test_missing_order_has_no_invoice() {
		$this->assertFalse( Order::has_invoice( PHP_INT_MAX ) );
	}

	/**
	 * The Pro helper is a released public function, so it must keep answering by the same rules.
	 */
	public function test_pro_helper_matches_the_shared_rule() {
		if ( ! function_exists( 'edd_invoices_order_has_invoice' ) ) {
			$this->markTestSkipped( 'The invoice helper functions load with EDD Pro invoices.' );
		}
		$refund = parent::edd()->order->create_and_get( array( 'type' => 'refund' ) );

		$this->assertFalse( edd_invoices_order_has_invoice( $refund->id ) );
	}
}
