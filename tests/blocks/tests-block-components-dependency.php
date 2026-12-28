<?php
/**
 * Tests for the components dependency on block stylesheets WordPress manages.
 *
 * @package     EDD\Tests\Blocks
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Blocks;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

if ( ! function_exists( '\EDD\Blocks\Styles\add_components_style_dependency' ) ) {
	require_once EDD_PLUGIN_DIR . 'includes/blocks/includes/styles.php';
}

/**
 * Tests for EDD\Blocks\Styles\add_components_style_dependency().
 *
 * @since 3.7.4
 *
 * @group blocks
 * @group assets
 */
class BlockComponentsDependency extends EDD_UnitTestCase {

	/**
	 * The screen that was current before a test set its own.
	 *
	 * @var \WP_Screen|null
	 */
	private $original_screen;

	public function set_up() {
		parent::set_up();

		$this->original_screen = $GLOBALS['current_screen'] ?? null;
		wp_register_style( 'edd-checkout-style', 'https://example.org/style-index.css' );
	}

	public function tear_down() {
		wp_deregister_style( 'edd-checkout-style' );
		$GLOBALS['current_screen'] = $this->original_screen;

		parent::tear_down();
	}

	/**
	 * A second block.json style entry would make WordPress name the block's own stylesheet `edd-{block}-style-2`.
	 */
	public function test_every_block_declares_only_its_own_stylesheet_so_its_handle_keeps_its_name() {
		$manifest = require EDD_PLUGIN_DIR . 'includes/blocks/build/blocks-manifest.php';
		foreach ( $manifest as $block_name => $metadata ) {
			if ( ! isset( $metadata['style'] ) ) {
				continue;
			}
			$this->assertSame( 'file:./style-index.css', $metadata['style'], "{$block_name} declares more than its own stylesheet." );
		}
	}

	/**
	 * Buttons, fields and notices in a block come from the components stylesheet when Disable Styles is on.
	 */
	public function test_block_stylesheet_depends_on_components_on_the_front_end() {
		$this->add_dependency( 'edd/checkout' );

		$this->assertContains( 'edd-components', $this->get_style_dependencies( 'edd-checkout-style' ) );
	}

	/**
	 * In the admin the components stylesheet would restyle the editor's own selects; the canvas inlines it instead.
	 */
	public function test_block_stylesheet_does_not_depend_on_components_in_the_admin() {
		set_current_screen( 'post' );

		$this->add_dependency( 'edd/checkout' );

		$this->assertNotContains( 'edd-components', $this->get_style_dependencies( 'edd-checkout-style' ) );
	}

	public function test_components_dependency_is_added_once_when_settings_filter_runs_twice() {
		$this->add_dependency( 'edd/checkout' );
		$this->add_dependency( 'edd/checkout' );

		$this->assertSame( 1, count( array_keys( $this->get_style_dependencies( 'edd-checkout-style' ), 'edd-components', true ) ) );
	}

	/**
	 * A block whose stylesheet was never registered must not get a placeholder registration.
	 */
	public function test_unregistered_block_style_handle_is_skipped() {
		\EDD\Blocks\Styles\add_components_style_dependency(
			array( 'style_handles' => array( 'edd-unregistered-style' ) ),
			array( 'name' => 'edd/checkout' )
		);

		$this->assertFalse( wp_style_is( 'edd-unregistered-style', 'registered' ) );
	}

	/**
	 * A block.json that lists `edd-components` among its styles would otherwise make the handle depend on itself,
	 * and resolving it exhausts memory on every page that renders the block.
	 */
	public function test_components_stylesheet_is_not_made_to_depend_on_itself() {
		$this->assertTrue( wp_style_is( 'edd-components', 'registered' ) );

		\EDD\Blocks\Styles\add_components_style_dependency(
			array( 'style_handles' => array( 'edd-components', 'edd-checkout-style' ) ),
			array( 'name' => 'edd/checkout' )
		);

		$this->assertNotContains( 'edd-components', $this->get_style_dependencies( 'edd-components' ) );
		$this->assertContains( 'edd-components', $this->get_style_dependencies( 'edd-checkout-style' ) );
	}

	public function test_non_edd_block_stylesheet_is_left_alone() {
		$this->add_dependency( 'core/paragraph' );

		$this->assertNotContains( 'edd-components', $this->get_style_dependencies( 'edd-checkout-style' ) );
	}

	/**
	 * Runs the settings filter for a block whose only style handle is `edd-checkout-style`.
	 *
	 * @param string $block_name The block name.
	 * @return void
	 */
	private function add_dependency( $block_name ) {
		\EDD\Blocks\Styles\add_components_style_dependency(
			array( 'style_handles' => array( 'edd-checkout-style' ) ),
			array( 'name' => $block_name )
		);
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
