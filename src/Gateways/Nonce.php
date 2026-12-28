<?php
/**
 * Gateway nonce.
 *
 * @package     EDD\Gateways
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Gateways;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Creates and verifies the nonce checkout hands to a gateway with its purchase data.
 *
 * @since 3.7.4
 */
class Nonce {

	/**
	 * The nonce action.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const ACTION = 'edd-gateway';

	/**
	 * Creates the nonce for the purchase data checkout sends to a gateway.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	public static function create(): string {
		return wp_create_nonce( self::ACTION );
	}

	/**
	 * Whether purchase data carries a valid gateway nonce.
	 *
	 * @since 3.7.4
	 *
	 * @param array $purchase_data The purchase data handed to the gateway.
	 * @return bool
	 */
	public static function verify( $purchase_data ): bool {
		$nonce = $purchase_data['gateway_nonce'] ?? null;

		return is_string( $nonce ) && wp_verify_nonce( $nonce, self::ACTION );
	}
}
