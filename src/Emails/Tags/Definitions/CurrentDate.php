<?php
/**
 * Email tag: current_date
 *
 * @package   EDD\Emails\Tags\Definitions
 * @copyright Copyright (c) 2026, Sandhills Development, LLC
 * @license   https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     3.7.4
 */

namespace EDD\Emails\Tags\Definitions;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Current date email tag.
 *
 * @since 3.7.4
 */
class CurrentDate extends Tag {

	/**
	 * Tag identifier.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	protected $tag = 'current_date';

	/**
	 * Contexts.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	protected $contexts = array();

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'Current Date', 'easy-digital-downloads' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __( 'The date the email is sent, in your store\'s date format and timezone.', 'easy-digital-downloads' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( $object_id, $email_object = null, $context = '' ): string {
		return edd_date_i18n( time() );
	}
}
