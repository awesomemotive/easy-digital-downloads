<?php
/**
 * Order On Hold email tests.
 *
 * @package     EDD\Tests\Emails
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Emails;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Cron\Components\OrderOnHoldEmail;
use EDD\Cron\Schedulers\Handler as Schedulers;
use EDD\Discounts\CompletionHold;
use EDD\Emails\Registry;
use EDD\Emails\Triggers;
use EDD\Tests\Helpers\EDD_Helper_Email;
use EDD\Tests\Helpers\HeldOrders;
use EDD\Tests\PHPUnit\EDD_UnitTestCase;

/**
 * Tests the admin email sent when an order is put on hold.
 *
 * @group edd_emails
 */
class OrderOnHold extends EDD_UnitTestCase {

	use HeldOrders;

	/**
	 * The cron hook that sends the email.
	 *
	 * @var string
	 */
	const HOOK = 'edd/emails/order_on_hold';

	/**
	 * The current screen before the test changed it.
	 *
	 * @var \WP_Screen|null
	 */
	private $original_screen;

	/**
	 * The screen globals set_current_screen() changes, before the test changed them.
	 *
	 * @var array
	 */
	private $original_screen_globals = array();

	/**
	 * The current user before the test changed it.
	 *
	 * @var int
	 */
	private $original_user_id;

