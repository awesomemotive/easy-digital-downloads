<?php
/**
 * PayPal sandbox connection and posted fields shared by the PayPal checkout tests.
 *
 * @package     EDD\Tests\Gateways\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways\PayPal;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Connects PayPal v3 in sandbox and posts checkout fields, undoing both afterward.
 *
 * @since 3.7.4
 */
trait PayPalSandbox {

	/**
	 * The posted fields the test set, with their values before it set them.
	 *
	 * @var array
	 */
	private $original_post = array();

	/**
	 * The session's resumable order before the test set it.
	 *
	 * @var mixed
	 */
	private $original_session_order;

	/**
	 * Connects PayPal v3 in sandbox and remembers the session's resumable order.
	 *
	 * @return void
	 */
	private function connect_paypal_sandbox() {
		add_filter( 'edd_is_test_mode', '__return_true' );
		update_option( 'edd_paypal_sandbox_commerce_version', 'v3' );
		update_option( 'edd_paypal_sandbox_store_id', 'test-store-id' );
		update_option( 'edd_paypal_sandbox_hmac_key', str_repeat( 'a', 64 ) );
		update_option( 'edd_paypal_sandbox_merchant_id', 'MERCHANT_ID' );

		$this->original_session_order = EDD()->session->get( 'edd_resume_payment' );
	}

	/**
	 * Disconnects PayPal and restores the session and the posted fields.
	 *
	 * @return void
	 */
	private function disconnect_paypal_sandbox() {
		delete_option( 'edd_paypal_sandbox_commerce_version' );
		delete_option( 'edd_paypal_sandbox_store_id' );
		delete_option( 'edd_paypal_sandbox_hmac_key' );
		delete_option( 'edd_paypal_sandbox_merchant_id' );

		EDD()->session->set( 'edd_resume_payment', $this->original_session_order );

		foreach ( $this->original_post as $key => $value ) {
			if ( is_null( $value ) ) {
				unset( $_POST[ $key ] );
			} else {
				$_POST[ $key ] = $value;
			}
		}
		$this->original_post = array();
	}

	/**
	 * Sets posted fields, remembering what they held before.
	 *
	 * @param array $fields The fields to post.
	 * @return void
	 */
	private function post( $fields ) {
		foreach ( $fields as $key => $value ) {
			if ( ! array_key_exists( $key, $this->original_post ) ) {
				$this->original_post[ $key ] = $_POST[ $key ] ?? null;
			}
			$_POST[ $key ] = $value;
		}
	}

	/**
	 * Requests the capture of a PayPal order through the PayPal button's AJAX action.
	 *
	 * @param string $paypal_order_id The PayPal order ID.
	 * @return array The decoded AJAX response.
	 */
	private function request_capture( $paypal_order_id ) {
		$this->post(
			array(
				'edd_process_paypal_nonce' => wp_create_nonce( 'edd_process_paypal' ),
				'paypal_order_id'          => $paypal_order_id,
			)
		);

		return json_decode( $this->_handleAjax( 'edd_capture_paypal_order' ), true );
	}
}
