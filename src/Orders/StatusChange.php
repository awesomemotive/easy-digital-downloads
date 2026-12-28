<?php
/**
 * Order status changes.
 *
 * @package     EDD\Orders
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Orders;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Describes who is changing an order's status.
 *
 * @since 3.7.4
 */
class StatusChange {

	/**
	 * Whether a store admin is changing the order status on purpose, rather than a gateway or webhook.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public static function is_admin_decision(): bool {
		return is_admin() && ! wp_doing_ajax() && current_user_can( 'edit_shop_payments' );
	}
}
