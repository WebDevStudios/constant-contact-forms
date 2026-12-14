<?php
/**
 * Constant Contact v3 + WP Client
 *
 * @package ConstantContact
 * @subpackage Client
 * @author WDS
 * @since 2.0.0
 *
 * phpcs:disable WebDevStudios.All.RequireAuthor -- Don't require author tag in docblocks.
 */

/**
 * Interfaces with necessary Constant Contact V3 Endpoints, utlizing WordPress HTTP APIs as needed.
 *
 * @since 2.0.0
 */
class ConstantContact_Client {

	/**
	 * Base URL for V3.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private string $base_url = 'https://api.cc.email/v3/';

	/**
	 * Base args for V3 requests.
	 *
	 * @since 2.0.0
	 * @var array
	 */
	private array $base_args = [
		'cache-control' => 'no-cache',
		'content-type'  => 'application/json',
		'accept'        => 'application/json',
	];

	/**
	 * Constructor.
	 *
	 * @since 2.0.0
	 *
	 * @param string $access_token Access token.
	 */
	public function __construct( string $access_token ) {
		$this->base_args['authorization'] = 'Bearer ' . $access_token;
	}

	/**
	 * Get account information from Constant Contact for connected account.
	 *
	 * @since 2.0.0
	 *
	 * @return array
	 */
	public function get_account_info(): array {
		return $this->get( 'account/summary?extra_fields=physical_address', $this->base_args );
	}

	/**
	 * Get a list of contacts based on arguments.
	 *
	 * @since 2.0.0
	 *
	 * @param array $args Array of arguments for contacts request
	 * @return array
	 */
	public function get_contacts( array $args = [] ): array {

		if ( empty( $args ) ) {
			$args = [ 'status' => 'all' ];
		}
		$args = http_build_query( $args );

		return $this->get( "contacts?$args", $this->base_args );
	}

	/**
	 * Get a specific contact.
	 *
	 * @since 2.0.0
	 *
	 * @param string $contact_id Contact ID
	 * @param array  $args       Array of arguments for the contact request.
	 * @return array
	 */
	public function get_contact( string $contact_id, array $args = [] ): array {
		$args = http_build_query( $args );
		return $this->get( "contacts/$contact_id?$args", $this->base_args );
	}

	/**
	 * Create or update a contact in Constant Contact.
	 *
	 * @since 2.0.0
	 *
	 * @param array $args Array of arguments for the contact.
	 * @return array
	 */
	public function create_update_contact( array $args = [] ): array {
		return $this->post( 'contacts/sign_up_form', $this->base_args, $args );
	}

	/**
	 * Get configured custom fields for contacts.
	 *
	 * @since 2.0.0
	 * @since 2.15.0 Added limit parameter.
	 *
	 * @param  string $limit How many custom fields to retrieve. Default 50. Max 100.
	 * @return array
	 */
	public function get_custom_fields( string $limit = '50' ): array {
		$endpoint = 'contact_custom_fields';

		if ( ! empty( $limit ) ) {
			if ( ! is_numeric( $limit ) ) {
				$limit = '50'; //fallback in case non-numbers got passed in.
			}
			$endpoint = add_query_arg(
				[ 'limit' => $limit ],
				'contact_custom_fields'
			);
		}
		return $this->get( $endpoint, $this->base_args );
	}

	/**
	 * Get specific custom field for a contact.
	 *
	 * @since 2.0.0
	 *
	 * @param string $field_id Custom Field ID.
	 * @return array
	 */
	public function get_custom_field( string $field_id ): array {
		return $this->get( "contact_custom_fields/$field_id", $this->base_args );
	}

	/**
	 * Check if a specific custom field exists.
	 *
	 * @since 2.0.0
	 *
	 * @param string $field_name The name of the field to check for.
	 * @return bool
	 */
	public function custom_field_exists( string $field_name ): bool {
		$fields = $this->get_custom_fields( '100' );
		if ( ! empty( $fields ) && array_key_exists( 'custom_fields', $fields ) ) {
			$field_keys = wp_list_pluck( $fields['custom_fields'], 'label' );
			return in_array( $field_name, $field_keys, true );
		}
		return false;
	}

	/**
	 * Get a custom field value by custom field name.
	 *
	 * @since 2.0.0
	 *
	 * @param string $field_name Field name to get value for.
	 * @return mixed|string
	 */
	public function get_custom_field_by_name( string $field_name ): mixed {
		$fields = $this->get_custom_fields( '100' );
		if ( ! empty( $fields ) && array_key_exists( 'custom_fields', $fields ) ) {
			foreach ( $fields['custom_fields'] as $field ) {
				if ( $field['label'] === $field_name ) {
					return $field;
				}
			}
		}
		return '';
	}

