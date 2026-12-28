<?php
/**
 * Extension-style email type for the install tests.
 *
 * @package     EDD\Tests\Helpers\Emails
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Helpers\Emails;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Type that relies on the base `should_send()`, as most extension types do.
 *
 * @since 3.7.4
 */
class InstallType extends \EDD\Emails\Types\Email {

	/**
	 * Email ID.
	 *
	 * @var string
	 */
	protected $id = 'edd_test_install';

	/**
	 * Email context.
	 *
	 * @var string
	 */
	protected $context = 'user';

	/**
	 * Recipient type.
	 *
	 * @var string
	 */
	protected $recipient_type = 'admin';

	/**
	 * Sets the recipient.
	 *
	 * @return void
	 */
	protected function set_to_email() {
		$this->send_to = get_option( 'admin_email' );
	}
}
