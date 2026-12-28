<?php
/**
 * Amazon checkout processing tests.
 *
 * @package     EDD\Tests\Gateways
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Gateways;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Nonce as GatewayNonce;
use EDD\Tests\Discounts\DiscountFixtures;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests Amazon's purchase processing.
 *
 * @group edd_gateways
 */
class AmazonCheckout extends EDD_UnitTestCase {

	use DiscountFixtures;

	/**
	 * The buyer's email address.
	 *
	 * @var string
	 */
	const EMAIL = 'amazon-checkout@edd.test';

	/**
	 * The posted gateway before the test.
	 *
	 * @var string|null
	 */
	private $original_posted_gateway;

	/**
	 * The session's resume order before the test.
	 *
	 * @var mixed
	 */
	private $original_resume_order;

	public function set_up(): void {
		parent::set_up();

		$this->original_posted_gateway = $_POST['edd-gateway'] ?? null;
		$this->original_resume_order   = EDD()->session->get( 'edd_resume_payment' );
		EDD()->session->set( 'edd_resume_payment', null );
	}

	public function tear_down(): void {
		if ( is_null( $this->original_posted_gateway ) ) {
			unset( $_POST['edd-gateway'] );
		} else {
			$_POST['edd-gateway'] = $this->original_posted_gateway;
		}

		EDD()->session->set( 'edd_resume_payment', $this->original_resume_order );
		edd_empty_cart();
		edd_clear_errors();

		parent::tear_down();
	}

	/**
	 * @dataProvider gateway_nonces_not_from_checkout
	 *
	 * @param string|null $gateway_nonce The gateway nonce, or null to leave it out.
	 */
	public function test_process_purchase_requires_gateway_nonce( $gateway_nonce ) {
		$amazon_charges = null;
		$refusal        = null;

		try {
			$amazon_charges = $this->check_out_with_amazon( $gateway_nonce );
		} catch ( \WPDieException $e ) {
			$refusal = $e->getMessage();
		}

		$this->assertSame( 'Nonce verification has failed', $refusal );
		$this->assertNull( $amazon_charges, 'Amazon processed purchase data that skipped checkout validation.' );
		$this->assertNull( $this->get_latest_order_for( self::EMAIL ), 'An order was recorded for purchase data that skipped checkout validation.' );
	}

	public function test_process_purchase_with_gateway_nonce_requests_a_charge() {
		$amazon_charges = $this->check_out_with_amazon( GatewayNonce::create() );

		$this->assertSame( 1, $amazon_charges );
		$this->assertNotNull( $this->get_latest_order_for( self::EMAIL ) );
	}

	/**
	 * Gateway nonces that did not come from checkout validation.
	 *
	 * @return array
	 */
	public function gateway_nonces_not_from_checkout() {
		return array(
			'missing'                  => array( null ),
			'created for other action' => array( wp_create_nonce( 'edd-other-action' ) ),
		);
	}

	/**
	 * Runs Amazon's checkout handler against a client that answers every charge with an error.
	 *
	 * @param string|null $gateway_nonce The gateway nonce, or null to leave it out.
	 * @return int The number of charges requested.
	 */
	private function check_out_with_amazon( $gateway_nonce ) {
		require_once EDD_PLUGIN_DIR . 'includes/gateways/amazon-payments.php';

		// The constructor defines constants and registers hooks, so only the handler is exercised.
		$amazon         = ( new \ReflectionClass( \PayWithAmazon\EDD_Amazon_Payments::class ) )->newInstanceWithoutConstructor();
		$amazon->client = new class() {
			public $charges = 0;

			public function charge( $args ) {
				++$this->charges;

				return (object) array( 'response' => array( 'Status' => 500 ) );
			}
		};

		$_POST['edd-gateway'] = 'amazon';

		$purchase_data              = $this->get_checkout_order_data( null, self::EMAIL, 'amazon' );
		$purchase_data['date']      = current_time( 'mysql' );
		$purchase_data['post_data'] = array(
			'edd-gateway'             => 'amazon',
			'edd_amazon_reference_id' => 'AMAZON-REFERENCE-1',
		);
		if ( ! is_null( $gateway_nonce ) ) {
			$purchase_data['gateway_nonce'] = $gateway_nonce;
		}

		$amazon->process_purchase( $purchase_data );

		return $amazon->client->charges;
	}
}
