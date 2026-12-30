<?php
/**
 * Shared component asset tests.
 *
 * @package     EDD\Tests\General
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\General;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Assets\Components;
use EDD\Assets\Styles;

/**
 * Tests for EDD\Assets\Components::register().
 *
 * @group assets
 */
class ComponentsAssets extends EDD_UnitTestCase {

	/**
	 * A temporary theme directory holding a theme's own edd.css.
	 *
	 * @var string
	 */
	private $theme_dir = '';

	/**
	 * The locale's text direction before the test.
	 *
	 * @var string
	 */
	private $original_text_direction;

	public function set_up() {
		parent::set_up();

		$this->original_text_direction = $GLOBALS['wp_locale']->text_direction;

		wp_deregister_style( 'edd-components' );
		wp_deregister_script( 'edd-components' );
		wp_deregister_style( 'edd-styles' );
	}

	public function tear_down() {
		edd_delete_option( 'disable_styles' );
		edd_delete_option( 'checkout_color' );
		edd_delete_option( 'button_colors' );
		$this->remove_theme_stylesheet();
		$GLOBALS['wp_locale']->text_direction = $this->original_text_direction;
		wp_deregister_style( 'edd-components' );
		wp_deregister_script( 'edd-components' );
		wp_deregister_style( 'edd-styles' );

		// Later tests rely on the handles that init registered, so restore the theme and direction first.
		Components::register();
		Styles::register();

		parent::tear_down();
	}

	/**
	 * Blocks and extensions depend on the handle, so turning off the base styles must not take it away.
	 */
	public function test_components_stylesheet_is_registered_when_styles_are_disabled() {
		edd_update_option( 'disable_styles', true );

		Components::register();
		Styles::register();

		$this->assertTrue( wp_style_is( 'edd-components', 'registered' ) );
		$this->assertFalse( wp_style_is( 'edd-styles', 'registered' ) );
	}

	public function test_components_stylesheet_points_at_a_built_file() {
		Components::register();

		global $wp_styles;
		$path = EDD_PLUGIN_DIR . 'assets/build/css/frontend/' . basename( $wp_styles->registered['edd-components']->src );

		$this->assertFileExists( $path );
	}

	public function test_components_script_points_at_a_built_file() {
		Components::register();

		global $wp_scripts;
		$path = EDD_PLUGIN_DIR . 'assets/build/js/frontend/' . basename( $wp_scripts->registered['edd-components']->src );

		$this->assertFileExists( $path );
	}

	/**
	 * EDD's own edd.css leaves the shared controls and tokens to the components stylesheet.
	 */
	public function test_base_stylesheet_depends_on_components() {
		Components::register();
		Styles::register();

		$this->assertSame( array( 'edd-components' ), $this->get_style_dependencies( 'edd-styles' ) );
	}

	/**
	 * A theme's own edd.css loads after the components, so its rules win and a copy of the current edd.css still has its tokens.
	 */
	public function test_theme_stylesheet_depends_on_components() {
		$this->use_theme_stylesheet();
		Components::register();
		Styles::register();

		global $wp_styles;

		$this->assertStringStartsWith( get_stylesheet_directory_uri(), $wp_styles->registered['edd-styles']->src );
		$this->assertSame( array( 'edd-components' ), $this->get_style_dependencies( 'edd-styles' ) );
	}

	public function test_components_stylesheet_is_the_rtl_build_on_a_right_to_left_site() {
		$GLOBALS['wp_locale']->text_direction = 'rtl';

		Components::register();

		global $wp_styles;

		$this->assertSame( 'components-rtl.min.css', basename( $wp_styles->registered['edd-components']->src ) );
	}

	/**
	 * WordPress drops a stylesheet whose dependency is missing, so the base styles must still load.
	 */
	public function test_base_stylesheet_has_no_dependency_when_components_is_not_registered() {
		Styles::register();

		$this->assertSame( array(), $this->get_style_dependencies( 'edd-styles' ) );
	}

	/**
	 * Buttons without a color class (Log In, Register, the secondary outline) must match the purchase button.
	 */
	public function test_named_button_color_is_the_accent_for_unclassed_buttons() {
		edd_update_option( 'checkout_color', 'green' );

		Components::register();

		$this->assertSame( 'body{--edd-blocks-button-background:#5cb85c;--edd-blocks-button-text:#000000;}', $this->get_inline_style() );
	}

	/**
	 * White text on the white or gray preset would leave the button label invisible.
	 */
	public function test_pale_button_color_gets_dark_accent_text() {
		edd_update_option( 'checkout_color', 'white' );

		Components::register();

		$this->assertStringContainsString( '--edd-blocks-button-text:#000000;', $this->get_inline_style() );
	}

	/**
	 * Inherit names no color, so the stylesheet's own fallback accent applies.
	 */
	public function test_inherit_button_color_sets_no_accent() {
		edd_update_option( 'checkout_color', 'inherit' );

		Components::register();

		$this->assertSame( '', $this->get_inline_style() );
	}

	/**
	 * The preset list is filterable, so a filtered value that isn't a hex color must not reach the stylesheet.
	 */
	public function test_filtered_button_color_that_is_not_hex_sets_no_accent() {
		edd_update_option( 'checkout_color', 'green' );
		$replace_green = function ( $colors ) {
			$colors['green']['hex'] = 'green;}body{display:none';

			return $colors;
		};
		add_filter( 'edd_button_colors', $replace_green );

		Components::register();

		remove_filter( 'edd_button_colors', $replace_green );

		$this->assertSame( '', $this->get_inline_style() );
	}

	/**
	 * The block styles already print a Background field color, but only a Text field color that was saved.
	 */
	public function test_background_field_color_gets_derived_text_without_repeating_the_background() {
		edd_update_option( 'checkout_color', 'green' );
		edd_update_option( 'button_colors', array( 'background' => '#f5e663' ) );

		Components::register();

		$this->assertSame( 'body{--edd-blocks-button-text:#000000;}', $this->get_inline_style() );
	}

	/**
	 * Points the active theme at a temporary directory that ships its own edd.css.
	 */
	private function use_theme_stylesheet() {
		$this->theme_dir = trailingslashit( get_temp_dir() ) . 'edd-theme-' . wp_generate_password( 8, false ) . '/';
		wp_mkdir_p( $this->theme_dir . 'edd_templates' );
		file_put_contents( $this->theme_dir . 'edd_templates/edd.css', '.edd_form{}' );

		$theme_dir = untrailingslashit( $this->theme_dir );
		add_filter(
			'stylesheet_directory',
			function () use ( $theme_dir ) {
				return $theme_dir;
			}
		);
		add_filter(
			'stylesheet_directory_uri',
			function () {
				return 'https://example.org/wp-content/themes/edd-theme';
			}
		);
	}

	/**
	 * Removes the temporary theme directory and the filters that point at it.
	 */
	private function remove_theme_stylesheet() {
		if ( ! $this->theme_dir ) {
			return;
		}

		remove_all_filters( 'stylesheet_directory' );
		remove_all_filters( 'stylesheet_directory_uri' );
		unlink( $this->theme_dir . 'edd_templates/edd.css' );
		rmdir( $this->theme_dir . 'edd_templates' );
		rmdir( $this->theme_dir );
		$this->theme_dir = '';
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

	/**
	 * Gets the inline style printed after the components stylesheet.
	 *
	 * @return string
	 */
	private function get_inline_style() {
		$inline_styles = wp_styles()->get_data( 'edd-components', 'after' );

		return is_array( $inline_styles ) ? implode( '', $inline_styles ) : '';
	}
}
