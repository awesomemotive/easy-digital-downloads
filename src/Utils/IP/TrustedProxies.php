<?php
/**
 * Trusted proxies for client IP resolution.
 *
 * @package     EDD\Utils\IP
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Utils\IP;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Vendor\Symfony\Component\HttpFoundation\IpUtils;

/**
 * Decides which connecting addresses may speak for the client through a forwarded header.
 *
 * @since 3.7.4
 */
class TrustedProxies {

	/**
	 * Trust the loopback and private networks.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const MODE_AUTO = 'auto';

	/**
	 * Trust nothing; the connecting address is always the client.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const MODE_DIRECT = 'direct';

	/**
	 * Trust loopback plus the addresses the site owner listed.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const MODE_CUSTOM = 'custom';

	/**
	 * Networks no client on the public internet can connect from.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const PRIVATE_RANGES = array(
		'127.0.0.0/8',
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'100.64.0.0/10',
		'::1',
		'fc00::/7',
	);

	/**
	 * The loopback networks.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const LOOPBACK_RANGES = array(
		'127.0.0.0/8',
		'::1',
	);

	/**
	 * The configured detection mode.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	private $mode;

	/**
	 * Whether the site owner said the store is behind Cloudflare.
	 *
	 * @since 3.7.4
	 * @var bool
	 */
	private $is_behind_cloudflare;

	/**
	 * The trusted IPs and CIDR ranges, built on first use.
	 *
	 * @since 3.7.4
	 * @var string[]|null
	 */
	private $proxies;

	/**
	 * Reads the detection mode from the settings.
	 *
	 * @since 3.7.4
	 */
	public function __construct() {
		$mode       = edd_get_option( 'ip_address_detection', self::MODE_AUTO );
		$this->mode = in_array( $mode, array( self::MODE_DIRECT, self::MODE_CUSTOM ), true ) ? $mode : self::MODE_AUTO;

		$this->is_behind_cloudflare = (bool) edd_get_option( 'ip_trust_cloudflare', false );
	}

	/**
	 * Whether forwarded headers are ignored entirely.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function is_direct(): bool {
		return self::MODE_DIRECT === $this->mode;
	}

	/**
	 * Whether Cloudflare's edge may report the client address.
	 *
	 * Off unless the owner opts in: anyone can send a request through Cloudflare, with
	 * client IP headers of their choosing, to a store that is not behind it.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function trusts_cloudflare(): bool {
		return $this->is_behind_cloudflare && ! $this->is_direct();
	}

	/**
	 * Whether an address is a proxy whose forwarded header can be believed.
	 *
	 * @since 3.7.4
	 * @param string $ip A validated IP address.
	 * @return bool
	 */
	public function is_trusted( string $ip ): bool {
		if ( $this->is_direct() ) {
			return false;
		}

		try {
			return IpUtils::checkIp( $ip, $this->get_proxies() );
		} catch ( \RuntimeException $e ) {
			// PHP built without IPv6 support cannot compare an IPv6 address.
			return false;
		}
	}

	/**
	 * Gets the trusted IPs and CIDR ranges for the current mode.
	 *
	 * @since 3.7.4
	 * @return string[]
	 */
	private function get_proxies(): array {
		if ( is_null( $this->proxies ) ) {
			$proxies = self::MODE_CUSTOM === $this->mode
				? array_merge( self::LOOPBACK_RANGES, $this->get_custom_proxies() )
				: self::PRIVATE_RANGES;

			/**
			 * Filters the proxies trusted to report the client address in X-Forwarded-For.
			 *
			 * Not applied in Direct mode, which trusts nothing.
			 *
			 * @since 3.7.4
			 *
			 * @param string[] $proxies IP addresses and CIDR ranges.
			 * @param string   $mode    The detection mode: `auto` or `custom`.
			 */
			$this->proxies = array_values( array_filter( (array) apply_filters( 'edd/ip/trusted_proxies', $proxies, $this->mode ), 'is_string' ) );
		}

		return $this->proxies;
	}

	/**
	 * Gets the addresses the site owner listed, one per line.
	 *
	 * @since 3.7.4
	 * @return string[]
	 */
	private function get_custom_proxies(): array {
		$custom_proxies = (string) edd_get_option( 'ip_trusted_proxies', '' );

		return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $custom_proxies ) ) ) );
	}
}
