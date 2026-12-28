<?php
/**
 * Tests for the extension updater.
 *
 * @package   EDD\Tests\Licensing
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Tests\Licensing;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Tests\Helpers\Multisite as MultisiteHelper;
use EDD\Extensions\Updater;

/**
 * Extension updater tests.
 *
 * @since 3.7.4
 */
class ExtensionsUpdater extends EDD_UnitTestCase {

	use MultisiteHelper;

	/**
	 * The slug of the extension under test.
	 *
	 * @var string
	 */
	const SLUG = 'edd-test-extension';

	/**
	 * The plugin basename of the extension under test.
	 *
	 * @var string
	 */
	const PLUGIN_NAME = 'edd-test-extension/edd-test-extension.php';

	/**
	 * The JSON body the mocked licensing API returns.
	 *
	 * @var string
	 */
	private $response_body = '';

	/**
	 * Sets up each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		// A licensing request that failed in an earlier test would block the mocked one.
		$api = new \EDD\Licensing\API();
		delete_option( 'edd_failed_request_' . md5( $api->get_url() ) );
		delete_site_transient( 'update_plugins' );

		add_filter( 'pre_http_request', array( $this, 'mock_licensing_response' ), 10, 3 );
	}

	/**
	 * Cleans up after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		unset( $GLOBALS['edd_plugin_data'][ self::SLUG ] );
		delete_site_transient( 'update_plugins' );
		wp_set_current_user( 0 );
		if ( is_multisite() ) {
			$this->restore_blogs();
		}

		parent::tear_down();
	}

	/**
	 * An error response from the store records the plugin in neither update list, without a warning.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_check_update_with_error_response_does_not_record_update() {
		$this->response_body = wp_json_encode( array( 'error' => true ) );
		$updater             = $this->get_updater( 'error-response-check-update' );

		$result = $updater->check_update( new \stdClass() );

		$this->assertFalse( isset( $result->response[ self::PLUGIN_NAME ] ) );
		$this->assertFalse( isset( $result->no_update[ self::PLUGIN_NAME ] ) );
		$this->assertSame( '1.0', $result->checked[ self::PLUGIN_NAME ] );
	}

	/**
	 * A newer version from the store is still recorded as an available update.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_check_update_with_newer_version_records_update() {
		$this->response_body = $this->get_newer_version_body();
		$updater             = $this->get_updater( 'newer-version-check-update' );

		$result = $updater->check_update( new \stdClass() );

		$this->assertTrue( isset( $result->response[ self::PLUGIN_NAME ] ) );
		$this->assertSame( '2.0', $result->response[ self::PLUGIN_NAME ]->new_version );
		$this->assertFalse( isset( $result->no_update[ self::PLUGIN_NAME ] ) );
	}

	/**
	 * A store response that leaves out the optional fields is still recorded as an update, with empty defaults and no warning.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_check_update_with_partial_response_records_update_without_warning() {
		$this->response_body = $this->get_partial_version_body();
		$updater             = $this->get_updater( 'partial-response-check-update' );

		$result = $updater->check_update( new \stdClass() );

		$this->assert_update_recorded_with_empty_defaults( $result );
	}

	/**
	 * A partial store response already in the version cache is read without a store request or a warning.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_check_update_with_cached_partial_response_records_update_without_warning() {
		// A store request would return an error, which would record no update.
		$this->response_body = wp_json_encode( array( 'error' => true ) );
		$updater             = $this->get_updater( 'cached-partial-response-check-update' );

		// Cache the partial response as the current release stores it.
		$cached         = json_decode( $this->get_partial_version_body() );
		$cached->plugin = self::PLUGIN_NAME;
		$cached->id     = self::PLUGIN_NAME;
		$cached->tested = null;
		$updater->set_version_info_cache( $cached );

		$api            = new \EDD\Licensing\API();
		$store_requests = 0;
		$count_requests = function ( $preempt, $args, $url ) use ( $api, &$store_requests ) {
			if ( 0 === strpos( $url, $api->get_url() ) ) {
				++$store_requests;
			}

			return $preempt;
		};
		add_filter( 'pre_http_request', $count_requests, 1, 3 );

		$result = $updater->check_update( new \stdClass() );

		remove_filter( 'pre_http_request', $count_requests, 1 );

		$this->assertSame( 0, $store_requests );
		$this->assert_update_recorded_with_empty_defaults( $result );
	}

	/**
	 * A cached response in the shape plugins_api_filter() writes, with no `tested` field, is read without a warning.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_check_update_with_cached_response_missing_tested_records_update_without_warning() {
		// A store request would return an error, which would record no update.
		$this->response_body = wp_json_encode( array( 'error' => true ) );
		$updater             = $this->get_updater( 'cached-no-tested-check-update' );

		// Cache the raw response as plugins_api_filter() stores it: no `tested` property.
		$cached         = json_decode( $this->get_partial_version_body() );
		$cached->plugin = self::PLUGIN_NAME;
		$cached->id     = self::PLUGIN_NAME;
		$this->assertFalse( property_exists( $cached, 'tested' ) );
		$updater->set_version_info_cache( $cached );

		$result = $updater->check_update( new \stdClass() );

		$this->assert_update_recorded_with_empty_defaults( $result );
	}

	/**
	 * A subsite super admin sees no update row, and no warning, when the store returns an error.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_show_update_notification_with_error_response_prints_nothing() {
		$this->skip_if_not_multisite();
		$this->response_body = wp_json_encode( array( 'error' => true ) );
		$this->switch_to_subsite_as_super_admin();
		$updater = $this->get_updater( 'error-response-notification' );

		ob_start();
		$updater->show_update_notification( self::PLUGIN_NAME, array( 'Name' => 'Test Extension' ) );
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	/**
	 * A subsite super admin still sees the update row when the store returns a newer version.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function test_show_update_notification_with_newer_version_prints_update_row() {
		$this->skip_if_not_multisite();
		$this->response_body = $this->get_newer_version_body();
		$this->switch_to_subsite_as_super_admin();
		$updater = $this->get_updater( 'newer-version-notification' );

		ob_start();
		$updater->show_update_notification( self::PLUGIN_NAME, array( 'Name' => 'Test Extension' ) );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'There is a new version of Test Extension available.', $output );
	}

	/**
	 * Returns the mocked licensing API response for requests to the licensing API.
	 *
	 * @since 3.7.4
	 * @param false|array|\WP_Error $preempt Whether to preempt the request's return value.
	 * @param array                 $args    The HTTP request arguments.
	 * @param string                $url     The request URL.
	 * @return false|array|\WP_Error
	 */
	public function mock_licensing_response( $preempt, $args, $url ) {
		$api = new \EDD\Licensing\API();
		if ( 0 !== strpos( $url, $api->get_url() ) ) {
			return $preempt;
		}

		return array(
			'headers'  => array(),
			'body'     => $this->response_body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Builds an updater for the test extension at version 1.0.
	 *
	 * Each test passes its own license key, so each gets its own version cache option.
	 *
	 * @since 3.7.4
	 * @param string $license_key The license key.
	 * @return Updater
	 */
	private function get_updater( $license_key ) {
		return new Updater(
			WP_PLUGIN_DIR . '/' . self::PLUGIN_NAME,
			array(
				'version'     => '1.0',
				'license'     => $license_key,
				'item_id'     => 123,
				'wp_override' => true,
			)
		);
	}

	/**
	 * Gets a store response that offers version 2.0.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	private function get_newer_version_body() {
		return wp_json_encode(
			array(
				'new_version'  => '2.0',
				'url'          => 'https://easydigitaldownloads.com/downloads/test-extension/',
				'package'      => 'https://easydigitaldownloads.com/test-extension.zip',
				'icons'        => new \stdClass(),
				'banners'      => new \stdClass(),
				'tested'       => '6.7',
				'requires'     => '6.7',
				'requires_php' => '8.0',
				'sections'     => array(
					'changelog' => '<p>Version 2.0</p>',
				),
			)
		);
	}

	/**
	 * Gets a store response that offers version 2.0 with only a version and a package.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	private function get_partial_version_body() {
		return wp_json_encode(
			array(
				'new_version' => '2.0',
				'package'     => 'https://easydigitaldownloads.com/test-extension.zip',
			)
		);
	}

	/**
	 * Asserts the update to version 2.0 is recorded with empty values for the fields the store left out.
	 *
	 * @since 3.7.4
	 * @param \stdClass $result The update transient returned by check_update().
	 * @return void
	 */
	private function assert_update_recorded_with_empty_defaults( $result ) {
		$this->assertTrue( isset( $result->response[ self::PLUGIN_NAME ] ) );
		$this->assertFalse( isset( $result->no_update[ self::PLUGIN_NAME ] ) );

		$update = $result->response[ self::PLUGIN_NAME ];
		$this->assertSame( '2.0', $update->new_version );
		$this->assertSame( 'https://easydigitaldownloads.com/test-extension.zip', $update->package );
		$this->assertSame( '', $update->url );
		$this->assertSame( array(), $update->icons );
		$this->assertSame( array(), $update->banners );
		$this->assertSame( '', $update->requires );
		$this->assertSame( '', $update->requires_php );
	}

	/**
	 * Logs in a super admin and switches to a new subsite.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	private function switch_to_subsite_as_super_admin() {
		$super_admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $super_admin_id );
		wp_set_current_user( $super_admin_id );
		$this->create_and_switch_to_blog();
	}
}
