<?php
/**
 * PDF Invoices Upgrade Notice class.
 *
 * @package     EDD\Lite\Admin\Promos\Notices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Lite\Admin\Promos\Notices;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Admin\Promos\Notices\Notice;

/**
 * PDF Invoices Upgrade Notice class.
 *
 * @since 3.7.4
 */
class PDFInvoices extends Notice {

	/**
	 * Action hook for displaying the notice.
	 */
	const DISPLAY_HOOK = 'admin_print_footer_scripts-download_page_edd-emails';

	/**
	 * Type of promotional notice.
	 */
	const TYPE = 'overlay';

	/**
	 * Capability required to dismiss the notice.
	 */
	const CAPABILITY = 'manage_shop_settings';

	/**
	 * Duration (in seconds) that the notice is dismissed for.
	 * `0` means it's dismissed permanently.
	 *
	 * @since 3.7.4
	 * @return int
	 */
	public static function dismiss_duration() {
		return 1;
	}

	/**
	 * Renders the dismiss button for the notice.
	 * This is intentionally left blank as the dismiss button is rendered in the content.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function dismiss_button() {}

	/**
	 * Gets the notice ID.
	 *
	 * @since 3.7.4
	 * @return string
	 */
	public function get_id() {
		return 'pdfinvoices';
	}

	/**
	 * Displays the notice content.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function _display() {
		if ( ! $this->_should_display() ) {
			return;
		}

		$upgrade_url = edd_link_helper(
			'https://easydigitaldownloads.com/lite-upgrade/',
			array(
				'utm_medium'  => 'settings',
				'utm_content' => 'pdf-invoices',
			)
		);
		?>
		<div class="edd-promo-notice__image">
			<img src="<?php echo esc_url( EDD_PLUGIN_URL . 'assets/images/promo/pdf-invoices.jpg' ); ?>" alt="" />
		</div>

		<div class="edd-promo-notice__content">
			<h2>
				<?php esc_html_e( 'Branded Invoices Your Customers Can Find Anytime', 'easy-digital-downloads' ); ?>
			</h2>
			<p>
				<?php esc_html_e( 'Your receipts already include a PDF invoice. Make it yours with your logo, brand color, and a choice of styles, and let customers view and download their invoices anytime.', 'easy-digital-downloads' ); ?>
			</p>
		</div>
		<div class="edd-promo-notice__actions">
			<a href="<?php echo esc_url( $upgrade_url ); ?>" class="button button-primary" target="_blank">
				<?php esc_html_e( 'Unlock This', 'easy-digital-downloads' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'easy-digital-downloads' ); ?></span>
			</a>
			<button class="button button-secondary edd-promo-notice-dismiss">
				<?php esc_html_e( 'Maybe Later', 'easy-digital-downloads' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Determines if the notice should be displayed.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	protected function _should_display(): bool {
		return 'order_receipt' === filter_input( INPUT_GET, 'email', FILTER_SANITIZE_SPECIAL_CHARS );
	}
}
