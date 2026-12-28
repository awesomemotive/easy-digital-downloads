<?php
/**
 * Tests for the Stripe intents helper.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Gateways\Stripe\Intents as StripeIntents;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Intents tests.
 *
 * @since 3.7.4
 *
 * @coversDefaultClass \EDD\Gateways\Stripe\Intents
 */
class Intents extends EDD_UnitTestCase {

	/**
	 * Runs the parent setup.
	 *
	 * @since 3.7.4
	 */
	public function set_up() {
		parent::set_up();
	}

	/**
	 * Runs the parent teardown.
	 *
	 * @since 3.7.4
	 */
	public function tear_down() {
		parent::tear_down();
	}

	/**
	 * A seti_ ID is recognized as a SetupIntent.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::is_setup_intent
	 */
	public function test_is_setup_intent_recognizes_a_setup_intent_id() {
		$this->assertTrue( StripeIntents::is_setup_intent( 'seti_test' ) );
	}

	/**
	 * A pi_ ID is not a SetupIntent.
	 *
	 * @since 3.7.4
	 *
	 * @covers ::is_setup_intent
	 */
	public function test_is_setup_intent_rejects_a_payment_intent_id() {
		$this->assertFalse( StripeIntents::is_setup_intent( 'pi_test' ) );
	}
}
