<?php
/**
 * Tests for session data when the session cookie is not accepted.
 *
 * @package     EDD\Tests\Sessions
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Sessions;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Sessions\Handler as SessionHandler;

/**
 * Session cookie acceptance tests.
 *
 * @since 3.7.4
 */
class RejectedCookie extends EDD_UnitTestCase {

	/**
	 * The cart session keys a rejected cookie clears.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const CART_SESSION_KEYS = array( 'edd_cart', 'edd_cart_fees', 'edd_resume_payment', 'cart_discounts' );

	/**
	 * The session cookie name.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	private $cookie_name;

	/**
	 * The session cookie value before the test, or null when it was not set.
	 *
	 * @since 3.7.4
	 * @var string|null
	 */
	private $original_cookie;

	/**
	 * The request URI before the test, or null when it was not set.
	 *
	 * @since 3.7.4
	 * @var string|null
	 */
	private $original_request_uri;

	/**
	 * The cart cookie value before the test, or null when it was not set.
	 *
	 * @since 3.7.4
	 * @var string|null
	 */
	private $original_cart_cookie;

	/**
	 * The cart session values before the test, keyed by session key.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	private $original_cart_session = array();

	/**
	 * The cart contents before the test.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	private $original_cart_contents;

	/**
	 * The cart discounts before the test.
	 *
	 * @since 3.7.4
	 * @var array
	 */
	private $original_cart_discounts;

	/**
	 * A registered customer whose ID keys the session cookie.
	 *
	 * @since 3.7.4
	 * @var int
	 */
	private $customer_user_id;

	/**
	 * Captures the cookies, request URI and cart state, and serves the test as a REST request.
	 *
	 * @since 3.7.4
	 */
	public function set_up() {
		parent::set_up();

		$this->cookie_name          = 'edd_session_' . COOKIEHASH;
		$this->original_cookie      = $_COOKIE[ $this->cookie_name ] ?? null;
		$this->original_request_uri = $_SERVER['REQUEST_URI'] ?? null;
		$this->original_cart_cookie = $_COOKIE['edd_items_in_cart'] ?? null;

		foreach ( self::CART_SESSION_KEYS as $key ) {
			$this->original_cart_session[ $key ] = EDD()->session->get( $key );
		}
		$this->original_cart_contents  = EDD()->cart->contents;
		$this->original_cart_discounts = EDD()->cart->discounts;

		$this->customer_user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		// Sessions also start on REST requests, which keeps this test independent of constants earlier tests define.
		$_SERVER['REQUEST_URI'] = '/' . rest_get_url_prefix() . '/';

		wp_set_current_user( 0 );
	}

	/**
	 * Restores the cookies, the cart state, the request URI and the current user.
	 *
	 * @since 3.7.4
	 */
	public function tear_down() {
		foreach ( $this->original_cart_session as $key => $value ) {
			if ( EDD()->session->get( $key ) !== $value ) {
				EDD()->session->set( $key, $value );
			}
		}
		EDD()->cart->contents  = $this->original_cart_contents;
		EDD()->cart->discounts = $this->original_cart_discounts;

		if ( is_null( $this->original_cart_cookie ) ) {
			unset( $_COOKIE['edd_items_in_cart'] );
		} else {
			$_COOKIE['edd_items_in_cart'] = $this->original_cart_cookie;
		}
		if ( is_null( $this->original_cookie ) ) {
			unset( $_COOKIE[ $this->cookie_name ] );
		} else {
			$_COOKIE[ $this->cookie_name ] = $this->original_cookie;
		}
		if ( is_null( $this->original_request_uri ) ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->original_request_uri;
		}
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Data set after the session rejects a signed customer cookie is kept for the rest of the request.
	 *
	 * @since 3.7.4
	 */
	public function test_data_set_after_cookie_is_not_accepted_is_kept_for_the_request() {
		$session = $this->get_session_for( (string) $this->customer_user_id );

		$this->assertFalse( is_user_logged_in() );

		$session->set( 'probe', 'kept' );

		$this->assertSame( 'kept', $session->get( 'probe' ) );
		$this->assertArrayNotHasKey( $this->cookie_name, $_COOKIE, 'The session should have rejected the cookie.' );
	}

	/**
	 * The logged-in owner of a session cookie keeps both the cookie and its data.
	 *
	 * @since 3.7.4
	 */
	public function test_logged_in_owner_keeps_session_cookie_and_data() {
		wp_set_current_user( $this->customer_user_id );
		$session = $this->get_session_for( (string) $this->customer_user_id );

		$this->assertTrue( is_user_logged_in() );

		$session->set( 'probe', 'kept' );

		$this->assertSame( 'kept', $session->get( 'probe' ) );
		$this->assertArrayHasKey( $this->cookie_name, $_COOKIE );
	}

	/**
	 * Builds a session handler whose request carries a correctly signed cookie for a key.
	 *
	 * @since 3.7.4
	 * @param string $session_key The session key the cookie names.
	 * @return SessionHandler
	 */
	private function get_session_for( $session_key ) {
		$expiration = time() + DAY_IN_SECONDS;
		$expiring   = $expiration - HOUR_IN_SECONDS;
		$to_hash    = $session_key . '|' . $expiration;

		$_COOKIE[ $this->cookie_name ] = implode( '||', array( $session_key, $expiration, $expiring, hash_hmac( 'md5', $to_hash, wp_hash( $to_hash ) ) ) );

		$session = new SessionHandler();

		// The session will start for this request, the cookie is signed correctly, and its header can no longer be changed.
		$this->assertTrue( $session->should_start_session() );
		$this->assertIsArray( $session->get_session_cookie() );
		$this->assertSame( $session_key, $session->get_session_cookie()['session_key'] );
		$this->assertTrue( headers_sent() );

		return $session;
	}
}
