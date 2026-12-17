<?php
/**
 * Helper Functions for end-users to leverage when building themes or plugins.
 *
 * @package ConstantContact
 * @author Constant Contact
 * @since 1.0.0
 *
 * phpcs:disable WebDevStudios.All.RequireAuthor -- Don't require author tag in docblocks.
 */

use ConstantContact\ConstantContactForms\Monolog\Formatter\LineFormatter;
use ConstantContact\ConstantContactForms\Monolog\Logger;
use ConstantContact\ConstantContactForms\Monolog\Handler\StreamHandler;

/**
 * Checks to see if a user is connected to Constant Contact or not.
 *
 * @since 1.0.0
 *
 * @throws Exception
 *
 * @return boolean Whether or not they are connected.
 */
function constant_contact_is_connected(): bool {
	return constant_contact()->get_api()->is_connected();
}

/**
 * Checks to see if a user is not connected to Constant Contact or not.
 *
 * @since 1.0.0
 *
 * @throws Exception
 *
 * @return boolean Whether or not they are NOT connected.
 */
function constant_contact_is_not_connected(): bool {
	return ! constant_contact()->get_api()->is_connected();
}

/**
 * Get a form's markup without using a shortcode.
 *
 * @since 1.0.0
 *
 * @param int  $form_id Form post ID to grab.
 * @param bool $show_title If true, show the title.
 * @return string HTML markup
 */
function constant_contact_get_form( $form_id, bool $show_title = false ): string {
	return constant_contact()->get_display_shortcode()->get_form( $form_id, $show_title );
}

/**
 * Get a form and display it without using a shortcode.
 *
 * @since 1.0.0
 *
 * @param int  $form_id Form post ID to grab.
 * @param bool $show_title If true, show the title.
 */
function constant_contact_display_form( int $form_id, bool $show_title = false ): void {
	constant_contact()->get_display_shortcode()->display_form( $form_id, $show_title );
}

/**
 * Get an array of forms.
 *
 * @since 1.0.0
 *
 * @return array WP_Query results of forms.
 */
function constant_contact_get_forms(): array {
	return constant_contact()->get_cpts()->get_forms( false, true );
}

/**
 * Render a shortcode for display, not for parsing.
 *
 * @since 1.2.0
 *
 * @param string $form_id Form ID to provide in the output.
 * @return string Non-parsed shortcode.
 */
function constant_contact_display_shortcode( $form_id ): string {
	return sprintf( '[ctct form="%s"]', $form_id );
}

/**
 * Handle the ajax for the review admin notice.
 *
 * @since 1.2.2
 *
 * @return void
 */
function constant_contact_review_ajax_handler(): void {

	if ( ! wp_verify_nonce( $_REQUEST['ctct_nonce'], 'ctct-user-is-dismissing' ) ) {
		wp_send_json_error( [ 'nonce-result' => 'failed' ] );
		exit();
	}

	$review_action = 'nothing processed';

	//  phpcs:disable WordPress.Security.NonceVerification -- OK accessing of $_REQUEST.
	if ( isset( $_REQUEST['ctct_review_action'] ) ) {
		$action = strtolower( sanitize_text_field( $_REQUEST['ctct_review_action'] ) );
		// phpcs:enable WordPress.Security.NonceVerification

		switch ( $action ) {
			case 'dismissed':
				$dismissed         = get_option( ConstantContact_Notifications::$review_dismissed_option, [] );
				$dismissed['time'] = time();
				if ( empty( $dismissed['count'] ) ) {
					$dismissed['count'] = '1';
				} elseif ( isset( $dismissed['count'] ) && '4' === $dismissed['count'] ) {
					$dismissed['count'] = '5';
				} elseif ( isset( $dismissed['count'] ) && '3' === $dismissed['count'] ) {
					$dismissed['count'] = '4';
				} elseif ( isset( $dismissed['count'] ) && '2' === $dismissed['count'] ) {
					$dismissed['count'] = '3';
				} else {
					$dismissed['count'] = '2';
				}
				update_option( ConstantContact_Notifications::$review_dismissed_option, $dismissed );

				$review_action = 'processed dismiss success';
				break;

			case 'reviewed':
				update_option( ConstantContact_Notifications::$reviewed_option, 'true' );

				$review_action = 'processed reviewed success';
				break;
		}
	}

	wp_send_json_success( [ 'review-action' => $review_action ] );
	exit();
}
add_action( 'wp_ajax_constant_contact_review_ajax_handler', 'constant_contact_review_ajax_handler' );

/**
 * Perform custom form processing.
 *
 * @author Rebekah Van Epps <rebekah.vanepps@webdevstudios.com>
 * @since  1.9.0
 *
 * @throws Exception
 *
 * @return mixed Results of form processing, false if no processing performed.
 */
function constant_contact_process_form_custom(): mixed {
	$ctct_id = filter_input( INPUT_POST, 'ctct-id', FILTER_VALIDATE_INT );

	if ( false === $ctct_id ) {
		return false;
	}

	if ( ! constant_contact_has_redirect_uri( $ctct_id ) ) {
		return false;
	}

	return constant_contact()->get_process_form()->process_form();
}
add_action( 'wp_head', 'constant_contact_process_form_custom' );

/**
 * Check if any published Constant Contact forms exist.
 *
 * @author Rebekah Van Epps <rebekah.vanepps@webdevstudios.com>
 * @since  1.9.0
 *
 * @return bool Whether published forms exist.
 */
function constant_contact_has_forms(): bool {
	$args  = [
		'post_type'      => 'ctct_forms',
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	];
	$forms = new WP_Query( $args );

	return $forms->have_posts();
}

/**
 * Whether or not there is a redirect URI meta value set for a form.
 *
 * @since 1.3.0
 *
 * @param int $form_id Form ID to check.
 * @return bool
 */
