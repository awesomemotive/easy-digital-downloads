<?php
/**
 * Shared helper for tests that read plugin files from disk.
 *
 * @package   EDD\Tests\Helpers
 * @copyright (c) 2026, Sandhills Development, LLC
 * @license https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since 3.7.4
 */

namespace EDD\Tests\Helpers;

/**
 * Reads files from the plugin directory.
 *
 * @since 3.7.4
 */
trait ReadsPluginFiles {

	/**
	 * Reads a file from the plugin directory.
	 *
	 * @since 3.7.4
	 * @param string $file Path relative to the plugin directory.
	 * @return string
	 */
	private function get_file_contents( $file ) {
		$path = EDD_PLUGIN_DIR . $file;

		$this->assertFileExists( $path, sprintf( '%s should exist. Has the asset been renamed or the build not been run?', $file ) );

		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
