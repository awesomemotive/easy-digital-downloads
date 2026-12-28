<?php
/**
 * Lite PDF receipt generator.
 *
 * @package     EDD\Invoices\PDF
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Invoices\PDF;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use Dompdf\Dompdf;
use Dompdf\Options;
use EDD\Utils\FileSystem;

/**
 * Generates a basic PDF receipt for lite users.
 *
 * @since 3.7.4
 */
class Generator {

	/**
	 * The order object.
	 *
	 * @since 3.7.4
	 * @var \EDD\Orders\Order
	 */
	protected $order;

	/**
	 * Whether the bundled PDF libraries are the ones loaded, keyed by generator class.
	 *
	 * @since 3.7.4
	 * @var bool[]
	 */
	private static $is_available = array();

	/**
	 * Constructor.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order The order object.
	 */
	public function __construct( $order ) {
		$this->order = $order;
	}

	/**
	 * Generate a PDF receipt and return the file path.
	 *
	 * @since 3.7.4
	 *
	 * @return string|false File path on success, false on failure.
	 */
	public function generate() {
		$pdf_path = $this->get_pdf_path();
		if ( false === $pdf_path ) {
			return false;
		}

		$output = $this->get_pdf_output();
		if ( empty( $output ) ) {
			return false;
		}

		$written = FileSystem::put_contents( $pdf_path, $output );

		return false !== $written ? $pdf_path : false;
	}

	/**
	 * Render the PDF without writing it to disk.
	 *
	 * @since 3.7.4
	 *
	 * @return string|false PDF binary data, or false on failure.
	 */
	public function get_pdf_output() {
		$html = $this->get_html();

		return empty( $html ) ? false : static::render_html_to_pdf( $html );
	}

	/**
	 * Render an HTML string to PDF binary output using dompdf.
	 *
	 * @since 3.7.4
	 *
	 * @param string $html The HTML to render.
	 * @return string|false PDF binary data, or false on failure.
	 */
	public static function render_html_to_pdf( $html ) {
		if ( ! static::is_available() ) {
			return false;
		}

		try {
			$paper  = static::get_paper();
			$dompdf = new Dompdf( static::get_options() );
			$dompdf->loadHtml( $html );
			$dompdf->setPaper( $paper['size'], $paper['orientation'] );
			$dompdf->render();

			$output = $dompdf->output();
		} catch ( \Throwable $e ) {
			edd_debug_log( sprintf( 'PDF could not be rendered: %s', $e->getMessage() ), true );

			return false;
		}

		return ! empty( $output ) ? $output : false;
	}

