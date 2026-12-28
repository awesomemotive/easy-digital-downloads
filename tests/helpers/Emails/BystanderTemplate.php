<?php
/**
 * Second extension-style email template for the install tests.
 *
 * @package     EDD\Tests\Helpers\Emails
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Helpers\Emails;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Template registered ahead of `InstallTemplate`, which a send of that email must leave uninstalled.
 *
 * @since 3.7.4
 */
class BystanderTemplate extends InstallTemplate {

	/**
	 * Email ID.
	 *
	 * @var string
	 */
	protected $email_id = 'edd_test_bystander';
}
