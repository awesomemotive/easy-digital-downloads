<?php
/**
 * Tests for settings shown only for some values of another setting.
 *
 * @package   EDD\Tests\Settings
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Settings;

use EDD\Admin\Settings\Tabs\Misc;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests the Trust Cloudflare row, which shows for two of the three IP Address Detection modes.
 *
 * If the row is hidden when it should show, a store behind Cloudflare cannot opt in, and every
 * customer resolves to the Cloudflare edge address.
 */
class RequiresCssClass extends EDD_UnitTestCase {

	public function set_up() {
		parent::set_up();
	}

	public function tear_down() {
		edd_delete_option( 'ip_address_detection' );

		parent::tear_down();
	}

	public function test_trust_cloudflare_carries_a_class_for_each_mode_it_shows_for() {
		$classes = $this->get_trust_cloudflare_classes();

		$this->assertContains( 'edd-requires__ip_address_detection-auto', $classes );
		$this->assertContains( 'edd-requires__ip_address_detection-custom', $classes );
		$this->assertNotContains( 'edd-requires__ip_address_detection-direct', $classes );
	}

	public function test_trust_cloudflare_shows_in_automatic_mode() {
		edd_update_option( 'ip_address_detection', 'auto' );

		$this->assertNotContains( 'edd-hidden', $this->get_trust_cloudflare_classes() );
	}

	public function test_trust_cloudflare_shows_in_custom_mode() {
		edd_update_option( 'ip_address_detection', 'custom' );

		$this->assertNotContains( 'edd-hidden', $this->get_trust_cloudflare_classes() );
	}

	public function test_trust_cloudflare_is_hidden_in_direct_mode() {
		edd_update_option( 'ip_address_detection', 'direct' );

		$this->assertContains( 'edd-hidden', $this->get_trust_cloudflare_classes() );
	}

	/**
	 * Gets the CSS classes on the Trust Cloudflare setting.
	 *
	 * @return string[]
	 */
	private function get_trust_cloudflare_classes() {
		$settings = ( new Misc() )->get();

		return explode( ' ', $settings['main']['ip_trust_cloudflare']['class'] );
	}
}
