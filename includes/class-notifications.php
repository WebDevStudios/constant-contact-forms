<?php
/**
 * Notifications.
 *
 * @package ConstantContact
 * @subpackage Notifications
 * @author Constant Contact
 * @since 1.0.0
 *
 * phpcs:disable WebDevStudios.All.RequireAuthor -- Don't require author tags in docblocks.
 */

/**
 * Powers admin pages and activation message.
 *
 * @since 1.0.0
 */
class ConstantContact_Notifications {

	/**
	 * Parent plugin class.
	 *
	 * @since 1.0.0
	 * @var object
	 */
	protected object $plugin;

	/**
	 * Option name where dismissed notices are logged.
	 *
	 * @since 1.6.0
	 *
	 * @var string
	 */
	public static string $dismissed_notices_option = 'ctct_notices_dismissed';

	/**
	 * Option name where the "Leave a Review" notice is dismissed.
	 *
	 * @since 1.6.0
	 *
	 * @var string
	 */
	public static string $review_dismissed_option = 'ctct-review-dismissed';

	/**
	 * Option name for when the "Leave a Review" button has been clicked (we assume the user has left a review).
	 *
	 * @since 1.6.0
	 *
	 * @var string
	 */
	public static string $reviewed_option = 'ctct-reviewed';

	/**
	 * Option name for deleted forms, containing IDs for post and widget instances of forms.
	 *
	 * @since 1.8.0
	 *
	 * @var string
	 */
	public static string $deleted_forms = 'ctct_deleted_forms';

	/**
	 * Form meta key for a dismissed "No list selected" notice.
	 *
	 * Doesn't start with `_ctct_`, as meta with that prefix is copied when a form is duplicated.
	 *
	 * @since 2.22.4
	 * @var string
	 */
	public static string $dismissed_list_notice = '_dismissed_ctct_list_notice';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param object $plugin Parent plugin class.
	 */
	public function __construct( object $plugin ) {
		$this->plugin = $plugin;
		$this->hooks();
	}

	/**
	 * Initiate our hooks.
	 *
	 * @since 1.0.0
	 */
	public function hooks(): void {
		add_action( 'admin_notices', [ $this, 'main' ] );
		add_action( 'wp_ajax_ctct_dismiss_notice', [ $this, 'ajax_dismiss_notification' ] );
	}

	/**
	 * Get the IDs of all registered notifications.
	 *
	 * @since 2.22.4
	 *
	 * @return array Notification IDs.
	 */
	public function get_notification_ids(): array {
		$notifications = array_merge( $this->get_notifications(), $this->get_update_notifications() );

		return array_filter( array_map( static fn( $notif ) => is_array( $notif ) && isset( $notif['ID'] ) ? (string) $notif['ID'] : '', $notifications ) );
	}

	/**
	 * Dismiss a notification without redirecting.
	 *
	 * The deleted forms notice is cleared by removing its saved references rather than
	 * being marked dismissed, so that forms deleted later still raise the notice.
	 * Likewise, the exceptions notice is cleared by resetting its flag, so that the
	 * next error raises it again. The update notice is dismissed for the currently
	 * available version only, and the list selection notice for a single form only.
	 *
	 * @since 2.22.4
	 *
	 * @param string $key     ID of notification.
	 * @param int    $form_id ID of the form the notification is about. Only used by the list selection notice.
	 * @return bool Whether the dismissal was saved.
	 */
	public function dismiss_notification( string $key, int $form_id = 0 ): bool {
		if ( 'deleted_forms' === $key ) {
			delete_option( self::$deleted_forms );
			return true;
		}

		if ( 'exceptions' === $key ) {
			constant_contact_set_has_exceptions( 'false' );
			return true;
		}

		if ( 'update_available_notice' === $key ) {
			$version = constant_contact_get_latest_available_version();

			return $version && $this->save_dismissed_option( $key, $version );
		}

		if ( 'list_selection_notice' === $key ) {
			return 'ctct_forms' === get_post_type( $form_id ) && update_post_meta( $form_id, self::$dismissed_list_notice, '1' );
		}

		return $this->save_dismissed_option( $key, true );
	}

