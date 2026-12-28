<?php
/**
 * Renders and saves the PDF receipt setting in the order receipt email editor.
 *
 * @package     EDD\Invoices\Admin
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Invoices\Admin;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\EventManagement\SubscriberInterface;

/**
 * Adds the PDF receipt setting to the order receipt email editor.
 *
 * Lite only. In Pro, EDD\Pro\Invoices\Admin\Settings renders the same setting with invoice wording.
 *
 * @since 3.7.4
 */
class Settings implements SubscriberInterface {

	/**
	 * Returns the events this subscriber listens to.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	public static function get_subscribed_events(): array {
		if ( edd_is_pro() ) {
			return array();
		}

		return static::get_editor_events();
	}

	/**
	 * Renders the PDF checkbox in the order receipt email editor.
	 *
	 * The setting is shared with Pro, so it is honored if a site upgrades.
	 *
	 * @since 3.7.4
	 * @param \EDD\Emails\Templates\EmailTemplate $email The email template.
	 * @return void
	 */
	public function render_pdf_field( $email ) {
		if ( 'order_receipt' !== $email->email_id ) {
			return;
		}

		$checkbox = new \EDD\HTML\CheckboxToggle(
			array(
				'name'    => 'edd-invoices-attach-pdf',
				'current' => (bool) edd_get_option( 'edd-invoices-attach-pdf', false ),
				'label'   => $this->get_toggle_label(),
			)
		);
		?>
		<div class="edd-form-group edd-email__pdf-receipt">
			<label for="edd-invoices-attach-pdf" class="edd-form-group__label">
				<?php echo esc_html( $this->get_field_label() ); ?>
			</label>
			<div class="edd-form-group__control">
				<?php
				$checkbox->output();
				$this->render_description();
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves the PDF receipt setting when the order receipt email is saved.
	 *
	 * Runs at priority 5 so the option is written before EDD\Admin\Emails\Manager
	 * (priority 10) performs its nonce check and redirects.
	 *
	 * @since 3.7.4
	 *
	 * @param array $data The posted form data.
	 * @return void
	 */
	public function save_pdf_setting( $data ) {
		if ( empty( $data['email_id'] ) || 'order_receipt' !== $data['email_id'] ) {
			return;
		}

		if ( empty( $data['edd_save_email_nonce'] ) || ! wp_verify_nonce( $data['edd_save_email_nonce'], 'edd_save_email' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_shop_settings' ) ) {
			return;
		}

		if ( ! empty( $data['edd-invoices-attach-pdf'] ) ) {
			edd_update_option( 'edd-invoices-attach-pdf', true );
		} else {
			edd_delete_option( 'edd-invoices-attach-pdf' );
		}
	}

	/**
	 * Gets the editor events for the PDF setting.
	 *
	 * @since 3.7.4
	 *
	 * @return array
	 */
	protected static function get_editor_events(): array {
		return array(
			'edd_email_editor_form'   => 'render_pdf_field',
			'edd_save_email_settings' => array( 'save_pdf_setting', 5 ),
		);
	}

	/**
	 * Gets the label for the setting row.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	protected function get_field_label(): string {
		return __( 'PDF Receipt', 'easy-digital-downloads' );
	}

	/**
	 * Gets the label shown beside the toggle.
	 *
	 * @since 3.7.4
	 *
	 * @return string
	 */
	protected function get_toggle_label(): string {
		return __( 'Attach a PDF receipt to the order confirmation email.', 'easy-digital-downloads' );
	}

	/**
	 * Renders the description below the toggle.
	 *
	 * @since 3.7.4
	 *
	 * @return void
	 */
	protected function render_description() {
		?>
		<p class="description">
			<?php
			printf(
				wp_kses_post(
					/* translators: 1: opening button tag, 2: closing button tag */
					__( 'Provide a professional experience with customizable invoice templates when you %1$sUpgrade to Pro%2$s.', 'easy-digital-downloads' ),
				),
				'<button class="edd-pro-upgrade button-link edd-promo-notice__trigger" data-id="pdfinvoices">',
				'</button>'
			);
			?>
		</p>
		<?php
	}
}
