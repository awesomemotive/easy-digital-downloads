<?php
/**
 * Shared setup for tests that dispatch the Stripe checkout completion request.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Vendor\Stripe\ApiRequestor;

/**
 * Stubs the Stripe API and dispatches `edds_create_and_complete_order` for an `Ajax_UnitTestCase`.
 *
 * Call `set_up_completion_request()` and `tear_down_completion_request()` from the class's own
 * `set_up()` and `tear_down()`.
 *
 * @since 3.7.4
 */
trait CompletionRequest {

	/**
	 * The secret key option name for the current mode.
	 *
	 * @var string
	 */
	private $secret_key_option;

	/**
	 * The secret key in place before the test.
	 *
	 * @var mixed
	 */
	private $original_secret_key;

	/**
	 * The `$_POST` values in place before the test, keyed by the keys the request sets.
	 *
	 * @var array
	 */
	private $original_post = array();

	/**
	 * The stub client the latest dispatch installed.
	 *
	 * @var object
	 */
	private $stub_client;

	/**
	 * Gives the API a key to send and remembers the posted keys.
	 *
	 * @since 3.7.4
	 */
	private function set_up_completion_request() {
		$this->secret_key_option   = ( edd_is_test_mode() ? 'test' : 'live' ) . '_secret_key';
		$this->original_secret_key = edd_get_option( $this->secret_key_option, false );
		edd_update_option( $this->secret_key_option, 'sk_test_stub' );

		foreach ( array( 'intent_type', 'intent_id', 'edd-process-checkout-nonce' ) as $key ) {
			$this->original_post[ $key ] = $_POST[ $key ] ?? null;
		}
	}

	/**
	 * Restores the HTTP client, the secret key and the posted keys.
	 *
	 * @since 3.7.4
	 */
	private function tear_down_completion_request() {
		ApiRequestor::setHttpClient( null );

		if ( false === $this->original_secret_key ) {
			edd_delete_option( $this->secret_key_option );
		} else {
			edd_update_option( $this->secret_key_option, $this->original_secret_key );
		}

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
	 * Dispatches the completion request against a stub that answers with the given intent.
	 *
	 * @since 3.7.4
	 *
	 * @param array $intent The intent Stripe returns for a retrieve.
	 * @param array $posted The request values to post in place of the intent's own ID and type.
	 * @return array The decoded JSON response.
	 */
	private function dispatch_completion( array $intent, array $posted = array() ) {
		$this->assertTrue( has_action( 'wp_ajax_edds_create_and_complete_order' ), 'The Payment Elements completion action is not hooked.' );

		$this->stub_client = $this->get_stub_client( $intent );
		ApiRequestor::setHttpClient( $this->stub_client );

		$_POST['intent_type']                = $posted['intent_type'] ?? ( 'setup_intent' === $intent['object'] ? 'SetupIntent' : 'PaymentIntent' );
		$_POST['intent_id']                  = $posted['intent_id'] ?? $intent['id'];
		$_POST['edd-process-checkout-nonce'] = wp_create_nonce( 'edd-process-checkout' );
		$this->_handleAjax( 'edds_create_and_complete_order' );

		$this->assertJson( $this->_last_response );

		return json_decode( $this->_last_response, true );
	}

	/**
	 * Counts the requests the latest stub received that wrote metadata to an intent.
	 *
	 * @since 3.7.4
	 * @return int
	 */
	private function count_metadata_updates() {
		return count( $this->stub_client->metadata_updates );
	}

	/**
	 * Builds a Stripe HTTP client that answers retrieves with the intent and echoes metadata updates.
	 *
	 * @since 3.7.4
	 *
	 * @param array $intent The intent returned for a retrieve.
	 * @return \EDD\Vendor\Stripe\HttpClient\ClientInterface
	 */
	private function get_stub_client( array $intent ) {
		return new class( $intent ) implements \EDD\Vendor\Stripe\HttpClient\ClientInterface {

			/**
			 * The requests made, each as method and URL.
			 *
			 * @var array
			 */
			public $requests = array();

			/**
			 * The URLs of the requests that wrote metadata to an intent.
			 *
			 * @var array
			 */
			public $metadata_updates = array();

			/**
			 * The intent returned for a retrieve.
			 *
			 * @var array
			 */
			private $intent;

			/**
			 * Stores the intent to return.
			 *
			 * @param array $intent The intent returned for a retrieve.
			 */
			public function __construct( array $intent ) {
				$this->intent = $intent;
			}

			/**
			 * Answers a charge, an intent update or an intent retrieve.
			 *
			 * @param string $method   The HTTP method.
			 * @param string $abs_url  The requested URL.
			 * @param array  $headers  The request headers.
			 * @param array  $params   The request parameters.
			 * @param bool   $has_file Whether the request carries a file.
			 * @return array
			 */
			public function request( $method, $abs_url, $headers, $params, $has_file ) {
				$this->requests[] = array( $method, $abs_url );

				if ( false !== strpos( $abs_url, '/v1/charges/' ) ) {
					$charge = array(
						'id'                     => 'ch_test_repeated',
						'object'                 => 'charge',
						'payment_method_details' => array( 'type' => 'card' ),
					);

					return array( wp_json_encode( $charge ), 200, array() );
				}

				// An intent flagged as missing is one Stripe has no record of.
				if ( ! empty( $this->intent['missing'] ) ) {
					$error = array(
						'error' => array(
							'type'    => 'invalid_request_error',
							'code'    => 'resource_missing',
							'message' => 'No such intent.',
						),
					);

					return array( wp_json_encode( $error ), 404, array() );
				}

				$intent = $this->intent;
				if ( 'post' === strtolower( $method ) && ! empty( $params['metadata'] ) ) {
					$this->metadata_updates[] = $abs_url;

					$intent['metadata'] = $params['metadata'];
				}

				return array( wp_json_encode( $intent ), 200, array() );
			}
		};
	}
}
