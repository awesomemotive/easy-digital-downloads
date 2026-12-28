<?php
/**
 * Trust Cloudflare Upgrade
 *
 * @package     EDD\Upgrades\Settings
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Upgrades\Settings;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\EventManagement\SubscriberInterface;
use EDD\Utils\IP\Resolver;
use EDD\Utils\IP\TrustedProxies;

/**
 * Turns on Trust Cloudflare the first time a store manager loads the admin through Cloudflare.
 *
 * Anyone can send a request through Cloudflare's edge, but only a site proxied by Cloudflare
 * can receive a store manager's logged-in request that way. It runs once, so the owner can
 * turn the setting back off.
 *
 * @since 3.7.4
 */
class TrustCloudflare implements SubscriberInterface {

	/**
	 * The name of the upgrade.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const UPGRADE_NAME = 'ip_trust_cloudflare_detected';

	/**
	 * Get the events to subscribe to.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public static function get_subscribed_events() {
		if ( edd_has_upgrade_completed( self::UPGRADE_NAME ) ) {
			return array();
		}

		return array(
			'admin_init' => 'maybe_trust_cloudflare',
		);
	}

	/**
	 * Turns on Trust Cloudflare when a store manager's request came through Cloudflare.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function maybe_trust_cloudflare() {
		if ( ! current_user_can( 'manage_shop_settings' ) ) {
			return;
		}

		// Direct mode is the owner's choice to trust no proxy at all.
		if ( ( new TrustedProxies() )->is_direct() ) {
			return;
		}

		if ( ! ( new Resolver() )->is_proxied_by_untrusted_cloudflare() ) {
			return;
		}

		edd_update_option( 'ip_trust_cloudflare', true );
		edd_set_upgrade_complete( self::UPGRADE_NAME );
	}
}
