<?php
/**
 * IP address and CIDR range validation.
 *
 * @package     EDD\Utils\IP
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Utils\IP;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Validates the entries IP range lists are built from.
 *
 * @since 3.7.4
 */
class Range {

	/**
	 * Whether an entry is a single IP address or a CIDR range no broader than the minimum prefix.
	 *
	 * @since 3.7.4
	 *
	 * @param string $entry           A trimmed address or range.
	 * @param int    $min_ipv4_prefix The broadest IPv4 prefix accepted.
	 * @param int    $min_ipv6_prefix The broadest IPv6 prefix accepted.
	 * @return bool
	 */
	public static function is_valid( string $entry, int $min_ipv4_prefix = 0, int $min_ipv6_prefix = 0 ): bool {
		$parts = explode( '/', $entry, 2 );
		$ip    = filter_var( $parts[0], FILTER_VALIDATE_IP );
		if ( false === $ip ) {
			return false;
		}

		if ( 1 === count( $parts ) ) {
			return true;
		}

		$is_ipv4    = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 );
		$min_prefix = $is_ipv4 ? $min_ipv4_prefix : $min_ipv6_prefix;
		$max_prefix = $is_ipv4 ? 32 : 128;

		return ctype_digit( $parts[1] ) && (int) $parts[1] >= $min_prefix && (int) $parts[1] <= $max_prefix;
	}

	/**
	 * Gets the canonical form of an IP address, so one address compares equal however it was written.
	 *
	 * An IPv4-mapped IPv6 address returns its IPv4 form, so it matches IPv4 ranges.
	 *
	 * @since 3.7.4
	 *
	 * @param string $ip The candidate address.
	 * @return string|null Null when the address is not valid.
	 */
	public static function normalize( string $ip ): ?string {
		$ip = filter_var( trim( $ip ), FILTER_VALIDATE_IP );
		if ( false === $ip ) {
			return null;
		}

		$packed = inet_pton( $ip );
		if ( 16 === strlen( $packed ) && 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			$packed = substr( $packed, 12 );
		}

		return inet_ntop( $packed );
	}

	/**
	 * Whether an entry is an IPv4-mapped IPv6 range, which IPv4 addresses can never match.
	 *
	 * @since 3.7.4
	 *
	 * @param string $entry A trimmed address or range.
	 * @return bool
	 */
	public static function is_mapped_range( string $entry ): bool {
		$parts = explode( '/', $entry, 2 );
		if ( 2 !== count( $parts ) || false === filter_var( $parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return false;
		}

		return false !== filter_var( self::normalize( $parts[0] ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 );
	}
}
