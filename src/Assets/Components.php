<?php
/**
 * Registers the shared component assets.
 *
 * @package     EDD\Assets
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Assets;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Utils\Colors;

/**
 * Shared component assets.
 *
 * EDD's block stylesheets and `edd-styles` depend on the `edd-components` stylesheet, and
 * extensions can declare either handle as a dependency, so the assets load only where needed.
 *
 * @since 3.7.4
 */
class Components {

	/**
	 * Registers the component stylesheet and script.
	 *
	 * Registered even when styles are disabled, because blocks depend on the stylesheet.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public static function register() {
		$version = edd_admin_get_script_version();

		wp_register_style( 'edd-components', edd_get_assets_url( 'css/frontend' ) . self::get_stylesheet_file(), array(), $version );
		wp_register_script( 'edd-components', edd_get_assets_url( 'js/frontend' ) . 'components.js', array(), $version, edd_scripts_in_footer() );

		self::add_store_accent();
	}

	/**
	 * Gets the file system path to the component stylesheet.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public static function get_stylesheet_path() {
		return edd_get_assets_dir( 'css/frontend' ) . self::get_stylesheet_file();
	}

	/**
	 * Sets the store's named button color as the accent the shared controls read.
	 *
	 * A named color class reaches only the buttons that carry it, so the accent is set on
	 * `body` for every other control. Colors from the Background and Text fields are
	 * already printed there by the block styles.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	private static function add_store_accent() {
		$stored_colors = Colors::get_stored_button_colors();
		$background    = $stored_colors['background'];
		$declarations  = array();

		if ( '' === $background ) {
			$background = self::get_named_button_color();
			if ( '' === $background ) {
				return;
			}
			$declarations[] = "--edd-blocks-button-background:{$background};";
		}

		if ( '' === $stored_colors['text'] ) {
			$declarations[] = '--edd-blocks-button-text:' . Colors::get_readable_text_color( $background ) . ';';
		}

		if ( empty( $declarations ) ) {
			return;
		}

		wp_add_inline_style( 'edd-components', 'body{' . implode( '', $declarations ) . '}' );
	}

	/**
	 * Gets the hex color of the store's Default Button Color.
	 *
	 * @since 3.7.4
	 * @return string The hex color, or an empty string for Inherit or an unknown color.
	 */
	private static function get_named_button_color() {
		$color_name = edd_get_option( 'checkout_color', 'blue' );
		$colors     = edd_get_button_colors();

		if ( ! is_string( $color_name ) || empty( $colors[ $color_name ]['hex'] ) || ! is_string( $colors[ $color_name ]['hex'] ) ) {
			return '';
		}

		return (string) sanitize_hex_color( $colors[ $color_name ]['hex'] );
	}

	/**
	 * Gets the component stylesheet's file name for the site's text direction.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	private static function get_stylesheet_file() {
		$rtl = is_rtl() ? '-rtl' : '';

		return "components{$rtl}.min.css";
	}
}
