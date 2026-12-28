<?php
/**
 * IP Address Detection Notice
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
use EDD\Utils\IP\Resolver;

/**
 * Warns store managers when this request's forwarded IP address headers were ignored.
 *
 * @since 3.7.4
 */
class IPAddressDetection extends WordPressNotice {

	/**
	 * The WordPress notice class.
	 */
	const NOTICE_CLASS = 'notice-warning';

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
			<strong><?php echo esc_html( IPAddressDetectionSettings::get_warning_heading() ); ?></strong>
		</p>
		<p>
			<?php esc_html_e( 'This page was loaded with forwarded IP address headers that your store ignored. If your site is behind a proxy, firewall, or load balancer service, every customer may share one IP address, so limits on account registrations and login links apply to all of them together.', 'easy-digital-downloads' ); ?>
		</p>
		<?php $resolver = new Resolver(); ?>
		<?php if ( $resolver->is_from_untrusted_cloudflare() ) : ?>
			<p>
				<?php echo esc_html( IPAddressDetectionSettings::get_cloudflare_advice() ); ?>
			</p>
		<?php elseif ( $resolver->is_from_unlisted_cloudflare_egress() ) : ?>
			<p>
				<?php echo esc_html( IPAddressDetectionSettings::get_cloudflare_egress_advice() ); ?>
			</p>
		<?php endif; ?>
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
	 * Shows the notice on EDD admin screens when the resolver ignored this request's forwarded headers.
	 *
	 * @since 3.7.4
	 * @return bool
	 */
	protected function _should_display() {
		if ( ! edd_is_admin_page() ) {
			return false;
		}

		$resolver = new Resolver();

		// The admin's own VPN or work network can cause this case, so it stays in Site Health only.
		return $resolver->ignores_forwarded_headers() && ! $resolver->ignores_only_client_side_addresses();
	}
}