	/**
	 * Send a rendered PDF to the browser as a download and end the request.
	 *
	 * @since 3.7.4
	 *
	 * @param string $output   PDF binary data.
	 * @param string $filename The file name the browser saves.
	 * @return void
	 */
	public static function stream_pdf( $output, $filename ) {
		// Anything already buffered would land in front of the PDF bytes and corrupt the file.
		while ( ob_get_level() > 0 ) {
			// A buffer started without the removable flag stays put, so retrying it would never end.
			if ( ! ob_end_clean() ) {
				break;
			}
		}

		$filename = sanitize_file_name( $filename );

		header( 'Content-Type: application/pdf' );
		header( sprintf( 'Content-Disposition: attachment; filename="%1$s"; filename*=UTF-8\'\'%2$s', $filename, rawurlencode( $filename ) ) );
		header( 'Content-Length: ' . strlen( $output ) );
		header( 'Cache-Control: private, max-age=0, must-revalidate' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $output;
		exit;
	}

	/**
	 * Delete a previously generated PDF file.
	 *
	 * @since 3.7.4
	 *
	 * @param string $file_path The file path to delete.
	 * @return void
	 */
	public static function cleanup( $file_path ) {
		if ( ! empty( $file_path ) && FileSystem::file_exists( $file_path ) ) {
			wp_delete_file( $file_path );
		}
	}

	/**
	 * Whether PDFs can be rendered with the libraries bundled in this plugin.
	 *
	 * The PDF libraries are not prefixed, so another plugin's copy can win the autoloader.
	 *
	 * @since 3.7.4
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		if ( ! isset( self::$is_available[ static::class ] ) ) {
			$foreign_class = self::get_class_loaded_from_elsewhere();
			if ( $foreign_class ) {
				edd_debug_log( sprintf( 'PDF generation is disabled because %s is not loaded from Easy Digital Downloads.', $foreign_class ), true );
			}

			self::$is_available[ static::class ] = '' === $foreign_class;
		}

		return self::$is_available[ static::class ];
	}

	/**
	 * Get the file path for the generated PDF.
	 *
	 * Uses EDD's exports directory (already protected and auto-cleaned)
	 * with a randomized filename to prevent predictable URL access.
	 *
	 * @since 3.7.4
	 *
	 * @return string|false The full file path, or false if the directory is not writable.
	 */
	protected function get_pdf_path() {
		$pdf_dir = edd_get_exports_dir();

		if ( ! is_dir( $pdf_dir ) || ! wp_is_writable( $pdf_dir ) ) {
			return false;
		}

		// Use a random token in the filename to prevent predictable URLs.
		$token    = wp_generate_password( 12, false );
		$filename = 'invoice-' . $this->order->id . '-' . $token . '.pdf';

		return trailingslashit( $pdf_dir ) . $filename;
	}

	/**
	 * Get the dompdf options used for every render.
	 *
	 * Remote fetching stays off: anything the PDF needs is inlined before rendering.
	 * The print media type applies the invoice's print styles, such as `.hide-on-print`.
	 *
	 * @since 3.7.4
	 *
	 * @return Options
	 */
	protected static function get_options() {
		$options = new Options();
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'isHtml5ParserEnabled', true );
		$options->set( 'defaultFont', 'DejaVu Sans' );
		$options->set( 'defaultMediaType', 'print' );

		$font_dir = static::prepare_font_dir();
		if ( $font_dir ) {
			$options->set( 'fontDir', $font_dir );
			$options->set( 'fontCache', $font_dir );
		}

		return $options;
	}

	/**
	 * Get the paper size and orientation every PDF is rendered on.
	 *
	 * @since 3.7.4
	 *
	 * @return array{size: string, orientation: string}
	 */
	protected static function get_paper(): array {
		/**
		 * Filters the paper size and orientation of invoice and receipt PDFs.
		 *
		 * @since 3.7.4
		 *
		 * @param array $paper {
		 *     @type string $size        A paper name dompdf recognizes, such as `letter` or `a4`.
		 *     @type string $orientation `portrait` or `landscape`.
		 * }
		 */
		$default_paper = static::get_default_paper();
		$paper         = apply_filters( 'edd/invoices/pdf/paper', $default_paper );
		if ( ! is_array( $paper ) ) {
			return $default_paper;
		}

		foreach ( $default_paper as $key => $default_value ) {
			if ( empty( $paper[ $key ] ) || ! is_string( $paper[ $key ] ) ) {
				$paper[ $key ] = $default_value;
			}
		}

		return $paper;
	}

	/**
	 * Get the paper size and orientation used before filtering.
	 *
	 * @since 3.7.4
	 *
	 * @return array{size: string, orientation: string}
	 */
	protected static function get_default_paper(): array {
		return array(
			'size'        => 'letter',
			'orientation' => 'portrait',
		);
	}

	/**
	 * Creates the directory for dompdf's font metrics cache and its font list.
	 *
	 * Dompdf defaults to its own folder inside the plugin, which may not be writable
	 * and is replaced on every plugin update.
	 *
	 * @since 3.7.4
	 *
	 * @return string|false The directory path, or false if it cannot be written to.
	 */
	protected static function prepare_font_dir() {
		$font_dir = edd_get_upload_dir() . '/pdf-fonts';

		if ( ! wp_mkdir_p( $font_dir ) || ! wp_is_writable( $font_dir ) ) {
			return false;
		}

		// Dompdf must find its JSON font list here, or it falls back to loading a PHP cache file.
		$font_list = $font_dir . '/installed-fonts.json';
		if ( ! is_readable( $font_list ) && false === FileSystem::put_contents( $font_list, '{}' ) ) {
			return false;
		}

		return $font_dir;
	}

