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

	/**
	 * Store WordPress's cached plugin update data, listing an update for this plugin.
	 *
	 * @param string $version Available version, or an empty string for no update.
	 */
	private function set_available_update( string $version ): void {
		$updates = new stdClass();

		$updates->last_checked = time();
		$updates->response     = [];

		if ( $version ) {
			$updates->response[ constant_contact()->get_basename() ] = (object) [
				'slug'        => 'constant-contact-forms',
				'plugin'      => constant_contact()->get_basename(),
				'new_version' => $version,
			];
		}

		set_site_transient( 'update_plugins', $updates );
	}

	/**
	 * Log in as an administrator on a Constant Contact screen, where the update notice can show.
	 */
	private function view_constant_contact_screen(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		set_current_screen( 'edit-ctct_forms' );
		$GLOBALS['post'] = self::factory()->post->create_and_get( [ 'post_type' => 'ctct_forms' ] );
		update_option( 'ctct_plugin_version', '2.22.4' );
	}

	function test_update_notice_is_dismissed_per_version() {
		$notifications = constant_contact()->get_notifications();

		$this->view_constant_contact_screen();
		$this->set_available_update( '99.0.0' );

		$this->assertTrue( constant_contact_maybe_show_update_available_notification() );

		$notifications->dismiss_notification( 'update_available_notice' );
		$this->assertFalse( constant_contact_maybe_show_update_available_notification() );

		$this->set_available_update( '99.0.1' );
		$this->assertFalse( $notifications->was_notification_dismissed( 'update_available_notice' ) );
		$this->assertTrue( constant_contact_maybe_show_update_available_notification() );
	}

	function test_update_notice_uses_wordpress_update_data() {
		$requests = 0;
		add_filter(
			'pre_http_request',
			function ( $response ) use ( &$requests ) {
				$requests++;
				return $response;
			}
		);

		$this->view_constant_contact_screen();

		// WordPress has not checked for updates, or found none.
		delete_site_transient( 'update_plugins' );
		$this->assertFalse( constant_contact_maybe_show_update_available_notification() );

		$this->set_available_update( '' );
		$this->assertFalse( constant_contact_maybe_show_update_available_notification() );

		// WordPress lists the installed version or an older one.
		$this->set_available_update( '2.22.4' );
		$this->assertFalse( constant_contact_maybe_show_update_available_notification() );

		$this->set_available_update( '99.0.0' );
		$this->assertTrue( constant_contact_maybe_show_update_available_notification() );
		$this->assertSame( '99.0.0', constant_contact_get_latest_available_version() );

		$this->assertSame( 0, $requests );
	}

	function test_list_selection_notice_is_dismissed_per_form() {
		$notifications = constant_contact()->get_notifications();
		$form_id       = self::factory()->post->create( [ 'post_type' => 'ctct_forms' ] );
		$other_form_id = self::factory()->post->create( [ 'post_type' => 'ctct_forms' ] );
		$is_shown      = function ( int $id ) {
			$_GET['post']    = (string) $id;
			$GLOBALS['post'] = get_post( $id );

			return constant_contact_maybe_show_lists_selection_notification();
		};

		constant_contact()->get_connect()->e_set( '_ctct_access_token', 'fake-token' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		set_current_screen( 'edit-ctct_forms' );

		$this->assertTrue( $is_shown( $form_id ) );
		$this->assertTrue( $notifications->dismiss_notification( 'list_selection_notice', $form_id ) );
		$this->assertFalse( $is_shown( $form_id ) );
		$this->assertTrue( $is_shown( $other_form_id ) );
		$this->assertFalse( $notifications->was_notification_dismissed( 'list_selection_notice' ) );

		// Shown again if a list is assigned and later removed.
		update_post_meta( $form_id, '_ctct_list', [ 'abc' ] );
		$this->assertFalse( $is_shown( $form_id ) );
		delete_post_meta( $form_id, '_ctct_list' );
		$this->assertTrue( $is_shown( $form_id ) );

		// Nothing to save without a form.
		$this->assertFalse( $notifications->dismiss_notification( 'list_selection_notice' ) );
		unset( $_GET['post'] );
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
