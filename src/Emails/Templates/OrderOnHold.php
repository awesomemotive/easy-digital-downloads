<?php
/**
 * The Order On Hold Email Template.
 *
 * @package     EDD\Emails\Templates
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Emails\Templates;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Order On Hold email template.
 *
 * @since 3.7.4
 */
class OrderOnHold extends EmailTemplate {

	/**
	 * Whether the email can be previewed.
	 *
	 * @since 3.7.4
	 * @var bool
	 */
	protected $can_preview = true;

	/**
	 * Whether a test email can be sent.
	 *
	 * @since 3.7.4
	 * @var bool
	 */
	protected $can_test = true;

	/**
	 * Unique identifier for this template.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $email_id = 'order_on_hold';

	/**
	 * The email recipient.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $recipient = 'admin';

	/**
	 * The email context.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $context = 'order';

	/**
	 * The email meta.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	protected $meta = array(
		'recipients' => '',
	);

	/**
	 * Name of the template.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public function get_name() {
		return __( 'Order On Hold', 'easy-digital-downloads' );
	}

	/**
	 * Description of the email.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public function get_description() {
		return __( 'Be alerted when an order is put on hold, so you can review it.', 'easy-digital-downloads' );
	}

	/**
	 * Define the default email properties.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public function defaults(): array {
		return array(
			/* translators: %s: Email tag that will be replaced with the order ID. */
			'subject' => sprintf( __( 'Order #%s Is On Hold', 'easy-digital-downloads' ), '{payment_id}' ),
			'heading' => __( 'Order On Hold', 'easy-digital-downloads' ),
			'content' => $this->get_default_content(),
			'status'  => 1,
		);
	}

	/**
	 * The email properties that can be edited.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	protected function get_editable_properties(): array {
		return array(
			'content',
			'subject',
			'heading',
			'status',
			'recipient',
		);
	}

	/**
	 * Gets the default email content.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	private function get_default_content() {
		$content  = __( 'Hello', 'easy-digital-downloads' );
		$content .= "\n\n";
		/* translators: %s: Email tag that will be replaced with the order ID. */
		$content .= sprintf( __( 'Order #%s has been put on hold.', 'easy-digital-downloads' ), '{payment_id}' );
		$content .= "\n\n";
		$content .= '{hold_reason}' . "\n\n";
		$content .= '{download_list}' . "\n\n";
		/* translators: %s: The email tag that will be replaced by the customer's full name */
		$content .= sprintf( __( 'Purchased by: %s', 'easy-digital-downloads' ), '{fullname}' ) . "\n";
		/* translators: %s: The email tag that will be replaced by the order total. */
		$content .= sprintf( _x( 'Amount: %s', 'Context: This is a tag (placholder) for email content that will be replaced when sending.', 'easy-digital-downloads' ), '{price}' ) . "\n";
		/* translators: 1: The opening anchor tag, 2: The closing anchor tag */
		$content .= sprintf( __( '%1$sReview the order%2$s', 'easy-digital-downloads' ), '<a href="{order_details_link}">', '</a>' );

		return $content;
	}
}