	/**
	 * AJAX handler for the core dismiss button on our admin notices.
	 *
	 * @since 2.22.4
	 *
	 * @return void
	 */
	public function ajax_dismiss_notification(): void {
		check_ajax_referer( 'ctct-user-is-dismissing', 'ctct_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$key = isset( $_POST['ctct_notice_id'] ) ? sanitize_key( wp_unslash( $_POST['ctct_notice_id'] ) ) : '';

		if ( ! $key || 'review_request' === $key || ! in_array( $key, $this->get_notification_ids(), true ) ) {
			wp_send_json_error( null, 400 );
		}

		$form_id = isset( $_POST['ctct_form_id'] ) ? absint( $_POST['ctct_form_id'] ) : 0;

		if ( 'list_selection_notice' === $key && ! current_user_can( 'edit_post', $form_id ) ) {
			wp_send_json_error( null, 403 );
		}

		$this->dismiss_notification( $key, $form_id );

		wp_send_json_success();
	}

	/**
	 * Print the script that saves dismissals made with the core dismiss button.
	 *
	 * Printed inline because notices appear on every admin screen, while the admin
	 * script bundle only loads on some of them.
	 *
	 * @since 2.22.4
	 *
	 * @return void
	 */
	public function print_dismiss_script(): void {
		$script = <<<'JS'
document.addEventListener( 'click', function( e ) {
	var button = e.target.closest( '.ctct-admin-notice .notice-dismiss' );
	if ( ! button || ! window.ajaxurl ) {
		return;
	}
	var notice = button.closest( '.ctct-admin-notice' );
	var id = ( notice.id || '' ).replace( /^ctct-admin-notice-/, '' );
	if ( ! id || 'review_request' === id || ! notice.dataset.nonce ) {
		return;
	}
	var data = new FormData();
	data.append( 'action', 'ctct_dismiss_notice' );
	data.append( 'ctct_notice_id', id );
	data.append( 'ctct_nonce', notice.dataset.nonce );
	data.append( 'ctct_form_id', new URLSearchParams( window.location.search ).get( 'post' ) || '' );
	fetch( window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' } );
} );
JS;

		wp_print_inline_script_tag( $script );
	}

	/**
	 * Get all our notifications that should fire.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_notifications(): array {

		/**
		 * Filters our notifications.
		 *
		 * @since 1.0.0
		 *
		 * @param array $value Array of notification details.
		 */
		return apply_filters(
			'constant_contact_notifications',
			[
				[
					'ID'         => 'activation',
					'callback'   => [ 'ConstantContact_Notification_Content', 'activation' ],
					'require_cb' => function() {
						return constant_contact_is_not_connected() &&
							   (
								   isset( $_GET['page'] ) &&
								   sanitize_text_field( $_GET['page'] ) ?? ''
							   ) !== 'ctct_options_settings_auth'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only used for boolean checks.
					},
				],
			]
		);
	}

	/**
	 * Get our update notifications from our update class.
	 *
	 * @since 1.0.0
	 *
	 * @return array Update notifications we should surface.
	 */
	public function get_update_notifications(): array {
		return get_option( 'ctct_update_notifications', [] );
	}

	/**
	 * Depending on if we should or shouldn't show our activation message, queue it up.
	 *
	 * @since 1.0.0
	 */
	public function main(): void {

		// If we have our query args where we're attempting to dismiss the notice
		// Get our potentically dismissed notif ID.
		$notif_id = $this->get_dismissal_id();

		if ( $notif_id ) {
			$this->save_dismissed_notification( $notif_id );
		}

		$notifications        = $this->get_notifications();
		$update_notifications = $this->get_update_notifications();

		if ( is_array( $notifications ) && is_array( $update_notifications ) ) {
			$notifications = array_merge( $notifications, $update_notifications );
		}

		foreach ( $notifications as $notif ) {
			$this->maybe_show_notification( $notif );
		}
	}

	/**
	 * Determines whether or not a specific notification should be show, and
	 * shows it it it should be shown.
	 *
	 * @since 1.0.0
	 *
	 * @param array $notif Array of notification data.
	 * @return mixed False if not shown, nothing if shown.
	 */
	public function maybe_show_notification( array $notif ): bool {

		if ( empty( $notif ) ) {
			return false;
		}

		$notif_id   = isset( $notif['ID'] ) ? esc_attr( $notif['ID'] ) : false;
		$callback   = $notif['callback'] ?? false;
		$require_cb = $notif['require_cb'] ?? false;

		// We want to show the dismiss UI by default.
		$show_dismiss = true;
		// show_dismiss should only be set to false if we explicitly pass false. Anything else should evaluate to true.
		if ( array_key_exists( 'show_dismiss', $notif ) && false === $notif['show_dismiss'] ) {
			$show_dismiss = false;
		}

		if ( ! $notif_id || ! $callback ) {
			return false;
		}

		if ( $this->was_notification_dismissed( $notif_id ) ) {
			return false;
		}

		if ( $require_cb ) {

			$requirements_passed = $this->check_requirements_callback_for_notif( $require_cb );

			if ( ! $requirements_passed ) {
				return false;
			}
		}

		if ( ! is_callable( $callback ) ) {
			return false;
		}

		$notif_content = call_user_func( $callback );

		$this->show_notice( $notif_id, $notif_content, $show_dismiss );

		return true;
	}

	/**
	 * Call and return results of executing a callback for a notificaion.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $require_cb Valid callback.
	 * @return bool Results of callback.
	 */
	public function check_requirements_callback_for_notif( $require_cb ): bool {

		if ( is_callable( $require_cb ) ) {
			return call_user_func( $require_cb );
		}

		return false;
	}

	/**
	 * Get the notice the user is attempting to dismiss.
	 *
	 * @since 1.0.0
	 *
	 * @return mixed False on failure, string of ID on success.
	 */
	public function get_dismissal_id(): string {

		// phpcs:disable WordPress.Security.NonceVerification -- OK direct-accessing of $_GET.
		if ( ! isset( $_GET['ctct-dismiss'] ) || ! isset( $_GET['ctct-dismiss-action'] ) ) {
			return false;
		}

		$dismissing_notif = sanitize_text_field( wp_unslash( $_GET['ctct-dismiss-action'] ) );
		// phpcs:enable WordPress.Security.NonceVerification

		if ( ! $dismissing_notif ) {
			return false;
		}

		return $dismissing_notif;
	}

	/**
	 * Save the fact that the user dismissed our message, and don't show again.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key ID of notification.
	 * @return bool If we updated correctly.
	 */
	public function save_dismissed_notification( string $key ): bool {
		if ( 'deleted_forms' === $key ) {
			$this->delete_dismissed_option( $key );
		}
		return $this->save_dismissed_option( $key, true );
	}

	/**
	 * Set a specific notificaion saved state to false.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key ID of notificaion.
	 * @return bool Update succeeded?
	 */
	public function delete_dismissed_notification( string $key ): bool {
		return $this->save_dismissed_option( $key, false );
	}

	/**
	 * Get all saved dismissial states.
	 *
	 * @since 1.0.0
	 *
	 * @return array States of dismissial notices.
	 */
	public function get_dismissed_options(): array {
		return get_option( self::$dismissed_notices_option, [] );
	}

	/**
	 * Save all dismissed notices.
	 *
	 * @since 1.0.0
	 *
	 * @param array $options Array of dismissial states.
	 * @return bool If updated.
	 */
	public function save_dismissed_options( array $options ): bool {
		return update_option( self::$dismissed_notices_option, $options, true );
	}

	/**
	 * Save a single dismissal notice state.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key   ID of notice.
	 * @param string $value Value to be saved to DB.
	 * @return bool If saved or not.
	 */
	public function save_dismissed_option( string $key, string $value ): bool {
		$options = $this->get_dismissed_options();

		$options[ esc_attr( $key ) ] = esc_attr( $value );

		return $this->save_dismissed_options( $options );
	}

	/**
	 * Check to see if we've already dismissed a specific notificaion.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Notification ID.
	 * @return bool If dismissed.
	 */
	public function was_notification_dismissed( string $key = '' ): bool {

		$option = $this->get_dismissed_option( $key );

		$is_true = ( ( 'true' === $option ) || ( '1' === $option ) );

		return $is_true ?: false;
	}

	/**
	 * Helper to get single option from our array of notif states.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key ID of notification state to get.
	 * @return string Value in DB.
	 */
	public function get_dismissed_option( string $key = '' ): string {

		$options = $this->get_dismissed_options();

		if ( isset( $options[ esc_attr( $key ) ] ) ) {
			return $options[ esc_attr( $key ) ];
		}

		return false;
	}

	/**
	 * Displays a fancy activation message to the user.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key          Notification key.
	 * @param string $content      Admin notice content.
	 * @param bool   $show_dismiss Show dismiss UI.
	 *
	 * @return void
	 */
	public function show_notice( string $key, string $content = '', bool $show_dismiss = true ): void {

		if ( ! $content ) {
			return;
		}

		$this->do_styles();

		if ( $show_dismiss && ! has_action( 'admin_footer', [ $this, 'print_dismiss_script' ] ) ) {
			add_action( 'admin_footer', [ $this, 'print_dismiss_script' ] );
		}

		wp_admin_notice(
			$content,
			[
				'id'                 => "ctct-admin-notice-$key",
				'type'               => 'success',
				'additional_classes' => [
					'ctct-admin-notice',
					'updated',
				],
				'attributes'         => [ 'data-nonce' => wp_create_nonce( 'ctct-user-is-dismissing' ) ],
				'dismissible'        => $show_dismiss,
				'paragraph_wrap'     => false,
			]
		);
	}

	/**
	 * Enqueue our admin notification styles.
	 *
	 * @since 1.0.0
	 */
	public function do_styles(): void {

		static $have_styles = false;

		if ( ! $have_styles ) {
			wp_enqueue_style( 'constant-contact-forms-admin' );
			$have_styles = true;
		}
	}

	/**
	 * Fully remove a saved notification option from the database.
	 *
	 * Redirect to current page with dismissal query args removal to avoid potentially re-dismissing notices unintentionally.
	 *
	 * @since  1.8.0
	 *
	 * @param  string $key Notice option key.
	 *
	 * @return void
	 */
	protected function delete_dismissed_option( string $key ): void {
		delete_option( "ctct_$key" );
		wp_safe_redirect( remove_query_arg( [ 'ctct-dismiss-action', 'ctct-dismiss' ] ) );
		exit;
	}
}

