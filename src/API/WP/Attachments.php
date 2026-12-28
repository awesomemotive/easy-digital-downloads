<?php
/**
 * Keeps product file attachments out of public attachment responses.
 *
 * @package EDD\API\WP
 * @since 3.3.5
 */

namespace EDD\API\WP;

use EDD\Downloads\Files;
use EDD\EventManagement\SubscriberInterface;

/**
 * Keeps product file attachments out of public attachment responses.
 *
 * Users who can edit products still see them.
 *
 * @since 3.3.5
 * @since 3.7.4 Covers single media requests, oEmbed and attachment pages.
 */
class Attachments implements SubscriberInterface {

	/**
	 * Cache group for the attachments query args.
	 *
	 * @since 3.3.5
	 * @var string
	 */
	private const CACHE_GROUP = 'edd_wp_rest_attachments_query_args';

	/**
	 * Transient for the IDs of attachments listed as product files.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	private const PRODUCT_FILE_IDS_TRANSIENT = 'edd_product_file_ids';

	/**
	 * Meta keys whose change can change which attachments the product file list names.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	private const PRODUCT_FILE_META_KEYS = array( 'edd_download_files', '_wp_attached_file', '_wp_attachment_metadata' );

	/**
	 * Cache key for the IDs of attachments in the EDD upload directory.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	private const PATH_IDS_CACHE_KEY = 'edd_attachments_by_path';

	/**
	 * {@inheritdoc}
	 */
	public static function get_subscribed_events() {
		return array(
			'rest_attachment_query'         => array( 'filter_attachment_query', 10, 2 ),
			'rest_request_before_callbacks' => array( 'filter_attachment_request', 10, 3 ),
			'oembed_request_post_id'        => array( 'filter_oembed_post_id', PHP_INT_MAX, 1 ),
			'template_redirect'             => array( 'block_attachment_page', 9 ),
			'post_updated'                  => array( 'clear_cache', 10, 2 ),
			'added_post_meta'               => array( 'clear_cache_for_files_meta', 10, 3 ),
			'updated_post_meta'             => array( 'clear_cache_for_files_meta', 10, 3 ),
			'deleted_post_meta'             => array( 'clear_cache_for_files_meta', 10, 3 ),
		);
	}

	/**
	 * Filters the attachment query.
	 *
	 * @since 3.3.5
	 *
	 * @param array            $args Query arguments.
	 * @param \WP_REST_Request $request The REST request.
	 */
	public function filter_attachment_query( $args, $request ) {
		if ( current_user_can( 'edit_products' ) ) {
			return $args;
		}

		$excluded_ids = array_merge(
			isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(),
			$this->get_attachment_ids_by_guid(),
			$this->get_detached_files_ids()
		);

		$args['post__not_in'] = array_values( array_unique( array_map( 'absint', $excluded_ids ) ) );

		// WP_Query ignores post__not_in when post__in is set.
		if ( ! empty( $args['post__in'] ) ) {
			$args['post__in'] = array_values( array_diff( array_map( 'absint', (array) $args['post__in'] ), $args['post__not_in'] ) );

			// An emptied list would lift the limit instead, so match no post.
			if ( empty( $args['post__in'] ) ) {
				$args['post__in'] = array( 0 );
			}
		}

		return $args;
	}

	/**
	 * Responds to a single media request for a product file as if the attachment did not exist.
	 *
	 * @since 3.7.4
	 *
	 * @param \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed $response The response so far.
	 * @param array                                               $handler  The route handler.
	 * @param \WP_REST_Request                                    $request  The REST request.
	 * @return \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed
	 */
	public function filter_attachment_request( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! $this->is_single_attachment_handler( $handler ) ) {
			return $response;
		}

		if ( ! $this->is_hidden_product_file( absint( $request['id'] ) ) ) {
			return $response;
		}

		return new \WP_Error(
			'rest_post_invalid_id',
			__( 'Invalid post ID.', 'easy-digital-downloads' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Resolves an oEmbed request for a product file to no post.
	 *
	 * Hooked last, so a filter that resolves the URL again cannot return the attachment.
	 *
	 * @since 3.7.4
	 *
	 * @param int $post_id The post ID the requested URL resolved to.
	 * @return int
	 */
	public function filter_oembed_post_id( $post_id ) {
		if ( $this->is_hidden_product_file( absint( $post_id ) ) ) {
			return 0;
		}

		return $post_id;
	}

	/**
	 * Refuses the attachment page of a product file.
	 *
	 * Hooked ahead of `redirect_canonical()`, which can end the request.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function block_attachment_page() {
		if ( ! is_attachment() || ! $this->is_hidden_product_file( get_queried_object_id() ) ) {
			return;
		}

		wp_die( esc_html__( 'You do not have permission to view this file.', 'easy-digital-downloads' ), esc_html__( 'Error', 'easy-digital-downloads' ), array( 'response' => 403 ) );
	}

	/**
	 * Clears the cached product file IDs when a download's file list, or an attachment's file or sizes, changes.
	 *
	 * @since 3.7.4
	 *
	 * @param int|int[] $meta_id   The meta ID, or IDs when deleted.
	 * @param int       $object_id The post ID.
	 * @param string    $meta_key  The meta key.
	 * @return void
	 */
	public function clear_cache_for_files_meta( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::PRODUCT_FILE_META_KEYS, true ) ) {
			delete_transient( self::PRODUCT_FILE_IDS_TRANSIENT );
		}
	}

