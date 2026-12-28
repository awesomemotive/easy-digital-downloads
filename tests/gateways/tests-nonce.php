<?php
/**
 * Gateway nonce tests.
 *
 * @package     EDD\Tests\Gateways
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Nonce as GatewayNonce;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests the nonce checkout hands to a gateway.
 *
 * @group edd_gateways
 */
class Nonce extends EDD_UnitTestCase {

	public function test_created_nonce_verifies() {
		$this->assertTrue( GatewayNonce::verify( array( 'gateway_nonce' => GatewayNonce::create() ) ) );
	}

	/**
	 * @dataProvider purchase_data_not_from_checkout
	 *
	 * @param mixed $purchase_data The purchase data handed to the gateway.
	 */
	public function test_purchase_data_not_from_checkout_does_not_verify( $purchase_data ) {
		$this->assertFalse( GatewayNonce::verify( $purchase_data ) );
	}

	/**
	 * Purchase data that did not come from checkout.
	 *
	 * @return array
	 */
	public function purchase_data_not_from_checkout() {
		return array(
			'nonce missing'             => array( array( 'price' => 20 ) ),
			'created for other action'  => array( array( 'gateway_nonce' => wp_create_nonce( 'edd-other-action' ) ) ),
			'nonce is an array'         => array( array( 'gateway_nonce' => array( 'nonce' ) ) ),
			'purchase data is a string' => array( 'gateway_nonce' ),
			'purchase data is empty'    => array( null ),
		);
	}
}
