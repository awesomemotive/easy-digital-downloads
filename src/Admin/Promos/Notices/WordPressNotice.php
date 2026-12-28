<?php
/**
 * WordPress Admin Notice
 *
 * @package     EDD\Admin\Promos\Notices
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Admin\Promos\Notices;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * A dismissible notice in standard WordPress notice markup, with its dismiss button among its actions.
 *
 * @since 3.7.4
 */
abstract class WordPressNotice extends Notice {

	/**
	 * Type of notice.
	 */
	const TYPE = 'admin-notice';

	/**
	 * The WordPress notice class, such as notice-warning or notice-info.
	 */
	const NOTICE_CLASS = 'notice-info';

	/**
	 * Displays the notice inside a standard WordPress notice.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function display() {
		?>
		<div
			id="edd-admin-notice-<?php echo esc_attr( $this->get_id() ); ?>"
			class="notice <?php echo esc_attr( static::NOTICE_CLASS ); ?> edd-notice <?php echo esc_attr( implode( ' ', $this->get_css_classes() ) ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'edd-dismiss-notice-' . $this->get_id() ) ); ?>"
			data-id="<?php echo esc_attr( $this->get_id() ); ?>"
			data-lifespan="<?php echo esc_attr( static::dismiss_duration() ); ?>"
		>
			<?php $this->_display(); ?>
		</div>
		<?php
	}

	/**
	 * Renders nothing; the dismiss button is one of the notice's actions.
	 *
	 * @since 3.7.4
	 * @return void
	 */
	public function dismiss_button() {}
}
