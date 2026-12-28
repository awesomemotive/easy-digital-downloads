<?php
/**
 * Tests for the IP address detection Site Health test.
 *
 * @package     EDD\Tests\SiteHealth
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\SiteHealth;

use EDD\Admin\SiteHealth\Direct;
use EDD\Admin\SiteHealth\IPAddressDetection as IPAddressDetectionTest;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests that Site Health finds stores whose proxy the IP resolver does not trust.
 *
 * Those stores resolve every customer to the proxy's address, so they all share one rate limit bucket.
 *
 * @group edd_ip
 */
class IPAddressDetection extends EDD_UnitTestCase {

	/**
	 * A public address that is not a trusted proxy.
	 *
	 * @var string
	 */
	const PUBLIC_PROXY = '203.0.113.7';

	/**
	 * The customer address a proxy forwards.
	 *
	 * @var string
	 */
	const CUSTOMER_ADDRESS = '198.51.100.9';

	/**
	 * The request keys these tests write, as they were found. Null means the key was absent.
	 *
	 * @var array
	 */
	private $original_server = array();

	/**
	 * The current user before the test ran.
	 *
	 * @var int
	 */
	private $original_user_id;

	public function set_up() {
		parent::set_up();

		$this->original_user_id = get_current_user_id();

		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'HTTP_CF_CONNECTING_IP' ) as $key ) {
			$this->original_server[ $key ] = $_SERVER[ $key ] ?? null;
			unset( $_SERVER[ $key ] );
		}

		$_SERVER['REMOTE_ADDR'] = self::PUBLIC_PROXY;
	}

	public function tear_down() {
		foreach ( $this->original_server as $key => $value ) {
			if ( is_null( $value ) ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}

		wp_set_current_user( $this->original_user_id );

		parent::tear_down();
	}

	public function test_store_managers_get_the_test() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertArrayHasKey( 'edd_ip_address_detection', ( new Direct() )->get() );
	}

	public function test_ip_address_detection_test_skips_cron() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$tests = ( new Direct() )->get();

		$this->assertTrue( $tests['edd_ip_address_detection']['skip_cron'] );
	}

	public function test_users_without_settings_access_do_not_get_the_test() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertArrayNotHasKey( 'edd_ip_address_detection', ( new Direct() )->get() );
	}

	public function test_request_without_forwarded_headers_is_good() {
		$this->assertSame( 'good', $this->run_test()['status'] );
	}

	public function test_forwarded_for_from_an_untrusted_proxy_is_critical() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$result = $this->run_test();

		$this->assertSame( 'critical', $result['status'] );
		$this->assertStringContainsString( self::PUBLIC_PROXY, $result['description'] );
		$this->assertStringContainsString( self::CUSTOMER_ADDRESS, $result['description'] );
		$this->assertStringContainsString( 'tab=misc', $result['actions'] );
	}

	public function test_cloudflare_header_from_outside_cloudflare_is_critical() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::CUSTOMER_ADDRESS;

		$this->assertSame( 'critical', $this->run_test()['status'] );
	}

	public function test_forwarded_for_from_a_private_network_proxy_is_good() {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.2';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertSame( 'good', $this->run_test()['status'] );
	}

	public function test_cloudflare_header_from_a_trusted_cloudflare_edge_is_good() {
		add_filter( 'edd_get_option_ip_trust_cloudflare', '__return_true' );
		$_SERVER['REMOTE_ADDR']           = '104.16.0.1';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::CUSTOMER_ADDRESS;

		$this->assertSame( 'good', $this->run_test()['status'] );
	}

	/**
	 * Cloudflare trust is opt-in, so a Cloudflare store has to be pointed at the setting by name.
	 */
	public function test_cloudflare_header_from_an_untrusted_cloudflare_edge_suggests_trusting_cloudflare() {
		$_SERVER['REMOTE_ADDR']           = '104.16.0.1';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::CUSTOMER_ADDRESS;

		$result = $this->run_test();

		$this->assertSame( 'critical', $result['status'] );
		$this->assertStringContainsString( 'Trust Cloudflare', $result['description'] );
		$this->assertStringNotContainsString( 'Dedicated CDN Egress', $result['description'] );
	}

	/**
	 * Trust Cloudflare cannot cover Dedicated CDN Egress IPs, so those stores have to be sent to Custom.
	 */
	public function test_cloudflare_header_from_outside_cloudflare_suggests_custom_for_dedicated_egress() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::CUSTOMER_ADDRESS;

		$result = $this->run_test();

		$this->assertSame( 'critical', $result['status'] );
		$this->assertStringContainsString( 'Dedicated CDN Egress', $result['description'] );
		$this->assertStringContainsString( 'Custom trusted proxies', $result['description'] );
	}

	/**
	 * Custom mode drops the private-network trust, so the advice has to name the connecting address too.
	 */
	public function test_advice_for_a_public_proxy_names_the_connecting_address() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertStringContainsString( 'connecting address', $this->run_test()['description'] );
	}

	/**
	 * A web server that already restored the visitor into REMOTE_ADDR still passes the header on.
	 */
	public function test_forwarded_header_matching_the_connecting_address_is_good() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::PUBLIC_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR']  = self::PUBLIC_PROXY;

		$this->assertSame( 'good', $this->run_test()['status'] );
	}

	/**
	 * A visitor's own office proxy reports a private address no store-side proxy would forward.
	 */
	public function test_private_forwarded_address_is_good() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.168.1.5';

		$this->assertSame( 'good', $this->run_test()['status'] );
	}

	/**
	 * An untrusted CDN behind a private load balancer, and the admin's own VPN or work proxy, send
	 * the same headers, so the test recommends a review instead of reporting a fault.
	 */
	public function test_public_address_left_of_the_forwarded_client_is_recommended() {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.2';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS . ', 203.0.113.50';

		$result = $this->run_test();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( 'VPN', $result['description'] );
	}

	public function test_public_connecting_proxy_stays_critical_with_a_client_side_address() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS . ', 203.0.113.50';

		$this->assertSame( 'critical', $this->run_test()['status'] );
	}

	public function test_ipv4_mapped_connecting_address_is_shown_in_its_ipv4_form() {
		$_SERVER['REMOTE_ADDR']          = '::ffff:' . self::PUBLIC_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$description = $this->run_test()['description'];

		$this->assertStringContainsString( '<code>' . self::PUBLIC_PROXY . '</code>', $description );
		$this->assertStringNotContainsString( '::ffff:', $description );
	}

	public function test_forwarded_for_from_a_listed_custom_proxy_is_good() {
		$this->set_mode( 'custom', self::PUBLIC_PROXY );
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertSame( 'good', $this->run_test()['status'] );
	}

	/**
	 * Custom mode trusts only what is listed, so a private proxy left off the list is ignored too.
	 */
	public function test_forwarded_for_from_an_unlisted_private_proxy_in_custom_mode_is_critical() {
		$this->set_mode( 'custom', '192.0.2.1' );
		$_SERVER['REMOTE_ADDR']          = '10.0.0.2';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertSame( 'critical', $this->run_test()['status'] );
	}

	public function test_forwarded_for_in_direct_mode_is_critical() {
		$this->set_mode( 'direct' );
		$_SERVER['REMOTE_ADDR']          = '10.0.0.2';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertSame( 'critical', $this->run_test()['status'] );
	}

	public function test_forwarded_header_values_are_escaped() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS . ', & "more"';

		$this->assertStringContainsString( self::CUSTOMER_ADDRESS . ', &amp; &quot;more&quot;', $this->run_test()['description'] );
	}

	/**
	 * Runs the Site Health test against the current request.
	 *
	 * @return array
	 */
	private function run_test() {
		return ( new IPAddressDetectionTest() )->get_test_ip_address_detection();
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
}
