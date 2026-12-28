<?php
/**
 * Tests for the block styles EDD enqueues itself on classic themes.
 *
 * @package     EDD\Tests\Blocks
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Blocks;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

if ( ! function_exists( '\EDD\Blocks\Styles\enqueue_base_styles' ) ) {
	require_once EDD_PLUGIN_DIR . 'includes/blocks/includes/styles.php';
}

/**
 * Tests that a classic theme's block styles keep the shared components stylesheet.
 *
 * @since 3.7.4
 *
 * @group blocks
 * @group assets
 */
class ClassicThemeStyles extends EDD_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		// The suite's default theme is classic; a block theme would hand styles to WordPress and skip this path.
		$this->assertFalse( wp_is_block_theme() );
	}

	public function tear_down(): void {
		wp_dequeue_style( 'edd-checkout-style' );
		wp_deregister_style( 'edd-checkout-style' );

		parent::tear_down();
	}

	/**
	 * Without the dependency, a block's buttons, fields and notices render unstyled on classic themes with Disable Styles on.
	 */
	public function test_block_style_depends_on_the_blocks_styles_and_components() {
		\EDD\Blocks\Styles\enqueue_base_styles( 'edd/checkout' );

		$this->assertSame( array( 'edd-blocks', 'edd-components' ), $this->get_style_dependencies( 'edd-checkout-style' ) );
	}

	public function test_classic_theme_metadata_has_no_style_left_for_wordpress_to_enqueue() {
		$metadata = $this->filter_manifest_metadata( 'checkout' );

		$this->assertArrayNotHasKey( 'style', $metadata );
	}

	/**
	 * Runs a block's built metadata through the classic-theme filter, as registration does.
	 *
	 * @param string $block_slug The block's directory name.
	 * @return array The filtered metadata.
	 */
	private function filter_manifest_metadata( $block_slug ) {
		$manifest = require EDD_PLUGIN_DIR . 'includes/blocks/build/blocks-manifest.php';

		return \EDD\Blocks\Styles\filter_block_type_metadata( $manifest[ $block_slug ] );
	}

	/**
	 * Gets a registered style's dependencies.
	 *
	 * @param string $handle The style handle.
	 * @return string[]
	 */
	private function get_style_dependencies( $handle ) {
		global $wp_styles;

		return $wp_styles->registered[ $handle ]->deps;
	}
}
