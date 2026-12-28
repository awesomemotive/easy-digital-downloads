<?php
/**
 * Attaches a basic PDF receipt to purchase confirmation emails.
 *
 * @package     EDD\Invoices\PDF
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Invoices\PDF;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\EventManagement\SubscriberInterface;
use EDD\Invoices\Order;
use EDD\Utils\FileSystem;

/**
 * Handles attaching a basic PDF receipt to the order receipt email.
 *
 * Lite only. In Pro, EDD\Pro\Invoices\PDF\EmailAttachment handles PDF attachments instead.
 *
 * @since 3.7.4
 */
class EmailAttachment implements SubscriberInterface {

	/**
	 * Paths to generated PDF files that need cleanup after send.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	protected $pending_cleanup = array();

	/**
	 * Returns the events this subscriber listens to.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	public static function get_subscribed_events() {
		if ( edd_is_pro() ) {
			return array();
		}

		return static::get_attachment_events();
	}

	/**
	 * Attach a PDF receipt to the order receipt email.
	 *
	 * @since 3.7.4
	 *
	 * @param array     $attachments Current email attachments.
	 * @param string    $email_id    The email ID.
	 * @param string    $context     The email context.
	 * @param int|false $object_id   The email object ID.
	 * @return array
	 */
	public function attach_invoice_pdf( $attachments, $email_id = '', $context = '', $object_id = false ) {
		if ( 'order' !== $context || ! in_array( $email_id, $this->get_attachable_email_ids(), true ) ) {
			return $attachments;
		}

		$order_id = $object_id;
		if ( empty( $order_id ) ) {
			return $attachments;
		}

		$order = edd_get_order( $order_id );
		if ( empty( $order ) || ! Order::has_invoice( $order->id ) ) {
			return $attachments;
		}

		try {
			$pdf_path = $this->get_generator( $order )->generate();
		} catch ( \Throwable $e ) {
			// A failed PDF must never stop the receipt itself from sending.
			edd_debug_log( sprintf( 'PDF attachment for order %d could not be generated: %s', $order->id, $e->getMessage() ), true );

			return $attachments;
		}

		if ( empty( $pdf_path ) || ! FileSystem::file_exists( $pdf_path ) ) {
			edd_debug_log( sprintf( 'PDF attachment for order %d could not be generated, so none was attached.', $order->id ), true );

			return $attachments;
		}

		// wp_mail() names the attachment by its key, so the file keeps its unguessable name on disk.
		$attachments[ $this->get_attachment_filename( $order ) ] = $pdf_path;
		$this->pending_cleanup[]                                 = $pdf_path;

		return $attachments;
	}

	/**
	 * Clean up generated PDF files after the email has been sent.
	 *
	 * @since 3.7.4
	 *
	 * @return void
	 */
	public function cleanup_pdf_files() {
		foreach ( $this->pending_cleanup as $file_path ) {
			Generator::cleanup( $file_path );
		}
		$this->pending_cleanup = array();
	}

	/**
	 * Gets the email IDs that should receive invoice attachments.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	protected function get_attachable_email_ids(): array {
		return array( 'order_receipt' );
	}

	/**
	 * Gets the generator that renders the attached PDF.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order The order object.
	 * @return Generator
	 */
	protected function get_generator( $order ) {
		return new Generator( $order );
	}

	/**
	 * Gets the attachment events, or none while the setting is off.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	protected static function get_attachment_events() {
		if ( ! edd_get_option( 'edd-invoices-attach-pdf', false ) ) {
			return array();
		}

		return array(
			'edd/emails/attachments' => array( 'attach_invoice_pdf', 10, 4 ),
			'edd_email_send_after'   => 'cleanup_pdf_files',
			// Base::send() can return before edd_email_send_after, after the PDF is already written.
			'shutdown'               => 'cleanup_pdf_files',
		);
	}

	/**
	 * Gets the file name the customer sees on the attached PDF.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order The order object.
	 * @return string
	 */
	protected function get_attachment_filename( $order ): string {
		return 'receipt-' . $order->get_number() . '.pdf';
	}
}
