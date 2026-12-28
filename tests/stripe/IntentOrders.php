<?php
/**
 * Order fixtures for the Stripe intent lookups.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Creates the Stripe orders an intent lookup finds by meta.
 *
 * @since 3.7.4
 */
trait IntentOrders {

	/**
	 * Creates a Stripe order in the given status that carries the intent ID in its meta.
	 *
	 * @since 3.7.4
	 *
	 * @param string $intent_id    The Stripe Intent ID.
	 * @param string $status       The order status.
	 * @param string $date_created Optional creation date in GMT; defaults to now.
	 * @return int The order ID.
	 */
	protected function add_order_for_intent( string $intent_id, string $status = 'complete', string $date_created = '' ): int {
		$args = array(
			'status'  => $status,
			'gateway' => 'stripe',
			'total'   => 10,
		);
		if ( $date_created ) {
			$args['date_created'] = $date_created;
		}

		$order_id = parent::edd()->order->create( $args );
		edd_add_order_meta( $order_id, '_edds_stripe_payment_intent_id', $intent_id );

		return $order_id;
	}
}