	/**
	 * Add a custom field.
	 *
	 * @since 2.0.0
	 *
	 * @param array $field_data Array of custom field data.
	 * @return array
	 */
	public function add_custom_field( array $field_data ): array {
		return $this->post( 'contact_custom_fields', $this->base_args, $field_data );
	}

	/**
	 * Add a note to a specific contact.
	 *
	 * @since 2.0.0
	 *
	 * @param array $updated_contact_data Contact data.
	 * @return array
	 */
	public function add_note( array $updated_contact_data ): array {
		$contact_id = $updated_contact_data['contact_id'];
		return $this->put( "contacts/$contact_id", $this->base_args, $updated_contact_data );
	}

	/**
	 * Get lists associated with the connected account.
	 *
	 * @since 2.0.0
	 *
	 * @return array
	 */
	public function get_lists(): array {
		// Note: probably want to support pulling all the lists, e.g. set limit to 1000, rather than default of 50. Marketers gonna market.
		return $this->get( 'contact_lists?include_membership_count=all', $this->base_args );
	}

	/**
	 * Get a specific list by list ID.
	 *
	 * @since 2.0.0
	 *
	 * @param string $list_id ID of the list to retrieve.
	 * @return array
	 */
	public function get_list( string $list_id ): array {
		return $this->get( "contact_lists/$list_id?include_membership_count=all", $this->base_args );
	}

	/**
	 * Create a new list.
	 *
	 * @since 2.0.0
	 *
	 * @param array $list List data.
	 * @return array
	 */
	public function add_list( array $list ): array {
		return $this->post( 'contact_lists', $this->base_args, $list );
	}

	/**
	 * Update an existing list.
	 *
	 * @since 2.0.0
	 *
	 * @param array $list List data.
	 * @return array
	 */
	public function update_list( array $list ): array {
		return $this->put( "contact_lists/{$list['id']}", $this->base_args, $list );
	}

	/**
	 * Delete an existing list.
	 *
	 * @since 2.0.0
	 *
	 * @param string $list_id ID of the list to delete.
	 * @return array
	 */
	public function delete_list( string $list_id ): array {
		return $this->delete( "contact_lists/$list_id", $this->base_args );
	}

	/**
	 * Get a list of updated list IDs.
	 *
	 * @since 2.0.0
	 *
	 * @param string $old_ids_string Comma separated string of version2 list IDs
	 * @return array Version3 list IDs for provided lists.
	 */
	public function get_updated_lists_ids( string $old_ids_string ): array {
		return $this->get( "contact_lists/list_id_xrefs?sequence_ids=$old_ids_string", $this->base_args );
	}

	public function test_connection() {
		return $this->test( $this->base_args );
	}

	/**
	 * GET method for API requests.
	 *
	 * @since 2.0.0
	 *
	 * @param string $endpoint Endpoint to query.
	 * @param array  $args     Arguments to use with query.
	 *
	 * @return array
	 */
	private function get( string $endpoint, array $args = [] ): array {

		$url = $this->base_url . $endpoint;

		$options = [
			/**
			 * Sets the HTTP timeout, in seconds, for the request.
			 *
			 * @since 2.20.0
			 *
			 * @param int    $value       The timeout limit, in seconds. Defaults to 30.
			 * @param string $request_url The request URL.
			 *
			 * @return int
			 */
			'timeout' => apply_filters( 'http_request_timeout', 30, $url ),
			'headers' => $args,
		];


		$response = wp_safe_remote_get( $url, $options );

		return $this->handle_response( $response );
	}

	/**
	 * POST method for API requests.
	 *
	 * @since 2.0.0
	 *
	 * @param string $endpoint Endpoint to query.
	 * @param array  $args     Arguments to use with query.
	 * @param array  $body     POST body content to send.
	 *
	 * @return array
	 */
	private function post( string $endpoint, array $args = [], array $body = [] ): array {

		$url = $this->base_url . $endpoint;

		$options = [
			/**
			 * Sets the HTTP timeout, in seconds, for the request.
			 *
			 * @since 2.20.0
			 *
			 * @param int    $value       The timeout limit, in seconds. Defaults to 30.
			 * @param string $request_url The request URL.
			 *
			 * @return int
			 */
			'timeout' => apply_filters( 'http_request_timeout', 30, $url ),
			'headers' => $args,
			'body'    => isset( $body ) ? wp_json_encode( $body ) : null,
		];

		$response = wp_safe_remote_post( $url, $options );

		return $this->handle_response( $response );
	}

