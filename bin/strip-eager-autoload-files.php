#!/usr/bin/env php
<?php
/**
 * Strips sabberworm/php-css-parser's eager `files` entries from the generated Composer autoloader.
 *
 * Sabberworm ships unprefixed, and its `files` entries are class_alias() shims that would load its
 * interfaces on every request, so a plugin bundling another major version fatals. The shims stay
 * reachable through PSR-4 for anything that references the deprecated class names.
 *
 * This script runs on Composer's `post-autoload-dump` event.
 *
 * @package EDD
 * @since   3.7.4
 */

$project_root    = dirname( __DIR__ );
$package         = 'sabberworm/php-css-parser';
$package_json    = "{$project_root}/vendor/{$package}/composer.json";
$generated_files = array(
	"{$project_root}/vendor/composer/autoload_files.php",
	"{$project_root}/vendor/composer/autoload_static.php",
);

if ( ! file_exists( $package_json ) ) {
	echo "{$package} is not installed. Skipping.\n";
	exit( 0 );
}

$package_config = json_decode( file_get_contents( $package_json ), true );
$eager_files    = $package_config['autoload']['files'] ?? array();
if ( empty( $eager_files ) ) {
	exit( 0 );
}

foreach ( $generated_files as $generated_file ) {
	if ( ! file_exists( $generated_file ) ) {
		continue;
	}

	$lines    = file( $generated_file );
	$kept     = array();
	$stripped = 0;
	foreach ( $lines as $line ) {
		foreach ( $eager_files as $eager_file ) {
			if ( false !== strpos( $line, "'/{$package}/{$eager_file}'," ) ) {
				++$stripped;
				continue 2;
			}
		}
		$kept[] = $line;
	}

	if ( $stripped > 0 ) {
		file_put_contents( $generated_file, implode( '', $kept ) );
	}

	echo sprintf( "Stripped %d eager %s entries from %s.\n", $stripped, $package, basename( $generated_file ) );
}
