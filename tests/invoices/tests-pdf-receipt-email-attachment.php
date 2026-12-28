<?php
/**
 * Tests for attaching the Lite PDF receipt to emails.
 *
 * @package     EDD\Tests\Invoices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Invoices;

use EDD\Invoices\PDF\EmailAttachment;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * @covers \EDD\Invoices\PDF\EmailAttachment
 */
class PDFReceiptEmailAttachment extends EDD_UnitTestCase {

	/**
	 * The subscriber under test.
	 *
	 * @var EmailAttachment
	 */
	private $attachment;

	public function set_up() {
		parent::set_up();

		$this->attachment = new EmailAttachment();
	}

	public function tear_down() {
		$this->attachment->cleanup_pdf_files();
		edd_delete_option( 'edd-invoices-attach-pdf' );
		edd_delete_option( 'enable_sequential' );

		parent::tear_down();
	}

	public function test_lite_receipt_subscribes_when_the_setting_is_on() {
		add_filter( 'edd_is_pro', '__return_false' );
		edd_update_option( 'edd-invoices-attach-pdf', true );

		$this->assertArrayHasKey( 'edd/emails/attachments', EmailAttachment::get_subscribed_events() );
	}

	public function test_no_events_are_subscribed_while_the_setting_is_off() {
		add_filter( 'edd_is_pro', '__return_false' );
		edd_delete_option( 'edd-invoices-attach-pdf' );

		$this->assertSame( array(), EmailAttachment::get_subscribed_events() );
	}

	/**
	 * Pro attaches its own invoice; a Lite receipt alongside it would send the customer two PDFs.
	 */
	public function test_lite_receipt_does_not_subscribe_when_pro_is_active() {
		add_filter( 'edd_is_pro', '__return_true' );
		edd_update_option( 'edd-invoices-attach-pdf', true );

		$this->assertSame( array(), EmailAttachment::get_subscribed_events() );
	}

	public function test_completed_order_receipt_gets_a_receipt_pdf() {
		$order = parent::edd()->order->create_and_get();

		$attachments = $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'order', $order->id );

