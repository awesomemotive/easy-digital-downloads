<?php
/**
 * Ownership and sanitizing rules for a download's file list.
 *
 * @package     EDD\Downloads
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.1
 */

namespace EDD\Downloads;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Decides whether a file row may name the attachment or file it carries, and sanitizes the file value.
 *
 * @since 3.7.1
 */
class Files {

	/**
	 * Whether the file row being saved may name the given attachment.
	 *
	 * @since 3.7.1
	 *
	 * @param int $attachment_id The attachment named by the file row.
	 * @return bool
	 */
	public static function can_reference_attachment( $attachment_id ) {
		$attachment = get_post( absint( $attachment_id ) );

		if ( empty( $attachment ) || 'attachment' !== $attachment->post_type ) {
			return false;
		}

		if ( self::is_exempt_from_ownership() || get_current_user_id() === (int) $attachment->post_author ) {
			return true;
		}

		return current_user_can( 'edit_post', $attachment->ID );
	}

	/**
	 * Whether the file row being saved may name the given file path or URL.
	 *
	 * A file this server does not read is the store's own decision. A local file is held to the
	 * attachment it resolves to; one that resolves to no attachment needs the capability to edit
	 * others' products. A value is judged by its percent-decoded form, and also by its stored
	 * spelling when that names a file on this server, since direct delivery reads the stored
	 * spelling. A decoded leading or trailing space is judged as naming no attachment. A value that
	 * decodes to a null byte names no file and is refused. A URL is also judged as a browser and web
	 * server read it, since delivery redirects to a URL this server does not translate, and the value
	 * is held to any attachment `resolve_listed_attachment_id()` finds for it.
	 *
	 * @since 3.7.1
	 * @since 3.7.4 Judges the percent-decoded value and the stored spelling.
	 * @since 3.7.4 Also judges a URL as a browser and web server read it, and the attachment a listed file names.
	 *
	 * @param string $file The path or URL named by the file row.
	 * @return bool
	 */
	public static function can_reference_file( $file ) {
		$file    = trim( (string) $file );
		$decoded = rawurldecode( $file );

		// realpath() throws on a null byte.
		if ( false !== strpos( $decoded, "\0" ) ) {
			return false;
		}

		$trimmed = trim( $decoded );

		// A decoded edge space is part of the name the server reads, so the trimmed name's attachment cannot vouch for it.
		if ( ! self::reference_is_allowed( Process::local_reference( $trimmed ), $trimmed === $decoded ) ) {
			return false;
		}

		if ( ! self::served_spelling_is_allowed( $file ) || ! self::listed_attachment_is_allowed( $file ) ) {
			return false;
		}

		if ( $decoded === $file ) {
			return true;
		}

		$raw_reference = Process::local_reference( $file );

		// Direct delivery reads a stored spelling that names a file on disk as written.
		if ( ! is_string( $raw_reference ) || ! file_exists( \EDD\Utils\FileSystem::sanitize_file_path( $raw_reference ) ) ) {
			return true;
		}

		return self::reference_is_allowed( $raw_reference );
	}

	/**
	 * Sanitizes a file row's path or URL the way `sanitize_text_field()` does, keeping percent-encoded sequences.
	 *
	 * Mirrors WordPress's `_sanitize_text_fields()` without its percent-encoding strip.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file The path or URL named by the file row.
	 * @return string
	 */
	public static function sanitize_reference( $file ) {
		if ( is_object( $file ) || is_array( $file ) ) {
			return '';
		}

		$filtered = wp_check_invalid_utf8( (string) $file );

		if ( false !== strpos( $filtered, '<' ) ) {
			$filtered = wp_pre_kses_less_than( $filtered );
			$filtered = wp_strip_all_tags( $filtered, false );

			// Keeps the newline collapse below from joining a stray `<` into a functional tag.
			$filtered = str_replace( "<\n", "&lt;\n", $filtered );
		}

		return trim( preg_replace( '/[\r\n\t ]+/', ' ', $filtered ) );
	}

	/**
	 * The attachment a listed file names by its stored or served spelling, or by its GUID, or 0.
	 *
	 * Matches more spellings than delivery reads, so a match may only hide or refuse a file, never
	 * allow one.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file The listed path or URL.
	 * @return int
	 */
	public static function resolve_listed_attachment_id( $file ) {
		$file = (string) $file;

		if ( '' === $file ) {
			return 0;
		}

		foreach ( array_unique( array( $file, Process::served_spelling( $file ) ) ) as $spelling ) {
			$attachment_id = self::resolve_listed_spelling( $spelling );

			if ( $attachment_id ) {
				return $attachment_id;
			}
		}

		return 0;
	}

	/**
	 * Whether the current user may name a local reference.
	 *
	 * A reference this server does not read is the store's own decision.
	 *
	 * @since 3.7.4
	 *
	 * @param string|false $reference         The local path or URL from `Process::local_reference()`.
	 * @param bool         $may_be_attachment Whether the reference can name an attachment's file.
	 * @return bool
	 */
	private static function reference_is_allowed( $reference, $may_be_attachment = true ) {
		if ( false === $reference ) {
			return true;
		}

		$attachment_id = $may_be_attachment ? self::resolve_attachment_id( $reference ) : 0;

		if ( ! empty( $attachment_id ) ) {
			return self::can_reference_attachment( $attachment_id );
		}

		return self::is_exempt_from_ownership();
	}

