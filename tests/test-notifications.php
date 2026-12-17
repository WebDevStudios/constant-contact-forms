<?php
/**
 * @package ConstantContact_Tests
 * @subpackage Notifications
 * @author Pluginize
 * @since 1.0.0
 */

class ConstantContact_Notifications_Test extends WP_UnitTestCase {

	function test_class_exists() {
		$this->assertTrue( class_exists( 'ConstantContact_Notifications' ) );
	}

	function test_class_access() {
		$this->assertTrue( constant_contact()->get_notifications() instanceof ConstantContact_Notifications );
	}

	function test_exceptions_notice_returns_after_new_error() {
		$notifications = constant_contact()->get_notifications();

		constant_contact_set_has_exceptions();
		$notifications->dismiss_notification( 'exceptions' );

		$this->assertFalse( constant_contact_get_has_exceptions() );

		constant_contact_set_has_exceptions();

		$this->assertTrue( constant_contact_get_has_exceptions() );
		$this->assertFalse( $notifications->was_notification_dismissed( 'exceptions' ) );
	}

	function test_new_error_clears_previously_saved_exceptions_dismissal() {
		$notifications = constant_contact()->get_notifications();

		$notifications->save_dismissed_option( 'exceptions', true );
		constant_contact_set_has_exceptions();

		$this->assertFalse( $notifications->was_notification_dismissed( 'exceptions' ) );
	}

	function test_update_notice_is_dismissed_per_version() {
		$notifications = constant_contact()->get_notifications();
		$available     = '99.0.0';

		add_filter(
			'pre_http_request',
			function () use ( &$available ) {
				return [
					'headers'  => [],
					'body'     => wp_json_encode( [ 'version' => $available ] ),
					'response' => [ 'code' => 200, 'message' => 'OK' ],
					'cookies'  => [],
				];
			}
		);

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		set_current_screen( 'edit-ctct_forms' );
		$GLOBALS['post'] = self::factory()->post->create_and_get( [ 'post_type' => 'ctct_forms' ] );
		update_option( 'ctct_plugin_version', '2.22.4' );

		$this->assertTrue( constant_contact_maybe_show_update_available_notification() );

		$notifications->dismiss_notification( 'update_available_notice' );
		$this->assertFalse( constant_contact_maybe_show_update_available_notification() );

		$available = '99.0.1';
		$this->assertFalse( $notifications->was_notification_dismissed( 'update_available_notice' ) );
		$this->assertTrue( constant_contact_maybe_show_update_available_notification() );
	}

	function test_reconnect_notice_returns_after_new_connection_failure() {
		$notifications = constant_contact()->get_notifications();

		constant_contact_set_needs_manual_reconnect( 'true' );
		$notifications->dismiss_notification( 'account_disconnect_reconnect' );

		// Still the same outage: stay dismissed.
		constant_contact_set_needs_manual_reconnect( 'true' );
		$this->assertTrue( $notifications->was_notification_dismissed( 'account_disconnect_reconnect' ) );

		// Reconnected, then failed again.
		constant_contact_set_needs_manual_reconnect( 'false' );
		constant_contact_set_needs_manual_reconnect( 'true' );
		$this->assertFalse( $notifications->was_notification_dismissed( 'account_disconnect_reconnect' ) );
	}
}