	/**
	 * Sets up each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->original_screen  = $GLOBALS['current_screen'] ?? null;
		$this->original_user_id = get_current_user_id();
		foreach ( array( 'typenow', 'taxnow' ) as $global ) {
			$this->original_screen_globals[ $global ] = $GLOBALS[ $global ] ?? null;
		}
		EDD_Helper_Email::install();
		EDD_Helper_Email::start_capturing_mail();
	}

	/**
	 * Tears down each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		EDD_Helper_Email::stop_capturing_mail();
		Schedulers::get_scheduler()->unschedule_all( self::HOOK );
		$GLOBALS['current_screen'] = $this->original_screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		foreach ( $this->original_screen_globals as $global => $value ) {
			$GLOBALS[ $global ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		wp_set_current_user( $this->original_user_id );

		parent::tear_down();
	}

	public function test_order_on_hold_email_is_enabled_by_default() {
		$this->assertTrue( edd_get_email( 'order_on_hold' )->is_enabled() );
	}

	public function test_order_on_hold_email_goes_to_admin_recipients() {
		$order = $this->create_held_order();

		Registry::get( 'order_on_hold', array( $order ) )->send();

		$this->assertSame(
			edd_get_email( 'order_on_hold' )->get_admin_recipient_emails( $order ),
			(array) EDD_Helper_Email::captured_mail()[0]['to']
		);
	}

	public function test_order_on_hold_email_body_includes_hold_reason() {
		$order = $this->create_held_order( CompletionHold::HOLD_REASON );

		Registry::get( 'order_on_hold', array( $order ) )->send();

		$this->assertStringContainsString(
			'This order is on hold because of: A discount had no uses left.',
			EDD_Helper_Email::captured_mail()[0]['message']
		);
	}

	public function test_order_on_hold_email_body_hides_download_links() {
		$order      = $this->create_held_order();
		$show_links = array();
		$spy        = function ( $show ) use ( &$show_links ) {
			$show_links[] = $show;

			return $show;
		};
		add_filter( 'edd_email_show_links', $spy, 999 );

		Registry::get( 'order_on_hold', array( $order ) )->send();

		$this->assertNotEmpty( $show_links );
		$this->assertNotContains( true, $show_links );
	}

	public function test_order_moved_on_hold_schedules_email() {
		$order = $this->create_held_order();

		$this->assertNotFalse( Schedulers::get_scheduler()->next_scheduled( self::HOOK, array( (int) $order->id ) ) );
	}

	public function test_admin_moving_order_on_hold_schedules_no_email() {
		wp_set_current_user( static::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-download' );

		$order = $this->create_held_order();

		$this->assertFalse( Schedulers::get_scheduler()->next_scheduled( self::HOOK, array( (int) $order->id ) ) );
	}

	public function test_disabled_email_schedules_nothing() {
		$email = edd_get_email_by( 'email_id', 'order_on_hold' );
		edd_update_email( $email->id, array( 'status' => 0 ) );

		$order = $this->create_held_order();

		$this->assertFalse( Schedulers::get_scheduler()->next_scheduled( self::HOOK, array( (int) $order->id ) ) );
	}

	public function test_order_moved_to_another_status_schedules_no_email() {
		$order = static::edd()->order->create_and_get( array( 'status' => 'pending' ) );
		edd_update_order_status( $order->id, 'complete' );

		$this->assertFalse( Schedulers::get_scheduler()->next_scheduled( self::HOOK, array( (int) $order->id ) ) );
	}

	public function test_order_moved_on_hold_twice_schedules_one_event() {
		$order = $this->create_held_order();
		edd_update_order_status( $order->id, 'pending' );
		edd_update_order_status( $order->id, 'on_hold' );

		$this->assertCount(
			1,
			Schedulers::get_scheduler()->search(
				array(
					'hook'   => self::HOOK,
					'args'   => array( (int) $order->id ),
					'status' => 'pending',
				),
				'ids'
			)
		);
	}

	public function test_request_naming_the_transition_hook_schedules_nothing() {
		$scheduled = Schedulers::get_scheduler()->search( array( 'hook' => self::HOOK ), 'ids' );

		( new Triggers() )->schedule_order_on_hold_email( array( 'edd_action' => 'transition_order_status' ) );

		$this->assertSame( $scheduled, Schedulers::get_scheduler()->search( array( 'hook' => self::HOOK ), 'ids' ) );
	}

	public function test_held_order_sends_email_when_event_runs() {
		$order = $this->create_held_order();

		( new OrderOnHoldEmail() )->send_email( $order->id );

		$this->assertCount( 1, EDD_Helper_Email::captured_mail() );
	}

	public function test_held_order_sends_email_when_cron_runs_the_event() {
		$order = $this->create_held_order();
		add_filter( 'wp_doing_cron', '__return_true' );

		do_action( self::HOOK, (int) $order->id );

		$this->assertCount( 1, EDD_Helper_Email::captured_mail() );
	}

	public function test_imported_held_order_sends_no_email_when_cron_runs_the_event() {
		$order = $this->create_held_order();
		edd_update_order_meta( $order->id, '_edd_imported', 1 );
		add_filter( 'wp_doing_cron', '__return_true' );

		do_action( self::HOOK, (int) $order->id );

		$this->assertEmpty( EDD_Helper_Email::captured_mail() );
	}

	public function test_email_disabled_after_scheduling_sends_nothing() {
		$order = $this->create_held_order();
		$email = edd_get_email_by( 'email_id', 'order_on_hold' );
		edd_update_email( $email->id, array( 'status' => 0 ) );

		( new OrderOnHoldEmail() )->send_email( $order->id );

		$this->assertEmpty( EDD_Helper_Email::captured_mail() );
	}

	public function test_order_no_longer_on_hold_sends_no_email() {
		$order = $this->create_held_order();
		edd_update_order_status( $order->id, 'complete' );

		( new OrderOnHoldEmail() )->send_email( $order->id );

		$this->assertEmpty( EDD_Helper_Email::captured_mail() );
	}

	public function test_deleted_order_sends_no_email() {
		$order = $this->create_held_order();
		edd_destroy_order( $order->id );

		( new OrderOnHoldEmail() )->send_email( $order->id );

		$this->assertEmpty( EDD_Helper_Email::captured_mail() );
	}

	public function test_dispute_email_includes_reason_written_after_status() {
		add_filter( 'edd_order_hold_reasons', array( $this, 'add_dispute_reason_label' ) );
		$order = static::edd()->order->create_and_get();
		edd_record_order_dispute( $order->id, 'dp_1', 'test_dispute_reason' );

		( new OrderOnHoldEmail() )->send_email( $order->id );

		$this->assertStringContainsString( 'This order is on hold because of: Test dispute reason.', EDD_Helper_Email::captured_mail()[0]['message'] );
	}

	public function test_dispute_on_held_order_schedules_email() {
		$order = $this->create_held_order( CompletionHold::HOLD_REASON );
		Schedulers::get_scheduler()->unschedule_all( self::HOOK );

		edd_record_order_dispute( $order->id, 'dp_1', 'fraudulent' );

		$this->assertNotFalse( Schedulers::get_scheduler()->next_scheduled( self::HOOK, array( (int) $order->id ) ) );
	}

	/**
	 * Labels the dispute reason used by the dispute test.
	 *
	 * @param array $reasons The hold reason labels.
	 * @return array
	 */
	public function add_dispute_reason_label( $reasons ) {
		$reasons['test_dispute_reason'] = 'Test dispute reason';

		return $reasons;
	}
}