	/**
	 * The attachment a local file path or URL belongs to, or 0.
	 *
	 * @since 3.7.1
	 * @since 3.7.4 Also resolves the local path delivery would read.
	 *
	 * @param string $file The path or URL.
	 * @return int
	 */
	private static function resolve_attachment_id( $file ) {
		$attachment_id = self::resolve_spelling( $file );

		if ( $attachment_id ) {
			return $attachment_id;
		}

		$reference = Process::local_reference( $file );

		if ( ! is_string( $reference ) ) {
			return 0;
		}

		// Delivery reads the file a value resolves to, which can be spelled differently: relative to the WordPress root, or with dot segments.
		$reference = self::uploads_url_for_path( $reference );

		return self::uploads_url_for_path( Process::without_query_string( $file ) ) !== $reference ? self::resolve_spelling( $reference ) : 0;
	}

	/**
	 * The attachment WordPress indexes for a file path or URL, or 0.
	 *
	 * @since 3.7.1
	 *
	 * @param string $file The path or URL.
	 * @return int
	 */
	private static function lookup_attachment_id( $file ) {
		return attachment_url_to_postid( self::uploads_url_for_path( Process::without_query_string( $file ) ) );
	}

	/**
	 * A file reference without the `-{width}x{height}` suffix an image size variant carries.
	 *
	 * @since 3.7.1
	 *
	 * @param string $file The path or URL.
	 * @return string
	 */
	private static function without_size_suffix( $file ) {
		return preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+(?:\?.*)?$)/i', '', $file );
	}

	/**
	 * The attachment a path or URL names as written, or 0.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file The path or URL.
	 * @return int
	 */
	private static function resolve_spelling( $file ) {
		$attachment_id = self::lookup_attachment_id( $file );

		if ( $attachment_id ) {
			return $attachment_id;
		}

		// An image size variant is served from its own file, which WordPress does not index, so it
		// is looked up through the attachment it was generated from and checked against its sizes.
		$original = self::without_size_suffix( $file );

		if ( $original === $file ) {
			return 0;
		}

		$attachment_id = self::lookup_attachment_id( $original );

		if ( ! $attachment_id ) {
			return 0;
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );
		$variants = empty( $metadata['sizes'] ) ? array() : wp_list_pluck( $metadata['sizes'], 'file' );

		return in_array( wp_basename( Process::without_query_string( $file ) ), $variants, true ) ? $attachment_id : 0;
	}

	/**
	 * The URL a path under the uploads directory is served from, or the value unchanged.
	 *
	 * WordPress indexes a file under the uploads directory by its relative path, which
	 * `attachment_url_to_postid()` reaches only through the URL.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file The path or URL.
	 * @return string
	 */
	private static function uploads_url_for_path( $file ) {
		$upload_dir = wp_get_upload_dir();
		$uploads    = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) );
		$path       = wp_normalize_path( $file );

		if ( empty( $upload_dir['basedir'] ) || 0 !== strpos( $path, $uploads ) ) {
			return $file;
		}

		return trailingslashit( $upload_dir['baseurl'] ) . substr( $path, strlen( $uploads ) );
	}

	/**
	 * Whether the current user may name the file a URL's served spelling reads, when that differs from the URL.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file The path or URL named by the file row.
	 * @return bool
	 */
	private static function served_spelling_is_allowed( $file ) {
		$served = Process::served_spelling( $file );

		return $served === $file || self::reference_is_allowed( Process::local_reference( $served ) );
	}

	/**
	 * Whether the current user may name the attachment a listed file names, when it names one.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file The path or URL named by the file row.
	 * @return bool
	 */
	private static function listed_attachment_is_allowed( $file ) {
		if ( self::is_exempt_from_ownership() ) {
			return true;
		}

		$attachment_id = self::resolve_listed_attachment_id( $file );

		return ! $attachment_id || self::can_reference_attachment( $attachment_id );
	}

	/**
	 * The attachment one spelling of a listed file names, or the one whose GUID it is, or 0.
	 *
	 * @since 3.7.4
	 *
	 * @param string $spelling The listed path or URL, as stored or as served.
	 * @return int
	 */
	private static function resolve_listed_spelling( $spelling ) {
		$attachment_id = self::resolve_attachment_id( $spelling );

		if ( $attachment_id ) {
			return $attachment_id;
		}

		global $wpdb;

		// The GUID keeps the URL from upload time, so it still names a file listed before a move to a new domain.
		return absint(
			$wpdb->get_var(
				$wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE guid = %s AND post_type = 'attachment'", \EDD\Utils\FileSystem::sanitize_file_path( Process::without_query_string( $spelling ) ) )
			)
		);
	}

	/**
	 * Whether the current write may name any file or attachment, whoever uploaded it.
	 *
	 * A write with no current user is programmatic, so there is no row owner to check a reference against.
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	private static function is_exempt_from_ownership() {
		return ! is_user_logged_in() || current_user_can( 'edit_others_products' );
	}
}
