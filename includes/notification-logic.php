<?php
/**
 * Notifications logic.
 *
 * @package    ConstantContact
 * @subpackage NotificationsLogic
 * @author     Constant Contact
 * @since      2.10.0
 *
 * phpcs:disable WebDevStudios.All.RequireAuthor -- Don't require author tag in docblocks.
 */


/**
 * Maybe display the review request notification in the Constant Contact areas.
 * @return bool
 * @since 1.2.2
 */
function constant_contact_maybe_display_review_notification(): bool {

	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	if ( ! constant_contact()->is_constant_contact() ) {
		return false;
	}

	if ( 'true' === get_option( ConstantContact_Notifications::$reviewed_option, 'false' ) ) {
		return false;
	}

	$activated_time = get_option( Constant_Contact::$activated_date_option );

	if ( ! $activated_time || time() < strtotime( '+14 days', $activated_time ) ) {
		return false;
	}

	$dismissed = get_option( ConstantContact_Notifications::$review_dismissed_option, [] );

	if ( isset( $dismissed['count'] ) && '1' === $dismissed['count'] ) {
		$fourteen_days = strtotime( '-14 days' );

		if ( isset( $dismissed['time'] ) && $dismissed['time'] < $fourteen_days ) {
			return true;
		}

		return false;
	}

	if ( isset( $dismissed['count'] ) && '2' === $dismissed['count'] ) {
		$thirty_days = strtotime( '-30 days' );
		if ( isset( $dismissed['time'] ) && $dismissed['time'] < $thirty_days
		) {
			return true;
		}

		return false;
	}

	if ( isset( $dismissed['count'] ) && '3' === $dismissed['count'] ) {
		$thirty_days = strtotime( '-14 days' );
		if ( isset( $dismissed['time'] ) && $dismissed['time'] < $thirty_days
		) {
			return true;
		}

		return false;
	}

	if ( isset( $dismissed['count'] ) && '4' === $dismissed['count'] ) {
		$thirty_days = strtotime( '-30 days' );
		if ( isset( $dismissed['time'] ) && $dismissed['time'] < $thirty_days
		) {
			return true;
		}

		return false;
	}

	if ( isset( $dismissed['count'] ) && '5' === $dismissed['count'] ) {
		return false;
	}

	$processed = absint( get_option( 'ctct-processed-forms' ) );
	if ( $processed >= 10 && $processed < 100 ) {
		return false;
	}

	return true;
}

/**
 * Handles the notice of if we have exceptions existing.
 *
 * @since 1.6.0
 *
 * @return bool
 */
function constant_contact_maybe_display_exceptions_notice(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	$maybe_has_error = get_option( 'ctct_exceptions_exist' );

	return ( 'true' === $maybe_has_error );
}

/**
 * Determine whether to display the deleted forms notice in admin.
 *
 * @since 1.8.0
 *
 * @return bool Whether to display the deleted forms notice.
 */
function constant_contact_maybe_display_deleted_forms_notice(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	return ! empty( constant_contact_prune_deleted_form_references() );
}

/**
 * Maybe set exception notice for admin notification.
 *
 * @param Exception $e
 *
 * @since 1.13.0
 */
function constant_contact_forms_maybe_set_exception_notice( $e = '' ) {

	if ( ! empty( $e ) ) {
		// Do not notify if the exception code is 400 or the message contains "Bad Request".
		if (
			( 400 === $e->getCode() ) ||
			( false !== stripos( $e->getMessage(), 'Bad Request' ) )
		) {
			return;
		}

		// Do not notify if the exception code is 503 or the message contains "Service Unavailable".
		if (
			( 503 === $e->getCode() ) ||
			( false !== stripos( $e->getMessage(), 'Service Unavailable' ) )
		) {
			return;
		}
	}

	constant_contact_set_has_exceptions();
}

/**
 * Maybe show notification about API v3 changes.
 *
 * @since 1.14.0
 *
 * @return bool
 */
function constant_contact_maybe_display_api3_upgrade_notice(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	$current_version = get_option( 'ctct_plugin_version' );

	return version_compare( $current_version, '2.0.0', '<' );
}

