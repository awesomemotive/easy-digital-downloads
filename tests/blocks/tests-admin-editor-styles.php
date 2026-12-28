<?php
/**
 * Tests for the block editor iframe styles filter.
 *
 * @package EDD\Tests\Blocks
 */

namespace EDD\Tests\Blocks;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Assets\Components;
use EDD\Assets\Styles;
use EDD\Utils\FileSystem;

// admin/scripts.php is only required by edd-blocks.php when is_admin() is true at
// 'plugins_loaded', which the test bootstrap doesn't guarantee, so load it directly.
if ( ! function_exists( '\EDD\Blocks\Admin\Scripts\add_edd_styles_block_editor' ) ) {
	require_once EDD_PLUGIN_DIR . 'includes/blocks/includes/admin/scripts.php';
}

/**
 * Tests for EDD\Blocks\Admin\Scripts\add_edd_styles_block_editor().
 *
 * @group blocks
 */
class EditorStyles extends EDD_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_deregister_style( 'edd-styles' );
		wp_deregister_style( 'edd-components' );
		Components::register();
		Styles::register();
	}

	public function tear_down() {
		wp_deregister_style( 'edd-styles' );
		wp_deregister_style( 'edd-components' );

		// Later test classes rely on the handles that init registered.
		Components::register();
		Styles::register();

		parent::tear_down();
	}

	private function filter( $editor_settings = array() ) {
		return \EDD\Blocks\Admin\Scripts\add_edd_styles_block_editor( $editor_settings );
	}

	public function test_adds_components_then_edd_styles() {
		$settings = $this->filter();

		$this->assertCount( 2, $settings['styles'] );
		$this->assertSame( FileSystem::get_contents( Components::get_stylesheet_path() ), $settings['styles'][0]['css'] );
	}

	/**
	 * Blocks depend on the components stylesheet only outside the admin, so with Disable Styles on the canvas
	 * would otherwise render blocks without their buttons and fields.
	 */
	public function test_adds_components_when_edd_styles_is_not_registered() {
		wp_deregister_style( 'edd-styles' );

		$settings = $this->filter();

		$this->assertCount( 1, $settings['styles'] );
		$this->assertSame( FileSystem::get_contents( Components::get_stylesheet_path() ), $settings['styles'][0]['css'] );
	}

	public function test_added_entry_css_is_not_empty() {
		$settings = $this->filter();

		$this->assertNotEmpty( $this->get_edd_styles_entry( $settings )['css'] );
	}

	/**
	 * The filter reads the file at get_stylesheet_path() directly. If it ever
	 * drifted from the stylesheet actually registered under 'edd-styles', the
	 * iframe would silently show stale or incorrect styling.
	 */
	public function test_added_entry_css_matches_the_registered_stylesheet_file() {
		$settings = $this->filter();

		$this->assertSame(
			FileSystem::get_contents( Styles::get_stylesheet_path() ),
			$this->get_edd_styles_entry( $settings )['css']
		);
	}

	public function test_added_entry_base_url_matches_registered_style_src() {
		global $wp_styles;
		$style = $wp_styles->registered['edd-styles'];

		$settings = $this->filter();

		$this->assertSame( $style->src, $this->get_edd_styles_entry( $settings )['baseURL'] );
	}

	public function test_added_entry_is_typed_as_theme_and_not_global_styles() {
		$settings = $this->filter();

		$this->assertSame( 'theme', $this->get_edd_styles_entry( $settings )['__unstableType'] );
		$this->assertFalse( $this->get_edd_styles_entry( $settings )['isGlobalStyles'] );
	}

	public function test_preserves_existing_styles_entries() {
		$existing = array( 'css' => '.existing{color:red;}' );

		$settings = $this->filter( array( 'styles' => array( $existing ) ) );

		$this->assertCount( 3, $settings['styles'] );
		$this->assertSame( $existing, $settings['styles'][0] );
	}

	/**
	 * This is the bail path that keeps the filter from erroring when neither
	 * handle is registered.
	 */
	public function test_returns_settings_unchanged_when_no_edd_stylesheet_is_registered() {
		wp_deregister_style( 'edd-styles' );
		wp_deregister_style( 'edd-components' );

		$settings = $this->filter( array( 'foo' => 'bar' ) );

		$this->assertSame( array( 'foo' => 'bar' ), $settings );
	}

	/**
	 * Gets the editor entry for edd.css, which follows any stylesheet it depends on.
	 *
	 * @param array $editor_settings The filtered editor settings.
	 * @return array
	 */
	private function get_edd_styles_entry( $editor_settings ) {
		return end( $editor_settings['styles'] );
	}
}
