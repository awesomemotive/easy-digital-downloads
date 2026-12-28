<?php
/**
 * Reads the text dompdf wrote into a PDF.
 *
 * @package     EDD\Tests\Helpers
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Helpers;

/**
 * Lets a test assert what a rendered PDF does or does not say.
 *
 * @since 3.7.4
 */
trait PDFText {

	/**
	 * Gets the text drawn by a PDF's text operators, one operator per line.
	 *
	 * Dompdf writes DejaVu text as UTF-16BE literal strings inside zlib-compressed streams.
	 *
	 * @since 3.7.4
	 *
	 * @param string $pdf The PDF binary.
	 * @return string UTF-8 text.
	 */
	protected function get_pdf_text( $pdf ) {
		// Compressed bytes can end in a line break, so slice by /Length rather than matching up to endstream.
		preg_match_all( '/\/Length\s+(\d++)(?!\s+\d+\s+R)[^>]*>>\s*stream\r?\n/', $pdf, $streams, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		$lines = array();
		foreach ( $streams as $stream ) {
			$start   = $stream[0][1] + strlen( $stream[0][0] );
			$content = @gzuncompress( substr( $pdf, $start, (int) $stream[1][0] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $content ) {
				continue;
			}

			preg_match_all( '/\[((?:\\\\.|[^\]\\\\])*)\]\s*TJ|(\((?:\\\\.|[^)\\\\])*\))\s*Tj/s', $content, $operators, PREG_SET_ORDER );
			foreach ( $operators as $operator ) {
				$operands = '' !== $operator[1] ? $operator[1] : ( $operator[2] ?? '' );
				preg_match_all( '/\(((?:\\\\.|[^)\\\\])*)\)/s', $operands, $strings );

				$lines[] = mb_convert_encoding( stripcslashes( implode( '', $strings[1] ) ), 'UTF-8', 'UTF-16BE' );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Gets the page size of a PDF, in points, rounded to whole points.
	 *
	 * @since 3.7.4
	 *
	 * @param string $pdf The PDF binary.
	 * @return int[] The width and height.
	 */
	protected function get_pdf_page_size( $pdf ) {
		preg_match( '/MediaBox\s*\[\s*[\d.]+\s+[\d.]+\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $media_box );

		return array( (int) round( (float) $media_box[1] ), (int) round( (float) $media_box[2] ) );
	}
}
