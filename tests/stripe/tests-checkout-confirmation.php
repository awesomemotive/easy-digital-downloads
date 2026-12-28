<?php
/**
 * Tests for the Stripe confirmation on the success page.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Gateways\Stripe\Checkout\Confirmation;
use EDD\Vendor\Stripe\ApiRequestor;

/**
 * Checkout Confirmation tests.
 *
 * @since 3.7.4
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Checkout\Confirmation
 */
class CheckoutConfirmation extends EDD_UnitTestCase {

	/**
	 * Stripe order the intent belongs to.
	 *
	 * @var int
	 */
	private $order_id;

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
	 * Creates a Stripe order and gives the API a key to send.
	 *
	 * @since 3.7.4
	 */
	public function set_up() {
		parent::set_up();

		$this->order_id = parent::edd()->order->create(
			array(
				'status'  => 'pending',
				'gateway' => 'stripe',
				'total'   => 120,
			)
		);

		$this->secret_key_option   = ( edd_is_test_mode() ? 'test' : 'live' ) . '_secret_key';
		$this->original_secret_key = edd_get_option( $this->secret_key_option, false );
		edd_update_option( $this->secret_key_option, 'sk_test_stub' );

		ApiRequestor::setHttpClient(
			new StubHttpClient(
				array(
					'id'            => 'pi_test',
					'object'        => 'payment_intent',
					'status'        => 'succeeded',
					'amount'        => 12000,
					'currency'      => 'usd',
					'latest_charge' => 'ch_test',
					'metadata'      => array(
						'edd_payment_id' => (string) $this->order_id,
					),
				)
			)
		);
	}

	/**
	 * Restores the Stripe HTTP client and the secret key.
	 *
	 * @since 3.7.4
	 */
	public function tear_down() {
		ApiRequestor::setHttpClient( null );

		if ( false === $this->original_secret_key ) {
			edd_delete_option( $this->secret_key_option );
		} else {
			edd_update_option( $this->secret_key_option, $this->original_secret_key );
		}

		parent::tear_down();
	}

	/**
	 * The success page completes a pending order whose intent succeeded.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::validate
	 */
	public function test_validate_completes_a_pending_order_with_a_succeeded_intent() {
		Confirmation::validate( 'pi_test' );

		$this->assertSame( 'complete', edd_get_order( $this->order_id )->status );
	}

	/**
	 * The success page leaves a refunded order with a succeeded intent refunded.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::validate
	 */
	public function test_validate_leaves_a_refunded_order_refunded() {
		edd_update_order_status( $this->order_id, 'refunded' );
		$this->assertSame( 'refunded', edd_get_order( $this->order_id )->status );
		$completed = did_action( 'edds_order_complete' );

		Confirmation::validate( 'pi_test' );

		$this->assertSame( 'refunded', edd_get_order( $this->order_id )->status );
		$this->assertSame( $completed, did_action( 'edds_order_complete' ) );
	}
}