/**
 * Maybe show notification about newly implemented API v3 changes.
 *
 * @since 2.0.0
 *
 * @return bool
 */
function constant_contact_maybe_display_api3_upgraded_notice(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	$current_version = get_option( 'ctct_plugin_version' );
	$migrated        = get_option( 'ctct_api_v2_v3_migrated' );

	return (
		version_compare($current_version, '2.0.1', '<' ) ||
		(
			empty( $migrated ) ||
			'1' !== $migrated
		)
	);
}

/**
 * Maybe show notification for need to manually disconnect/reconnect account.
 * @return bool
 * @since 2.2.0
 */
function constant_contact_maybe_display_disconnect_reconnect_notice(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	return constant_contact_get_needs_manual_reconnect();
}

/**
 * Get the plugin update version that WordPress has found.
 *
 * Reads the update data WordPress caches from its own update checks, so the notice
 * matches what the WordPress updates screen lists and no request is made on page load.
 *
 * @since 2.22.4
 * @since NEXT Reads WordPress's cached update data instead of requesting WordPress.org on every call.
 *
 * @return string Version number, or empty string if WordPress has not found an update.
 */
function constant_contact_get_latest_available_version(): string {
	$updates = get_site_transient( 'update_plugins' );
	$plugin  = constant_contact()->get_basename();

	if ( ! is_object( $updates ) || empty( $updates->response[ $plugin ] ) ) {
		return '';
	}

	$update = (array) $updates->response[ $plugin ];

	return (string) ( $update['new_version'] ?? '' );
}

/**
 * Maybe show notification about an available plugin update.
 *
 * @since 2.22.4 Stays hidden for a version the user dismissed, until a newer one is available.
 *
 * @return bool
 */
function constant_contact_maybe_show_update_available_notification(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	if ( ! constant_contact()->is_constant_contact() ) {
		return false;
	}

	$version         = constant_contact_get_latest_available_version();
	$current_version = get_option( 'ctct_plugin_version' );

	// Already up to date, or WordPress has not found an update.
	if ( ! $version || ! version_compare( $current_version, $version, '<' ) ) {
		return false;
	}

	$dismissed_version = constant_contact()->get_notifications()->get_dismissed_option( 'update_available_notice' );

	return ! $dismissed_version || version_compare( $dismissed_version, $version, '<' );
}

/**
 * Maybe display our list notes notification.
 * @return bool
 * @since 2.10.0
 */
function constant_contact_maybe_show_list_notes_notification(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	if ( ! constant_contact()->is_constant_contact() ) {
		return false;
	}

	// Technically already checked for in is_constant_contact() but re-checking for just
	// this screen should also limit it to JUST our lists list.
	$screen = get_current_screen();
	if ( is_null( $screen ) || 'edit-ctct_lists' !== $screen->id ) {
		return false;
	}

	return true;
}

/**
 * Maybe display our list selection reminder.
 *
 * @since 2.15.0
 * @since 2.22.4 Stays hidden for a form it was dismissed on, until a list is assigned and removed again.
 *
 * @throws Exception
 *
 * @return bool
 */
function constant_contact_maybe_show_lists_selection_notification(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	if ( ! constant_contact()->is_constant_contact() ) {
		return false;
	}

	if ( ! constant_contact()->get_api()->is_connected() ) {
		return false;
	}

	if ( empty( $_GET ) ) {
		return false;
	}

	if ( isset( $_GET['post'] ) && is_numeric( $_GET['post'] ) ) {
		$type = get_post_type( $_GET['post'] );

		if ( 'ctct_forms' !== $type ) {
			return false;
		}

		$form_id     = absint( $_GET['post'] );
		$thepostmeta = get_post_meta( $form_id );
		$dismissed   = ! empty( $thepostmeta[ ConstantContact_Notifications::$dismissed_list_notice ] );

		if ( ! empty( $thepostmeta['_ctct_list'] ) ) {
			// Resolved, so show the notice again if the list is removed later.
			if ( $dismissed ) {
				delete_post_meta( $form_id, ConstantContact_Notifications::$dismissed_list_notice );
			}

			return false;
		}

		return ! $dismissed;
	}

	return false;
}
