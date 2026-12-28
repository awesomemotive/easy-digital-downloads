<?php
/**
 * PayPal order fixtures shared by the PayPal tests.
 *
 * @package     EDD\Tests\Gateways\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways\PayPal;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\Helpers;

/**
 * Builds orders paid through PayPal, and the checkout purchase data PayPal orders are built from.
 *
 * @since 3.7.4
 */
trait PayPalOrders {

	/**
	 * Creates an order paid through PayPal whose primary transaction carries the given capture ID.
	 *
	 * @param string $capture_id The PayPal capture ID.
	 * @param string $status     The order status.
	 * @return \EDD\Orders\Order
	 */
	protected function create_paypal_order( string $capture_id, string $status ): \EDD\Orders\Order {
		$order_id = Helpers\EDD_Helper_Payment::create_simple_payment(
			array(
				'gateway' => 'paypal_commerce',
			)
		);
		edd_update_order(
			$order_id,
			array(
				'gateway' => 'paypal_commerce',
				'status'  => $status,
			)
		);
		// Webhooks match the capture against the order's primary transaction, which the helper has already created.
		$primary_transaction = edd_get_order_transactions(
			array(
				'object_id'   => $order_id,
				'object_type' => 'order',
				'number'      => 1,
			)
		);
		edd_update_order_transaction(
			$primary_transaction[0]->id,
			array(
				'transaction_id' => $capture_id,
				'gateway'        => 'paypal_commerce',
			)
		);

		return edd_get_order( $order_id );
	}

	/**
	 * Builds the purchase data for a one-item checkout of a download at its price.
	 *
	 * @param int    $download_id  The download.
	 * @param float  $price        The download's price.
	 * @param string $purchase_key The purchase key.
	 * @return array
	 */
	protected function checkout_purchase_data( int $download_id, float $price, string $purchase_key ): array {
		return array(
			'price'         => $price,
			'subtotal'      => $price,
			'tax'           => 0.0,
			'discount'      => 0.0,
			'user_email'    => 'buyer@edd.test',
			'purchase_key'  => $purchase_key,
			'currency'      => 'USD',
			'gateway_nonce' => wp_create_nonce( 'edd-gateway' ),
			'downloads'     => array(
				array(
					'id'       => $download_id,
					'quantity' => 1,
				),
			),
			'user_info'     => array(
				'id'         => 0,
				'email'      => 'buyer@edd.test',
				'first_name' => 'Pat',
				'last_name'  => 'Buyer',
				'discount'   => 'none',
				'address'    => array(),
			),
			'cart_details'  => array(
				array(
					'name'        => 'Test Download',
					'id'          => $download_id,
					'item_number' => array(
						'id'       => $download_id,
						'quantity' => 1,
					),
					'item_price'  => $price,
					'quantity'    => 1,
					'discount'    => 0.0,
					'subtotal'    => $price,
					'tax'         => 0.0,
					'fees'        => array(),
					'price'       => $price,
				),
			),
		);
	}
}
