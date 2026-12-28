<?php
/**
 * Failed transaction URI tests.
 *
 * @package     EDD\Tests\Checkout
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Checkout;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests for edd_get_failed_transaction_uri().
 *
 * @group edd_checkout
 * @covers ::edd_get_failed_transaction_uri
 */
class FailedTransactionUri extends EDD_UnitTestCase {

	/**
	 * The failure_page setting before the test.
	 *
	 * @var mixed
	 */
	private $original_failure_page;

	/**
	 * Captures the failure_page setting.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->original_failure_page = edd_get_option( 'failure_page' );
	}

	/**
	 * Restores the failure_page setting.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		edd_update_option( 'failure_page', $this->original_failure_page );

		parent::tear_down();
	}

	/**
	 * A failure page that has been deleted falls back to the home URL with a trailing slash.
	 */
	public function test_failed_transaction_uri_falls_back_to_home_url_when_failure_page_is_deleted() {
		$deleted_page_id = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		edd_update_option( 'failure_page', $deleted_page_id );
		wp_delete_post( $deleted_page_id, true );

		$this->assertSame( home_url( '/' ) . '?payment-id=3', edd_get_failed_transaction_uri( '?payment-id=3' ) );
	}

	/**
	 * An unset failure page falls back to the home URL with a trailing slash.
	 */
	public function test_failed_transaction_uri_falls_back_to_home_url_when_failure_page_is_unset() {
		edd_update_option( 'failure_page', '' );

		$this->assertSame( home_url( '/' ) . '?payment-id=3', edd_get_failed_transaction_uri( '?payment-id=3' ) );
	}

	/**
	 * A failure page in the Trash falls back to the home URL with a trailing slash.
	 */
	public function test_failed_transaction_uri_falls_back_to_home_url_when_failure_page_is_trashed() {
		$trashed_page_id = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		edd_update_option( 'failure_page', $trashed_page_id );
		wp_trash_post( $trashed_page_id );

		$this->assertSame( home_url( '/' ) . '?payment-id=3', edd_get_failed_transaction_uri( '?payment-id=3' ) );
	}

	/**
	 * A failure page that is still a draft falls back to the home URL with a trailing slash.
	 */
	public function test_failed_transaction_uri_falls_back_to_home_url_when_failure_page_is_draft() {
		$draft_page_id = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		edd_update_option( 'failure_page', $draft_page_id );

		$this->assertSame( home_url( '/' ) . '?payment-id=3', edd_get_failed_transaction_uri( '?payment-id=3' ) );
	}

	/**
	 * An existing failure page returns its own permalink.
	 */
	public function test_failed_transaction_uri_uses_failure_page_permalink_when_page_exists() {
		$failure_page_id = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		edd_update_option( 'failure_page', $failure_page_id );

		$this->assertSame( trailingslashit( get_permalink( $failure_page_id ) ) . '?payment-id=3', edd_get_failed_transaction_uri( '?payment-id=3' ) );
	}
}
