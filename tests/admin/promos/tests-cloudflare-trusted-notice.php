<?php
/**
 * Tests for the notice that Trust Cloudflare was turned on automatically.
 *
 * @package   EDD\Tests\Admin\Promos
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Admin\Promos;

use EDD\Admin\Promos\Notices\CloudflareTrusted as Notice;
use EDD\Upgrades\Settings\TrustCloudflare;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests when store managers are told that Trust Cloudflare was turned on for them.
 *
 * The store changed a setting that decides whose IP address it believes, so the owner has to hear
 * about it, and must not keep hearing about it once they have turned the setting back off.
 *
 * @group edd_ip
 */
class CloudflareTrustedNotice extends EDD_UnitTestCase {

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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'edd_is_admin_page', '__return_true' );
	}

	public function tear_down() {
		edd_delete_option( 'ip_trust_cloudflare' );
		update_option( 'edd_completed_upgrades', array_values( array_diff( edd_get_completed_upgrades(), array( TrustCloudflare::UPGRADE_NAME ) ) ) );
		remove_filter( 'edd_is_admin_page', '__return_true' );
		wp_set_current_user( $this->original_user_id );

		parent::tear_down();
	}

	public function test_automatically_trusted_cloudflare_shows_the_notice() {
		$this->trust_cloudflare_automatically();

		$this->assertTrue( ( new Notice() )->should_display() );
	}

	public function test_notice_links_to_the_ip_address_detection_setting() {
		$this->trust_cloudflare_automatically();

		ob_start();
		( new Notice() )->display();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'tab=misc', $output );
	}

	public function test_trust_the_owner_turned_off_hides_the_notice() {
		$this->trust_cloudflare_automatically();
		edd_delete_option( 'ip_trust_cloudflare' );

		$this->assertFalse( ( new Notice() )->should_display() );
	}

	public function test_trust_the_owner_turned_on_hides_the_notice() {
		edd_update_option( 'ip_trust_cloudflare', true );

		$this->assertFalse( ( new Notice() )->should_display() );
	}

	private function trust_cloudflare_automatically() {
		edd_update_option( 'ip_trust_cloudflare', true );
		edd_set_upgrade_complete( TrustCloudflare::UPGRADE_NAME );
	}
}
