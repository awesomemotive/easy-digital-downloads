<?php

namespace EDD\Tests\Sessions;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Tests\PHPUnit\EDD_UnitTestCase;
use EDD\Sessions\Session;
use EDD\Sessions\Managers\Database;
use EDD\Database\Queries\Session as SessionQuery;

/**
 * Session storage tests.
 *
 * @group edd_sessions
 */
class Storage extends EDD_UnitTestCase {

	public function set_up() {
		parent::set_up();
	}

	public function tear_down() {
		EDD()->session->set( 'edd_cart_messages', null );

		parent::tear_down();
	}

	public function test_session_value_with_backslashes_reads_back_unchanged() {
		$session_key   = 'session-storage-backslashes';
		$session_value = $this->get_session_value_with_backslashes();

		( new Database() )->save( $session_key, $session_value, time() + HOUR_IN_SECONDS );

		$stored_session = ( new SessionQuery() )->get_item_by( 'session_key', $session_key );

		$this->assertInstanceOf( Session::class, $stored_session );
		$this->assertSame( $session_value, $stored_session->session_value );
	}

	public function test_session_value_with_backslashes_reads_back_unchanged_after_update() {
		$session_key   = 'session-storage-backslashes-update';
		$session_value = $this->get_session_value_with_backslashes();
		$session_store = new Database();

		$session_store->save( $session_key, array( 'edd_cart' => array() ), time() + HOUR_IN_SECONDS );
		$session_store->save( $session_key, $session_value, time() + HOUR_IN_SECONDS );

		$stored_session = ( new SessionQuery() )->get_item_by( 'session_key', $session_key );

		$this->assertInstanceOf( Session::class, $stored_session );
		$this->assertSame( $session_value, $stored_session->session_value );
	}

	public function test_session_value_restores_arrays() {
		$session_value = array(
			'edd_cart_messages' => array(
				'edd_cart_save_successful' => 'Cart saved successfully.',
			),
		);

		$session = new Session( array( 'session_value' => serialize( $session_value ) ) );

		$this->assertSame( $session_value, $session->session_value );
	}

	public function test_session_value_does_not_restore_classes() {
		$session = new Session(
			array(
				'session_value' => serialize( array( 'edd_cart_messages' => new \ArrayObject( array( 'message' ) ) ) ),
			)
		);

		$this->assertIsArray( $session->session_value );
		$this->assertInstanceOf( \__PHP_Incomplete_Class::class, $session->session_value['edd_cart_messages'] );
	}

	public function test_legacy_corrupted_row_reads_back_as_empty_array() {
		$session = new Session( array( 'session_value' => 'a:1:{s:1:"k";s:8:"bar\\baz";}' ) );

		$this->assertSame( array(), $session->session_value );
	}

	public function test_cart_messages_render_when_stored_as_an_array() {
		EDD()->session->set( 'edd_cart_messages', array( 'edd_cart_save_successful' => 'Cart saved successfully.' ) );

		ob_start();
		edd_display_cart_messages();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Cart saved successfully.', $output );
	}

	public function test_cart_message_markup_is_preserved() {
		EDD()->session->set(
			'edd_cart_messages',
			array( 'edd_cart_save_successful' => '<strong>Success</strong>: Cart saved. <a href="https://edd.local/checkout/">this URL</a>' )
		);

		ob_start();
		edd_display_cart_messages();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<strong>Success</strong>', $output );
		$this->assertStringContainsString( '<a href="https://edd.local/checkout/">this URL</a>', $output );
	}

	public function test_cart_message_scripts_are_stripped() {
		EDD()->session->set(
			'edd_cart_messages',
			array( 'edd_cart_save_successful' => 'Cart saved.<script>alert(1)</script>' )
		);

		ob_start();
		edd_display_cart_messages();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Cart saved.', $output );
		$this->assertStringNotContainsString( '<script>', $output );
	}

	public function test_cart_messages_skip_non_string_entries() {
		EDD()->session->set(
			'edd_cart_messages',
			array(
				'edd_cart_save_successful' => 'Cart saved successfully.',
				'malformed'                => array( 'not', 'a', 'string' ),
			)
		);

		ob_start();
		edd_display_cart_messages();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Cart saved successfully.', $output );
	}

	public function test_cart_messages_that_are_not_an_array_render_nothing() {
		$this->set_cart_messages_to_an_incomplete_object();

		ob_start();
		edd_display_cart_messages();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	public function test_cart_messages_that_are_not_an_array_are_cleared() {
		$this->set_cart_messages_to_an_incomplete_object();

		ob_start();
		edd_display_cart_messages();
		ob_end_clean();

		$this->assertNull( EDD()->session->get( 'edd_cart_messages' ) );
	}

	private function get_session_value_with_backslashes() {
		return array(
			'edd_cart' => array(
				array(
					'id'      => 1,
					'options' => array(
						'file_path' => 'C:\\files\\archive.zip',
						'note'      => 'Say \"hello\"',
					),
				),
			),
		);
	}

	private function set_cart_messages_to_an_incomplete_object() {
		EDD()->session->set( 'edd_cart_messages', array( 'placeholder' => 'placeholder' ) );
		$this->set_session_data_key(
			'edd_cart_messages',
			unserialize( serialize( (object) array( 'notice' => array( 'text' ) ) ), array( 'allowed_classes' => false ) )
		);
		$this->assertIsObject( EDD()->session->get( 'edd_cart_messages' ) );
	}

	private function set_session_data_key( $key, $value ) {
		$data_property = new \ReflectionProperty( EDD()->session, 'data' );
		$data_property->setAccessible( true );

		$data         = $data_property->getValue( EDD()->session );
		$data[ $key ] = $value;
		$data_property->setValue( EDD()->session, $data );
	}
}
