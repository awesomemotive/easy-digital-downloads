<?php
/**
 * Recurring free-trial fixtures for the Stripe tests.
 *
 * @package     EDD\Tests\Stripe
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Stripe;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\Helpers\EDD_Helper_Download as Download;

/**
 * Creates the purchase Stripe sets up rather than charges.
 *
 * @since 3.7.4
 */
trait FreeTrialDownloads {

	/**
	 * Creates a monthly Recurring download with a seven-day free trial, skipping the test without Recurring.
	 *
	 * @since 3.7.4
	 *
	 * @return \WP_Post
	 */
	protected function create_free_trial_download() {
		if ( ! function_exists( 'edd_recurring' ) ) {
			$this->markTestSkipped( 'Free trials need Recurring.' );
		}

		$trial_download = Download::create_simple_download();
		update_post_meta( $trial_download->ID, 'edd_recurring', 'yes' );
		update_post_meta( $trial_download->ID, 'edd_period', 'month' );
		update_post_meta(
			$trial_download->ID,
			'edd_trial_period',
			array(
				'quantity' => 7,
				'unit'     => 'day',
			)
		);

		return $trial_download;
	}
}