function constant_contact_has_redirect_uri( $form_id = 0 ): bool {
	$maybe_redirect_uri = get_post_meta( $form_id, '_ctct_redirect_uri', true );

	return constant_contact_is_valid_url( $maybe_redirect_uri );
}

/**
 * Check if a string is a valid URL.
 *
 * @since 1.5.0
 *
 * @param string $url The string URL to validate.
 * @return bool Whether or not the provided value is a valid URL.
 */
function constant_contact_is_valid_url( $url = '' ): bool {
	return ( ! empty( $url ) && filter_var( $url, FILTER_VALIDATE_URL ) );
}

/**
 * Compare timestamps for rendered time vs current time.
 *
 * @since 1.3.2
 *
 * @param bool  $maybe_spam Whether or not an entry has been determined as spam.
 * @param array $data       Submitted form data.
 * @return bool
 */
function constant_contact_check_timestamps( bool $maybe_spam, array $data ): bool {
	$current    = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
	$difference = $current - $data['ctct_time'];
	if ( $difference <= 5 ) {
		return true;
	}
	return $maybe_spam;
}
add_filter( 'constant_contact_maybe_spam', 'constant_contact_check_timestamps', 10, 2 );

/**
 * Clean and correctly protocol an given URL.
 *
 * @since 1.3.6
 *
 * @param string $url URL to tidy.
 * @return string
 */
function constant_contact_clean_url( string $url = '' ): string {
	if ( ! is_string( $url ) ) {
		return $url;
	}

	/* @todo Consideration: non-ssl based external websites. Just cause the user's site may be SSL, doesn't mean redirect url will for sure be. Perhaps add check for home_url as part of consideration. */
	$clean_url = esc_url( $url );
	if ( is_ssl() && 'http' === wp_parse_url( $clean_url, PHP_URL_SCHEME ) ) {
		$clean_url = str_replace( 'http', 'https', $clean_url );
	}
	return $clean_url;
}

/**
 * Checks if we have our new debugging option enabled.
 *
 * @since 1.3.7
 *
 * @return bool
 */
function constant_contact_debugging_enabled(): bool {
	$debugging_enabled = constant_contact_get_option( '_ctct_logging', '' );

	if ( apply_filters( 'constant_contact_force_logging', false ) ) {
		$debugging_enabled = 'on';
	}
	return (
		( defined( 'CONSTANT_CONTACT_DEBUG_MAIL' ) && CONSTANT_CONTACT_DEBUG_MAIL ) ||
		'on' === $debugging_enabled
	);
}

/**
 * Potentially add an item to our custom error log.
 *
 * @since 1.3.7
 *
 * @throws Exception Exception.
 *
 * @param string       $log_name   Component that the log item is for.
 * @param string       $error      The error to log.
 * @param mixed|string $extra_data Any extra data to add to the log.
 * @return void
 */
function constant_contact_maybe_log_it( string $log_name, string $error, mixed $extra_data = '' ): void {
	if ( ! constant_contact_debugging_enabled() ) {
		return;
	}

	$logging_file = constant_contact()->logger_location;

	// Create logging file and directory if they don't exist.
	constant_contact()->get_logging()->initialize_logging();

	if ( ! is_writable( $logging_file ) ) {
		return;
	}

	$logger    = new Logger( $log_name );
	$formatter = new LineFormatter( null, 'Y-n-d, H:i' );
	$stream    = new StreamHandler( $logging_file );
	$stream->setFormatter( $formatter );
	$logger->pushHandler( $stream );
	$extra = [];

	if ( $extra_data ) {
		$extra = [ 'Extra information', [ $extra_data ] ];
	}

	$error = constant_contact()->get_logging()->mask_api_key( $error );

	$logger->info( $error, $extra );
}

/**
 * Check spam through Akismet.
 * It will build Akismet query string and call Akismet API.
 * Akismet response return 'true' for spam submission.
 *
 * Akismet integration props to GiveWP. We appreciate the initial work.
 *
 * @since 1.4.0
 *
 * @param bool  $is_spam Current status of the submission.
 * @param array $data    Array of submission data.
 * @return bool
 */
function constant_contact_akismet( bool $is_spam, array $data ): bool {

	if ( $is_spam ) {
		return $is_spam;
	}

	$email = false;
	$fname = '';
	$lname = '';
	$name  = '';
	foreach ( $data as $key => $value ) {
		if ( str_starts_with( $key, 'email' ) ) {
			$email = $value;
		}
		if ( str_starts_with( $key, 'first_name' ) ) {
			$fname = $value;
		}
		if ( str_starts_with( $key, 'last_name' ) ) {
			$lname = $value;
		}
	}

	if ( $fname ) {
		$name = $fname;
	}
	if ( $lname ) {
		$name .= ' ' . $lname;
	}

	if ( ! constant_contact_check_akismet_key() ) {
		return $is_spam;
	}

	$args = [];

	$args['comment_author']       = $name;
	$args['comment_author_email'] = $email;
	$args['blog']                 = get_option( 'home' );
	$args['blog_lang']            = get_locale();
	$args['blog_charset']         = get_option( 'blog_charset' );
	$args['user_ip']              = $_SERVER['REMOTE_ADDR'] ?? '';
	$args['user_agent']           = $_SERVER['HTTP_USER_AGENT'] ?? '';
	$args['referrer']             = $_SERVER['HTTP_REFERER'] ?? '';
	$args['comment_type']         = 'contact-form';

	// Only forward request metadata useful for spam classification. Never forward
	// credentials, cookies, or other secret-bearing server values.
	$allowed = [
		'REMOTE_ADDR',
		'REQUEST_METHOD',
		'REQUEST_URI',
		'SERVER_PROTOCOL',
		'HTTP_ACCEPT',
		'HTTP_ACCEPT_CHARSET',
		'HTTP_ACCEPT_ENCODING',
		'HTTP_ACCEPT_LANGUAGE',
		'HTTP_CACHE_CONTROL',
		'HTTP_CLIENT_IP',
		'HTTP_CONNECTION',
		'HTTP_HOST',
		'HTTP_ORIGIN',
		'HTTP_PRAGMA',
		'HTTP_REFERER',
		'HTTP_USER_AGENT',
		'HTTP_VIA',
		'HTTP_X_FORWARDED_FOR',
		'HTTP_X_REAL_IP',
	];

	foreach ( $allowed as $key ) {
		if ( isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ) {
			$args[ $key ] = $_SERVER[ $key ];
		}
	}

	return constant_contact_akismet_spam_check( $args );
}
add_filter( 'constant_contact_maybe_spam', 'constant_contact_akismet', 10, 2 );

