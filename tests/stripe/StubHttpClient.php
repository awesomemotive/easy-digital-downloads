<?php
/**
 * Stripe HTTP client that answers every request with one object.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Vendor\Stripe\HttpClient\ClientInterface;

/**
 * Stripe HTTP client that answers every request with one object.
 *
 * @since 3.7.4
 */
class StubHttpClient implements ClientInterface {

	/**
	 * The object returned as the response body.
	 *
	 * @var array
	 */
	private $stripe_object;

	/**
	 * Stores the object to return.
	 *
	 * @since 3.7.4
	 *
	 * @param array $stripe_object The object to return as the response body.
	 */
	public function __construct( array $stripe_object ) {
		$this->stripe_object = $stripe_object;
	}

	/**
	 * Returns the stored object as a successful response.
	 *
	 * @since 3.7.4
	 *
	 * @param string $method   The HTTP method.
	 * @param string $abs_url  The requested URL.
	 * @param array  $headers  The request headers.
	 * @param array  $params   The request parameters.
	 * @param bool   $has_file Whether the request carries a file.
	 * @return array
	 */
	public function request( $method, $abs_url, $headers, $params, $has_file ) {
		return array( wp_json_encode( $this->stripe_object ), 200, array() );
	}
}
