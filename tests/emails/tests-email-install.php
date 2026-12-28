<?php
/**
 * Tests for installing an email's row on its first send.
 *
 * @package     EDD\Tests\Emails
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Emails;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Tests\Helpers\EDD_Helper_Email;
use EDD\Tests\Helpers\Emails\BystanderTemplate;
use EDD\Tests\Helpers\Emails\InstallTemplate;
use EDD\Tests\Helpers\Emails\InstallType;

/**
 * Email install tests.
 *
 * @group edd_emails
 */
class EmailInstall extends EDD_UnitTestCase {

	/**
	 * Template class registered for the test email.
	 *
	 * @var string
	 */
	private $install_template_class = InstallTemplate::class;

	/**
	 * Sets up the test.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'edd_email_registered_templates', array( $this, 'register_templates' ) );
		add_filter( 'edd_email_registered_types', array( $this, 'register_types' ) );
		EDD_Helper_Email::start_capturing_mail();
		$this->reset_registered_templates();
	}

	/**
	 * Tears down the test.
	 */
	public function tear_down() {
		EDD_Helper_Email::stop_capturing_mail();
		$this->install_template_class = InstallTemplate::class;
		$this->reset_registered_templates();

		parent::tear_down();
	}

	public function test_first_send_without_row_sends_email() {
		$this->assertFalse( edd_get_email( 'edd_test_install' ) );

		$sent = ( new InstallType() )->send();

		$this->assertTrue( $sent );
		$this->assertSame( array( 'Install test subject' ), $this->get_sent_subjects() );
	}

	public function test_first_send_without_row_installs_row() {
		( new InstallType() )->send();

		$this->assertInstanceOf( \EDD\Emails\Email::class, edd_get_email( 'edd_test_install' ) );
	}

	public function test_first_send_without_row_does_not_install_other_templates() {
		$this->assertFalse( edd_get_email( 'edd_test_bystander' ) );

		( new InstallType() )->send();

		$this->assertFalse( edd_get_email( 'edd_test_bystander' ) );
	}

	public function test_send_with_unloadable_template_sends_when_saved_row_enabled() {
		( new InstallType() )->send();
		$this->assertInstanceOf( \EDD\Emails\Email::class, edd_get_email( 'edd_test_install' ) );

		$this->register_unloadable_install_template();

		$sent = ( new InstallType() )->send();

		$this->assertTrue( $sent );
	}

	public function test_send_with_unloadable_template_skips_when_saved_row_disabled() {
		( new InstallType() )->send();
		edd_update_email( edd_get_email( 'edd_test_install' )->id, array( 'status' => 0 ) );
		EDD_Helper_Email::start_capturing_mail();

		$this->register_unloadable_install_template();

		$sent = ( new InstallType() )->send();

		$this->assertNull( $sent );
		$this->assertEmpty( $this->get_sent_subjects() );
	}

	public function test_first_send_without_row_with_unloadable_template_sends_nothing() {
		$this->register_unloadable_install_template();

		$sent = ( new InstallType() )->send();

		$this->assertNull( $sent );
		$this->assertEmpty( $this->get_sent_subjects() );
	}

	public function test_first_send_with_unloadable_template_does_not_install_other_templates() {
		$this->register_unloadable_install_template();

		( new InstallType() )->send();

		$this->assertFalse( edd_get_email( 'edd_test_bystander' ) );
	}

	public function test_lookup_by_key_whose_template_has_other_id_returns_null() {
		add_filter(
			'edd_email_registered_templates',
			function ( $emails ) {
				$emails['edd_test_alias'] = InstallTemplate::class;

				return $emails;
			}
		);
		$this->reset_registered_templates();

		$this->assertNull( edd_get_email_registry()->get_email_by_id( 'edd_test_alias' ) );
	}

	/**
	 * Registers the test templates, the bystander ahead of the email being sent.
	 *
	 * @param array $emails Registered templates.
	 * @return array
	 */
	public function register_templates( $emails ) {
		$emails['edd_test_bystander'] = BystanderTemplate::class;
		$emails['edd_test_install']   = $this->install_template_class;

		return $emails;
	}

	/**
	 * Registers the test type.
	 *
	 * @param array $types Registered types.
	 * @return array
	 */
	public function register_types( $types ) {
		$types['edd_test_install'] = InstallType::class;

		return $types;
	}

	/**
	 * Gets the subjects of the mail captured during the test.
	 *
	 * @return array
	 */
	private function get_sent_subjects() {
		return wp_list_pluck( EDD_Helper_Email::captured_mail(), 'subject' );
	}

	/**
	 * Registers the test email under a template class that does not exist.
	 */
	private function register_unloadable_install_template() {
		$this->install_template_class = 'EDD\Tests\Helpers\Emails\MissingTemplate';
		$this->reset_registered_templates();
	}

	/**
	 * Clears the template registry's cached list so the filter runs again.
	 */
	private function reset_registered_templates() {
		$registry = edd_get_email_registry();
		$property = new \ReflectionProperty( $registry, 'emails' );
		$property->setAccessible( true );
		$property->setValue( $registry, array() );
	}
}
