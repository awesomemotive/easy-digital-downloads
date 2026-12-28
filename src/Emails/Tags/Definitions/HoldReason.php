<?php
/**
 * Email tag: hold_reason
 *
 * @package   EDD\Emails\Tags\Definitions
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Emails\Tags\Definitions;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Orders\HoldReason as OrderHoldReason;

/**
 * Hold reason email tag.
 *
 * @since 3.7.4
 */
class HoldReason extends Tag {

	/**
	 * Tag identifier.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $tag = 'hold_reason';

	/**
	 * Contexts.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	protected $contexts = array( 'order' );

	/**
	 * Recipients.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	protected $recipients = array( 'admin' );

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Hold Reason', 'easy-digital-downloads' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'A sentence giving the reason the order is on hold, or saying none was recorded. It is left out when the order is not on hold.', 'easy-digital-downloads' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( $object_id, $email_object = null, $context = '' ): string {
		// Only an admin email object proves the recipient may see the reason.
		if ( ! $context instanceof \EDD\Emails\Types\Email || 'admin' !== $context->recipient_type ) {
			return '';
		}

		// Previews and test sends use a completed order, so they show the sentence regardless of status.
		$is_sample = $context->is_preview || $context->is_test;
		$order     = edd_get_order( $object_id );
		if ( ! $is_sample && ( empty( $order ) || 'on_hold' !== $order->status ) ) {
			return '';
		}

		$label = OrderHoldReason::get_label( $object_id );
		if ( empty( $label ) ) {
			return __( 'No reason was recorded for this hold.', 'easy-digital-downloads' );
		}

		return sprintf(
			/* translators: %s: Comma-separated reasons the order was put on hold */
			__( 'This order is on hold because of: %s.', 'easy-digital-downloads' ),
			esc_html( $label )
		);
	}
}
