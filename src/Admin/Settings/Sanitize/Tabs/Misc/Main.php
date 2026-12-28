<?php
/**
 * Sanitizes the Main section of the Misc tab.
 *
 * @package     EDD\Admin\Settings\Sanitize\Tabs\Misc
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Admin\Settings\Sanitize\Tabs\Misc;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Admin\Settings\Sanitize\Tabs\Section;
use EDD\Utils\IP\Range;

/**
 * Sanitizes the Main section of the Misc tab.
 *
 * @since 3.7.4
 */
class Main extends Section {

	/**
	 * The broadest IPv4 range a trusted proxy may be, the size of 10.0.0.0/8.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	const MIN_IPV4_PREFIX = 8;

	/**
	 * The broadest IPv6 range a trusted proxy may be, the size of fc00::/7.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	const MIN_IPV6_PREFIX = 7;

	/**
	 * Sanitizes the trusted proxies into one IP address or CIDR range per line.
	 *
	 * Entries that are neither are dropped and listed in a notice.
	 *
	 * @since 3.7.4
	 *
	 * @param string|array $value The posted proxies.
	 * @return string
	 */
	protected static function sanitize_ip_trusted_proxies( $value ) {
		$entries = is_array( $value ) ? $value : preg_split( '/[\r\n]+/', (string) $value );
		$entries = array_filter( array_map( 'trim', array_filter( $entries, 'is_string' ) ) );

		$valid_entries   = array_filter(
			$entries,
			function ( $entry ) {
				return Range::is_valid( $entry, self::MIN_IPV4_PREFIX, self::MIN_IPV6_PREFIX ) && ! Range::is_mapped_range( $entry );
			}
		);
		$invalid_entries = array_diff( $entries, $valid_entries );

		// Stored in the form the resolver compares against, so an IPv4-mapped address matches.
		$valid_entries = array_map(
			function ( $entry ) {
				return Range::normalize( $entry ) ?? $entry;
			},
			$valid_entries
		);

		if ( ! empty( $invalid_entries ) && function_exists( 'add_settings_error' ) ) {
			add_settings_error(
				'edd-notices',
				'edd-ip-trusted-proxies-invalid',
				sprintf(
					/* translators: %s: Comma-separated list of the entries that were removed. */
					__( 'These trusted proxies are not valid IP addresses or ranges, or are too broad, and were not saved: %s', 'easy-digital-downloads' ),
					esc_html( implode( ', ', $invalid_entries ) )
				),
				'error'
			);
		}

		return implode( "\n", array_unique( $valid_entries ) );
	}
}
