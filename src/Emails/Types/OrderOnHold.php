<?php
/**
 * The Order On Hold Email.
 *
 * @package     EDD\Emails\Types
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Emails\Types;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Order On Hold email, sent to the store.
 *
 * @since 3.7.4
 */
class OrderOnHold extends AdminOrderAlert {

	/**
	 * The email ID.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $id = 'order_on_hold';

	/**
	 * Whether the email should be sent.
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	protected function should_send() {
		// Emails should not be sent for imported orders.
		if ( edd_get_order_meta( $this->order->id, '_edd_imported', true ) ) {
			return false;
		}

		return parent::should_send();
	}
}
