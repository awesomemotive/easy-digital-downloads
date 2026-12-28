<?php
/**
 * Sends the Order On Hold email from a scheduled event.
 *
 * @package     EDD\Cron\Components
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Cron\Components;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Emails\Registry;
use EDD\Emails\Triggers;

/**
 * Order On Hold email cron component.
 *
 * @since 3.7.4
 */
class OrderOnHoldEmail extends Component {

	/**
	 * The component ID.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected static $id = 'order_on_hold_email';

	/**
	 * Gets the subscribed events.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public static function get_subscribed_events(): array {
		return array(
			Triggers::ORDER_ON_HOLD_HOOK => 'send_email',
		);
	}

	/**
	 * Sends the Order On Hold email if the order is still on hold.
	 *
	 * @since 3.7.4
	 *
	 * @param int $order_id The order ID.
	 * @return void
	 */
	public function send_email( $order_id ) {
		$order = edd_get_order( absint( $order_id ) );
		if ( ! $order || 'on_hold' !== $order->status ) {
			return;
		}

		Registry::get( 'order_on_hold', array( $order ) )->send();
	}
}