/**
 * Check Akismet API Key.
 *
 * @since 1.4.0
 *
 * @return bool
 */
function constant_contact_check_akismet_key(): bool {
	if ( is_callable( [ 'Akismet', 'get_api_key' ] ) ) { // Akismet v3.0.
		return (bool) Akismet::get_api_key();
	}

	if ( function_exists( 'akismet_get_key' ) ) {
		return (bool) akismet_get_key();
	}

	return false;
}

/**
 * Detect spam through Akismet Comment API.
 *
 * @since 1.4.0
 *
 * @param array $args Array of arguments.
 * @return bool
 */
function constant_contact_akismet_spam_check( array $args ): bool {
	global $akismet_api_host, $akismet_api_port;

	$spam         = false;
	$query_string = http_build_query( $args );

	if ( is_callable( [ 'Akismet', 'http_post' ] ) ) { // Akismet v3.0.
		$response = Akismet::http_post( $query_string, 'comment-check' );
	} else {
		$response = akismet_http_post(
			$query_string,
			$akismet_api_host,
			'/1.1/comment-check',
			$akismet_api_port
		);
	}

	// It's spam if response status is true.
	if ( 'true' === $response[1] ) {
		$spam = true;
	}

	return $spam;
}

/**
 * Check whether or not emails should be disabled.
 *
 * @since 1.4.0
 *
 * @param int $form_id Current form ID being submitted to.
 *
 * @return bool
 */
function constant_contact_emails_disabled( $form_id = 0 ): bool {

	$disabled = false;

	$form_disabled = get_post_meta( $form_id, '_ctct_disable_emails_for_form', true );
	if ( 'on' === $form_disabled ) {
		$disabled = true;
	}

	$global_form_disabled = constant_contact_get_option( '_ctct_disable_email_notifications', '' );
	if ( 'on' === $global_form_disabled ) {
		$disabled = true;
	}

	/**
	 * Filters whether or not emails should be disabled.
	 *
	 * @since 1.4.0
	 *
	 * @param bool $disabled Whether or not emails are disabled.
	 * @param int  $form_id  Form ID being submitted to.
	 */
	return (bool) apply_filters( 'constant_contact_emails_disabled', $disabled, $form_id );
}

/**
 * Get a list of font sizes to use in a dropdown menu for user customization.
 *
 * @since 1.4.0
 *
 * @return array The font sizes to use in a dropdown.
 */
function constant_contact_get_font_dropdown_sizes(): array {
	return [
		'12px' => '12 pixels',
		'13px' => '13 pixels',
		'14px' => '14 pixels',
		'15px' => '15 pixels',
		'16px' => '16 pixels',
		'17px' => '17 pixels',
		'18px' => '18 pixels',
		'19px' => '19 pixels',
		'20px' => '20 pixels',
	];
}

/**
 * Restrict a form title heading level to h1-h6.
 *
 * The value is used as an HTML tag name, where escaping functions can't make arbitrary input safe.
 *
 * @since 2.22.4
 *
 * @param mixed $heading_level Heading level to check. Untyped, as tampered requests can contain an array.
 * @return string Valid heading tag name. Default 'h3'.
 */
function constant_contact_sanitize_heading_level( $heading_level ): string {
	$allowed = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ];

	return in_array( $heading_level, $allowed, true ) ? $heading_level : 'h3';
}

/**
 * Restrict a list of address fields to the ones the plugin supports.
 *
 * The values are used in HTML attributes and field names when a form is displayed.
 *
 * @since 2.22.4
 *
 * @param mixed $fields Address fields to check. Untyped, as tampered requests can contain anything.
 * @return array Supported address fields, in their original order.
 */
function constant_contact_sanitize_address_fields( $fields ): array {
	if ( ! is_array( $fields ) ) {
		return [];
	}

	$allowed = [ 'country', 'street', 'city', 'state', 'zip' ];

	return array_values( array_filter( $fields, static fn( $field ) => in_array( $field, $allowed, true ) ) );
}

/**
 * Retrieve a CSS customization setting for a given form.
 *
 * Provide the post meta key or global setting key to retrieve.
 *
 * @since 1.4.0
 *
 * @param int    $form_id           Form ID to fetch data for.
 * @param string $customization_key Key to fetch value for.
 * @return string.
 */
function constant_contact_get_css_customization( int $form_id, string $customization_key = '' ): string {

	$form_css = get_post_meta( $form_id );

	if ( is_array( $form_css ) && array_key_exists( $customization_key, $form_css ) ) {
		if ( ! empty( $form_css[ $customization_key ][0] ) ) {
			return $form_css[ $customization_key ][0];
		}
	}

	$global_setting = constant_contact_get_option( $customization_key );

	return ! empty( $global_setting ) ? $global_setting : '';
}

/**
 * Set if we have an exception to deal with.
 *
 * @since 1.6.0
 * @since 2.22.4 Clears any permanently saved dismissal of the exceptions notice when an exception occurs.
 *
 * @param string $status Status value to set.
 */
function constant_contact_set_has_exceptions( string $status = 'true' ): void {
	// Releases before 2.11.0 saved dismissals of this notice permanently, which would hide every later error.
	if ( 'true' === $status ) {
		$notifications = constant_contact()->get_notifications();

		if ( $notifications->was_notification_dismissed( 'exceptions' ) ) {
			$notifications->delete_dismissed_notification( 'exceptions' );
		}
	}

	update_option( 'ctct_exceptions_exist', $status );
}

