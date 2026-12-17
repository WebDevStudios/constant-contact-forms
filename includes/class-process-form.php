<?php
/**
 * Process form.
 *
 * @package ConstantContact
 * @subpackage ProcessForm
 * @author Constant Contact
 * @since 1.0.0
 *
 * phpcs:disable WebDevStudios.All.RequireAuthor -- Don't require author tag in docblocks.
 */

use ConstantContact\ConstantContactForms\ReCaptcha\ReCaptcha;
use ConstantContact\ConstantContactForms\ReCaptcha\RequestMethod\CurlPost;

/**
 * Powers our form processing, validation, and value cleanup.
 *
 * @since 1.0.0
 */
class ConstantContact_Process_Form {

	/**
	 * Parent plugin class.
	 *
	 * @since 1.0.0
	 * @var object
	 */
	protected $plugin;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param object $plugin Parent plugin class.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
		$this->hooks();
	}

	/**
	 * Do the hooks.
	 *
	 * @since 1.0.0
	 */
	public function hooks() {
		add_action( 'wp_ajax_ctct_process_form', [ $this, 'process_form_ajax_wrapper' ] );
		add_action( 'wp_ajax_nopriv_ctct_process_form', [ $this, 'process_form_ajax_wrapper' ] );
	}

	/**
	 * A wrapper to process our form via AJAX.
	 *
	 * @since 1.0.0
	 *
	 * @return void|array Return array of error data if error encountered, void otherwise.
	 */
	public function process_form_ajax_wrapper() {

		// See if we're passed in data.
		// We set to ignore this from PHPCS, as our nonce is handled elsewhere.
		if ( isset( $_POST['data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing

			// Form data comes over serialzied, so break it apart.
			// We set to ignore this from PHPCS, as our nonce is handled elsewhere.
			$data = explode( '&', $_POST['data'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

			$json_data = [];

			if ( is_array( $data ) ) {
				foreach ( $data as $field ) {

					// Decode characters in field string.
					// Used to recover array field values.
					$field = urldecode( $field );

					// @codingStandardsIgnoreStart
					// Our data looks like this:
					// Array (
					// [0] => email___5d94668ce0670de4192bbcdd94d8ef71=email_address
					// [1] => custom___22d42a056afeffb8d99b2474693afa98=text
					// @codingStandardsIgnoreEnd
					// so we want to break it apart to get the key and the value
					// we pass 2 into explode() to limit it to only two return values
					// in case there is an = in the actual form value
					$exp_fields = explode( '=', $field, 2 );

					if ( isset( $exp_fields[0] ) && $exp_fields[0] ) {
						if ( str_contains( $exp_fields[0], 'email__' ) ) {
							// Keep the raw value; get_field_errors() flags invalid addresses so the visitor sees a field error
							// instead of the email being silently blanked.
							$value = $exp_fields[1] ?? '';
						} else {
							$value = isset( $exp_fields[1] ) ? urldecode( $exp_fields[1] ) : '';
						}
						$field_key = $exp_fields[0];

						if ( stristr( $field_key, '[]' ) ) {
							$field_key = explode( '[]', $field_key );
							$field_key = $field_key[0];

							$json_data[ esc_attr( $field_key ) ][] = sanitize_text_field( $value );

							continue;
						}

						$json_data[ esc_attr( $field_key ) ] = sanitize_text_field( $value );
					}
				}
			}

			$response = $this->process_form( $json_data, true );

			if ( isset( $response['values'] ) ) {
				unset( $response['values'] );
			}

			$status        = false;
			$default_error = esc_html__( 'There was an error sending your form.', 'constant-contact-forms' );

			if ( isset( $response['status'] ) && $response['status'] ) {
				$status = $response['status'];
			}

			switch ( $status ) {

				case 'success':
					$form_id = (int) $json_data['ctct-id'];

					/* This deprecated filter is documented in includes/class-process-form.php */
					$message = apply_filters_deprecated( 'ctct_process_form_success', [ __( 'Your information has been submitted.', 'constant-contact-forms' ), $form_id ], '1.9.0', 'constant_contact_process_form_success' );

					/** This filter is documented in includes/class-process-form.php */
					$message = esc_html( apply_filters( 'constant_contact_process_form_success', $message, $form_id ) );
					break;

				case 'error':
					$message = $default_error;
					break;

				case 'named_error':
					$message = isset( $response['error'] ) ? $response['error'] : $default_error;
					break;

				// These must be sent as JSON: returning from a wp_ajax_* callback discards the value and
				// admin-ajax.php responds with "0".
				case 'req_error':
					wp_send_json(
						[
							'status'  => 'error',
							'message' => esc_html__( 'We had trouble processing your submission. Please review your entries and try again.', 'constant-contact-forms' ),
							'errors'  => is_array( $response['errors'] ?? null ) ? $response['errors'] : [],
							// Always empty: submitted values are stripped above and the AJAX form keeps its own entries.
							'values'  => [],
						]
					);
					break;
				case 'api_error':
					wp_send_json(
						[
							'status'  => 'error',
							'message' => ! empty( $response['message'] ) ? esc_html( $response['message'] ) : $default_error,
							'values'  => [],
						]
					);
					break;

				default:
					$message = $default_error;
					break;
			}

			wp_send_json(
				[
					'status'  => $status,
					'message' => $message,
				]
			);

			wp_die();
		}
	}

	/**
	 * Process submitted form data.
	 *
	 * @author Brad Parbs <bradparbs@webdevstudios.com>
	 * @since 1.0.0
	 *
	 * @throws Exception Throws Exception if encountered while attempting to process form.
	 *
	 * @param array $data    Form data.
	 * @param bool  $is_ajax Whether or not processing via AJAX.
	 * @return mixed
	 */
	public function process_form( $data = [], $is_ajax = false ) {

		if ( empty( $data ) ) {

			if ( empty( $_POST ) ) { //phpcs:ignore WordPress.Security.NonceVerification.Missing -- We sanitze data later on in processes. This returns early.
				return;
			}

			// WordPress adds slashes to $_POST. Remove them, or values such as o'brien@example.com and O'Brien keep a backslash.
			$data = wp_unslash( $_POST ); // @codingStandardsIgnoreLine
		}

		if ( ! $is_ajax ) {
			if ( ! isset( $data['ctct-submitted'] ) ) {
				return;
			}
		}

		if ( ! isset( $data['ctct-id'] ) ) {
			return [
				'status' => 'named_error',
				'error'  => esc_html__( 'No Constant Contact Forms form ID provided', 'constant-contact-forms' ),
			];
		}

		if ( ! isset( $data['ctct-verify'] ) ) {
			return [
				'status' => 'named_error',
				'error'  => esc_html__( 'No form verify value provided', 'constant-contact-forms' ),
			];
		}

		// Honeypot. Should be empty to proceed.
		if ( ! empty( $data['ctct_usage_field'] ) ) {
			return [
				'status' => 'named_error',
				'error'  => $this->get_spam_message( $data['ctct-id'] ),
			];
		}

		if ( ! $this->has_all_required_fields( $data['ctct-id'], $data ) ) {
			return [
				'status' => 'named_error',
				'error'  => esc_html__( 'Please properly fill out all required fields', 'constant-contact-forms' ),
			];
		}

		$spam_error_response = [
			'status' => 'named_error',
			'error'  => $this->get_spam_message( $data['ctct-id'] ),
		];

		$captcha_sevice        = new ConstantContact_CaptchaService();
		$maybe_disable_captcha = 'on' === get_post_meta( $data['ctct-id'], '_ctct_disable_recaptcha', true ); // Note: This option applies to whichever captcha sevice is enabled, despite the option name referencing reCAPTCHA.

		if ( isset( $data['g-recaptcha-response'] ) && 'recaptcha' === $captcha_sevice->get_selected_captcha_service() ) {
			$method = null;
			if ( ! ini_get( 'allow_url_fopen' ) ) {
				$method = new CurlPost();
			}
			$ctctrecaptcha = new ConstantContact_reCAPTCHA();
			$ctctrecaptcha->set_recaptcha_keys();
			$keys = $ctctrecaptcha->get_recaptcha_keys();
			$ctctrecaptcha->set_recaptcha_class( new ReCaptcha( $keys['secret_key'], $method ) );

			// Note: The following line will cause the test key to fail as it expects the host to be testkey.google.com.
			// This line can be commented out for testing purposes.
			// @See https://developers.google.com/recaptcha/docs/faq#id-like-to-run-automated-tests-with-recaptcha.-what-should-i-do
			$ctctrecaptcha->recaptcha->setExpectedHostname( wp_parse_url( home_url(), PHP_URL_HOST ) );
			if ( 'v3' === $ctctrecaptcha->get_recaptcha_version() ) {

				/**
				 * Filters the default float value for the score threshold.
				 *
				 * This value should be between 0.0 and 1.0.
				 *
				 * @deprecated 1.9.0 Deprecated in favor of properly-prefixed hookname.
				 *
				 * @since 1.7.0
				 *
				 * @param float  $value Threshold to require for submission approval.
				 * @param string $value The ID of the form that was submitted.
				 */
				$threshold = apply_filters_deprecated( 'ctct_recaptcha_threshold', [ 0.5, $data['ctct-id'] ], '1.9.0', 'constant_contact_recaptcha_threshold' );

				/**
				 * Filters the default float value for the score threshold.
				 *
				 * This value should be between 0.0 and 1.0.
				 *
				 * @author Rebekah Van Epps <rebekah.vanepp@webdevstudios.com>
				 * @since  1.9.0
				 *
				 * @param  float  $value Required threshold value.
				 * @param  string $value Form ID.
				 */
				$threshold = (float) apply_filters( 'constant_contact_recaptcha_threshold', $threshold, $data['ctct-id'] );

				$ctctrecaptcha->recaptcha->setScoreThreshold( $threshold );
				$ctctrecaptcha->recaptcha->setExpectedAction( 'constantcontactsubmit' );
			}
			$resp = $ctctrecaptcha->recaptcha->verify( $data['g-recaptcha-response'], $_SERVER['REMOTE_ADDR'] );

			if ( ! $resp->isSuccess() ) {
				constant_contact_maybe_log_it( 'reCAPTCHA', 'Failed to verify with Google reCAPTCHA', [ $resp->getErrorCodes() ] );
				return [
					'status' => 'named_error',
					'error'  => esc_html__( 'Failed reCAPTCHA check', 'constant-contact-forms' ),
				];
			}
		}

		// Check for case where reCAPTCHA is enabled but response was missing.
		if (
			! $maybe_disable_captcha &&
			empty( $data['g-recaptcha-response'] )
			&& ConstantContact_reCAPTCHA::has_recaptcha_keys() &&
			'recaptcha' === $captcha_sevice->get_selected_captcha_service()
		) {
			return $spam_error_response;
		}

		// Handle verifying hCaptcha response.
		if ( isset( $data['h-captcha-response'] ) && 'hcaptcha' === $captcha_sevice->get_selected_captcha_service() ) {
			$ctcthcaptcha = new ConstantContact_hCaptcha();
			$ctcthcaptcha->set_hcaptcha_keys();
			$keys = $ctcthcaptcha->get_hcaptcha_keys();

			$hcaptcha_data = [
				'secret'   => $keys['secret_key'],
				'response' => $data['h-captcha-response']
			];

			$response = wp_remote_post(
				'https://hcaptcha.com/siteverify',
				[
					'body' => http_build_query( $hcaptcha_data )
				]
			);

			$hcaptcha_response_data = json_decode( wp_remote_retrieve_body( $response ) );
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || false === $hcaptcha_response_data->success ) {

				constant_contact_maybe_log_it( 'hCaptcha', 'Failed to verify with hCaptcha', $hcaptcha_response_data->{'error-codes'} );

				return [
					'status' => 'named_error',
					'error'  => esc_html__( 'Failed hCaptcha check', 'constant-contact-forms' ),
				];
			}
		}

		// Check for case where hCaptcha is enabled but response was missing.
		if (
			! $maybe_disable_captcha &&
			empty( $data['h-captcha-response'] )
			&& ConstantContact_hCaptcha::has_hcaptcha_keys() &&
			'hcaptcha' === $captcha_sevice->get_selected_captcha_service()
		) {
			return $spam_error_response;
		}

		// Handle verifying turnstile response.
		if ( isset( $data['cf-turnstile-response'] ) && 'turnstile' === $captcha_sevice->get_selected_captcha_service() ) {
			$ctctturnstile = new ConstantContact_Turnstile();
			$ctctturnstile->set_turnstile_keys();
			$keys = $ctctturnstile->get_turnstile_keys();

			$turnstile_data = [
				'secret'   => $keys['secret_key'],
				'response' => $data['cf-turnstile-response']
			];

			$response = wp_remote_post(
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				[
					'headers' => 'Content-type: application/x-www-form-urlencoded',
					'body' => http_build_query( $turnstile_data )
				]
			);

			$turnstile_response_data = json_decode( wp_remote_retrieve_body( $response ) );
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || false === $turnstile_response_data->success ) {

				constant_contact_maybe_log_it( 'turnstile', 'Failed to verify with Cloudflare Turnstile', $turnstile_response_data->{'error-codes'} );

				return [
					'status' => 'named_error',
					'error'  => esc_html__( 'Failed Cloudflare Turnstile check', 'constant-contact-forms' ),
				];
			}
		}

		// Check for case where turnstile is enabled but response was missing.
		if (
			! $maybe_disable_captcha &&
			empty( $data['cf-turnstile-response'] )
			&& ConstantContact_Turnstile::has_turnstile_keys() &&
			'turnstile' === $captcha_sevice->get_selected_captcha_service()
		) {
			return $spam_error_response;
		}

		/**
		 * Filters whether or not we think an entry is spam.
		 *
		 * @author Michael Beckwith <michael@webdevstudios.com>
		 * @since 1.3.2
		 *
		 * @param bool  $value Whether or not we thing an entry is spam. Default not spam.
		 * @param array $data  Submitted form data.
		 */
		if ( true === apply_filters( 'constant_contact_maybe_spam', false, $data ) ) {
			return [
				'status' => 'named_error',
				'error'  => $this->get_spam_message( $data['ctct-id'] ),
			];
		}

		$orig_form_id = absint( $data['ctct-id'] );
		if ( ! $orig_form_id ) {
			return [
				'status' => 'named_error',
				'error'  => esc_html__( "We had trouble processing your submission. Make sure you haven't changed the required form ID and try again.", 'constant-contact-forms' ),
			];
		}

		$form_verify = esc_attr( $data['ctct-verify'] );
		if ( ! $form_verify ) {
			return [
				'status' => 'named_error',
				'error'  => __( "We had trouble processing your submission. Make sure you haven't changed the required Form ID and try again.", 'constant-contact-forms' ),
			];
		}

		$orig_verify = get_post_meta( $orig_form_id, '_ctct_verify_key', true );
		if ( $orig_verify !== $form_verify ) {
			return [
				'status' => 'named_error',
				'error'  => __( "We had trouble processing your submission. Make sure you haven't changed the required form ID and try again.", 'constant-contact-forms' ),
			];
		}

		$ignored_keys = apply_filters(
			'constant_contact_ignored_post_form_values',
			[
				'ctct-submitted',
				'ctct_form',
				'_wp_http_referer',
				'ctct-verify',
				'ctct_time',
				'ctct_usage_field',
				'g-recaptcha-response',
				'h-captcha-response',
				'cf-turnstile-response',
				'ctct_must_opt_in',
				'ctct-instance',
			],
			$orig_form_id
		);

		foreach ( $data as $key => $value ) {

			if ( ! is_string( $value ) && ! is_array( $value ) ) {
				continue;
			}

			if ( in_array( $key, $ignored_keys, true ) ) {
				continue;
			}

			$return['values'][] = [
				'key'   => sanitize_text_field( $key ),
				'value' => is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( $value ),
			];
		}

		if ( ! isset( $return['values'] ) || ! is_array( $return['values'] ) ) {
			return;
		}

		$cleaned_values = $this->clean_values( $return['values'] );

		// Require at least one list to be selected.
		if (
			constant_contact()->get_api()->is_connected() &&
			(
				empty( $cleaned_values['ctct-lists'] ) ||
				empty( $cleaned_values['ctct-lists']['value'][0] )
			)
		) {
			return [
				'status' => 'named_error',
				'error'  => esc_html__( 'Please select at least one list to subscribe to.', 'constant-contact-forms' ),
			];
		}

		$field_errors = $this->get_field_errors( $cleaned_values, $is_ajax );

		if ( is_array( $field_errors ) && ! empty( $field_errors ) ) {

			return [
				'status' => 'req_error',
				'errors' => $field_errors,
				'values' => $return['values'],
			];
		}
		try {
			if ( ! isset( $data['ctct-opt-in'] ) ) {
				constant_contact()->get_mail()->submit_form_values( $return['values'] );
			} else {
				// No need to check for opt in status because we would have returned early by now if false.
				if ( constant_contact()->get_api()->is_connected() ) {
					$clean_values = $this->clean_values( $return['values'] );
					$api_result   = constant_contact()->get_mail()->opt_in_user( $clean_values );
					$api_error    = $this->get_api_error( $api_result );

					if ( null !== $api_error && $this->is_invalid_email_api_error( $api_error ) ) {
						// Constant Contact rejected the address. Treat it like our own validation failure so the
						// visitor gets a field-level error and their entries are preserved.
						return [
							'status' => 'req_error',
							'errors' => $this->get_invalid_email_errors( $clean_values ),
							'values' => $return['values'],
						];
					}

					if ( null !== $api_error ) {
						// Any other API failure isn't something the visitor can fix, so accept the submission and
						// email the site admin the submitted values along with the API error.
						$this->notify_admin_of_api_error( $orig_form_id, $clean_values, $api_error );
					} else {
						constant_contact()->get_mail()->submit_form_values( $return['values'] );
					}
				} else {
					// We have at least one list, but are not considered connected.
					if (
						! constant_contact()->get_api()->is_connected() &&
						! empty( $cleaned_values['ctct-lists']['value'][0] )
					) {
						$email = '';
						foreach ( $cleaned_values as $index => $string ) {
							if ( str_contains( $index, 'email' ) ) {
								$email = $string['value'];
							}
						}

						$new_contact = [];
						foreach ( $cleaned_values as $key => $val ) {
							$key  = sanitize_text_field( $val['key'] ?? '' );
							$orig = sanitize_text_field( $val['orig_key'] ?? '' );
							$val  = sanitize_text_field( $val['value'] ?? '' );

							if ( empty( $key ) || in_array( $key, [ 'ctct-opt-in', 'ctct-id', 'ctct-lists' ], true ) ) {
								continue;
							}

							$new_contact[ $orig ] = [
								'key' => $key,
								'val' => $val,
							];

							if ( 'email' === $key ) {
								$new_contact['email'] = $val;
							}
						}

						// At this point, something is likely going on,
						// so after the 2nd attempt, we will log the attempt for later.
						foreach( $cleaned_values['ctct-lists']['value'] as $chosen => $list ) {
							constant_contact()->get_api()->log_missed_api_request(
								'contact_add_update',
								[
									'list'    => $list,
									'email'   => $email,
									'contact' => $new_contact, // all of the field info
									'form_id' => $cleaned_values['ctct-id']['value'],
								]
							);
						}
						constant_contact_maybe_log_it( 'API', 'A failed API attempt was caught and will be retried after reconnection.' );
					}
					constant_contact()->get_mail()->submit_form_values( $return['values'], true );
				}
			}
		} catch ( Exception $exception ) {
			return [
				'status'  => 'api_error',
				'values'  => $return['values'],
				'message' => $exception->getMessage(),
			];
		}

		$return['status'] = 'success';
		return $return;
	}

	/**
	 * Pretty our values up.
	 *
	 * @author Brad Parbs <bradparbs@webdevstudios.com>
	 * @since 1.0.0
	 *
	 * @param array $values Original values.
	 * @return array Values, but better.
	 */
	public function pretty_values( $values = [] ) {

		if ( ! is_array( $values ) ) {
			return [];
		}

		$form_id = 0;
		foreach ( $values as $key => $value ) {

			// Sanity check and check to see if we get our form ID
			// when we find it, break out.
			if ( isset( $value['key'] ) && isset( $value['value'] ) ) {

				if ( 'ctct-id' === $value['key'] ) {
					$form_id = absint( $value['value'] );
					unset( $values['ctct-id'] );
					break;
				}
			}
		}

		if ( ! $form_id ) {
			return [];
		}

		$orig_fields = $this->get_original_fields( $form_id );

		if ( ! is_array( $orig_fields ) ) {
			return [];
		}

		$pretty_values = [];

		foreach ( $values as $key => $value ) {

			if ( empty( $value ) ) {
				continue;
			}

			if ( ! isset( $value['key'] ) ) {
				continue;
			}

			if ( ! isset( $orig_fields[ $key ] ) ) {
				continue;
			}

			if ( ! isset( $orig_fields[ $key ]['map_to'] ) ) {
				continue;
			}

			$value['value'] = $value['value'] ?? '';

			$pretty_values[] = [
				'orig'     => $orig_fields[ $key ],
				'post'     => $value['value'],
				'orig_key' => $value['orig_key'] ?? '',
			];

		}

		return $pretty_values;
	}

	/**
	 * Gets our original field from a form id.
	 *
	 * @author Brad Parbs <bradparbs@webdevstudios.com>
	 * @since 1.0.0
	 *
	 * @param int $form_id Form id.
	 * @return array Array of form data.
	 */
	public function get_original_fields( int $form_id ) {

		if ( ! $form_id ) {
			return [];
		}

		$fields = get_post_meta( $form_id, 'custom_fields_group', true );

		if ( ! is_array( $fields ) ) {
			return [];
		}

		$return = [];

		foreach ( $fields as $field ) {

			if ( ! isset( $field['_ctct_map_select'] ) ) {
				continue;
			}

			$field_key = [
				'name'        => $field['_ctct_field_label'] ?? '',
				'map_to'      => $field['_ctct_map_select'],
				'type'        => $field['_ctct_map_select'],
				'description' => $field['_ctct_field_desc'] ?? '',
				'required'    => isset( $field['_ctct_required_field'] ) && $field['_ctct_required_field'],
			];

			$hashed_key = md5( serialize( $field_key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- OK use of serialize().

			switch ( $field['_ctct_map_select'] ) {
				case 'address':
					$return[ 'street_address___' . $hashed_key ]                     = $field_key;
					$return[ 'street_address___' . $hashed_key ]['_ctct_map_select'] = 'street';

					$return[ 'line_2_address___' . $hashed_key ]                     = $field_key;
					$return[ 'line_2_address___' . $hashed_key ]['_ctct_map_select'] = 'line_2';

					$return[ 'city_address___' . $hashed_key ]                     = $field_key;
					$return[ 'city_address___' . $hashed_key ]['_ctct_map_select'] = 'city';

					$return[ 'state_address___' . $hashed_key ]                     = $field_key;
					$return[ 'state_address___' . $hashed_key ]['_ctct_map_select'] = 'state';

					$return[ 'zip_address___' . $hashed_key ]                     = $field_key;
					$return[ 'zip_address___' . $hashed_key ]['_ctct_map_select'] = 'zip';

					break;
				case 'anniversary':
					$return[ 'month_anniversary___' . $hashed_key ]                     = $field_key;
					$return[ 'month_anniversary___' . $hashed_key ]['_ctct_map_select'] = 'month_anniversary';

					$return[ 'day_anniversary___' . $hashed_key ]                     = $field_key;
					$return[ 'day_anniversary___' . $hashed_key ]['_ctct_map_select'] = 'day_anniversary';

					$return[ 'year_anniversary___' . $hashed_key ]                     = $field_key;
					$return[ 'year_anniversary___' . $hashed_key ]['_ctct_map_select'] = 'year_anniversary';
					break;
				case 'birthday':
					$return[ 'month_birthday___' . $hashed_key ]                     = $field_key;
					$return[ 'month_birthday___' . $hashed_key ]['_ctct_map_select'] = 'month_birthday';

					$return[ 'day_birthday___' . $hashed_key ]                     = $field_key;
					$return[ 'day_birthday___' . $hashed_key ]['_ctct_map_select'] = 'day_birthday';
					break;
				default:
					$return[ $field['_ctct_map_select'] . '___' . $hashed_key ] = $field_key;
					break;
			}
		}

		return $return;
	}

	/**
	 * Get field requirement errors.
	 *
	 * @author Brad Parbs <bradparbs@webdevstudios.com>
	 * @since 1.0.0
	 *
	 * @param array $values Values.
	 * @param bool  $is_ajax Whether or not processing via AJAX.
	 * @return array Return error code stuff.
	 */
	public function get_field_errors( $values, $is_ajax = false ) {

		$values = $this->pretty_values( $values );

		if ( ! is_array( $values ) ) {
			return [];
		}

		$err_returns = [];

		foreach ( $values as $value ) {

			if (
				! isset( $value['orig'] ) ||
				! isset( $value['post'] ) ||
				! isset( $value['orig']['map_to'] )
			) {
				continue;
			}

			if (
				isset( $value['orig']['required'] ) &&
				$value['orig']['required'] &&
				// Skip Address Line 2.
				isset( $value['orig']['_ctct_map_select'] ) &&
				'line_2' !== $value['orig']['_ctct_map_select']
			) {
				if ( ! $value['post'] ) {
					$err_returns[] = [
						'map'   => $value['orig']['map_to'],
						'id'    => $value['orig_key'] ?? '',
						'error' => 'required',
					];
				}
			}

			// Empty values are handled by the required check above (or are allowed when optional).
			if ( 'email' === $value['orig']['map_to'] && '' !== $value['post'] ) {
				if ( ! constant_contact_is_valid_email( $value['post'] ) ) {
					$err_returns[] = [
						'map'   => $value['orig']['map_to'],
						'id'    => $value['orig_key'] ?? '',
						'error' => 'invalid',
					];
				}
			}
		}

		return $err_returns;
	}

	/**
	 * Clean our values from form submission.
	 *
	 * @author Brad Parbs <bradparbs@webdevstudios.com>
	 * @since 1.0.0
	 *
	 * @param array $values Values to clean.
	 * @return array Cleaned values.
	 */
	public function clean_values( $values ) {

		if ( ! is_array( $values ) ) {
			return $values;
		}

		$return_values = [];

		foreach ( $values as $value ) {

			if ( ! isset( $value['key'] ) || ! isset( $value['value'] ) ) {
				continue;
			}

			// We made our fields look like first_name___435fajiosdf to force unique.
			$key_break = explode( '___', $value['key'] );

			if ( ! isset( $key_break[0] ) || ! $key_break[0] ) {
				continue;
			}

			$clean_key = $key_break[0];
			$field_key = 'lists' === $clean_key ? 'ctct-lists' : $value['key'];

			$return_values[ sanitize_text_field( $field_key ) ] = [
				'key'      => sanitize_text_field( $clean_key ),
				'value'    => is_array( $value['value'] ) ? array_map( 'sanitize_text_field', $value['value'] ) : sanitize_text_field( $value['value'] ),
				'orig_key' => $value['key'],
			];
		}

		return $return_values;
	}

	/**
	 * Form submit success/error messages.
	 *
	 * @author Brad Parbs <bradparbs@webdevstudios.com>
	 * @since 1.0.0
	 *
	 * @throws Exception Throws Exception if encountered while attempting to process form wrapper.
	 *
	 * @param  array      $form_data Form data to process.
	 * @param  string|int $form_id   Form ID being processed.
	 * @param  int        $instance  Current form instance.
	 * @return false|array
	 */
	public function process_wrapper( $form_data = [], $form_id = 0, $instance = 0 ) {
		$ctct_id = absint( filter_input( INPUT_POST, 'ctct-id', FILTER_SANITIZE_NUMBER_INT ) );

		if ( empty( $ctct_id ) ) {
			return false;
		}

		// @todo Utilize $form_data.
		if ( $ctct_id !== absint( $form_id ) ) {
			return false;
		}

		// Ensure calculated form instance matches POST form instance.
		$posted_instance = absint( filter_input( INPUT_POST, 'ctct-instance', FILTER_SANITIZE_NUMBER_INT ) );

		if ( $posted_instance !== $instance ) {
			return false;
		}

		$processed     = $this->process_form( [], false );
		$default_error = esc_html__( 'There was an error sending your form.', 'constant-contact-forms' );
		$status        = false;

		if ( isset( $processed['status'] ) && $processed['status'] ) {
			$status = $processed['status'];
		}

		switch ( $status ) {

			case 'success':
				/**
				 * Filters the message for the successful processed form.
				 *
				 * @deprecated 1.9.0 Deprecated in favor of properly-prefixed hookname.
				 *
				 * @author Michael Beckwith <michael@webdevstudios.com>
				 * @since  1.3.0
				 *
				 * @param  string     $value Success message.
				 * @param  string/int $form_id ID of the Constant Contact form being submitted to.
				 */
				$message = apply_filters_deprecated( 'ctct_process_form_success', [ __( 'Your information has been submitted.', 'constant-contact-forms' ), $form_id ], '1.9.0', 'constant_contact_process_form_success' );

				/**
				 * Filters the message for the successful processed form.
				 *
				 * @author Rebekah Van Epps <rebekah.vanepp@webdevstudios.com>
				 * @since  1.9.0
				 *
				 * @param  string     $value   Success message.
				 * @param  string|int $form_id Constant Contact form ID.
				 */
				$message = esc_html( apply_filters( 'constant_contact_process_form_success', $message, $form_id ) );
				break;

			case 'error':
				$message = $default_error;
				break;

			case 'named_error':
				$message = isset( $processed['error'] ) ? $processed['error'] : $default_error;
				break;

			case 'req_error':
				return [
					'status'  => 'error',
					'message' => esc_html__( 'We had trouble processing your submission. Please review your entries and try again.', 'constant-contact-forms' ),
					'errors'  => is_array( $processed['errors'] ?? null ) ? $processed['errors'] : [],
					'values'  => is_array( $processed['values'] ?? null ) ? $processed['values'] : [],
				];
			case 'api_error':
				return [
					'status'  => 'error',
					'message' => ! empty( $processed['message'] ) ? esc_html( $processed['message'] ) : esc_html__( 'We had trouble processing your submission. Please review your entries and try again.', 'constant-contact-forms' ),
					'values'  => is_array( $processed['values'] ?? null ) ? $processed['values'] : [],
				];

			default:
				$message = '';
				break;
		} // End switch.

		return [
			'status'  => $status,
			'message' => $message,
		];
	}

	/**
	 * Increment a counter for processed form submissions.
	 *
	 * @author Michael Beckwith <michael@webdevstudios.com>
	 * @since 1.2.2
	 */
	public function increment_processed_form_count() {
		$count = absint( get_option( 'ctct-processed-forms' ) );
		$count++;
		update_option( 'ctct-processed-forms', $count );
	}

	/**
	 * Check if we have all the required fields for a given form.
	 *
	 * @author Michael Beckwith <michael@webdevstudios.com>
	 * @since 1.3.5
	 *
	 * @param int   $form_id   ID of form to verify.
	 * @param array $form_data Form data to verify.
	 * @return bool
	 */
	public function has_all_required_fields( $form_id, $form_data ) {
		$original = $this->get_original_fields( $form_id );

		$has_all = true;
		foreach ( $original as $key => $value ) {
			if ( isset( $value['_ctct_map_select'] ) && 'line_2' === $value['_ctct_map_select'] ) {
				continue;
			}

			if (
				isset( $form_data[ $key ] ) &&
				true === $value['required'] &&
				empty( $form_data[ $key ] )
			) {
				$has_all = false;
				break;
			}
		}
		return $has_all;
	}

	/**
	 * Extract the error from a Constant Contact API contact response, if any.
	 *
	 * The client normalizes errors so `error_key`/`error_message` are on the top level, but the
	 * API can also return a list of error objects, so check both shapes.
	 *
	 * @since 2.22.4
	 *
	 * @param array $api_result Response from ConstantContact_Mail::opt_in_user().
	 * @return array|null Array with `error_key` and `error_message`, or null if no error.
	 */
	private function get_api_error( array $api_result ): ?array {
		$candidates = [ $api_result ];

		foreach ( $api_result as $item ) {
			if ( is_array( $item ) ) {
				$candidates[] = $item;
			}
		}

		foreach ( $candidates as $candidate ) {
			if ( ! empty( $candidate['error_key'] ) && is_string( $candidate['error_key'] ) ) {
				return [
					'error_key'     => $candidate['error_key'],
					'error_message' => is_string( $candidate['error_message'] ?? null ) ? $candidate['error_message'] : '',
				];
			}
		}

		return null;
	}

	/**
	 * Whether an API error indicates Constant Contact rejected the submitted email address.
	 *
	 * @since 2.22.4
	 *
	 * @param array $api_error Error from get_api_error().
	 * @return bool
	 */
	private function is_invalid_email_api_error( array $api_error ): bool {
		if ( 'contacts.api.validation.error' !== $api_error['error_key'] ) {
			return false;
		}

		/*
		 * The API doesn't say which field failed, and street-address fields share the "Address" wording, so only
		 * match messages known to refer to the email address. Anything else is treated as a general API error
		 * (submission accepted, admin notified) rather than wrongly flagging the visitor's email field.
		 *
		 * "Address format" / "Address presence" were observed for email_address (malformed / empty after sanitizing).
		 */
		$message = rtrim( strtolower( trim( $api_error['error_message'] ) ), '.' );

		return in_array( $message, [ 'address format', 'address presence', 'email address is invalid' ], true )
			|| str_contains( $message, 'email address' );
	}

	/**
	 * Email the site admin a submission that could not be added to Constant Contact, including the API error.
	 *
	 * Sent even if admin notification emails are disabled, since otherwise the submission could be lost.
	 *
	 * @since 2.22.4
	 *
	 * @param int   $form_id      Form ID.
	 * @param array $clean_values Values from clean_values().
	 * @param array $api_error    Error from get_api_error().
	 * @return void
	 */
	private function notify_admin_of_api_error( int $form_id, array $clean_values, array $api_error ): void {
		$mail = constant_contact()->get_mail();

		// Keep the processed-submission count in line with submit_form_values(), which this replaces.
		$this->increment_processed_form_count();

		if ( 'unauthorized' === $api_error['error_key'] ) {
			// add_contact() has already queued this request to be replayed once the account is reconnected.
			$reason = __( 'NO (The Constant Contact API rejected the plugin\'s authorization. The contact has been queued and will be added automatically once the account is reconnected.)', 'constant-contact-forms' );
		} else {
			$details = trim( $api_error['error_key'] . ( '' !== $api_error['error_message'] ? ' - ' . $api_error['error_message'] : '' ) );
			$reason  = sprintf(
				/* translators: %s: error code and message returned by the Constant Contact API. */
				__( 'NO (An error occurred while attempting Constant Contact API request: %s)', 'constant-contact-forms' ),
				$details
			);
		}

		$mail->mail(
			$mail->get_email( (string) $form_id ),
			$mail->format_values_for_email( $this->pretty_values( $clean_values ), (string) $form_id ),
			[
				'form_id'         => $form_id,
				'submitted_email' => $mail->get_user_email_from_submission( $clean_values ),
				'custom-reason'   => $reason, // Escaped when rendered by ConstantContact_Mail.
			],
			true
		);
	}

	/**
	 * Build field errors flagging the submitted email field(s) as invalid.
	 *
	 * @since 2.22.4
	 *
	 * @param array $clean_values Values from clean_values().
	 * @return array Errors in the same shape as get_field_errors().
	 */
	private function get_invalid_email_errors( array $clean_values ): array {
		$errors = [];

		foreach ( $clean_values as $value ) {
			if ( 'email' === ( $value['key'] ?? '' ) ) {
				$errors[] = [
					'map'   => 'email',
					'id'    => $value['orig_key'] ?? '',
					'error' => 'invalid',
				];
			}
		}

		return $errors;
	}

	/**
	 * Gets the non-human error messeage dispalyed when we think there's a bot.
	 *
	 * @author Michael Beckwith <michael@webdevstudios.com>
	 * @since 1.5.0
	 * @param int $post_id The ID of the current post.
	 * @return string
	 */
	private function get_spam_message( int $post_id ) {
		$error = esc_html__( 'We do no think you are human', 'constant-contact-forms' );

		/**
		 * Filter the error message displayed for suspected non-humans.
		 *
		 * @deprecated 1.9.0 Deprecated in favor of properly-prefixed hookname.
		 *
		 * @author Michael Beckwith <michael@webdevstudios.com>
		 * @since 1.5.0
		 * @param string $error The error message dispalyed.
		 * @param mixed  $post_id The ID of the current post.
		 * @return string
		 */
		$error = apply_filters_deprecated( 'ctct_custom_spam_message', [ $error, $post_id ], '1.9.0', 'constant_contact_custom_spam_message' );

		/**
		 * Filters error message for suspected spam entries.
		 *
		 * @author Rebekah Van Epps <rebekah.vanepp@webdevstudios.com>
		 * @since  1.9.0
		 *
		 * @param  string     $error   Error message.
		 * @param  int|string $post_id Current post ID.
		 * @return string              Error message.
		 */
		return apply_filters( 'constant_contact_custom_spam_message', $error, $post_id );
	}
}
