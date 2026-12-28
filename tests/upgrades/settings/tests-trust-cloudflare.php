<?php
/**
 * Tests for turning on Trust Cloudflare automatically.
 *
 * @package   EDD\Tests\Upgrades\Settings
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Upgrades\Settings;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Upgrades\Settings\TrustCloudflare as Upgrade;
use EDD\Utils\IP\TrustedProxies;

/**
 * Tests when a store manager's admin request turns on Trust Cloudflare.
 *
 * Anyone can reach an origin through Cloudflare's edge with a client IP of their choosing, so only
 * a logged-in store manager's request may switch it on, and only once, so the owner can switch it off.
 *
 * @group edd_ip
 */
class TrustCloudflare extends EDD_UnitTestCase {

	/**
	 * An address inside Cloudflare's bundled edge ranges.
	 *
	 * @var string
	 */
	const CLOUDFLARE_EDGE = '104.16.0.1';

	/**
	 * The visitor address Cloudflare reports.
	 *
	 * @var string
	 */
	const VISITOR_ADDRESS = '198.51.100.9';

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

	public function set_up() {
		parent::set_up();

		$this->original_user_id = get_current_user_id();

		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP' ) as $key ) {
			$this->original_server[ $key ] = $_SERVER[ $key ] ?? null;
			unset( $_SERVER[ $key ] );
		}

		$_SERVER['REMOTE_ADDR']           = self::CLOUDFLARE_EDGE;
		$_SERVER['HTTP_CF_CONNECTING_IP'] = self::VISITOR_ADDRESS;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		foreach ( $this->original_server as $key => $value ) {
			if ( is_null( $value ) ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $value;
			}
		}

		edd_delete_option( 'ip_trust_cloudflare' );
		edd_delete_option( 'ip_address_detection' );
		update_option( 'edd_completed_upgrades', array_values( array_diff( edd_get_completed_upgrades(), array( Upgrade::UPGRADE_NAME ) ) ) );
		wp_set_current_user( $this->original_user_id );

		parent::tear_down();
	}

	public function test_store_manager_request_through_cloudflare_turns_on_trust() {
		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertTrue( ( new TrustedProxies() )->trusts_cloudflare() );
	}

	public function test_store_manager_request_through_cloudflare_behind_a_private_proxy_turns_on_trust() {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.2';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = self::VISITOR_ADDRESS . ', ' . self::CLOUDFLARE_EDGE;

		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertTrue( ( new TrustedProxies() )->trusts_cloudflare() );
	}

	public function test_user_without_settings_access_cannot_turn_on_trust() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertFalse( (bool) edd_get_option( 'ip_trust_cloudflare' ) );
	}

	public function test_direct_mode_does_not_turn_on_trust() {
		edd_update_option( 'ip_address_detection', TrustedProxies::MODE_DIRECT );

		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertFalse( (bool) edd_get_option( 'ip_trust_cloudflare' ) );
	}

	public function test_cloudflare_edge_without_connecting_ip_does_not_turn_on_trust() {
		unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );

		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertFalse( (bool) edd_get_option( 'ip_trust_cloudflare' ) );
	}

	public function test_request_from_outside_cloudflare_does_not_turn_on_trust() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertFalse( (bool) edd_get_option( 'ip_trust_cloudflare' ) );
	}

	public function test_store_not_yet_detected_listens_on_admin_requests() {
		$this->assertArrayHasKey( 'admin_init', Upgrade::get_subscribed_events() );
	}

	/**
	 * Once the upgrade completes it stops listening, which is what keeps an owner's later "off" in place.
	 */
	public function test_turning_on_trust_stops_listening_for_admin_requests() {
		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertSame( array(), Upgrade::get_subscribed_events() );
	}

	public function test_request_that_does_not_turn_on_trust_keeps_listening() {
		unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );

		( new Upgrade() )->maybe_trust_cloudflare();

		$this->assertArrayHasKey( 'admin_init', Upgrade::get_subscribed_events() );
	}
}
