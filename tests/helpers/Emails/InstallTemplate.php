<?php
/**
 * Extension-style email template for the install tests.
 *
 * @package     EDD\Tests\Helpers\Emails
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Helpers\Emails;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Template registered through the `edd_email_registered_templates` filter.
 *
 * @since 3.7.4
 */
class InstallTemplate extends \EDD\Emails\Templates\EmailTemplate {

	/**
	 * Email ID.
	 *
	 * @var string
	 */
	protected $email_id = 'edd_test_install';

	/**
	 * Email recipient.
	 *
	 * @var string
	 */
	protected $recipient = 'admin';

	/**
	 * Email context.
	 *
	 * @var string
	 */
	protected $context = 'user';

	/**
	 * Name of the template.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'Install Test';
	}

	/**
	 * Description of the template.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Sent by the email install tests.';
	}

	/**
	 * Default values for the template.
	 *
	 * @return array
	 */
	public function defaults(): array {
		return array(
			'subject' => 'Install test subject',
			'heading' => 'Install test heading',
			'content' => 'Install test content',
			'status'  => 1,
		);
	}
}
