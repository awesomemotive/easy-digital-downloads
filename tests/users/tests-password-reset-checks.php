<?php
/**
 * Tests for the password reset form handler.
 *
 * @package     EDD\Tests\Users
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Users;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Utils\Messages;

/**
 * Password reset form handler tests.
 *
 * @since 3.7.4
 */
class PasswordResetChecks extends EDD_UnitTestCase {

	/**
	 * The password every fixture account starts with.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const ORIGINAL_PASSWORD = 'original-Pass#1';

	/**
	 * The password each request asks for.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const REQUESTED_PASSWORD = 'requested-Pass#2';

	/**
	 * The session keys messages are stored under.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const MESSAGE_KEYS = array( Messages::SESSION_KEY, Messages::LEGACY_ERRORS_KEY, Messages::LEGACY_SUCCESS_KEY );

	/**
	 * The administrator whose password is being protected.
	 *
	 * @since 3.7.4
	 * @var \WP_User
	 */
	private $administrator;

	/**
	 * A different account, holding a reset key of its own.
	 *
	 * @since 3.7.4
	 * @var \WP_User
	 */
	private $other_customer;

	/**
	 * The stored messages before the test, keyed by session key.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	private $original_messages = array();

	/**
	 * Captures the stored messages and creates the fixture accounts.
	 *
	 * @since 3.7.4
	 */
	public function set_up() {
		parent::set_up();

		foreach ( self::MESSAGE_KEYS as $key ) {
			$this->original_messages[ $key ] = EDD()->session->get( $key );
		}

		wp_set_current_user( 0 );
		edd_clear_errors();

		$this->administrator  = self::factory()->user->create_and_get(
			array(
				'role'      => 'administrator',
				'user_pass' => self::ORIGINAL_PASSWORD,
			)
		);
		$this->other_customer = self::factory()->user->create_and_get(
			array(
				'role'      => 'subscriber',
				'user_pass' => self::ORIGINAL_PASSWORD,
			)
		);

		// The handler's own checks decide the outcome, independent of stored errors.
		add_filter( 'edd_errors', '__return_empty_array' );
	}

