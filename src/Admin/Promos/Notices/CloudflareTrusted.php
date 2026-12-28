<?php
/**
 * Cloudflare Trusted Notice
 *
 * @package     EDD\Admin\Promos\Notices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Admin\Promos\Notices;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Admin\Settings\IPAddressDetection as IPAddressDetectionSettings;
use EDD\Upgrades\Settings\TrustCloudflare;
use EDD\Utils\IP\TrustedProxies;

/**
 * Tells store managers that Trust Cloudflare was turned on for them.
 *
 * @since 3.7.4
 */
class CloudflareTrusted extends WordPressNotice {

	/**
	 * The WordPress notice class.
	 */
	const NOTICE_CLASS = 'notice-info';

	/**
	 * The capability required to view and dismiss the notice.
	 */
	const CAPABILITY = 'manage_shop_settings';

	/**
	 * Displays the notice content.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	protected function _display() {
		?>
		<p>
			<strong><?php esc_html_e( 'Trust Cloudflare is now on', 'easy-digital-downloads' ); ?></strong>
		</p>
		<p>
			<?php esc_html_e( 'This page was loaded through Cloudflare, so your store now uses the customer IP address Cloudflare reports. If your server also accepts traffic that doesn\'t come through your Cloudflare zone, limit it with Cloudflare Tunnel or Authenticated Origin Pulls using your own certificate.', 'easy-digital-downloads' ); ?>
		</p>
		<p>
			<a href="<?php echo esc_url( IPAddressDetectionSettings::get_settings_url() ); ?>" class="button button-primary">
				<?php echo esc_html( IPAddressDetectionSettings::get_review_label() ); ?>
			</a>
			<button type="button" class="button button-secondary edd-promo-notice-dismiss">
				<?php esc_html_e( 'Dismiss', 'easy-digital-downloads' ); ?>
			</button>
		</p>
		<?php
	}

	/**
	 * Shows the notice on EDD admin screens while the automatically enabled setting is still on.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	protected function _should_display() {
		if ( ! edd_is_admin_page() || ! edd_has_upgrade_completed( TrustCloudflare::UPGRADE_NAME ) ) {
			return false;
		}

		return ( new TrustedProxies() )->trusts_cloudflare();
	}
}
