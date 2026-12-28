<?php
/**
 * PayPal request log shared by the PayPal capture tests.
 *
 * @package     EDD\Tests\Gateways\PayPal
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways\PayPal;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Holds the URLs of the PayPal requests a test made, appended by the test's own `pre_http_request` answer.
 *
 * @since 3.7.4
 */
trait PayPalRequestLog {

	/**
	 * The URLs of the PayPal requests made during the test.
	 *
	 * @var string[]
	 */
	private $paypal_requests = array();

	/**
	 * Returns the recorded requests that asked PayPal to capture.
	 *
	 * @return string[]
	 */
	private function capture_requests() {
		return array_values(
			array_filter(
				$this->paypal_requests,
				function ( $url ) {
					return false !== strpos( $url, '/capture' );
				}
			)
		);
	}
}