		$this->assertSame( array( 'receipt-' . $order->id . '.pdf' ), array_keys( $attachments ) );
		$this->assertFileExists( $attachments[ 'receipt-' . $order->id . '.pdf' ] );
	}

	/**
	 * The exports directory can be web-readable, so the file on disk must not sit at a guessable name.
	 */
	public function test_attached_file_on_disk_keeps_its_random_token() {
		$order = parent::edd()->order->create_and_get();

		$first_send  = $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'order', $order->id );
		$second_send = $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'order', $order->id );

		$this->assertNotSame( 'receipt-' . $order->id . '.pdf', basename( reset( $first_send ) ) );
		$this->assertNotSame( reset( $first_send ), reset( $second_send ) );
	}

	/**
	 * Lite attaches to the order receipt only; other emails are a Pro feature.
	 */
	public function test_renewal_receipt_is_not_given_a_receipt_pdf() {
		$order = parent::edd()->order->create_and_get();

		$this->assertSame( array(), $this->attachment->attach_invoice_pdf( array(), 'renewal_payment_received', 'order', $order->id ) );
	}

	public function test_receipt_pdf_is_added_alongside_existing_attachments() {
		$order               = parent::edd()->order->create_and_get();
		$existing_attachment = '/path/to/terms.pdf';

		$attachments = $this->attachment->attach_invoice_pdf( array( $existing_attachment ), 'order_receipt', 'order', $order->id );

		$this->assertCount( 2, $attachments );
		$this->assertSame( $existing_attachment, $attachments[0] );
	}

	public function test_non_order_email_is_not_given_a_receipt_pdf() {
		$this->assertSame( array(), $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'subscription', 123 ) );
	}

	public function test_email_without_an_object_id_is_not_given_a_receipt_pdf() {
		$this->assertSame( array(), $this->attachment->attach_invoice_pdf( array(), 'order_receipt' ) );
	}

	/**
	 * Base::send() fires the legacy filter for every email, so hooking it would generate a second PDF per send.
	 */
	public function test_attachment_does_not_hook_the_legacy_attachments_filter() {
		add_filter( 'edd_is_pro', '__return_false' );
		edd_update_option( 'edd-invoices-attach-pdf', true );

		$this->assertArrayNotHasKey( 'edd_email_attachments', EmailAttachment::get_subscribed_events() );
	}

	public function test_pending_order_is_not_given_a_receipt_pdf() {
		$order = parent::edd()->order->create_and_get( array( 'status' => 'pending' ) );

		$this->assertSame( array(), $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'order', $order->id ) );
	}

	public function test_receipt_pdf_is_deleted_after_the_email_is_sent() {
		$order       = parent::edd()->order->create_and_get();
		$attachments = $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'order', $order->id );

		$this->attachment->cleanup_pdf_files();

		$this->assertFileDoesNotExist( reset( $attachments ) );
	}

	public function test_order_receipt_email_passes_its_id_context_and_order_to_the_attachments_filter() {
		$order    = parent::edd()->order->create_and_get();
		$received = array();
		$capture  = function ( $attachments, $email_id, $context, $object_id ) use ( &$received ) {
			$received = array( $email_id, $context, $object_id );
			return $attachments;
		};
		add_filter( 'edd/emails/attachments', $capture, 10, 4 );

		$email  = new \EDD\Emails\Types\OrderReceipt( $order );
		$method = new \ReflectionMethod( $email, 'set_attachments' );
		$method->setAccessible( true );
		$method->invoke( $email );

		$this->assertSame( array( 'order_receipt', 'order', (int) $order->id ), $received );
	}

	/**
	 * The filter is documented as running for every EDD email, the admin sale notice included.
	 */
	public function test_admin_order_notice_runs_the_attachments_filter() {
		$order       = parent::edd()->order->create_and_get();
		$received_id = '';
		$capture     = function ( $attachments, $email_id ) use ( &$received_id ) {
			$received_id = $email_id;
			return $attachments;
		};
		add_filter( 'edd/emails/attachments', $capture, 10, 2 );

		$email  = new \EDD\Emails\Types\AdminOrderNotice( $order );
		$method = new \ReflectionMethod( $email, 'set_attachments' );
		$method->setAccessible( true );
		$method->invoke( $email );

		$this->assertSame( 'admin_order_notice', $received_id );
	}

	/**
	 * Receipts often go out from a gateway webhook, where an uncaught PDF failure would lose the email.
	 */
	public function test_failed_pdf_leaves_the_attachments_unchanged() {
		$order               = parent::edd()->order->create_and_get();
		$failing_attachment  = new class() extends EmailAttachment {
			protected function get_generator( $order ) {
				return new class( $order ) extends \EDD\Invoices\PDF\Generator {
					public function generate() {
						throw new \RuntimeException( 'The exports directory is full.' );
					}
				};
			}
		};
		$existing_attachment = array( '/path/to/terms.pdf' );

		$this->assertSame( $existing_attachment, $failing_attachment->attach_invoice_pdf( $existing_attachment, 'order_receipt', 'order', $order->id ) );
	}

	/**
	 * A generator can give up without throwing, such as when the exports folder is not writable.
	 */
	public function test_pdf_that_is_not_generated_leaves_the_attachments_unchanged() {
		$order               = parent::edd()->order->create_and_get();
		$failing_attachment  = new class() extends EmailAttachment {
			protected function get_generator( $order ) {
				return new class( $order ) extends \EDD\Invoices\PDF\Generator {
					public function generate() {
						return false;
					}
				};
			}
		};
		$existing_attachment = array( '/path/to/terms.pdf' );

		$this->assertSame( $existing_attachment, $failing_attachment->attach_invoice_pdf( $existing_attachment, 'order_receipt', 'order', $order->id ) );
	}

	public function test_receipt_filename_uses_the_sequential_order_number() {
		edd_update_option( 'enable_sequential', true );
		$order = parent::edd()->order->create_and_get( array( 'order_number' => 'EDD-0042' ) );

		$attachments = $this->attachment->attach_invoice_pdf( array(), 'order_receipt', 'order', $order->id );

		$this->assertArrayHasKey( 'receipt-EDD-0042.pdf', $attachments );
	}
}
