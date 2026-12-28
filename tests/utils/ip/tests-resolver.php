<?php
/**
 * Tests for client IP resolution.
 *
 * @package   EDD\Tests\Utils\IP
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Utils\IP;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Utils\IP\Cloudflare;
use EDD\Utils\IP\Resolver as IP_Resolver;
use EDD\Utils\Transient;

/**
 * Tests how edd_get_ip() chooses the client address from the request.
 *
 * Every per-IP rate limiter keys on this value, so a header a caller can write must never be able to
 * pick the bucket.
 *
 * @group edd_ip
 */
class Resolver extends EDD_UnitTestCase {

	/**
	 * A public address the web server saw the request come from.
	 *
	 * @var string
	 */
	const PUBLIC_REMOTE_ADDR = '203.0.113.7';

	/**
	 * An address a caller writes into a request header.
	 *
	 * @var string
	 */
	const HEADER_ADDRESS = '198.51.100.9';

	/**
	 * An address on a private network, where a local proxy or load balancer lives.
	 *
	 * @var string
	 */
	const PRIVATE_PROXY = '10.0.0.2';

	/**
	 * An address inside Cloudflare's bundled edge ranges.
	 *
	 * @var string
	 */
	const CLOUDFLARE_EDGE = '104.16.0.1';

	/**
	 * The request keys these tests write, as they were found. Null means the key was absent.
	 *
	 * @var array
	 */
	private $original_server = array();