	/**
	 * Get one class from each PDF library the renderer depends on.
	 *
	 * @since 3.7.4
	 *
	 * @return string[]
	 */
	protected static function get_required_classes(): array {
		return array(
			Dompdf::class,
			\FontLib\Font::class,
			\Svg\Document::class,
			\Masterminds\HTML5::class,
			\Sabberworm\CSS\Parser::class,
		);
	}

	/**
	 * Build the HTML for the receipt PDF.
	 *
	 * Uses static inline CSS only — no CSS variables, no external stylesheets —
	 * to ensure reliable rendering in dompdf.
	 *
	 * @since 3.7.4
	 *
	 * @return string Complete HTML document.
	 */
	protected function get_html() {
		$order         = $this->order;
		$items         = edd_get_order_items(
			array(
				'order_id' => $order->id,
				// Berlin's no-limit value.
				'number'   => 0,
			)
		);
		$site_name     = get_bloginfo( 'name' );
		$date          = edd_date_i18n( $order->date_created );
		$customer_name = '';
		$has_discount  = (float) $order->discount > 0;
		$has_tax       = (float) $order->tax > 0;
		$fees          = $order->get_fees();
		$credits       = $order->get_credits();
		$has_subtotal  = $has_discount || $has_tax || $fees || $credits;
		$status_label  = in_array( $order->status, array( 'complete', 'publish' ), true ) ? '' : edd_get_status_label( $order->status );

		if ( ! empty( $order->customer_id ) ) {
			$customer = edd_get_customer( $order->customer_id );
			if ( $customer ) {
				$customer_name = $customer->name;
			}
		}

		ob_start();
		?>
		<!DOCTYPE html>
		<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
		<head>
			<meta charset="UTF-8">
			<title>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: order number */
						__( 'Receipt #%s', 'easy-digital-downloads' ),
						$order->get_number()
					)
				);
				?>
			</title>
			<style>
				body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #333; margin: 0; padding: 20px; }
				h1 { font-size: 18px; margin: 0 0 4px 0; }
				.store-name { font-size: 16px; font-weight: bold; }
				.header { display: table; table-layout: fixed; width: 100%; margin-bottom: 24px; }
				.header-left { display: table-cell; width: 50%; vertical-align: top; }
				.header-right { display: table-cell; width: 50%; vertical-align: top; text-align: right; }
				.order-meta { color: #666; font-size: 11px; margin-top: 4px; }
				.item-quantity { color: #666; font-size: 11px; margin-top: 2px; }
				.customer { margin-bottom: 16px; color: #555; }
				table.items { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
				table.items th { background: #f5f5f5; text-align: left; padding: 7px 8px; border-bottom: 2px solid #ddd; font-size: 11px; }
				table.items td { padding: 7px 8px; border-bottom: 1px solid #eee; vertical-align: top; }
				table.items td.amount { text-align: right; white-space: nowrap; }
				table.totals { width: 100%; border-collapse: collapse; }
				table.totals th, table.totals td { padding: 4px 8px; }
				table.totals th.label { text-align: right; color: #555; font-weight: normal; }
				table.totals td.amount { text-align: right; white-space: nowrap; }
				table.totals tr.total th, table.totals tr.total td { font-weight: bold; border-top: 2px solid #333; padding-top: 8px; }
				.totals-wrapper { display: table; table-layout: fixed; width: 100%; }
				.totals-spacer { display: table-cell; width: 50%; }
				.totals-cell { display: table-cell; width: 50%; }
			</style>
		</head>
		<body>
			<div class="header">
				<div class="header-left">
					<div class="store-name"><?php echo esc_html( $site_name ); ?></div>
				</div>
				<div class="header-right">
					<h1><?php esc_html_e( 'Receipt', 'easy-digital-downloads' ); ?></h1>
					<div class="order-meta">
						<div><?php echo esc_html( '#' . $order->get_number() ); ?></div>
						<div><?php echo esc_html( $date ); ?></div>
						<?php if ( $status_label ) : ?>
							<div class="order-status"><?php echo esc_html( $status_label ); ?></div>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<?php if ( $customer_name || $order->email ) : ?>
			<div class="customer">
				<?php if ( $customer_name ) : ?>
					<div><?php echo esc_html( $customer_name ); ?></div>
				<?php endif; ?>
				<?php if ( $order->email ) : ?>
					<div><?php echo esc_html( $order->email ); ?></div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<table class="items">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Item', 'easy-digital-downloads' ); ?></th>
						<th class="amount"><?php esc_html_e( 'Amount', 'easy-digital-downloads' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $item ) : ?>
					<tr>
						<td>
							<?php echo esc_html( $item->product_name ); ?>
							<?php if ( $item->quantity > 1 ) : ?>
								<div class="item-quantity">
									<?php
									/* translators: %d: quantity */
									printf( esc_html__( 'Quantity: %d', 'easy-digital-downloads' ), absint( $item->quantity ) );
									?>
								</div>
							<?php endif; ?>
						</td>
						<td class="amount"><?php echo esc_html( edd_display_amount( $item->subtotal, $order->currency ) ); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="totals-wrapper">
				<div class="totals-spacer"></div>
				<div class="totals-cell">
					<table class="totals">
						<?php if ( $has_subtotal ) : ?>
						<tr>
							<th class="label" scope="row"><?php esc_html_e( 'Subtotal', 'easy-digital-downloads' ); ?></th>
							<td class="amount"><?php echo esc_html( edd_display_amount( $order->subtotal, $order->currency ) ); ?></td>
						</tr>
						<?php endif; ?>
						<?php if ( $has_discount ) : ?>
						<tr>
							<th class="label" scope="row"><?php esc_html_e( 'Discount', 'easy-digital-downloads' ); ?></th>
							<td class="amount"><?php echo esc_html( '-' . edd_display_amount( $order->discount, $order->currency ) ); ?></td>
						</tr>
						<?php endif; ?>
						<?php foreach ( $fees as $fee ) : ?>
						<tr>
							<th class="label" scope="row"><?php echo esc_html( ! empty( $fee->description ) ? $fee->description : __( 'Fee', 'easy-digital-downloads' ) ); ?></th>
							<td class="amount"><?php echo esc_html( edd_display_amount( $fee->subtotal, $order->currency ) ); ?></td>
						</tr>
						<?php endforeach; ?>
						<?php if ( $has_tax ) : ?>
						<tr>
							<th class="label" scope="row"><?php esc_html_e( 'Tax', 'easy-digital-downloads' ); ?></th>
							<td class="amount"><?php echo esc_html( edd_display_amount( $order->tax, $order->currency ) ); ?></td>
						</tr>
						<?php endif; ?>
						<?php foreach ( $credits as $credit ) : ?>
						<tr>
							<th class="label" scope="row"><?php echo esc_html( ! empty( $credit->description ) ? $credit->description : __( 'Credit', 'easy-digital-downloads' ) ); ?></th>
							<td class="amount"><?php echo esc_html( edd_display_amount( edd_negate_amount( $credit->total ), $order->currency ) ); ?></td>
						</tr>
						<?php endforeach; ?>
						<tr class="total">
							<th class="label" scope="row"><?php esc_html_e( 'Total', 'easy-digital-downloads' ); ?></th>
							<td class="amount"><?php echo esc_html( edd_display_amount( $order->total, $order->currency ) ); ?></td>
						</tr>
					</table>
				</div>
			</div>
		</body>
		</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get the first required PDF class that is not loaded from this plugin's vendor directory.
	 *
	 * @since 3.7.4
	 *
	 * @return string The class name, or an empty string when every class is the bundled one.
	 */
	private static function get_class_loaded_from_elsewhere(): string {
		$vendor_dir = realpath( EDD_PLUGIN_DIR . 'vendor' );

		foreach ( static::get_required_classes() as $class_name ) {
			$file = class_exists( $class_name ) ? ( new \ReflectionClass( $class_name ) )->getFileName() : false;
			if ( ! $vendor_dir || ! $file || 0 !== strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( $vendor_dir ) ) ) ) {
				return $class_name;
			}
		}

		return '';
	}
}