	/**
	 * Gets the attachment IDs by GUID.
	 *
	 * Collects all attachment Post IDs where the GUID contains the EDD upload base directory.
	 *
	 * @since 3.3.5
	 *
	 * @return array
	 */
	private function get_attachment_ids_by_guid() {
		$file_ids_in_path = wp_cache_get( self::PATH_IDS_CACHE_KEY, self::CACHE_GROUP );

		if ( false === $file_ids_in_path ) {
			global $wpdb;

			$edd_upload_dir     = edd_get_upload_dir();
			$edd_upload_basedir = str_replace( ABSPATH, '', trailingslashit( $edd_upload_dir ) );

			$file_ids_in_path = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM $wpdb->posts
					WHERE post_type = 'attachment'
					AND guid LIKE %s",
					'%' . $wpdb->esc_like( $edd_upload_basedir ) . '%'
				)
			);

			wp_cache_set( self::PATH_IDS_CACHE_KEY, $file_ids_in_path, self::CACHE_GROUP, DAY_IN_SECONDS );
		}

		return $file_ids_in_path;
	}

	/**
	 * Gets the IDs of attachments listed in any product's files.
	 *
	 * @since 3.3.5
	 * @since 3.7.4 Resolves a listed file through `Files::resolve_listed_attachment_id()`, also when it is not its attachment's URL, and keeps the list in a transient.
	 *
	 * @return array
	 */
	private function get_detached_files_ids() {
		$detached_file_ids = get_transient( self::PRODUCT_FILE_IDS_TRANSIENT );

		if ( false === $detached_file_ids ) {
			global $wpdb;

			$download_files = $wpdb->get_results(
				"SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = 'edd_download_files'"
			);

			$found_file_ids = array();

			// Loop through the results and collect the file IDs.
			foreach ( $download_files as $download_file ) {
				$file_data = maybe_unserialize( $download_file->meta_value );

				foreach ( $file_data as $file ) {
					$attachment_id = empty( $file['attachment_id'] ) ? 0 : absint( $file['attachment_id'] );
					$listed_file   = isset( $file['file'] ) ? (string) $file['file'] : '';

					$found_file_ids[] = $attachment_id;

					// Delivery reads the file instead of the attachment whenever it does not count the file as local.
					if ( '' !== $listed_file && ( ! $attachment_id || wp_get_attachment_url( $attachment_id ) !== $listed_file ) ) {
						$found_file_ids[] = Files::resolve_listed_attachment_id( $listed_file );
					}
				}
			}

			$detached_file_ids = array_unique( array_filter( $found_file_ids ) );

			set_transient( self::PRODUCT_FILE_IDS_TRANSIENT, $detached_file_ids, DAY_IN_SECONDS );
		}

		return $detached_file_ids;
	}

	/**
	 * Clears the cache when a download is updated.
	 *
	 * @since 3.3.5
	 *
	 * @param int      $post_id    The post ID.
	 * @param \WP_Post $post_after The post after the update.
	 * @return void
	 */
	public function clear_cache( $post_id, $post_after ) {
		if ( 'download' === $post_after->post_type ) {
			wp_cache_delete( self::PATH_IDS_CACHE_KEY, self::CACHE_GROUP );
			delete_transient( self::PRODUCT_FILE_IDS_TRANSIENT );
		}
	}

	/**
	 * Whether a route handler is the media controller's single item read.
	 *
	 * @since 3.7.4
	 *
	 * @param array $handler The route handler.
	 * @return bool
	 */
	private function is_single_attachment_handler( $handler ) {
		$callback = isset( $handler['callback'] ) ? $handler['callback'] : null;

		return is_array( $callback )
			&& $callback[0] instanceof \WP_REST_Attachments_Controller
			&& 'get_item' === $callback[1];
	}

	/**
	 * Whether an attachment is a product file the current user may not see.
	 *
	 * @since 3.7.4
	 *
	 * @param int $attachment_id The attachment ID.
	 * @return bool
	 */
	private function is_hidden_product_file( $attachment_id ) {
		if ( empty( $attachment_id ) || 'attachment' !== get_post_type( $attachment_id ) || current_user_can( 'edit_products' ) ) {
			return false;
		}

		if ( in_array( $attachment_id, $this->get_detached_files_ids(), true ) ) {
			return true;
		}

		$parent_id = wp_get_post_parent_id( $attachment_id );
		if ( ! $parent_id || 'download' !== get_post_type( $parent_id ) ) {
			return false;
		}

		return in_array( wp_get_attachment_url( $attachment_id ), wp_list_pluck( edd_get_download_files( $parent_id ), 'file' ), true );
	}
}
