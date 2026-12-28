<?php
/**
 * Tests for the IP Address Detection admin notice.
 *
 * @package   EDD\Tests\Admin\Promos
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Admin\Promos;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Admin\Promos\Notices\IPAddressDetection as Notice;
use EDD\Admin\Promos\PromoHandler;

/**
 * Tests when store managers are warned that forwarded IP address headers were ignored.
 *
 * Behind an untrusted proxy every customer shares the proxy's address, so per-IP limits on
 * registration and login links apply storewide; the notice is how the store owner finds out.
 *
 * @group edd_ip
 */
class IPAddressDetectionNotice extends EDD_UnitTestCase {

	/**
	 * A public proxy address the store does not trust.
	 *
	 * @var string
	 */
	const PUBLIC_PROXY = '203.0.113.7';

	/**
	 * A proxy on a private network, trusted in Automatic mode.
	 *
	 * @var string
	 */
	const PRIVATE_PROXY = '10.0.0.2';

	/**
	 * The customer address the proxy forwarded.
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
	 * The user who was current before the test.
	 *
	 * @var int
	 */
	private $original_user_id = 0;

	public static function wpSetUpBeforeClass() {
		// An admin include, not loaded in the test bootstrap.
		require_once EDD_PLUGIN_DIR . 'includes/libraries/class-persistent-dismissible.php';
	}

	public function set_up() {
		parent::set_up();

		$this->original_user_id = get_current_user_id();

		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP' ) as $key ) {
			$this->original_server[ $key ] = $_SERVER[ $key ] ?? null;
			unset( $_SERVER[ $key ] );
		}

		$_SERVER['REMOTE_ADDR'] = self::PUBLIC_PROXY;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'edd_is_admin_page', '__return_true' );
	}

	public function tear_down() {
		foreach ( $this->original_server as $key => $value ) {
			if ( is_null( $value ) ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}

		remove_filter( 'edd_is_admin_page', '__return_true' );
		wp_set_current_user( $this->original_user_id );

		parent::tear_down();
	}

	public function test_forwarded_for_from_an_untrusted_proxy_shows_the_notice() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertTrue( ( new Notice() )->should_display() );
	}

	public function test_notice_links_to_the_ip_address_detection_setting() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		ob_start();
		( new Notice() )->display();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'tab=misc', $output );
	}

	public function test_notice_from_an_untrusted_cloudflare_edge_suggests_trusting_cloudflare() {
		$_SERVER['REMOTE_ADDR']           = '104.16.0.1';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::CUSTOMER_ADDRESS;

		ob_start();
		( new Notice() )->display();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Trust Cloudflare', $output );
	}

	public function test_notice_for_a_cloudflare_header_from_outside_cloudflare_suggests_custom_for_dedicated_egress() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::CUSTOMER_ADDRESS;

		ob_start();
		( new Notice() )->display();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Dedicated CDN Egress', $output );
	}

	public function test_forwarded_for_from_a_trusted_proxy_hides_the_notice() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;

		$this->assertFalse( ( new Notice() )->should_display() );
	}

	/**
	 * The admin's own VPN or work proxy can add this address, so only Site Health raises it.
	 */
	public function test_public_address_left_of_the_forwarded_client_hides_the_notice() {
		$_SERVER['REMOTE_ADDR']          = self::PRIVATE_PROXY;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.50, ' . self::CUSTOMER_ADDRESS;

		$this->assertFalse( ( new Notice() )->should_display() );
	}

	public function test_request_without_forwarded_headers_hides_the_notice() {
		$this->assertFalse( ( new Notice() )->should_display() );
	}

	public function test_screens_outside_edd_admin_hide_the_notice() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;
		remove_filter( 'edd_is_admin_page', '__return_true' );
		add_filter( 'edd_is_admin_page', '__return_false' );

		$this->assertFalse( ( new Notice() )->should_display() );

		remove_filter( 'edd_is_admin_page', '__return_false' );
	}

	public function test_users_without_settings_access_do_not_see_the_notice() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertFalse( ( new Notice() )->should_display() );
	}

	public function test_dismissed_notice_stays_hidden() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::CUSTOMER_ADDRESS;
		$notice                          = new Notice();
		PromoHandler::dismiss( $notice->get_id() );

		$this->assertFalse( $notice->should_display() );
	}
}
