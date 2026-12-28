<?php
/**
 * Client IP resolution.
 *
 * @package     EDD\Utils\IP
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Utils\IP;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Resolves the client address, believing forwarded headers only from a trusted hop.
 *
 * @since 3.7.4
 */
class Resolver {

	/**
	 * Returned when the connecting address is missing or invalid.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const FALLBACK = '127.0.0.1';

	/**
	 * The forwarded headers the resolver reads, keyed by their $_SERVER name.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const FORWARDED_HEADERS = array(
		'HTTP_X_FORWARDED_FOR'  => 'X-Forwarded-For',
		'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP',
	);

	/**
	 * The trusted proxies.
	 *
	 * @since 3.7.4
	 * @var TrustedProxies
	 */
	private $trusted_proxies;

	/**
	 * Cloudflare's edge.
	 *
	 * @since 3.7.4
	 * @var Cloudflare
	 */
	private $cloudflare;

	/**
	 * Reads the trusted proxies and Cloudflare's edge.
	 *
	 * @since 3.7.4
	 */
	public function __construct() {
		$this->trusted_proxies = new TrustedProxies();
		$this->cloudflare      = new Cloudflare();
	}

	/**
	 * Gets the client IP address for the current request.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public function get(): string {
		$remote_addr = $this->get_server_ip( 'REMOTE_ADDR' );
		if ( ! $remote_addr ) {
			return self::FALLBACK;
		}

		if ( ! $this->trusts_forwarded_headers_from( $remote_addr ) ) {
			return $remote_addr;
		}

		if ( $this->is_trusted_cloudflare( $remote_addr ) ) {
			return $this->get_server_ip( 'HTTP_CF_CONNECTING_IP' ) ?? $remote_addr;
		}

		return $this->get_forwarded_client() ?? $remote_addr;
	}

	/**
	 * Whether the current request forwarded a public address that the resolver did not use.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function ignores_forwarded_headers(): bool {
		return ! empty( $this->get_ignored_addresses() );
	}

	/**
	 * Whether every forwarded address the resolver did not use sits left of the resolved client.
	 *
	 * The visitor's own VPN or corporate proxy writes there, and so does an untrusted proxy service
	 * on the store's side, so the request alone cannot tell which.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function ignores_only_client_side_addresses(): bool {
		$ignored_addresses = $this->get_ignored_addresses();

		return ! empty( $ignored_addresses ) && ! in_array( false, $ignored_addresses, true );
	}

	/**
	 * Whether the request came through a Cloudflare edge the store does not trust.
	 *
	 * The edge is the resolved address, so one a trusted local proxy reported counts too.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function is_from_untrusted_cloudflare(): bool {
		return ! $this->trusted_proxies->trusts_cloudflare() && $this->cloudflare->contains( $this->get() );
	}

	/**
	 * Whether the request carried CF-Connecting-IP from a public address outside Cloudflare's published ranges.
	 *
	 * Dedicated CDN Egress IPs connect this way, and only a Custom trusted proxy entry covers them.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function is_from_unlisted_cloudflare_egress(): bool {
		$remote_addr = $this->get_server_ip( 'REMOTE_ADDR' );
		if ( ! $remote_addr || ! $this->get_server_ip( 'HTTP_CF_CONNECTING_IP' ) ) {
			return false;
		}

		return $this->is_public( $remote_addr ) && ! $this->cloudflare->contains( $remote_addr ) && ! $this->is_trusted_hop( $remote_addr );
	}

	/**
	 * Whether Cloudflare proxied the request, through an edge the store does not trust.
	 *
	 * Cloudflare sends CF-Connecting-IP on every request it proxies to the origin.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	public function is_proxied_by_untrusted_cloudflare(): bool {
		return $this->get_server_ip( 'HTTP_CF_CONNECTING_IP' ) && $this->is_from_untrusted_cloudflare();
	}

	/**
	 * Gets the first untrusted address in X-Forwarded-For, reading from the right.
	 *
	 * Each proxy appends the address it saw, so only the entries to the right of the first untrusted one
	 * were written by infrastructure; anything to its left came from the client.
	 *
	 * When the store trusts Cloudflare, one edge hop is allowed for a local proxy behind it, and the
	 * entry to its left is the client: Cloudflare is the outermost edge, so nothing beyond it is.
	 *
	 * @since 3.7.4
	 * @return string|null Null when no untrusted address is found.
	 */
	private function get_forwarded_client(): ?string {
		$passed_an_edge = false;
		foreach ( $this->get_forwarded_for_addresses() as $ip ) {
			// An entry a trusted hop could not have written leaves everything to its left unverifiable.
			if ( ! $ip ) {
				return null;
			}

			if ( $passed_an_edge ) {
				return $ip;
			}

			if ( $this->is_trusted_cloudflare( $ip ) ) {
				$passed_an_edge = true;
				continue;
			}

			if ( ! $this->trusted_proxies->is_trusted( $ip ) ) {
				return $ip;
			}
		}

		// A local proxy that overwrites the header leaves only the edge, which sent CF-Connecting-IP.
		return $passed_an_edge ? $this->get_server_ip( 'HTTP_CF_CONNECTING_IP' ) : null;
	}