	/**
	 * Restores the stored messages and the current user.
	 *
	 * @since 3.7.4
	 */
	public function tear_down() {
		foreach ( $this->original_messages as $key => $value ) {
			EDD()->session->set( $key, $value );
		}
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * A valid reset key belonging to another account cannot reset the administrator.
	 *
	 * @since 3.7.4
	 */
	public function test_reset_key_issued_to_another_user_does_not_change_password() {
		$other_key = get_password_reset_key( $this->other_customer );

		$this->assert_fixture_is_ready();
		$this->assertInstanceOf( \WP_User::class, check_password_reset_key( $other_key, $this->other_customer->user_login ) );
		$this->assertWPError( check_password_reset_key( $other_key, $this->administrator->user_login ) );

		$this->submit( $this->get_request( $this->administrator->user_login, $other_key ) );

		$this->assert_password_unchanged( 'password_reset_failed' );
	}

	/**
	 * A valid reset key is refused without the form's nonce.
	 *
	 * @since 3.7.4
	 */
	public function test_valid_reset_key_without_nonce_does_not_change_password() {
		$own_key = $this->get_valid_key();
		$request = $this->get_request( $this->administrator->user_login, $own_key );
		unset( $request['edd_resetpassword_nonce'] );

		$this->assert_fixture_is_ready();

		$this->submit( $request );

		$this->assert_password_unchanged( 'password_reset_failed' );
	}

	/**
	 * A valid reset key is refused with a nonce signed for a different action.
	 *
	 * @since 3.7.4
	 */
	public function test_valid_reset_key_with_nonce_for_another_action_does_not_change_password() {
		$own_key       = $this->get_valid_key();
		$request       = $this->get_request( $this->administrator->user_login, $own_key );
		$foreign_nonce = wp_create_nonce( 'edd-lost-password-nonce' );

		$request['edd_resetpassword_nonce'] = $foreign_nonce;

		$this->assert_fixture_is_ready();
		$this->assertNotFalse( wp_verify_nonce( $foreign_nonce, 'edd-lost-password-nonce' ) );
		$this->assertFalse( wp_verify_nonce( $foreign_nonce, 'edd-reset-password-nonce' ) );

		$this->submit( $request );

		$this->assert_password_unchanged( 'password_reset_failed' );
	}

	/**
	 * A request without a reset key is refused.
	 *
	 * @since 3.7.4
	 */
	public function test_missing_reset_key_does_not_change_password() {
		$this->assert_fixture_is_ready();

		$this->submit( $this->get_request( $this->administrator->user_login, '' ) );

		$this->assert_password_unchanged( 'password_reset_failed' );
	}

	/**
	 * An expired reset key is refused.
	 *
	 * @since 3.7.4
	 */
	public function test_expired_reset_key_does_not_change_password() {
		$own_key = $this->get_valid_key();

		// Keys expire as soon as they are issued.
		add_filter( 'password_reset_expiration', '__return_zero' );

		$this->assert_fixture_is_ready();
		$expired = check_password_reset_key( $own_key, $this->administrator->user_login );
		$this->assertWPError( $expired );
		$this->assertSame( 'expired_key', $expired->get_error_code() );

		$this->submit( $this->get_request( $this->administrator->user_login, $own_key ) );

		$this->assert_password_unchanged( 'password_reset_failed' );
	}

	/**
	 * Mismatched password fields are refused.
	 *
	 * @since 3.7.4
	 */
	public function test_mismatched_passwords_do_not_change_password() {
		$request          = $this->get_request( $this->administrator->user_login, $this->get_valid_key() );
		$request['pass2'] = 'different-Pass#3';

		$this->assert_fixture_is_ready();

		$this->submit( $request );

		$this->assert_password_unchanged( 'password_reset_mismatch' );
	}

	/**
	 * A password made only of whitespace is refused.
	 *
	 * @since 3.7.4
	 */
	public function test_whitespace_password_does_not_change_password() {
		$request          = $this->get_request( $this->administrator->user_login, $this->get_valid_key() );
		$request['pass1'] = '   ';
		$request['pass2'] = '   ';

		$this->assert_fixture_is_ready();

		$this->submit( $request );

		$this->assert_password_unchanged( 'empty_password' );
	}

	/**
	 * An otherwise valid reset is refused without a redirect.
	 *
	 * @since 3.7.4
	 */
	public function test_valid_reset_without_redirect_does_not_change_password() {
		$request = $this->get_request( $this->administrator->user_login, $this->get_valid_key() );
		unset( $request['edd_redirect'] );

		$this->assert_fixture_is_ready();

		$this->submit( $request );

		$this->assert_password_unchanged( 'password_reset_unsuccessful' );
	}

	/**
	 * An error another check set earlier in the request stops an otherwise valid reset.
	 *
	 * @since 3.7.4
	 */
	public function test_error_from_another_check_does_not_change_password() {
		$request = $this->get_request( $this->administrator->user_login, $this->get_valid_key() );

		$this->assert_fixture_is_ready();
		remove_filter( 'edd_errors', '__return_empty_array' );
		edd_set_error( 'other_check_failed', 'Another check failed.' );
		$this->assertArrayHasKey( 'other_check_failed', (array) edd_get_errors() );

		$this->submit( $request );

		$this->assert_password_unchanged( 'other_check_failed' );
	}

	/**
	 * A valid reset key and nonce change the account's password.
	 *
	 * @since 3.7.4
	 */
	public function test_valid_reset_key_and_nonce_change_password() {
		$own_key = $this->get_valid_key();

		$this->assert_fixture_is_ready();

		$this->submit( $this->get_request( $this->administrator->user_login, $own_key ) );

		$this->assertFalse( $this->has_original_password( $this->administrator ) );
		$this->assertTrue( wp_check_password( self::REQUESTED_PASSWORD, $this->get_stored_hash( $this->administrator ), $this->administrator->ID ) );
	}

	/**
	 * A missing or unknown login reports that the password could not be reset.
	 *
	 * @since 3.7.4
	 * @dataProvider unknown_login_provider
	 *
	 * @param string $user_login The submitted login.
	 */
	public function test_unknown_login_reports_password_could_not_be_reset( $user_login ) {
		remove_filter( 'edd_errors', '__return_empty_array' );

		$this->assertFalse( get_user_by( 'login', $user_login ) );
		$this->assertArrayNotHasKey( 'password_reset_unsuccessful', (array) edd_get_errors() );

		$this->submit( $this->get_request( $user_login, 'not-a-reset-key' ) );

		$this->assertArrayHasKey( 'password_reset_unsuccessful', (array) edd_get_errors() );
		$this->assertTrue( $this->has_original_password( $this->administrator ) );
	}

	/**
	 * Logins that match no account.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public function unknown_login_provider() {
		return array(
			'missing login' => array( '' ),
			'unknown login' => array( 'no-such-login' ),
		);
	}

	/**
	 * Asserts what every case depends on: the handler is wired, the error read is empty,
	 * the form nonce is valid, and both accounts start on the original password.
	 *
	 * @since 3.7.4
	 */
	private function assert_fixture_is_ready() {
		$this->assertNotFalse( has_action( 'edd_user_reset_password', 'edd_validate_password_reset' ) );

		edd_set_error( 'fixture_probe', 'Fixture probe.' );
		$this->assertNull( edd_get_errors() );
		edd_clear_errors();

		$this->assertNotFalse( wp_verify_nonce( wp_create_nonce( 'edd-reset-password-nonce' ), 'edd-reset-password-nonce' ) );
		$this->assertTrue( $this->has_original_password( $this->administrator ) );
		$this->assertTrue( $this->has_original_password( $this->other_customer ) );
	}

	/**
	 * Asserts the administrator still has the original password and the request recorded its refusal.
	 *
	 * @since 3.7.4
	 * @param string $error_code The error the refusal records.
	 */
	private function assert_password_unchanged( $error_code ) {
		$this->assertTrue( $this->has_original_password( $this->administrator ), 'The administrator password should be unchanged.' );
		$this->assertArrayHasKey( $error_code, Messages::get_by_type( 'error' ) );
	}

	/**
	 * Issues the administrator a reset key and asserts it validates.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	private function get_valid_key() {
		$key = get_password_reset_key( $this->administrator );
		$this->assertInstanceOf( \WP_User::class, check_password_reset_key( $key, $this->administrator->user_login ) );

		return $key;
	}

	/**
	 * Submits the form through the action the request router fires.
	 *
	 * @since 3.7.4
	 * @param array $request The form submission.
	 */
	private function submit( array $request ) {
		try {
			do_action( 'edd_user_reset_password', $request );
		} catch ( \PHPUnit\Framework\Error\Warning $warning ) {
			// After a reset the handler clears the reset cookie, which cannot be sent once output has started.
			$this->assertStringContainsString( 'Cannot modify header information', $warning->getMessage() );
		}
	}

	/**
	 * Builds a reset form submission.
	 *
	 * @since 3.7.4
	 * @param string $user_login The login being reset.
	 * @param string $rp_key     The reset key.
	 * @return array
	 */
	private function get_request( $user_login, $rp_key ) {
		return array(
			'edd_action'              => 'user_reset_password',
			'edd_resetpassword_nonce' => wp_create_nonce( 'edd-reset-password-nonce' ),
			'edd_redirect'            => home_url( '/login/' ),
			'user_login'              => $user_login,
			'rp_key'                  => $rp_key,
			'pass1'                   => self::REQUESTED_PASSWORD,
			'pass2'                   => self::REQUESTED_PASSWORD,
		);
	}

	/**
	 * Whether the account still has its original password, read from the database.
	 *
	 * @since 3.7.4
	 * @param \WP_User $user The account.
	 * @return bool
	 */
	private function has_original_password( $user ) {
		return wp_check_password( self::ORIGINAL_PASSWORD, $this->get_stored_hash( $user ), $user->ID );
	}

	/**
	 * Reads the stored password hash directly, so a stale user cache cannot answer.
	 *
	 * @since 3.7.4
	 * @param \WP_User $user The account.
	 * @return string
	 */
	private function get_stored_hash( $user ) {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT user_pass FROM {$wpdb->users} WHERE ID = %d", $user->ID ) );
	}
}
