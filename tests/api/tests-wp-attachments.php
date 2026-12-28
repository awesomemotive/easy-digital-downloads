<?php
/**
 * Tests for product file attachments in public attachment responses.
 *
 * @package     EDD\Tests\API
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\API;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\Helpers\CountsQueries;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * @group edd_api
 * @coversDefaultClass \EDD\API\WP\Attachments
 */
class WPAttachments extends EDD_UnitTestCase {

	use CountsQueries;

	/**
	 * @var int
	 */
	private $download_id;

	/**
	 * @var \WP_REST_Server|null
	 */
	private $original_rest_server;

	public function set_up() {
		parent::set_up();

		global $wp_rest_server;
		$this->original_rest_server = $wp_rest_server;
		$wp_rest_server             = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		wp_cache_flush();
		wp_set_current_user( 0 );

		$this->download_id = self::factory()->post->create(
			array(
				'post_type'   => 'download',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $this->download_id, 'edd_price', '10.00' );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = $this->original_rest_server;

		wp_set_current_user( 0 );

		parent::tear_down();
	}

	public function test_logged_out_media_request_for_product_file_returns_not_found() {
		$attachment_id = $this->create_product_file_by_id( 0 );

		$response = $this->get_media( $attachment_id );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_post_invalid_id', $response->as_error()->get_error_code() );
	}

	public function test_logged_out_media_request_for_product_file_attached_to_product_returns_not_found() {
		$attachment_id = $this->create_product_file_by_id( $this->download_id );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_file_referenced_by_url_returns_not_found() {
		$attachment_id = $this->create_edd_attachment( 0 );
		$this->set_download_files( array( 'file' => wp_get_attachment_url( $attachment_id ) ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_attached_file_referenced_by_its_current_url_returns_not_found_when_guid_differs() {
		$attachment_id = $this->create_edd_attachment( $this->download_id, 'http://previous-domain.example/wp-content/uploads/paid.png' );
		$this->assertNotSame( wp_get_attachment_url( $attachment_id ), get_the_guid( $attachment_id ) );
		$this->set_download_files( array( 'file' => wp_get_attachment_url( $attachment_id ) ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_attached_file_listed_by_filtered_url_returns_not_found() {
		$attachment_id = self::factory()->attachment->create_object( '2026/12/cdn-paid.png', $this->download_id, array( 'post_mime_type' => 'image/png' ) );
		$uploads       = wp_get_upload_dir();
		add_filter(
			'wp_get_attachment_url',
			function ( $url ) use ( $uploads ) {
				return str_replace( $uploads['baseurl'], 'https://cdn.example/uploads', $url );
			}
		);
		$filtered_url = wp_get_attachment_url( $attachment_id );
		$this->assertStringStartsWith( 'https://cdn.example/uploads/', $filtered_url );
		$this->assertStringNotContainsString( '/' . edd_get_uploads_base_dir() . '/', $filtered_url );
		$this->assertNotSame( $filtered_url, get_the_guid( $attachment_id ) );
		$this->set_download_files( array( 'file' => $filtered_url ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_unattached_file_listed_by_url_returns_not_found_when_guid_scheme_differs() {
		$attachment_id = $this->create_unattached_product_file_with_other_scheme_guid();

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_file_listed_by_server_path_returns_not_found() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$this->set_download_files( array( 'file' => get_attached_file( $attachment_id ) ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_file_listed_relative_to_wordpress_root_returns_not_found() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$absolute_path = get_attached_file( $attachment_id );
		$relative_path = str_replace( ABSPATH, '', $absolute_path );
		$this->assertNotSame( $absolute_path, $relative_path );
		$this->assertFalse( path_is_absolute( $relative_path ) );
		$this->set_download_files( array( 'file' => $relative_path ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_file_listed_with_query_string_returns_not_found() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$this->set_download_files( array( 'file' => wp_get_attachment_url( $attachment_id ) . '?v=2' ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	/**
	 * @dataProvider served_spellings
	 *
	 * @param callable $respell Turns the attachment's URL into the spelling listed.
	 */
	public function test_logged_out_media_request_for_file_listed_by_another_served_spelling_returns_not_found( $respell ) {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$listed_url    = $respell( wp_get_attachment_url( $attachment_id ) );
		$this->assertNotSame( wp_get_attachment_url( $attachment_id ), $listed_url );
		$this->set_download_files( array( 'file' => $listed_url ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function served_spellings() {
		return array(
			'percent-encoded name'  => array( fn( $url ) => str_replace( 'listed-paid', 'listed%2Dpaid', $url ) ),
			'fragment'              => array( fn( $url ) => $url . '#x' ),
			'default port'          => array(
				function ( $url ) {
					$host = wp_parse_url( $url, PHP_URL_HOST );
					$port = 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ? '443' : '80';

					return str_replace( '://' . $host . '/', '://' . $host . ':' . $port . '/', $url );
				},
			),
			'uppercase host'        => array(
				function ( $url ) {
					$host = wp_parse_url( $url, PHP_URL_HOST );

					return str_replace( '://' . $host . '/', '://' . strtoupper( $host ) . '/', $url );
				},
			),
			'percent-encoded host'  => array(
				function ( $url ) {
					$host = wp_parse_url( $url, PHP_URL_HOST );

					return str_replace( '://' . $host . '/', '://%' . dechex( ord( $host[0] ) ) . substr( $host, 1 ) . '/', $url );
				},
			),
			'trailing dot on host'  => array(
				function ( $url ) {
					$host = wp_parse_url( $url, PHP_URL_HOST );

					return str_replace( '://' . $host . '/', '://' . $host . './', $url );
				},
			),
			'backslashes'           => array(
				function ( $url ) {
					$path = wp_parse_url( $url, PHP_URL_PATH );

					return str_replace( $path, str_replace( '/', '\\', $path ), $url );
				},
			),
			'uppercase uploads URL' => array( fn( $url ) => str_replace( '/wp-content/uploads/', '/WP-CONTENT/UPLOADS/', $url ) ),
			'doubled slash'         => array(
				function ( $url ) {
					$host = wp_parse_url( $url, PHP_URL_HOST );

					return str_replace( '://' . $host . '/', '://' . $host . '//', $url );
				},
			),
			'credentials'           => array( fn( $url ) => str_replace( '://', '://u:p@', $url ) ),
			'dot segment'           => array( fn( $url ) => str_replace( '/wp-content/', '/./wp-content/', $url ) ),
			'encoded dot segment'   => array( fn( $url ) => str_replace( '/wp-content/', '/%2e/wp-content/', $url ) ),
		);
	}

	public function test_media_request_is_answered_when_a_listed_url_decodes_to_a_null_byte() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$this->set_download_files( array( 'file' => wp_get_attachment_url( $attachment_id ) . '%00' ) );

		$this->assertSame( 200, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_file_listed_beside_another_attachment_id_returns_not_found() {
		$listed_file_id     = $this->create_unattached_attachment_outside_edd_directory();
		$other_attachment   = self::factory()->attachment->create_object( '2026/12/ordinary-image.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$relative_file_path = str_replace( ABSPATH, '', get_attached_file( $listed_file_id ) );
		$this->set_download_files(
			array(
				'attachment_id' => $other_attachment,
				'file'          => $relative_file_path,
			)
		);

		$this->assertSame( 404, $this->get_media( $listed_file_id )->get_status() );
		$this->assertSame( 404, $this->get_media( $other_attachment )->get_status() );
	}

	public function test_a_row_listing_its_own_attachments_url_runs_no_file_lookup() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$this->set_download_files( array( 'attachment_id' => $attachment_id ) );

		$file_lookups = $this->count_queries_matching(
			array( "meta_key = '_wp_attached_file'", 'WHERE guid =' ),
			function () use ( $attachment_id ) {
				$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
			}
		);

		$this->assertSame( 0, $file_lookups );
	}

	public function test_logged_out_media_request_for_file_listed_by_size_variant_returns_not_found() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'sizes' => array(
					'thumbnail' => array(
						'file'      => 'listed-paid-150x150.png',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/png',
					),
				),
			)
		);
		$this->set_download_files( array( 'file' => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_request_for_file_listed_by_previous_guid_with_query_string_returns_not_found() {
		$previous_guid = 'http://previous-domain.example/wp-content/uploads/listed-paid.png';
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory( $previous_guid );
		$this->set_download_files( array( 'file' => $previous_guid . '?v=2' ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_product_file_added_after_cache_is_primed_returns_not_found() {
		$attachment_id = $this->create_edd_attachment( 0 );
		$this->assertSame( 200, $this->get_media( $attachment_id )->get_status() );

		$this->set_download_files( array( 'attachment_id' => $attachment_id ) );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_the_next_request_reuses_the_product_file_list_without_an_object_cache() {
		$ordinary_image = self::factory()->attachment->create_object( '2026/12/ordinary.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$this->set_download_files( array( 'file' => 'https://cdn.example.com/files/product.zip' ) );
		$this->assertSame( 200, $this->get_media( $ordinary_image )->get_status() );

		wp_cache_flush();

		$file_lookups = $this->count_queries_matching(
			array( "meta_key = '_wp_attached_file'", 'WHERE guid =' ),
			function () use ( $ordinary_image ) {
				$this->assertSame( 200, $this->get_media( $ordinary_image )->get_status() );
			}
		);

		$this->assertSame( 0, $file_lookups );
	}

	public function test_file_listed_before_its_attachment_was_added_is_hidden_once_added() {
		$previous_guid = 'http://previous-domain.example/wp-content/uploads/listed-paid.png';
		$this->set_download_files( array( 'file' => $previous_guid ) );
		$this->assertSame( 200, $this->get_media_collection( array() )->get_status() );

		$attachment_id = $this->create_unattached_attachment_outside_edd_directory( $previous_guid );

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_size_variant_listed_before_its_sizes_were_generated_is_hidden_once_generated() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$variant_url   = str_replace( 'listed-paid.png', 'listed-paid-150x150.png', wp_get_attachment_url( $attachment_id ) );
		$this->set_download_files( array( 'file' => $variant_url ) );
		$this->assertSame( 200, $this->get_media( $attachment_id )->get_status() );

		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'sizes' => array(
					'thumbnail' => array(
						'file'      => 'listed-paid-150x150.png',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/png',
					),
				),
			)
		);

		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_other_routes_with_the_product_file_id_are_unaffected() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		$this->assertSame( 404, $this->get_media( $attachment_id )->get_status() );

		$request = new \WP_REST_Request( 'GET', '/wp/v2/users/' . $attachment_id );
		$request->set_url_params( array( 'id' => $attachment_id ) );
		$handler = array( 'callback' => array( new \WP_REST_Users_Controller(), 'get_item' ) );

		$this->assertNull( apply_filters( 'rest_request_before_callbacks', null, $handler, $request ) );
	}

	public function test_shop_manager_media_request_for_product_file_returns_file() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		$shop_manager  = $this->create_shop_manager();

		wp_set_current_user( $shop_manager );
		$response = $this->get_media( $attachment_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( wp_get_attachment_url( $attachment_id ), $response->get_data()['source_url'] );
	}

	public function test_logged_out_media_request_for_product_featured_image_returns_image() {
		$attachment_id = $this->create_edd_attachment( $this->download_id );
		set_post_thumbnail( $this->download_id, $attachment_id );
		$this->set_download_files( array( 'file' => 'https://example.com/product.zip' ) );

		$response = $this->get_media( $attachment_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( wp_get_attachment_url( $attachment_id ), $response->get_data()['source_url'] );
	}

	public function test_logged_out_media_request_for_ordinary_image_returns_image() {
		$attachment_id = self::factory()->attachment->create_object(
			'2026/12/ordinary.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$this->assertSame( 200, $this->get_media( $attachment_id )->get_status() );
	}

	public function test_logged_out_media_collection_still_excludes_product_file() {
		$attachment_id = $this->create_product_file_by_id( $this->download_id );

		$request = new \WP_REST_Request( 'GET', '/wp/v2/media' );
		$request->set_param( 'parent', $this->download_id );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotContains( $attachment_id, wp_list_pluck( $response->get_data(), 'id' ) );
	}

	public function test_logged_out_media_collection_lists_ordinary_image() {
		$this->create_product_file_by_id( 0 );
		$ordinary_id = self::factory()->attachment->create_object(
			'2026/12/ordinary.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$response = $this->get_media_collection( array() );

		$this->assertSame( array( $ordinary_id ), wp_list_pluck( $response->get_data(), 'id' ) );
	}

	public function test_logged_out_media_collection_lists_product_featured_image_outside_edd_directory() {
		$featured_id = self::factory()->attachment->create_object(
			'2026/12/featured.png',
			$this->download_id,
			array( 'post_mime_type' => 'image/png' )
		);
		set_post_thumbnail( $this->download_id, $featured_id );
		$this->set_download_files( array( 'file' => 'https://example.com/product.zip' ) );

		$response = $this->get_media_collection( array() );

		$this->assertSame( array( $featured_id ), wp_list_pluck( $response->get_data(), 'id' ) );
	}

	public function test_logged_out_media_collection_include_omits_unattached_product_file() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		self::factory()->attachment->create_object(
			'2026/12/ordinary.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$response = $this->get_media_collection( array( 'include' => array( $attachment_id ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );
	}

	public function test_logged_out_media_collection_include_keeps_ordinary_image() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		$ordinary_id   = self::factory()->attachment->create_object(
			'2026/12/ordinary.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$response = $this->get_media_collection( array( 'include' => array( $attachment_id, $ordinary_id ) ) );

		$this->assertSame( array( $ordinary_id ), wp_list_pluck( $response->get_data(), 'id' ) );
	}

	public function test_logged_out_media_collection_include_omits_file_listed_by_server_path() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$this->set_download_files( array( 'file' => get_attached_file( $attachment_id ) ) );

		$response = $this->get_media_collection( array( 'include' => array( $attachment_id ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );
	}

	public function test_logged_out_media_collection_omits_attached_file_with_previous_guid() {
		$attachment_id = $this->create_product_file_with_previous_guid();

		$response = $this->get_media_collection( array() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotContains( $attachment_id, wp_list_pluck( $response->get_data(), 'id' ) );
	}

	public function test_logged_out_media_collection_parent_omits_file_with_previous_guid() {
		$this->create_product_file_with_previous_guid();
		self::factory()->attachment->create_object(
			'2026/12/unattached.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$response = $this->get_media_collection( array( 'parent' => array( $this->download_id ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );
	}

	public function test_logged_out_oembed_request_for_product_file_returns_not_found() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		$this->assertSame( $attachment_id, url_to_postid( $this->attachment_page_url( $attachment_id ) ) );

		$this->assertSame( 404, $this->get_oembed( $attachment_id )->get_status() );
	}

	public function test_oembed_request_for_product_file_returns_not_found_when_another_filter_resolves_the_url() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		add_filter(
			'oembed_request_post_id',
			function ( $post_id, $url ) {
				return $post_id ? $post_id : url_to_postid( $url );
			},
			10,
			2
		);

		$this->assertSame( 404, $this->get_oembed( $attachment_id )->get_status() );
	}

	public function test_logged_out_oembed_request_for_ordinary_image_returns_embed() {
		$attachment_id = self::factory()->attachment->create_object(
			'2026/12/ordinary.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$this->assertSame( 200, $this->get_oembed( $attachment_id )->get_status() );
	}

	public function test_oembed_request_for_a_page_does_not_load_product_file_ids() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$request = new \WP_REST_Request( 'GET', '/oembed/1.0/embed' );
		$request->set_param( 'url', get_permalink( $page_id ) );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertFalse( get_transient( 'edd_product_file_ids' ) );
	}

	public function test_attachment_page_guard_runs_before_canonical_redirect() {
		$priority = $this->get_subscriber_priority( 'template_redirect', 'block_attachment_page' );

		$this->assertNotFalse( $priority );
		$this->assertLessThan( has_action( 'template_redirect', 'redirect_canonical' ), $priority );
	}

	public function test_attachment_page_guard_ignores_requests_that_are_not_attachment_pages() {
		$this->create_product_file_by_id( 0 );
		$this->go_to( get_permalink( $this->download_id ) );
		$this->assertFalse( is_attachment() );

		$this->assertNull( ( new \EDD\API\WP\Attachments() )->block_attachment_page() );
	}

	public function test_logged_out_attachment_page_for_unattached_product_file_is_refused() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		$this->go_to( $this->attachment_page_url( $attachment_id ) );
		$this->assertTrue( is_attachment() );

		$this->expectException( \WPDieException::class );
		$this->expectExceptionMessage( 'You do not have permission to view this file.' );

		( new \EDD\API\WP\Attachments() )->block_attachment_page();
	}

	public function test_logged_out_attachment_page_for_attached_product_file_is_refused() {
		$attachment_id = $this->create_product_file_by_id( $this->download_id );
		$this->go_to( $this->attachment_page_url( $attachment_id ) );
		$this->assertTrue( is_attachment() );

		$this->expectException( \WPDieException::class );
		$this->expectExceptionMessage( 'You do not have permission to view this file.' );

		( new \EDD\API\WP\Attachments() )->block_attachment_page();
	}

	public function test_logged_out_attachment_page_for_unattached_file_listed_by_url_is_refused_when_guid_scheme_differs() {
		$attachment_id = $this->create_unattached_product_file_with_other_scheme_guid();
		$this->go_to( $this->attachment_page_url( $attachment_id ) );
		$this->assertTrue( is_attachment() );

		$this->expectException( \WPDieException::class );
		$this->expectExceptionMessage( 'You do not have permission to view this file.' );

		( new \EDD\API\WP\Attachments() )->block_attachment_page();
	}

	public function test_logged_out_attachment_page_for_file_listed_by_server_path_is_refused() {
		$attachment_id = $this->create_unattached_attachment_outside_edd_directory();
		$this->set_download_files( array( 'file' => get_attached_file( $attachment_id ) ) );
		$this->go_to( $this->attachment_page_url( $attachment_id ) );
		$this->assertTrue( is_attachment() );

		$this->expectException( \WPDieException::class );
		$this->expectExceptionMessage( 'You do not have permission to view this file.' );

		( new \EDD\API\WP\Attachments() )->block_attachment_page();
	}

	public function test_logged_out_attachment_page_for_ordinary_image_is_allowed() {
		$attachment_id = self::factory()->attachment->create_object(
			'2026/12/ordinary.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);
		$this->go_to( $this->attachment_page_url( $attachment_id ) );
		$this->assertTrue( is_attachment() );

		$this->assertNull( ( new \EDD\API\WP\Attachments() )->block_attachment_page() );
	}

	public function test_shop_manager_attachment_page_for_product_file_is_allowed() {
		$attachment_id = $this->create_product_file_by_id( 0 );
		wp_set_current_user( $this->create_shop_manager() );
		$this->go_to( $this->attachment_page_url( $attachment_id ) );
		$this->assertTrue( is_attachment() );

		$this->assertNull( ( new \EDD\API\WP\Attachments() )->block_attachment_page() );
	}

	/**
	 * Creates an attachment stored in the EDD upload directory.
	 *
	 * @param int    $parent_id The attachment's parent post.
	 * @param string $guid      The attachment's GUID, when it differs from its URL.
	 * @return int
	 */
	private function create_edd_attachment( $parent_id, $guid = '' ) {
		$relative_path = edd_get_uploads_base_dir() . '/2026/12/paid-' . wp_generate_password( 6, false ) . '.png';
		$uploads       = wp_get_upload_dir();

		$attachment_id = self::factory()->attachment->create_object(
			$relative_path,
			$parent_id,
			array(
				'post_mime_type' => 'image/png',
				'guid'           => $guid ? $guid : trailingslashit( $uploads['baseurl'] ) . $relative_path,
			)
		);

		$this->assertStringContainsString( '/' . edd_get_uploads_base_dir() . '/', wp_get_attachment_url( $attachment_id ) );

		return $attachment_id;
	}

	/**
	 * Creates an attachment and lists it by ID as the download's file.
	 *
	 * @param int $parent_id The attachment's parent post.
	 * @return int
	 */
	private function create_product_file_by_id( $parent_id ) {
		$attachment_id = $this->create_edd_attachment( $parent_id );
		$this->set_download_files( array( 'attachment_id' => $attachment_id ) );

		return $attachment_id;
	}

	/**
	 * Creates a file outside the EDD directory, attached to the download, whose GUID is from a
	 * previous domain, and lists it by URL as the download's file.
	 *
	 * Only resolving its listed URL to an attachment ID can keep this file out of the media list.
	 *
	 * @return int
	 */
	private function create_product_file_with_previous_guid() {
		$attachment_id = self::factory()->attachment->create_object(
			'2026/12/previous-paid.png',
			$this->download_id,
			array(
				'post_mime_type' => 'image/png',
				'guid'           => 'http://previous-domain.example/wp-content/uploads/previous-paid.png',
			)
		);
		$this->assertStringNotContainsString( '/' . edd_get_uploads_base_dir() . '/', wp_get_attachment_url( $attachment_id ) );
		$this->set_download_files( array( 'file' => wp_get_attachment_url( $attachment_id ) ) );

		return $attachment_id;
	}

	/**
	 * Creates an unattached file whose GUID has the other URL scheme, as after a move between http
	 * and https, and lists it by its current URL as the download's file.
	 *
	 * @return int
	 */
	private function create_unattached_product_file_with_other_scheme_guid() {
		$relative_path = edd_get_uploads_base_dir() . '/2026/12/other-scheme-paid.png';
		$uploads       = wp_get_upload_dir();
		$file_url      = trailingslashit( $uploads['baseurl'] ) . $relative_path;
		$other_scheme  = 'https' === wp_parse_url( $file_url, PHP_URL_SCHEME ) ? 'http' : 'https';

		$attachment_id = self::factory()->attachment->create_object(
			$relative_path,
			0,
			array(
				'post_mime_type' => 'image/png',
				'guid'           => set_url_scheme( $file_url, $other_scheme ),
			)
		);
		$this->assertSame( $file_url, wp_get_attachment_url( $attachment_id ) );
		$this->assertNotSame( $file_url, get_the_guid( $attachment_id ) );

		$this->set_download_files( array( 'file' => $file_url ) );

		return $attachment_id;
	}

	/**
	 * Creates an unattached attachment outside the EDD directory, so only resolving the download's
	 * file row to it can hide it.
	 *
	 * @param string $guid The attachment's GUID, when it differs from its URL.
	 * @return int
	 */
	private function create_unattached_attachment_outside_edd_directory( $guid = '' ) {
		$args = array( 'post_mime_type' => 'image/png' );
		if ( $guid ) {
			$args['guid'] = $guid;
		}

		$attachment_id = self::factory()->attachment->create_object( '2026/12/listed-paid.png', 0, $args );
		$this->assertStringNotContainsString( '/' . edd_get_uploads_base_dir() . '/', wp_get_attachment_url( $attachment_id ) );

		return $attachment_id;
	}

	/**
	 * Stores one file row on the download and asserts it was stored as given.
	 *
	 * @param array $file_row The file row fields.
	 */
	private function set_download_files( $file_row ) {
		$file_row = wp_parse_args(
			$file_row,
			array(
				'index'     => 0,
				'name'      => 'Paid file',
				'file'      => '',
				'condition' => 'all',
			)
		);
		if ( empty( $file_row['file'] ) ) {
			$file_row['file'] = wp_get_attachment_url( $file_row['attachment_id'] );
		}

		update_post_meta( $this->download_id, 'edd_download_files', wp_slash( array( $file_row ) ) );

		$stored = get_post_meta( $this->download_id, 'edd_download_files', true );
		$this->assertSame( $file_row['file'], $stored[0]['file'] );
		if ( isset( $file_row['attachment_id'] ) ) {
			$this->assertEquals( $file_row['attachment_id'], $stored[0]['attachment_id'] );
		}
	}

	/**
	 * Creates a shop manager and asserts the role grants edit_products.
	 *
	 * @return int
	 */
	private function create_shop_manager() {
		wp_roles()->for_site();
		$user_id = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$this->assertTrue( user_can( $user_id, 'edit_products' ) );

		return $user_id;
	}

	/**
	 * @param int $attachment_id The attachment.
	 * @return \WP_REST_Response
	 */
	private function get_media( $attachment_id ) {
		return rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/media/' . $attachment_id ) );
	}

	/**
	 * @param array $params The collection query parameters.
	 * @return \WP_REST_Response
	 */
	private function get_media_collection( $params ) {
		$request = new \WP_REST_Request( 'GET', '/wp/v2/media' );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * @param int $attachment_id The attachment.
	 * @return \WP_REST_Response
	 */
	private function get_oembed( $attachment_id ) {
		$request = new \WP_REST_Request( 'GET', '/oembed/1.0/embed' );
		$request->set_param( 'url', $this->attachment_page_url( $attachment_id ) );

		return rest_do_request( $request );
	}

	/**
	 * @param int $attachment_id The attachment.
	 * @return string
	 */
	private function attachment_page_url( $attachment_id ) {
		return add_query_arg( 'attachment_id', $attachment_id, home_url( '/' ) );
	}

	/**
	 * The priority an Attachments subscriber method is hooked at, or false.
	 *
	 * @param string $hook   The hook name.
	 * @param string $method The subscriber method.
	 * @return int|false
	 */
	private function get_subscriber_priority( $hook, $method ) {
		global $wp_filter;

		if ( empty( $wp_filter[ $hook ] ) ) {
			return false;
		}

		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof \EDD\API\WP\Attachments && $method === $callback['function'][1] ) {
					return $priority;
				}
			}
		}

		return false;
	}
}