	public function set_up() {
		parent::set_up();

		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'HTTP_CF_CONNECTING_IP' ) as $key ) {
			$this->original_server[ $key ] = $_SERVER[ $key ] ?? null;
			unset( $_SERVER[ $key ] );
		}

		$_SERVER['REMOTE_ADDR'] = self::PUBLIC_REMOTE_ADDR;
	}

	public function tear_down() {
		delete_option( Cloudflare::OPTION_NAME );

		foreach ( $this->original_server as $key => $value ) {
			if ( is_null( $value ) ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}

		parent::tear_down();
	}

	public function test_remote_addr_is_used_when_no_forwarded_header_is_sent() {
		$this->assertSame( self::PUBLIC_REMOTE_ADDR, edd_get_ip() );
	}

	public function test_forwarded_for_address_from_public_remote_addr_is_not_used() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', 10.0.0.2';

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, edd_get_ip() );
	}

	public function test_client_ip_header_is_not_used() {
		$_SERVER['HTTP_CLIENT_IP']       = self::HEADER_ADDRESS;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.44';

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, edd_get_ip() );
	}

	public function test_invalid_remote_addr_falls_back_to_loopback() {
		$_SERVER['REMOTE_ADDR'] = 'not-an-address';

		$this->assertSame( '127.0.0.1', edd_get_ip() );
	}

	public function test_missing_remote_addr_falls_back_to_loopback() {
		unset( $_SERVER['REMOTE_ADDR'] );

		$this->assertSame( '127.0.0.1', edd_get_ip() );
	}

	public function test_ip_filter_receives_the_resolved_address() {
		$received_address = null;
		$filter           = function ( $ip ) use ( &$received_address ) {
			$received_address = $ip;

			return $ip;
		};
		add_filter( 'edd_get_ip', $filter );

		edd_get_ip();
		remove_filter( 'edd_get_ip', $filter );

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, $received_address );
	}

	public function test_ip_filter_return_value_is_used() {
		$filter = function () {
			return '192.0.2.200';
		};
		add_filter( 'edd_get_ip', $filter );

		$filtered_address = edd_get_ip();
		remove_filter( 'edd_get_ip', $filter );

		$this->assertSame( '192.0.2.200', $filtered_address );
	}

	public function test_forwarded_for_from_public_remote_addr_is_ignored() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, $this->resolve() );
	}

	public function test_client_ip_header_is_never_read() {
		$_SERVER['REMOTE_ADDR']    = self::PRIVATE_PROXY;
		$_SERVER['HTTP_CLIENT_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PRIVATE_PROXY, $this->resolve() );
	}

	public function test_forwarded_for_from_private_network_proxy_is_honored() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_rightmost_untrusted_forwarded_entry_is_chosen_over_leftmost() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.44, ' . self::HEADER_ADDRESS . ', 10.0.0.3';

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_forwarded_for_of_only_trusted_hops_falls_back_to_remote_addr() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.168.1.5, 10.0.0.3';

		$this->assertSame( self::PRIVATE_PROXY, $this->resolve() );
	}

	public function test_invalid_forwarded_entry_stops_the_walk_at_remote_addr() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', unknown';

		$this->assertSame( self::PRIVATE_PROXY, $this->resolve() );
	}

	public function test_port_is_stripped_from_ipv4_forwarded_entry() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ':51234';

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_port_and_brackets_are_stripped_from_ipv6_forwarded_entry() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '[2001:db8::9]:51234';

		$this->assertSame( '2001:db8::9', $this->resolve() );
	}

	public function test_bare_ipv6_forwarded_entry_keeps_its_last_group() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '2001:db8::9';

		$this->assertSame( '2001:db8::9', $this->resolve() );
	}

	public function test_cf_connecting_ip_is_honored_from_cloudflare_edge() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_cf_connecting_ip_is_ignored_from_outside_cloudflare() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, $this->resolve() );
	}

	public function test_cloudflare_edge_without_valid_cf_connecting_ip_resolves_to_the_edge() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = 'not-an-address';
		$_SERVER['HTTP_X_FORWARDED_FOR']  = self::HEADER_ADDRESS;

		$this->assertSame( self::CLOUDFLARE_EDGE, $this->resolve() );
	}

	public function test_cloudflare_hop_behind_a_local_proxy_is_skipped() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']          = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', ' . self::CLOUDFLARE_EDGE;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_cf_connecting_ip_is_ignored_unless_cloudflare_is_trusted() {
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::CLOUDFLARE_EDGE, $this->resolve() );
	}

	public function test_cloudflare_hop_is_the_client_unless_cloudflare_is_trusted() {
		$_SERVER['REMOTE_ADDR']          = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', ' . self::CLOUDFLARE_EDGE;

		$this->assertSame( self::CLOUDFLARE_EDGE, $this->resolve() );
	}

	public function test_only_one_cloudflare_hop_is_skipped() {
		$this->trust_cloudflare();
		$client_on_cloudflare            = '104.16.0.2';
		$_SERVER['REMOTE_ADDR']          = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', ' . $client_on_cloudflare . ', ' . self::CLOUDFLARE_EDGE;

		$this->assertSame( $client_on_cloudflare, $this->resolve() );
	}

	public function test_ipv4_mapped_private_proxy_is_trusted() {
		$_SERVER['REMOTE_ADDR']          = '::ffff:' . self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_ipv4_mapped_remote_addr_resolves_to_its_ipv4_form() {
		$_SERVER['REMOTE_ADDR'] = '::ffff:' . self::PUBLIC_REMOTE_ADDR;

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, $this->resolve() );
	}

	public function test_shared_address_space_proxy_is_trusted() {
		$_SERVER['REMOTE_ADDR']          = '100.64.0.5';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_direct_mode_ignores_forwarded_for_from_a_private_proxy() {
		$this->set_mode( 'direct' );
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PRIVATE_PROXY, $this->resolve() );
	}

	public function test_direct_mode_ignores_cf_connecting_ip_from_cloudflare_edge() {
		$this->set_mode( 'direct' );
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::CLOUDFLARE_EDGE, $this->resolve() );
	}

	public function test_unknown_mode_is_treated_as_automatic() {
		$this->set_mode( 'legacy' );
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_custom_mode_trusts_a_configured_ipv4_range() {
		$this->set_mode( 'custom', "192.0.2.0/24\n" );
		$_SERVER['REMOTE_ADDR']          = '192.0.2.10';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_custom_mode_trusts_a_configured_ipv6_range() {
		$this->set_mode( 'custom', "192.0.2.0/24\r\n2001:db8:1::/48" );
		$_SERVER['REMOTE_ADDR']          = '2001:db8:1::10';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_custom_mode_still_trusts_loopback() {
		$this->set_mode( 'custom', '192.0.2.0/24' );
		$_SERVER['REMOTE_ADDR']          = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_custom_mode_does_not_trust_unlisted_private_networks() {
		$this->set_mode( 'custom', '192.0.2.0/24' );
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PRIVATE_PROXY, $this->resolve() );
	}

	public function test_custom_mode_honors_cf_connecting_ip_when_cloudflare_is_trusted() {
		$this->set_mode( 'custom', '192.0.2.0/24' );
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_custom_mode_skips_a_cloudflare_hop_behind_a_listed_proxy() {
		$this->set_mode( 'custom', '192.0.2.0/24' );
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']          = '192.0.2.10';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', ' . self::CLOUDFLARE_EDGE;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_trusted_proxies_filter_can_trust_a_public_proxy() {
		add_filter(
			'edd/ip/trusted_proxies',
			function ( $proxies ) {
				$proxies[] = self::PUBLIC_REMOTE_ADDR;

				return $proxies;
			}
		);
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_trusted_proxies_filter_cannot_override_direct_mode() {
		$this->set_mode( 'direct' );
		add_filter(
			'edd/ip/trusted_proxies',
			function () {
				return array( self::PUBLIC_REMOTE_ADDR );
			}
		);
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, $this->resolve() );
	}

	public function test_cloudflare_ranges_filter_replaces_the_edge_ranges() {
		$this->trust_cloudflare();
		add_filter(
			'edd/ip/cloudflare_ranges',
			function () {
				return array( '203.0.113.0/24' );
			}
		);
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_refreshed_cloudflare_ranges_replace_the_bundled_list() {
		$this->trust_cloudflare();
		( new Transient( Cloudflare::OPTION_NAME ) )->set( array( '203.0.113.0/24' ) );
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_expired_cloudflare_ranges_fall_back_to_the_bundled_list() {
		$this->trust_cloudflare();
		( new Transient( Cloudflare::OPTION_NAME, '-1 day' ) )->set( array( '203.0.113.0/24' ) );
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::PUBLIC_REMOTE_ADDR, $this->resolve() );
	}

	public function test_resolver_falls_back_to_loopback_without_a_valid_remote_addr() {
		$_SERVER['REMOTE_ADDR']          = 'not-an-address';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertSame( '127.0.0.1', $this->resolve() );
	}

	public function test_forwarded_address_from_a_public_proxy_is_reported_as_ignored() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertTrue( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_forwarded_address_the_web_server_already_applied_is_not_reported_as_ignored() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::PUBLIC_REMOTE_ADDR;
		$_SERVER['HTTP_X_FORWARDED_FOR']  = self::PUBLIC_REMOTE_ADDR;

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_private_forwarded_address_is_not_reported_as_ignored() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.168.1.5';

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_client_behind_an_untrusted_cdn_hop_is_reported_as_ignored() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', 203.0.113.50';

		$this->assertTrue( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_resolved_forwarded_client_is_not_reported_as_ignored() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_untrusted_cloudflare_edge_is_recognized() {
		$_SERVER['REMOTE_ADDR'] = self::CLOUDFLARE_EDGE;

		$this->assertTrue( ( new IP_Resolver() )->is_from_untrusted_cloudflare() );
	}

	public function test_trusted_cloudflare_edge_is_not_reported_as_untrusted() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR'] = self::CLOUDFLARE_EDGE;

		$this->assertFalse( ( new IP_Resolver() )->is_from_untrusted_cloudflare() );
	}

	public function test_cloudflare_edge_is_untrusted_in_direct_mode_despite_the_opt_in() {
		$this->set_mode( 'direct' );
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR'] = self::CLOUDFLARE_EDGE;

		$this->assertTrue( ( new IP_Resolver() )->is_from_untrusted_cloudflare() );
	}

	/**
	 * A load balancer between Cloudflare and the server is the connecting address, so the edge is only in the header.
	 */
	public function test_untrusted_cloudflare_edge_behind_a_private_proxy_is_recognized() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', ' . self::CLOUDFLARE_EDGE;

		$this->assertTrue( ( new IP_Resolver() )->is_from_untrusted_cloudflare() );
	}

	public function test_request_proxied_by_untrusted_cloudflare_is_recognized() {
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertTrue( ( new IP_Resolver() )->is_proxied_by_untrusted_cloudflare() );
	}

	public function test_cloudflare_edge_without_connecting_ip_is_not_recognized_as_proxying() {
		$_SERVER['REMOTE_ADDR'] = self::CLOUDFLARE_EDGE;

		$this->assertFalse( ( new IP_Resolver() )->is_proxied_by_untrusted_cloudflare() );
	}

	/**
	 * Dedicated CDN Egress IPs are outside Cloudflare's published ranges, so Trust Cloudflare cannot cover them.
	 */
	public function test_cloudflare_header_from_an_unlisted_public_proxy_is_recognized_as_dedicated_egress() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertTrue( ( new IP_Resolver() )->is_from_unlisted_cloudflare_egress() );
	}

	public function test_listed_dedicated_egress_ip_is_not_reported_as_unlisted() {
		$this->set_mode( 'custom', self::PUBLIC_REMOTE_ADDR );
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->is_from_unlisted_cloudflare_egress() );
	}

	public function test_listed_dedicated_egress_ip_resolves_to_the_visitor() {
		$this->set_mode( 'custom', self::PUBLIC_REMOTE_ADDR );
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;
		$_SERVER['HTTP_X_FORWARDED_FOR']  = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_cloudflare_edge_is_not_reported_as_dedicated_egress() {
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->is_from_unlisted_cloudflare_egress() );
	}

	/**
	 * Cloudflare's egress addresses are public, so a private connecting address is the store's own proxy.
	 */
	public function test_private_connecting_address_is_not_reported_as_dedicated_egress() {
		$this->set_mode( 'custom', '192.0.2.1' );
		$_SERVER['REMOTE_ADDR']           = self::PRIVATE_PROXY;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->is_from_unlisted_cloudflare_egress() );
	}

	public function test_request_without_cf_connecting_ip_is_not_reported_as_dedicated_egress() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->is_from_unlisted_cloudflare_egress() );
	}

	/**
	 * Lite has no refresh, so China Network stores rely on the bundled JD Cloud ranges.
	 */
	public function test_china_network_edge_is_trusted_from_the_bundled_ranges() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = '14.204.96.225';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_cloudflare_edge_behind_an_overwriting_local_proxy_uses_cf_connecting_ip() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR']  = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_cloudflare_edge_behind_an_overwriting_local_proxy_is_not_reported_as_ignored() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR']  = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_invalid_forwarded_entry_stops_the_walk_at_the_connecting_address() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', not-an-address, 10.0.0.3';

		$this->assertSame( self::PRIVATE_PROXY, $this->resolve() );
	}

	public function test_ipv4_mapped_forwarded_entry_resolves_to_its_ipv4_form() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '::ffff:' . self::HEADER_ADDRESS;

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_ipv6_address_resolves_to_its_canonical_spelling() {
		$_SERVER['REMOTE_ADDR'] = '2001:DB8:0:0:0:0:0:9';

		$this->assertSame( '2001:db8::9', $this->resolve() );
	}

	public function test_forwarded_client_in_another_ipv6_spelling_is_not_reported_as_ignored() {
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '2001:4860::9';
		$_SERVER['HTTP_X_FORWARDED_FOR']  = '2001:4860:0:0:0:0:0:9';
		$this->trust_cloudflare();

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_trusted_cloudflare_hop_behind_a_local_proxy_is_not_reported_as_ignored() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']          = '127.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', ' . self::CLOUDFLARE_EDGE;

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_nothing_is_reported_as_ignored_without_a_remote_addr() {
		unset( $_SERVER['REMOTE_ADDR'] );
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->ignores_forwarded_headers() );
	}

	public function test_public_entry_left_of_the_forwarded_client_is_reported_as_client_side() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS . ', 203.0.113.50';

		$this->assertTrue( ( new IP_Resolver() )->ignores_only_client_side_addresses() );
	}

	public function test_untrusted_public_connecting_proxy_is_not_reported_as_client_side() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;

		$this->assertFalse( ( new IP_Resolver() )->ignores_only_client_side_addresses() );
	}

	public function test_non_string_trusted_proxies_from_the_filter_are_skipped() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::HEADER_ADDRESS;
		$filter                          = function ( $proxies ) {
			return array_merge( $proxies, array( null, array( '10.0.0.0/8' ) ) );
		};
		add_filter( 'edd/ip/trusted_proxies', $filter );

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	public function test_non_string_cloudflare_ranges_from_the_filter_are_skipped() {
		$this->trust_cloudflare();
		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::HEADER_ADDRESS;
		$filter                           = function ( $ranges ) {
			return array_merge( $ranges, array( null, array( '104.16.0.0/13' ) ) );
		};
		add_filter( 'edd/ip/cloudflare_ranges', $filter );

		$this->assertSame( self::HEADER_ADDRESS, $this->resolve() );
	}

	/**
	 * Resolves the client address for the current request.
	 *
	 * @return string
	 */
	private function resolve() {
		return ( new IP_Resolver() )->get();
	}

	/**
	 * Sets the IP detection mode, and the custom proxy list, for this test only.
	 *
	 * @param string $mode           The detection mode.
	 * @param string $custom_proxies The custom proxy list, one per line.
	 */
	private function set_mode( $mode, $custom_proxies = '' ) {
		add_filter(
			'edd_get_option_ip_address_detection',
			function () use ( $mode ) {
				return $mode;
			}
		);
		add_filter(
			'edd_get_option_ip_trusted_proxies',
			function () use ( $custom_proxies ) {
				return $custom_proxies;
			}
		);
	}

	/**
	 * Turns on the Trust Cloudflare setting for this test only.
	 */
	private function trust_cloudflare() {
		add_filter( 'edd_get_option_ip_trust_cloudflare', '__return_true' );
	}
}
