<?php
/**
 * Tests for the Misc tab Main section sanitizer.
 *
 * @package     EDD\Tests\Settings\Sanitize\Tabs\Misc
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Settings\Sanitize\Tabs\Misc;

use EDD\Admin\Settings\Sanitize\Tabs\Misc\Main;
use EDD\Settings\Sanitize\Registry;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests for the Misc tab Main section sanitizer.
 *
 * @since 3.7.4
 */
class MiscMainSection extends EDD_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		global $wp_settings_errors;

		// Settings errors accumulate for the whole request, so each test starts with none.
		$wp_settings_errors = array();

		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
	}

	public function tear_down(): void {
		global $wp_settings_errors;

		$wp_settings_errors = array();

		parent::tear_down();
	}

	/**
	 * A save resolves its section class from the tab and section it was posted from,
	 * so the trusted proxies are only validated while those two names hold.
	 */
	public function test_the_section_a_misc_main_save_posts_from_names_this_class() {
		$this->assertArrayHasKey( 'main', edd_get_settings_tab_sections( 'misc' ), 'Fixture: the section must be registered in the tab, or no save posts from it.' );

		$this->assertSame( Main::class, Registry::get_section_class( 'misc', 'main' ) );
	}

	public function test_ip_addresses_and_ranges_are_kept_one_per_line() {
		$saved = $this->sanitize( "203.0.113.10\r\n198.51.100.0/24\n2001:db8::/32\n2001:db8::1" );

		$this->assertSame( "203.0.113.10\n198.51.100.0/24\n2001:db8::/32\n2001:db8::1", $saved );
		$this->assertEmpty( get_settings_errors( 'edd-notices' ) );
	}

	public function test_blank_lines_and_surrounding_whitespace_are_removed() {
		$this->assertSame( "203.0.113.10\n198.51.100.0/24", $this->sanitize( "  203.0.113.10  \n\n\t198.51.100.0/24\n" ) );
	}

	public function test_entries_that_are_not_ip_addresses_are_dropped() {
		$saved = $this->sanitize( "203.0.113.10\nmy-proxy.example.com\n203.0.113.11:8080\n203.0.113.300" );

		$this->assertSame( '203.0.113.10', $saved );
	}

	/**
	 * A prefix longer than the address cannot describe a range, so trusting it would be a guess.
	 */
	public function test_ranges_with_an_impossible_prefix_are_dropped() {
		$saved = $this->sanitize( "10.0.0.0/33\n2001:db8::/129\n10.0.0.0/\n10.0.0.0/8a\n10.0.0.0/8" );

		$this->assertSame( '10.0.0.0/8', $saved );
	}

	/**
	 * A range as broad as 0.0.0.0/0 trusts every connecting address, which lets any caller choose
	 * their own IP through X-Forwarded-For.
	 */
	public function test_ranges_broader_than_a_private_network_are_dropped() {
		$saved = $this->sanitize( "0.0.0.0/0\n::/0\n1.0.0.0/7\n::/6\n10.0.0.0/8\nfc00::/7" );

		$this->assertSame( "10.0.0.0/8\nfc00::/7", $saved );
	}

	/**
	 * Site Health shows a dual-stack proxy's IPv4-mapped address, and the resolver compares its
	 * IPv4 form, so the saved entry has to be the IPv4 form to ever match.
	 */
	public function test_ipv4_mapped_address_is_saved_in_its_ipv4_form() {
		$this->assertSame( "10.0.0.5
2001:db8::1", $this->sanitize( "::ffff:10.0.0.5
2001:DB8:0::1" ) );
	}

	public function test_ipv4_mapped_range_is_dropped() {
		$saved = $this->sanitize( "::ffff:10.0.0.0/120
10.0.0.0/24" );

		$this->assertSame( '10.0.0.0/24', $saved );
		$this->assertCount( 1, get_settings_errors( 'edd-notices' ) );
	}

	/**
	 * A store owner who mistypes a proxy needs to know it was not saved, or their store
	 * silently keeps resolving every customer to the proxy's address.
	 */
	public function test_dropped_entries_are_named_in_a_notice() {
		$this->sanitize( "203.0.113.10\nmy-proxy.example.com" );

		$errors = get_settings_errors( 'edd-notices' );

		$this->assertCount( 1, $errors );
		$this->assertSame( 'edd-ip-trusted-proxies-invalid', $errors[0]['code'] );
		$this->assertStringContainsString( 'my-proxy.example.com', $errors[0]['message'] );
		$this->assertStringNotContainsString( '203.0.113.10', $errors[0]['message'] );
	}

	public function test_dropped_entries_are_escaped_in_the_notice() {
		$this->sanitize( '<b>proxy</b>' );

		$errors = get_settings_errors( 'edd-notices' );

		$this->assertStringContainsString( '&lt;b&gt;proxy&lt;/b&gt;', $errors[0]['message'] );
	}

	public function test_duplicate_entries_are_saved_once() {
		$this->assertSame( '203.0.113.10', $this->sanitize( "203.0.113.10\n203.0.113.10" ) );
	}

	public function test_an_empty_list_saves_empty_without_a_notice() {
		$this->assertSame( '', $this->sanitize( '' ) );
		$this->assertEmpty( get_settings_errors( 'edd-notices' ) );
	}

	/**
	 * Sanitizes a trusted proxies value through the section, the way a save of the Misc tab does.
	 *
	 * @param string $value The posted textarea value.
	 * @return string
	 */
	private function sanitize( string $value ): string {
		$output = Main::sanitize( array( 'ip_trusted_proxies' => $value ) );

		return $output['ip_trusted_proxies'];
	}
}