/**
 * Check whether or not we have an exception to handle.
 *
 * @since 2.10.0
 *
 * @return bool
 */
function constant_contact_get_has_exceptions(): bool {
	// force string true to be the only way to return true
	return 'true' === get_option( 'ctct_exceptions_exist', 'false' );
}


/**
 * Set if we need to manually reconnect.
 *
 * @param string $status Status value to set.
 *
 * @since 2.10.0
 * @since 2.22.4 Resets a previous dismissal of the reconnect notice when a reconnect is newly needed.
 */
function constant_contact_set_needs_manual_reconnect( string $status = 'true' ): void {
	// Only when newly needed, so a dismissal still holds for the rest of the current outage.
	if ( 'true' === $status && ! constant_contact_get_needs_manual_reconnect() ) {
		constant_contact()->get_notifications()->delete_dismissed_notification( 'account_disconnect_reconnect' );
	}

	update_option( 'ctct_maybe_needs_reconnected', $status );
}

/**
 * Whether or not we need to manually reconnect.
 *
 * @since 2.10.0
 *
 * @return bool
 */
function constant_contact_get_needs_manual_reconnect(): bool {
	// force string true to be the only way to return true
	return 'true' === get_option( 'ctct_maybe_needs_reconnected', 'false' );
}

/**
 * Contactenate passed in log location and line number.
 *
 * Line number may not be 100% accurate, depending on how data is combined.
 * Will be close to actual location in cases of multiple log calls in same function.
 *
 * @since 1.7.0
 *
 * @param string $location Location of the log data being added.
 * @param string $line     Line approximation of where the error originates.
 * @return string
 */
function constant_contact_location_and_line( string $location = '', string $line = '' ): string {
	return sprintf(
		'%s:%s ',
		$location,
		$line
	);
}

/**
 * Check whether content embeds a form, by shortcode or by the single form block.
 *
 * Blocks nested inside other blocks (columns, groups, and so on) are included.
 *
 * @since 2.22.4
 *
 * @param  string $content Post or widget content.
 * @param  int    $form_id Form ID.
 * @return bool            Whether the content references the form.
 */
function constant_contact_content_has_form( string $content, int $form_id ): bool {
	if ( $form_id <= 0 || '' === $content ) {
		return false;
	}

	if ( str_contains( $content, '[ctct' ) && preg_match_all( '/' . get_shortcode_regex( [ 'ctct' ] ) . '/', $content, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $shortcode ) {
			$atts = shortcode_parse_atts( $shortcode[3] );
			if ( is_array( $atts ) && isset( $atts['form'] ) && absint( $atts['form'] ) === $form_id ) {
				return true;
			}
		}
	}

	if ( has_block( 'constant-contact/single-contact-form', $content ) ) {
		$blocks = parse_blocks( $content );
		while ( $blocks ) {
			$block = array_shift( $blocks );
			if (
				'constant-contact/single-contact-form' === $block['blockName'] &&
				isset( $block['attrs']['selectedForm'] ) &&
				absint( $block['attrs']['selectedForm'] ) === $form_id
			) {
				return true;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				array_push( $blocks, ...$block['innerBlocks'] );
			}
		}
	}

	return false;
}

/**
 * Get posts containing specified form ID.
 *
 * Covers shortcodes and the single form block in any post type, including
 * synced patterns and block theme templates.
 *
 * @since 1.8.0
 * @since 2.22.4 Also matches the single form block.
 *
 * @param  int $form_id Form ID.
 * @return array        Array of posts containing the form ID.
 */
function constant_contact_get_posts_by_form( $form_id ): array {
	global $wpdb;

	$form_id = absint( $form_id );

	// The LIKE clauses narrow the candidates; constant_contact_content_has_form() confirms each match.
	$shortcode_like      = $wpdb->esc_like( '[ctct' );
	$post_id_like_single = $wpdb->esc_like( "form='{$form_id}'" );
	$post_id_like_double = $wpdb->esc_like( "form=\"{$form_id}\"" );
	$block_like          = $wpdb->esc_like( '<!-- wp:constant-contact/single-contact-form ' );
	$block_attr_string   = $wpdb->esc_like( "\"selectedForm\":\"{$form_id}\"" );
	$block_attr_number   = $wpdb->esc_like( "\"selectedForm\":{$form_id}" );
	$posts               = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts} WHERE (`post_content` LIKE %s OR `post_content` LIKE %s OR `post_content` LIKE %s OR `post_content` LIKE %s) AND `post_status` = %s ORDER BY post_type ASC",
			"%{$shortcode_like}%{$post_id_like_single}%",
			"%{$shortcode_like}%{$post_id_like_double}%",
			"%{$block_like}%{$block_attr_string}%",
			"%{$block_like}%{$block_attr_number}%",
			'publish'
		),
		ARRAY_A
	);

	$posts = array_values(
		array_filter(
			$posts,
			static fn( $post ) => constant_contact_content_has_form( (string) $post['post_content'], $form_id )
		)
	);

	array_walk(
		$posts,
		function( &$value, $key ) {
			$post_type_object = get_post_type_object( $value['post_type'] );
			$value            = [
				'type'  => 'post',
				'url'   => get_edit_post_link( $value['ID'] ),
				'label' => $post_type_object ? $post_type_object->labels->singular_name : $value['post_type'],
				'id'    => $value['ID'],
			];
		}
	);

	return $posts;
}

/**
 * Get links and info on widgets containing specified form ID.
 *
 * @since  1.8.0
 * @since 2.22.4 Also checks block widgets, for the single form block and shortcodes.
 *
 * @param  int $form_id Form ID.
 * @return array        Array of widgets containing the form ID.
 */
