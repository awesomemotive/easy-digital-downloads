<?php
/**
 * Held order fixtures shared by the tests that need an order on hold.
 *
 * @package     EDD\Tests\Helpers
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Helpers;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Builds orders that are on hold.
 *
 * @since 3.7.4
 */
trait HeldOrders {

	/**
	 * Creates an order on hold, with the given hold reason when one is passed.
	 *
	 * @param string|array $reason The hold reason.
	 * @return \EDD\Orders\Order
	 */
	protected function create_held_order( $reason = '' ) {
		$order = static::edd()->order->create_and_get( array( 'status' => 'on_hold' ) );
		if ( ! empty( $reason ) ) {
			edd_update_order_meta( $order->id, 'hold_reason', $reason );
		}

		return edd_get_order( $order->id );
	}
}
