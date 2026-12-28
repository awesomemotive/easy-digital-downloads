<?php
/**
 * Data provider for the order statuses that settle a Stripe intent.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Lists the statuses literally, so dropping one from the production list fails a case.
 *
 * @since 3.7.4
 */
trait SettledStatuses {

	/**
	 * Order statuses of an order that already took the payment for an intent.
	 *
	 * @since 3.7.4
	 *
	 * @return array<string, array{string}>
	 */
	public function settled_status_provider() {
		return array(
			'complete'           => array( 'complete' ),
			'refunded'           => array( 'refunded' ),
			'partially refunded' => array( 'partially_refunded' ),
			'revoked'            => array( 'revoked' ),
			'on hold'            => array( 'on_hold' ),
			'preapproval'        => array( 'preapproval' ),
		);
	}
}