function constant_contact_get_widgets_by_form( $form_id ): array {
	$return  = [];
	$form_id = absint( $form_id );

	foreach ( [ 'ctct_form', 'text', 'block' ] as $widget_type ) {
		$data      = [
			'form_id' => $form_id,
			'type'    => $widget_type,
		];
		$instances = get_option( "widget_{$widget_type}", [] );
		$widgets   = array_filter(
			is_array( $instances ) ? $instances : [],
			function( $value ) use ( $data ) {
				if ( ! is_array( $value ) ) {
					return false;
				}
				if ( 'ctct_form' === $data['type'] ) {
					// We get this primarily from classic widgets as opposed to widget blocks.
					if ( array_key_exists( 'ctct_form_id', $value ) ) {
						return absint( $value['ctct_form_id'] ) === $data['form_id'];
					}
				} elseif ( 'text' === $data['type'] ) {
					return isset( $value['text'] ) && constant_contact_content_has_form( (string) $value['text'], $data['form_id'] );
				} elseif ( 'block' === $data['type'] ) {
					return isset( $value['content'] ) && constant_contact_content_has_form( (string) $value['content'], $data['form_id'] );
				}
				return false;
			}
		);
		array_walk( $widgets, 'constant_contact_walk_widget_references', $widget_type );
		$return = array_merge( $return, $widgets );
	}

	return $return;
}

/**
 * Walker callback for widget references of deleted forms.
 *
 * @author Rebekah Van Epps <rebekah.vanepps@webdevstudios.com>
 * @since  1.8.0
 *
 * @param  array  $value Array of current widget settings.
 * @param  string $key   Current widget key.
 * @param  string $type  Type of widget.
 */
function constant_contact_walk_widget_references( array &$value, $key, $type ) {
	global $wp_registered_sidebars, $wp_registered_widgets;

	$widget_id = "{$type}-{$key}";
	$sidebars  = array_keys(
		array_filter(
			get_option( 'sidebars_widgets', [] ),
			function( $sidebar ) use ( $widget_id ) {
				return is_array( $sidebar ) && in_array( $widget_id, $sidebar, true );
			}
		)
	);
	$value     = [
		'type'    => 'widget',
		'widget'  => $type,
		'url'     => admin_url( 'widgets.php' ),
		'name'    => $wp_registered_widgets[ $widget_id ]['name'] ?? $type,
		'title'   => ( 'ctct_form' === $type ? $value['ctct_title'] ?? '' : $value['title'] ?? '' ),
		'sidebar' => $wp_registered_sidebars[ (string) array_shift( $sidebars ) ]['name'] ?? '',
	];
}

/**
 * Check for affected posts and widgets for the newly trashed form post type.
 *
 * @since 1.8.0
 *
 * @param int $form_id Form ID being trashed.
 * @return void
 */
function constant_contact_check_for_affected_forms_on_trash( $form_id ): void {
	$option             = get_option( ConstantContact_Notifications::$deleted_forms, [] );
	$option[ $form_id ] = array_filter(
		array_merge(
			constant_contact_get_posts_by_form( $form_id ),
			constant_contact_get_widgets_by_form( $form_id )
		)
	);

	if ( empty( $option[ $form_id ] ) ) {
		return;
	}

	update_option( ConstantContact_Notifications::$deleted_forms, $option );
}
add_action( 'trash_ctct_forms', 'constant_contact_check_for_affected_forms_on_trash' );

/**
 * Remove saved references to deleted form if restored from trash.
 *
 * @since  1.8.0
 *
 * @param  int $post_id Post ID being restored.
 * @return void
 */
function constant_contact_remove_form_references_on_restore( $post_id ): void {
	if ( 'ctct_forms' !== get_post_type( $post_id ) ) {
		return;
	}

	$option = get_option( ConstantContact_Notifications::$deleted_forms, [] );

	unset( $option[ $post_id ] );

	update_option( ConstantContact_Notifications::$deleted_forms, $option );
}
add_action( 'untrashed_post', 'constant_contact_remove_form_references_on_restore' );

/**
 * Re-check saved references to deleted forms and drop those no longer present.
 *
 * References are saved when a form is trashed. Posts and widgets can later be edited,
 * trashed, or deleted, so the saved list is refreshed before it is shown.
 *
 * @since 2.22.4
 *
 * @return array Current references, keyed by deleted form ID.
 */
function constant_contact_prune_deleted_form_references(): array {
	$option = get_option( ConstantContact_Notifications::$deleted_forms, [] );

	if ( empty( $option ) || ! is_array( $option ) ) {
		return [];
	}

	$current = [];

	foreach ( array_keys( $option ) as $form_id ) {
		$references = array_filter(
			array_merge(
				constant_contact_get_posts_by_form( absint( $form_id ) ),
				constant_contact_get_widgets_by_form( absint( $form_id ) )
			)
		);

		if ( ! empty( $references ) ) {
			$current[ $form_id ] = $references;
		}
	}

	if ( empty( $current ) ) {
		delete_option( ConstantContact_Notifications::$deleted_forms );
	} elseif ( $current !== $option ) {
		update_option( ConstantContact_Notifications::$deleted_forms, $current );
	}

	return $current;
}

/**
 * Return an array of countries.
 *
 * US and UK listed first and second, the rest are alphabetical.
 *
 * @since 2.3.0
 *
 * @return array
 */