	/**
	 * PUT method for API requests.
	 *
	 * @since 2.0.0
	 *
	 * @param string $endpoint Endpoint to query.
	 * @param array  $args     Arguments to use with query.
	 * @param array  $body     PUT body content to send.
	 *
	 * @return array
	 */
	private function put( string $endpoint, array $args = [], array $body = [] ): array {

		$url = $this->base_url . $endpoint;

		$options = [
			/**
			 * Sets the HTTP timeout, in seconds, for the request.
			 *
			 * @since 2.20.0
			 *
			 * @param int    $value       The timeout limit, in seconds. Defaults to 30.
			 * @param string $request_url The request URL.
			 *
			 * @return int
			 */
			'timeout' => apply_filters( 'http_request_timeout', 30, $url ),
			'headers' => $args,
			'method'  => 'PUT',
			'body'    => isset( $body ) ? wp_json_encode( $body ) : null,
		];

		$response = wp_safe_remote_request( $url, $options );

		return $this->handle_response( $response );
	}

	/**
	 * DELETE method for API requests.
	 *
	 * @since 2.0.0
	 *
	 * @param string $endpoint Endpoint to query.
	 * @param array  $args     Arguments to use with query.
	 *
	 * @return array
	 */
	private function delete( string $endpoint, array $args = [] ): array {

		$url = $this->base_url . $endpoint;

		$options = [
			/**
			 * Sets the HTTP timeout, in seconds, for the request.
			 *
			 * @since 2.20.0
			 *
			 * @param int    $value       The timeout limit, in seconds. Defaults to 30.
			 * @param string $request_url The request URL.
			 *
			 * @return int
			 */
			'timeout' => apply_filters( 'http_request_timeout', 30, $url ),
			'headers' => $args,
			'method'  => 'DELETE',
		];

		$response = wp_safe_remote_request( $url, $options );

		return $this->handle_response( $response );
	}

	/**
	 * Normalize an HTTP API response into a decoded array, flagging
	 * unauthorized/expired-token responses consistently regardless of how
	 * Constant Contact shaped the error.
	 *
	 * Finding #4: the reactive refresh-and-retry logic in class-api.php looks
	 * for `array_key_exists( 'error_key', $data ) && 'unauthorized' === $data['error_key']`
	 * on the *top level* of the decoded body. But Constant Contact can return
	 * errors as a JSON array of error objects (e.g. `[{"error_key":"unauthorized",...}]`)
	 * rather than a flat object -- other error handling in class-api.php (see
	 * add_list()) already has to account for that shape. When that happened
	 * for an unauthorized/expired-token response, none of the top-level
	 * checks would ever match, so refresh_token() would never get triggered
	 * for that call. This also never checked the actual HTTP status code, so
	 * a 401 with an unexpected/empty body would be missed entirely. Hoist the
	 * error onto the top level in both cases so the existing callers work
	 * unchanged.
	 *
	 * @since 2.22.0
	 *
	 * @param array|WP_Error $response Response from a wp_safe_remote_* call.
	 * @return array
	 */
	private function handle_response( $response ): array {
		// The request never reached Constant Contact (timeout, DNS failure, blocked outbound request).
		// Return it in the same shape as an API error so callers that check `error_key` detect the failure.
		if ( is_wp_error( $response ) ) {
			return [
				'error_key'     => (string) $response->get_error_code(),
				'error_message' => $response->get_error_message(),
			];
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$data        = json_decode( $response['body'], true );

		if ( ! is_array( $data ) ) {
			$data = [];
		}

		// Error returned as an array of error objects -- hoist the first one to the top level.
		if ( ! isset( $data['error_key'] ) && isset( $data[0]['error_key'] ) ) {
			$data['error_key']     = $data[0]['error_key'];
			$data['error_message'] = $data[0]['error_message'] ?? '';
		}

		// Any 401 is treated as unauthorized so callers refresh and retry; keep the original key for logging.
		if ( 401 === (int) $status_code ) {
			if ( isset( $data['error_key'] ) && 'unauthorized' !== $data['error_key'] ) {
				$data['original_error_key'] = $data['error_key'];
			}
			$data['error_key']     = 'unauthorized';
			$data['error_message'] = $data['error_message'] ?? 'Unauthorized (HTTP 401)';
		}

		return $data;
	}

	/**
	 * Method to do a basic API request test, to check on current credentials.
	 *
	 * @since 2.22.0
	 *
	 * @param array $args
	 * @return bool
	 */
	private function test( array $args = [] ): bool {

		$url = $this->base_url . '/account/user/privileges';

		$options = [
			/**
			 * Sets the HTTP timeout, in seconds, for the request.
			 *
			 * @since 2.22.0
			 *
			 * @param int    $value       The timeout limit, in seconds. Defaults to 30.
			 * @param string $request_url The request URL.
			 *
			 * @return int
			 */
			'timeout' => apply_filters( 'http_request_timeout', 30, $url ),
			'headers' => $args,
		];

		$response = wp_safe_remote_get( $url, $options );
		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );

		return 200 === $code;
	}
}
