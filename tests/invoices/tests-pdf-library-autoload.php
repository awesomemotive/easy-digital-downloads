<?php
/**
 * Tests that the unprefixed PDF libraries load nothing on every request.
 *
 * @package     EDD\Tests\Invoices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Invoices;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

class PDFLibraryAutoload extends EDD_UnitTestCase {

	const PACKAGE = 'sabberworm/php-css-parser';

	public function set_up() {
		parent::set_up();
	}

	public function tear_down() {
		parent::tear_down();
	}

	public function test_css_parser_files_are_not_loaded_on_every_request() {
		$vendor_dir      = EDD_PLUGIN_DIR . 'vendor';
		$autoload_files  = implode( "\n", require $vendor_dir . '/composer/autoload_files.php' );
		$autoload_static = file_get_contents( $vendor_dir . '/composer/autoload_static.php' );

		foreach ( $this->get_eager_files( $vendor_dir ) as $eager_file ) {
			$eager_path = '/' . self::PACKAGE . '/' . $eager_file;

			$this->assertStringNotContainsString( $eager_path, $autoload_files );
			$this->assertStringNotContainsString( $eager_path, $autoload_static );
		}
	}

	private function get_eager_files( $vendor_dir ) {
		$package_config = json_decode( file_get_contents( $vendor_dir . '/' . self::PACKAGE . '/composer.json' ), true );

		return $package_config['autoload']['files'] ?? array();
	}
}