function constant_contact_countries_array(): array {
	return [
		esc_html__( 'United States', 'constant-contact-forms' ), esc_html__( 'Canada', 'constant-contact-forms' ), esc_html__( 'Afghanistan', 'constant-contact-forms' ), esc_html__( 'Albania', 'constant-contact-forms' ), esc_html__( 'Algeria', 'constant-contact-forms' ), esc_html__( 'Andorra', 'constant-contact-forms' ), esc_html__( 'Angola', 'constant-contact-forms' ), esc_html__( 'Antigua and Barbuda', 'constant-contact-forms' ), esc_html__( 'Argentina', 'constant-contact-forms' ), esc_html__( 'Armenia', 'constant-contact-forms' ), esc_html__( 'Australia', 'constant-contact-forms' ), esc_html__( 'Austria', 'constant-contact-forms' ), esc_html__( 'Azerbaijan', 'constant-contact-forms' ), esc_html__( 'The Bahamas', 'constant-contact-forms' ), esc_html__( 'Bahrain', 'constant-contact-forms' ), esc_html__( 'Bangladesh', 'constant-contact-forms' ), esc_html__( 'Barbados', 'constant-contact-forms' ), esc_html__( 'Belarus', 'constant-contact-forms' ), esc_html__( 'Belgium', 'constant-contact-forms' ), esc_html__( 'Belize', 'constant-contact-forms' ), esc_html__( 'Benin', 'constant-contact-forms' ), esc_html__( 'Bhutan', 'constant-contact-forms' ), esc_html__( 'Bolivia', 'constant-contact-forms' ), esc_html__( 'Bosnia and Herzegovina', 'constant-contact-forms' ), esc_html__( 'Botswana', 'constant-contact-forms' ), esc_html__( 'Brazil', 'constant-contact-forms' ), esc_html__( 'Brunei', 'constant-contact-forms' ), esc_html__( 'Bulgaria', 'constant-contact-forms' ), esc_html__( 'Burkina Faso', 'constant-contact-forms' ), esc_html__( 'Burundi', 'constant-contact-forms' ), esc_html__( 'Cabo Verde', 'constant-contact-forms' ), esc_html__( 'Cambodia', 'constant-contact-forms' ), esc_html__( 'Cameroon', 'constant-contact-forms' ), esc_html__( 'Central African Republic', 'constant-contact-forms' ), esc_html__( 'Chad', 'constant-contact-forms' ), esc_html__( 'Chile', 'constant-contact-forms' ), esc_html__( 'China', 'constant-contact-forms' ), esc_html__( 'Colombia', 'constant-contact-forms' ), esc_html__( 'Comoros', 'constant-contact-forms' ), esc_html__( 'Congo, Democratic Republic of the', 'constant-contact-forms' ), esc_html__( 'Congo, Republic of the', 'constant-contact-forms' ), esc_html__( 'Costa Rica', 'constant-contact-forms' ), esc_html__( 'Côte d’Ivoire', 'constant-contact-forms' ), esc_html__( 'Croatia', 'constant-contact-forms' ), esc_html__( 'Cuba', 'constant-contact-forms' ), esc_html__( 'Cyprus', 'constant-contact-forms' ), esc_html__( 'Czech Republic', 'constant-contact-forms' ), esc_html__( 'Denmark', 'constant-contact-forms' ), esc_html__( 'Djibouti', 'constant-contact-forms' ), esc_html__( 'Dominica', 'constant-contact-forms' ), esc_html__( 'Dominican Republic', 'constant-contact-forms' ), esc_html__( 'East Timor (Timor-Leste)', 'constant-contact-forms' ), esc_html__( 'Ecuador', 'constant-contact-forms' ), esc_html__( 'Egypt', 'constant-contact-forms' ), esc_html__( 'El Salvador', 'constant-contact-forms' ), esc_html__( 'Equatorial Guinea', 'constant-contact-forms' ), esc_html__( 'Eritrea', 'constant-contact-forms' ), esc_html__( 'Estonia', 'constant-contact-forms' ), esc_html__( 'Eswatini', 'constant-contact-forms' ), esc_html__( 'Ethiopia', 'constant-contact-forms' ), esc_html__( 'Fiji', 'constant-contact-forms' ), esc_html__( 'Finland', 'constant-contact-forms' ), esc_html__( 'France', 'constant-contact-forms' ), esc_html__( 'Gabon', 'constant-contact-forms' ), esc_html__( 'The Gambia', 'constant-contact-forms' ), esc_html__( 'Georgia', 'constant-contact-forms' ), esc_html__( 'Germany', 'constant-contact-forms' ), esc_html__( 'Ghana', 'constant-contact-forms' ), esc_html__( 'Greece', 'constant-contact-forms' ), esc_html__( 'Grenada', 'constant-contact-forms' ), esc_html__( 'Guatemala', 'constant-contact-forms' ), esc_html__( 'Guinea', 'constant-contact-forms' ), esc_html__( 'Guinea-Bissau', 'constant-contact-forms' ), esc_html__( 'Guyana', 'constant-contact-forms' ), esc_html__( 'Haiti', 'constant-contact-forms' ), esc_html__( 'Honduras', 'constant-contact-forms' ), esc_html__( 'Hungary', 'constant-contact-forms' ), esc_html__( 'Iceland', 'constant-contact-forms' ), esc_html__( 'India', 'constant-contact-forms' ), esc_html__( 'Indonesia', 'constant-contact-forms' ), esc_html__( 'Iran', 'constant-contact-forms' ), esc_html__( 'Iraq', 'constant-contact-forms' ), esc_html__( 'Ireland', 'constant-contact-forms' ), esc_html__( 'Israel', 'constant-contact-forms' ), esc_html__( 'Italy', 'constant-contact-forms' ), esc_html__( 'Jamaica', 'constant-contact-forms' ), esc_html__( 'Japan', 'constant-contact-forms' ), esc_html__( 'Jordan', 'constant-contact-forms' ), esc_html__( 'Kazakhstan', 'constant-contact-forms' ), esc_html__( 'Kenya', 'constant-contact-forms' ), esc_html__( 'Kiribati', 'constant-contact-forms' ), esc_html__( 'Korea, North', 'constant-contact-forms' ), esc_html__( 'Korea, South', 'constant-contact-forms' ), esc_html__( 'Kosovo', 'constant-contact-forms' ), esc_html__( 'Kuwait', 'constant-contact-forms' ), esc_html__( 'Kyrgyzstan', 'constant-contact-forms' ), esc_html__( 'Laos', 'constant-contact-forms' ), esc_html__( 'Latvia', 'constant-contact-forms' ), esc_html__( 'Lebanon', 'constant-contact-forms' ), esc_html__( 'Lesotho', 'constant-contact-forms' ), esc_html__( 'Liberia', 'constant-contact-forms' ), esc_html__( 'Libya', 'constant-contact-forms' ), esc_html__( 'Liechtenstein', 'constant-contact-forms' ), esc_html__( 'Lithuania', 'constant-contact-forms' ), esc_html__( 'Luxembourg', 'constant-contact-forms' ), esc_html__( 'Madagascar', 'constant-contact-forms' ), esc_html__( 'Malawi', 'constant-contact-forms' ), esc_html__( 'Malaysia', 'constant-contact-forms' ), esc_html__( 'Maldives', 'constant-contact-forms' ), esc_html__( 'Mali', 'constant-contact-forms' ), esc_html__( 'Malta', 'constant-contact-forms' ), esc_html__( 'Marshall Islands', 'constant-contact-forms' ), esc_html__( 'Mauritania', 'constant-contact-forms' ), esc_html__( 'Mauritius', 'constant-contact-forms' ), esc_html__( 'Mexico', 'constant-contact-forms' ), esc_html__( 'Micronesia, Federated States of', 'constant-contact-forms' ), esc_html__( 'Moldova', 'constant-contact-forms' ), esc_html__( 'Monaco', 'constant-contact-forms' ), esc_html__( 'Mongolia', 'constant-contact-forms' ), esc_html__( 'Montenegro', 'constant-contact-forms' ), esc_html__( 'Morocco', 'constant-contact-forms' ), esc_html__( 'Mozambique', 'constant-contact-forms' ), esc_html__( 'Myanmar (Burma)', 'constant-contact-forms' ), esc_html__( 'Namibia', 'constant-contact-forms' ), esc_html__( 'Nauru', 'constant-contact-forms' ), esc_html__( 'Nepal', 'constant-contact-forms' ), esc_html__( 'Netherlands', 'constant-contact-forms' ), esc_html__( 'New Zealand', 'constant-contact-forms' ), esc_html__( 'Nicaragua', 'constant-contact-forms' ), esc_html__( 'Niger', 'constant-contact-forms' ), esc_html__( 'Nigeria', 'constant-contact-forms' ), esc_html__( 'North Macedonia', 'constant-contact-forms' ), esc_html__( 'Norway', 'constant-contact-forms' ), esc_html__( 'Oman', 'constant-contact-forms' ), esc_html__( 'Pakistan', 'constant-contact-forms' ), esc_html__( 'Palau', 'constant-contact-forms' ), esc_html__( 'Panama', 'constant-contact-forms' ), esc_html__( 'Papua New Guinea', 'constant-contact-forms' ), esc_html__( 'Paraguay', 'constant-contact-forms' ), esc_html__( 'Peru', 'constant-contact-forms' ), esc_html__( 'Philippines', 'constant-contact-forms' ), esc_html__( 'Poland', 'constant-contact-forms' ), esc_html__( 'Portugal', 'constant-contact-forms' ), esc_html__( 'Qatar', 'constant-contact-forms' ), esc_html__( 'Romania', 'constant-contact-forms' ), esc_html__( 'Russia', 'constant-contact-forms' ), esc_html__( 'Rwanda', 'constant-contact-forms' ), esc_html__( 'Saint Kitts and Nevis', 'constant-contact-forms' ), esc_html__( 'Saint Lucia', 'constant-contact-forms' ), esc_html__( 'Saint Vincent and the Grenadines', 'constant-contact-forms' ), esc_html__( 'Samoa', 'constant-contact-forms' ), esc_html__( 'San Marino', 'constant-contact-forms' ), esc_html__( 'Sao Tome and Principe', 'constant-contact-forms' ), esc_html__( 'Saudi Arabia', 'constant-contact-forms' ), esc_html__( 'Senegal', 'constant-contact-forms' ), esc_html__( 'Serbia', 'constant-contact-forms' ), esc_html__( 'Seychelles', 'constant-contact-forms' ), esc_html__( 'Sierra Leone', 'constant-contact-forms' ), esc_html__( 'Singapore', 'constant-contact-forms' ), esc_html__( 'Slovakia', 'constant-contact-forms' ), esc_html__( 'Slovenia', 'constant-contact-forms' ), esc_html__( 'Solomon Islands', 'constant-contact-forms' ), esc_html__( 'Somalia', 'constant-contact-forms' ), esc_html__( 'South Africa', 'constant-contact-forms' ), esc_html__( 'Spain', 'constant-contact-forms' ), esc_html__( 'Sri Lanka', 'constant-contact-forms' ), esc_html__( 'Sudan', 'constant-contact-forms' ), esc_html__( 'Sudan, South', 'constant-contact-forms' ), esc_html__( 'Suriname', 'constant-contact-forms' ), esc_html__( 'Sweden', 'constant-contact-forms' ), esc_html__( 'Switzerland', 'constant-contact-forms' ), esc_html__( 'Syria', 'constant-contact-forms' ), esc_html__( 'Taiwan', 'constant-contact-forms' ), esc_html__( 'Tajikistan', 'constant-contact-forms' ), esc_html__( 'Tanzania', 'constant-contact-forms' ), esc_html__( 'Thailand', 'constant-contact-forms' ), esc_html__( 'Togo', 'constant-contact-forms' ), esc_html__( 'Tonga', 'constant-contact-forms' ), esc_html__( 'Trinidad and Tobago', 'constant-contact-forms' ), esc_html__( 'Tunisia', 'constant-contact-forms' ), esc_html__( 'Turkey', 'constant-contact-forms' ), esc_html__( 'Turkmenistan', 'constant-contact-forms' ), esc_html__( 'Tuvalu', 'constant-contact-forms' ), esc_html__( 'Uganda', 'constant-contact-forms' ), esc_html__( 'Ukraine', 'constant-contact-forms' ), esc_html__( 'United Arab Emirates', 'constant-contact-forms' ), esc_html__( 'United Kingdom', 'constant-contact-forms' ), esc_html__( 'Uruguay', 'constant-contact-forms' ), esc_html__( 'Uzbekistan', 'constant-contact-forms' ), esc_html__( 'Vanuatu', 'constant-contact-forms' ), esc_html__( 'Vatican City', 'constant-contact-forms' ), esc_html__( 'Venezuela', 'constant-contact-forms' ), esc_html__( 'Vietnam', 'constant-contact-forms' ), esc_html__( 'Yemen', 'constant-contact-forms' ), esc_html__( 'Zambia', 'constant-contact-forms' ), esc_html__( 'Zimbabwe', 'constant-contact-forms' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- This is REALLY long list. Keeping it condensed.
	];
}

/**
 * CMB2 callback function to hide the "Disable email" setting if not connected.
 *
 * @since 2.11.0
 *
 * @throws Exception
 *
 * @return bool
 */
function constant_contact_should_hide_disable_admin_email(): bool {
	$show = true;

	/**
	 * We're not connected, don't allow.
	 */
	if ( empty( constant_contact()->get_api()->is_connected() ) ) {
		$show = false;
	}

	/**
	 * We were connected at some point, show after all.
	 */
	if ( constant_contact_get_needs_manual_reconnect() ) {
		$show = true;
	}

	return $show;
}

/**
 * Touch of CSS that needs to be added regardless of place in WP admin.
 *
 * @since 2.14.0
 */
function constant_contact_global_admin_css(): void {
	if ( ! constant_contact_get_needs_manual_reconnect() ) {
		return;
	}
?>
	<style>
		.dashicons.ctct-menu-icon {
			margin: 0 5px;
		}
	</style>
<?php
}
add_action( 'admin_head', 'constant_contact_global_admin_css' );

/**
 * Get the order in which a date format is in.
 *
 * Not used yet as of 2.15.0
 *
 * @since 2.15.0
 *
 * @param string $format Date format string.
 *
 * @return array
 */
function constant_contact_get_date_field_order( string $format = '' ): array {
	if ( empty( $format ) ) {
		$format = get_option( 'date_format' );
	}
	$order  = [];
	$length = strlen( $format );

	for ( $i = 0; $i < $length; $i ++ ) {
		$char = $format[ $i ];

		// Check if it's a year character and we haven't added year yet
		$isYear       = in_array( $char, [ 'Y', 'y' ] );
		$yearNotAdded = ! in_array( 'year', $order );
		if ( $isYear && $yearNotAdded ) {
			$order[] = 'year';
		}

		// Check if it's a month character and we haven't added month yet
		$isMonth       = in_array( $char, [ 'm', 'n', 'M', 'F' ] );
		$monthNotAdded = ! in_array( 'month', $order );
		if ( $isMonth && $monthNotAdded ) {
			$order[] = 'month';
		}

		// Check if it's a day character and we haven't added day yet
		$isDay       = in_array( $char, [ 'd', 'j' ] );
		$dayNotAdded = ! in_array( 'day', $order );
		if ( $isDay && $dayNotAdded ) {
			$order[] = 'day';
		}
	}

	return $order;
}

/**
 * Return an array of timestamps for issued, current, and expected expiration time for current access token.
 *
 * @since 2.21.0
 *
 * @return array|null
 * @throws Exception
 */
function constant_contact_get_issued_expired_access_token_times() {
	$token_timestamp = get_option( 'ctct_access_token_timestamp', '' );
	if ( empty( $token_timestamp ) ) {
		return null;
	}
	$date = date( 'Y-m-d, H:i', $token_timestamp );
	$obj  = new DateTime( $date );
	$obj->modify( '+1 day' );

	return [
		'issued'  => $date,
		'current' => date( 'Y-m-d, H:i', time() ),
		'expires' => $obj->format( 'Y-m-d, H:i' ),
	];
};

/**
 * Make a test API request to a general endpoint.
 *
 * Meant to just verify access tokens are still valid.
 *
 * @since 2.22.0
 *
 * @return bool
 */
function constant_contact_test_api_ajax_handler(): bool {

	if ( ! current_user_can( 'manage_options' ) ) {
		exit();
	}

	if ( ! wp_verify_nonce( $_REQUEST['ctct-test-connection-nonce'], 'ctct-test-connection' ) ) {
		wp_send_json_error( [ 'nonce-result' => 'failed' ] );
		exit();
	}

	$is_connected = constant_contact()->get_api()->cc()->test_connection();
	$is_connected ?
		wp_send_json_success( [ 'is_connected' => 'Connection successful' ], 200 ) :
		wp_send_json_error( [ 'is_connected' => 'Connection failed' ], 200 );
	exit();
}
add_action( 'wp_ajax_constant_contact_test_api_ajax_handler', 'constant_contact_test_api_ajax_handler' );

/**
 * Determine whether an email address is valid enough to submit to Constant Contact.
 *
 * WordPress' is_email() and sanitize_email() both accept local parts that the
 * Constant Contact API rejects (consecutive dots, leading/trailing dots), and
 * the browser's native type="email" validation accepts dotless domains. Pairing
 * is_email() with PHP's FILTER_VALIDATE_EMAIL covers both gaps.
 *
 * @since 2.22.4
 *
 * @param mixed $email Email address to check.
 * @return bool
 */
function constant_contact_is_valid_email( $email ): bool {
	$is_valid = is_string( $email )
		&& '' !== $email
		&& sanitize_email( $email ) === $email
		&& false !== is_email( $email )
		&& false !== filter_var( $email, FILTER_VALIDATE_EMAIL );

	/**
	 * Filters whether a submitted email address is considered valid.
	 *
	 * @since 2.22.4
	 *
	 * @param bool  $is_valid Whether the email address is valid.
	 * @param mixed $email    Email address being checked.
	 */
	return (bool) apply_filters( 'constant_contact_is_valid_email', $is_valid, $email );
}
