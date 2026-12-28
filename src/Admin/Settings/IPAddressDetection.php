<?php
/**
 * IP Address Detection Warning Text
 *
 * @package     EDD\Admin\Settings
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Admin\Settings;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Text shared by the admin notice and Site Health test that warn about ignored forwarded IP headers.
 *
 * Strings are returned unescaped; callers escape for their output context.
 *
 * @since 3.7.4
 */
class IPAddressDetection {

	/**
	 * Gets the warning heading.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public static function get_warning_heading(): string {
		return __( 'Your store may be saving the wrong IP address for customers', 'easy-digital-downloads' );
	}

	/**
	 * Gets the advice for a request that came through an untrusted Cloudflare edge.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public static function get_cloudflare_advice(): string {
		return __( 'This page was loaded through Cloudflare. If your site is behind Cloudflare, set IP Address Detection to Automatic or Custom trusted proxies, and turn on Trust Cloudflare.', 'easy-digital-downloads' );
	}

	/**
	 * Gets the advice for a Cloudflare header sent from outside Cloudflare's published network.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public static function get_cloudflare_egress_advice(): string {
		return __( 'This page was loaded with a Cloudflare header from an address outside Cloudflare\'s published network. If your Cloudflare plan uses Dedicated CDN Egress IPs, choose Custom trusted proxies and add your egress IPs.', 'easy-digital-downloads' );
	}

	/**
	 * Gets the label for the link to the setting.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public static function get_review_label(): string {
		return __( 'Review IP Address Detection', 'easy-digital-downloads' );
	}

	/**
	 * Gets the URL of the settings tab that holds IP Address Detection.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public static function get_settings_url(): string {
		return edd_get_admin_url(
			array(
				'page' => 'edd-settings',
				'tab'  => 'misc',
			)
		);
	}
}