	/**
	 * Gets each forwarded public address the resolver did not use.
	 *
	 * @since 3.7.4
	 * @return bool[] One entry per ignored address: whether it sits left of the resolved client in X-Forwarded-For.
	 */
	private function get_ignored_addresses(): array {
		$remote_addr = $this->get_server_ip( 'REMOTE_ADDR' );
		if ( ! $remote_addr ) {
			return array();
		}

		$client_ip         = $this->get();
		$ignored_addresses = array();

		$cloudflare_client = $this->get_server_ip( 'HTTP_CF_CONNECTING_IP' );
		if ( $cloudflare_client && $this->is_ignored( $cloudflare_client, $client_ip ) ) {
			$ignored_addresses[] = false;
		}

		// Only a client taken from the headers has client-side entries to its left.
		$is_left_of_client = false;
		foreach ( array_filter( $this->get_forwarded_for_addresses() ) as $ip ) {
			if ( $ip === $client_ip && $client_ip !== $remote_addr ) {
				$is_left_of_client = true;
			} elseif ( $this->is_ignored( $ip, $client_ip ) ) {
				$ignored_addresses[] = $is_left_of_client;
			}
		}

		return $ignored_addresses;
	}

	/**
	 * Whether a forwarded address is public, untrusted, and not the one the resolver used.
	 *
	 * A forwarded address matching the resolved one was already applied, by the resolver or by the
	 * web server, and a private one came from the visitor's own network.
	 *
	 * @since 3.7.4
	 *
	 * @param string $ip        A validated forwarded address.
	 * @param string $client_ip The resolved client address.
	 * @return bool
	 */
	private function is_ignored( string $ip, string $client_ip ): bool {
		return $ip !== $client_ip && $this->is_public( $ip ) && ! $this->is_trusted_hop( $ip );
	}

	/**
	 * Gets the X-Forwarded-For entries, nearest hop first.
	 *
	 * @since 3.7.4
	 * @return array<string|null> Each validated address, or null for an entry that is not one.
	 */
	private function get_forwarded_for_addresses(): array {
		if ( empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			return array();
		}

		$addresses = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each entry is validated as an IP below.
		foreach ( array_reverse( explode( ',', wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) as $entry ) {
			$addresses[] = Range::normalize( $this->strip_port( $entry ) );
		}

		return $addresses;
	}

	/**
	 * Whether forwarded headers from this connecting address are believed.
	 *
	 * @since 3.7.4
	 * @param string $remote_addr A validated connecting address.
	 * @return bool
	 */
	private function trusts_forwarded_headers_from( string $remote_addr ): bool {
		if ( $this->trusted_proxies->is_direct() ) {
			return false;
		}

		return $this->is_trusted_hop( $remote_addr );
	}

	/**
	 * Whether an address is a proxy or Cloudflare edge the store trusts.
	 *
	 * @since 3.7.4
	 * @param string $ip A validated IP address.
	 * @return bool
	 */
	private function is_trusted_hop( string $ip ): bool {
		return $this->is_trusted_cloudflare( $ip ) || $this->trusted_proxies->is_trusted( $ip );
	}

	/**
	 * Whether an address is a Cloudflare edge and the store trusts Cloudflare.
	 *
	 * @since 3.7.4
	 * @param string $ip A validated IP address.
	 * @return bool
	 */
	private function is_trusted_cloudflare( string $ip ): bool {
		return $this->trusted_proxies->trusts_cloudflare() && $this->cloudflare->contains( $ip );
	}

	/**
	 * Whether an address is outside the private and reserved ranges.
	 *
	 * @since 3.7.4
	 * @param string $ip A validated IP address.
	 * @return bool
	 */
	private function is_public( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Gets a validated IP address from a server variable.
	 *
	 * @since 3.7.4
	 * @param string $key The $_SERVER key.
	 * @return string|null
	 */
	private function get_server_ip( string $key ): ?string {
		if ( empty( $_SERVER[ $key ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated as an IP.
		return Range::normalize( wp_unslash( $_SERVER[ $key ] ) );
	}

	/**
	 * Removes a port, and the brackets around an IPv6 address, from a forwarded entry.
	 *
	 * @since 3.7.4
	 * @param string $entry One X-Forwarded-For entry.
	 * @return string
	 */
	private function strip_port( string $entry ): string {
		$entry = trim( $entry );

		if ( 0 === strpos( $entry, '[' ) ) {
			$closing_bracket = strpos( $entry, ']' );

			return false === $closing_bracket ? $entry : substr( $entry, 1, $closing_bracket - 1 );
		}

		// A bare IPv6 address has several colons; only IPv4 with a port has exactly one.
		if ( 1 === substr_count( $entry, ':' ) ) {
			return strstr( $entry, ':', true );
		}

		return $entry;
	}
}
