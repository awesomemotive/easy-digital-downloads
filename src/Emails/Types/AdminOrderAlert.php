<?php
/**
 * Admin order alert email base.
 *
 * @package     EDD\Emails\Types
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Emails\Types;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Base for emails that alert the store about one order, without the customer's download links.
 *
 * @since 3.7.4
 */
abstract class AdminOrderAlert extends Email {

	/**
	 * The email context.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $context = 'order';

	/**
	 * The email recipient type.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $recipient_type = 'admin';

	/**
	 * The order object.
	 *
	 * @since 3.7.4
	 * @var \EDD\Orders\Order
	 */
	protected $order;

	/**
	 * The order ID.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	protected $order_id;

	/**
	 * Constructor.
	 *
	 * @since 3.7.4
	 *
	 * @param \EDD\Orders\Order $order The order object.
	 */
	public function __construct( $order ) {
		$this->order    = $order;
		$this->order_id = false !== $order ? $order->id : 0;
	}

	/**
	 * Set the raw email body content.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function set_email_body_content() {
		$this->raw_body_content = $this->get_email()->content;
	}

	/**
	 * Set the email to address.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function set_to_email() {
		$this->send_to = $this->get_email()->get_admin_recipient_emails( $this->order );
	}

	/**
	 * Set the email subject.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function set_subject() {
		parent::set_subject();

		$this->subject = $this->process_tags( $this->subject, $this->order_id, $this->order );
	}

	/**
	 * Set the heading on the email.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function set_heading() {
		parent::set_heading();

		$this->heading = $this->process_tags( $this->heading, $this->order_id, $this->order );
	}

	/**
	 * Set the email message.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function set_message() {
		parent::set_message();

		// The store must not receive the customer's download links.
		add_filter( 'edd_email_show_links', '__return_false' );
		$this->message = $this->process_tags( $this->message, $this->order_id, $this->order );
		remove_filter( 'edd_email_show_links', '__return_false' );
	}
}
