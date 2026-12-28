<?php

namespace EDD\Tests\Emails;

use EDD\Tests\PHPUnit\EDD_UnitTestCase;

class AdminOrderNotice extends EDD_UnitTestCase {

	/**
	 * Email ID.
	 *
	 * @var string
	 */
	private static $id = 'admin_order_notice';

	/**
	 * Registry object.
	 *
	 * @var \EDD\Emails\Templates\Registry
	 */
	private static $registry;

	/**
	 * Email object.
	 *
	 * @var \EDD\Emails\Templates\EmailTemplate
	 */
	private static $email;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		self::$registry = edd_get_email_registry();
		self::$email    = self::$registry->get_email_by_id( self::$id );
	}

	public function test_email_is_enabled() {
		$this->assertTrue( self::$email->status );
		$email = edd_get_email( self::$id );
		$this->assertTrue( $email->is_enabled() );
	}

	public function test_admin_notice_disabled() {
		$this->assertFalse( edd_admin_notices_disabled() );
	}

	public function test_email_id_is_correct() {
		$this->assertEquals( self::$id, self::$email->email_id );
	}

	public function test_email_name_is_correct() {
		$this->assertEquals( 'Admin Sale Notification', self::$email->get_name() );
	}

	public function test_email_recipient_is_correct() {
		$this->assertEquals( 'admin', self::$email->recipient );
	}

	public function test_email_context_is_correct() {
		$this->assertEquals( 'order', self::$email->context );
	}

	public function test_email_subject() {
		$this->assertEquals( 'New download purchase - Order #{payment_id}', self::$email->subject );
	}

	public function test_email_heading() {
		$this->assertEquals( 'New Sale!', self::$email->heading );
	}

	public function test_email_body_matches_default() {
		$this->assertEquals( self::$email->get_default( 'content' ), self::$email->content );
	}

	public function test_saving_email() {
		$user_id = self::factory()->user->create( array(
			'role' => 'administrator',
		) );
		wp_set_current_user( $user_id );

		$templates = new \EDD\Admin\Emails\Manager();
		$templates->save(
			array(
				'edd_save_email_nonce' => wp_create_nonce( 'edd_save_email' ),
				'email_id'             => self::$id,
				'subject'              => 'New Subject',
				'heading'              => 'New Heading',
				'content'              => 'New Body',
				'status'               => 0,
			)
		);

		$email = self::$registry->get_email_by_id( self::$id );

		$this->assertEquals( 'New Subject', $email->subject );
		$this->assertEquals( 'New Heading', $email->heading );
		$this->assertEquals( 'New Body', $email->content );
		$this->assertFalse( $email->status );
		$this->assertTrue( edd_admin_notices_disabled() );
	}

	public function test_updating_email_meta_updates_recipient() {
		edd_update_email_meta( self::$email->email->id, 'recipients', 'batman@thebatcave.co' );

		$this->assertEquals( 'batman@thebatcave.co', self::$email->get_metadata( 'recipients' ) );
	}

	public function test_edit_url() {
		$this->assertEquals( admin_url( 'edit.php?post_type=download&page=edd-emails&email=' . self::$id ), self::$email->get_edit_url() );
	}

	public function test_row_actions() {
		$row_actions = self::$email->get_row_actions();

		$this->assertArrayHasKey( 'edit', $row_actions );
	}

	public function test_default_use_customer_reply_to_meta() {
		$this->assertEquals( '', self::$email->get_metadata( 'use_customer_reply_to' ) );
		$this->assertEquals( 0, self::$email->get_default( 'use_customer_reply_to' ) );
	}

	public function test_use_customer_reply_to_setting_save() {
		$user_id = self::factory()->user->create( array(
			'role' => 'administrator',
		) );
		wp_set_current_user( $user_id );

		$templates = new \EDD\Admin\Emails\Manager();
		$templates->save(
			array(
				'edd_save_email_nonce'   => wp_create_nonce( 'edd_save_email' ),
				'email_id'               => self::$id,
				'use_customer_reply_to'  => '1',
				'subject'                => 'Test Subject',
				'heading'                => 'Test Heading',
				'content'                => 'Test Body',
			)
		);

		$email = self::$registry->get_email_by_id( self::$id );
		$this->assertEquals( '1', $email->get_metadata( 'use_customer_reply_to' ) );
	}

	public function test_use_customer_reply_to_setting_uncheck() {
		$user_id = self::factory()->user->create( array(
			'role' => 'administrator',
		) );
		wp_set_current_user( $user_id );

		edd_update_email_meta( self::$email->email->id, 'use_customer_reply_to', 1 );

		$templates = new \EDD\Admin\Emails\Manager();
		$templates->save(
			array(
				'edd_save_email_nonce' => wp_create_nonce( 'edd_save_email' ),
				'email_id'             => self::$id,
				'subject'              => 'Test Subject',
				'heading'              => 'Test Heading',
				'content'              => 'Test Body',
			)
		);

		$email = self::$registry->get_email_by_id( self::$id );
		$this->assertEquals( '', $email->get_metadata( 'use_customer_reply_to' ) );
	}

	public function test_reply_to_header_uses_customer_email_when_setting_enabled() {
		$order = parent::edd()->order->create_and_get( array( 'email' => 'customer@example.org' ) );

		edd_update_email_meta( self::$email->email->id, 'use_customer_reply_to', 1 );

		$headers = $this->get_built_headers( new \EDD\Emails\Types\AdminOrderNotice( $order ) );

		edd_delete_email_meta( self::$email->email->id, 'use_customer_reply_to' );

		$this->assertStringContainsString( "Reply-To: customer@example.org\r\n", $headers );
	}

	public function test_customer_reply_to_does_not_apply_to_later_emails() {
		$first_order  = parent::edd()->order->create_and_get( array( 'email' => 'first-customer@example.org' ) );
		$second_order = parent::edd()->order->create_and_get( array( 'email' => 'second-customer@example.org' ) );

		edd_update_email_meta( self::$email->email->id, 'use_customer_reply_to', 1 );

		$this->get_built_headers( new \EDD\Emails\Types\AdminOrderNotice( $first_order ) );
		$receipt_headers = $this->get_built_headers( new \EDD\Emails\Types\OrderReceipt( $second_order ) );

		edd_delete_email_meta( self::$email->email->id, 'use_customer_reply_to' );

		$this->assertStringContainsString( $this->get_store_reply_to_header(), $receipt_headers );
		$this->assertStringNotContainsString( 'first-customer@example.org', $receipt_headers );
	}

	public function test_customer_reply_to_is_removed_when_building_headers_throws() {
		$first_order  = parent::edd()->order->create_and_get( array( 'email' => 'first-customer@example.org' ) );
		$second_order = parent::edd()->order->create_and_get( array( 'email' => 'second-customer@example.org' ) );

		edd_update_email_meta( self::$email->email->id, 'use_customer_reply_to', 1 );

		$throw_on_headers = static function () {
			throw new \RuntimeException( 'Header filter failed.' );
		};
		add_filter( 'edd_email_headers_array', $throw_on_headers, 20 );
		try {
			$this->get_built_headers( new \EDD\Emails\Types\AdminOrderNotice( $first_order ) );
			$this->fail( 'Building the notice headers should have thrown.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Header filter failed.', $e->getMessage() );
		} finally {
			remove_filter( 'edd_email_headers_array', $throw_on_headers, 20 );
		}

		$receipt_headers = $this->get_built_headers( new \EDD\Emails\Types\OrderReceipt( $second_order ) );

		edd_delete_email_meta( self::$email->email->id, 'use_customer_reply_to' );

		$this->assertStringNotContainsString( 'first-customer@example.org', $receipt_headers );
	}

	public function test_reply_to_header_uses_store_email_when_setting_disabled() {
		$order = parent::edd()->order->create_and_get( array( 'email' => 'customer@example.org' ) );

		$headers = $this->get_built_headers( new \EDD\Emails\Types\AdminOrderNotice( $order ) );

		$this->assertStringContainsString( $this->get_store_reply_to_header(), $headers );
	}

	public function test_reply_to_header_uses_store_email_when_order_has_no_email() {
		$order = parent::edd()->order->create_and_get( array( 'email' => 'customer@example.org' ) );
		edd_update_order( $order->id, array( 'email' => '' ) );
		$order = edd_get_order( $order->id );

		edd_update_email_meta( self::$email->email->id, 'use_customer_reply_to', 1 );

		$headers = $this->get_built_headers( new \EDD\Emails\Types\AdminOrderNotice( $order ) );

		edd_delete_email_meta( self::$email->email->id, 'use_customer_reply_to' );

		$this->assertStringContainsString( $this->get_store_reply_to_header(), $headers );
	}

	public function test_reply_to_header_uses_store_email_without_order() {
		edd_update_email_meta( self::$email->email->id, 'use_customer_reply_to', 1 );

		$headers = $this->get_built_headers( new \EDD\Emails\Types\AdminOrderNotice( false ) );

		edd_delete_email_meta( self::$email->email->id, 'use_customer_reply_to' );

		$this->assertStringContainsString( $this->get_store_reply_to_header(), $headers );
	}

	/**
	 * Builds an email's headers and returns them.
	 *
	 * @param \EDD\Emails\Types\Email $email The email to build headers for.
	 * @return string
	 */
	private function get_built_headers( $email ) {
		$reflection = new \ReflectionClass( $email );

		$set_headers = $reflection->getMethod( 'set_headers' );
		$set_headers->setAccessible( true );
		$set_headers->invoke( $email );

		$headers = $reflection->getProperty( 'headers' );
		$headers->setAccessible( true );

		return $headers->getValue( $email );
	}

	/**
	 * Gets the Reply-To header line every email carries by default.
	 *
	 * @return string
	 */
	private function get_store_reply_to_header() {
		$store_from_address = ( new \EDD\Emails\Base() )->get_from_address();

		return "Reply-To: {$store_from_address}\r\n";
	}
}
