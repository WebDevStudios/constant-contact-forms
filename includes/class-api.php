<?php
/**
 * Constant Contact API class.
 *
 * @package ConstantContact
 * @subpackage API
 * @author Constant Contact
 * @since 1.0.0
 *
 * phpcs:disable WebDevStudios.All.RequireAuthor -- Don't require author tag in docblocks.
 */

/**
 * Powers connection between site and Constant Contact API.
 *
 * @since 1.0.0
 */
class ConstantContact_API {


	/**
	 * Parent plugin class.
	 * @since 1.0.0
	 * @var object
	 */
	protected object $plugin;

	/**
	 * Access token.
	 * @since 1.3.0
	 * @var bool
	 */
	public string $access_token = '';

	/**
	 * Refresh token.
	 * @since 2.0.0
	 * @var string
	 */
	public string $refresh_token = '';

	/**
	 * Expires timestamp.
	 * @since 2.0.0
	 * @var string
	 */
	public string $expires_in = '';

	/**
	 * OAuth2 URL
	 * @since 2.0.0
	 * @var string
	 */
	private string $oauth2_url = 'https://authz.constantcontact.com/oauth2/default/v1/token';

	/**
	 * Authorize URL
	 * @since 2.0.0
	 * @var string
	 */
	private string $authorize_url = 'https://authz.constantcontact.com/oauth2/default/v1/authorize';

	/**
	 * Last error message.
	 * @since 2.0.0
	 * @var string
	 */
	private string $last_error = '';

	/**
	 * Scopes for authorization usage.
	 * @since 2.0.0
	 * @var array|int[]|string[]
	 */
	private array $scopes = [];

	/**
	 * Valid scope values
	 * @since 2.0.0
	 * @var array|string[]
	 */
	private array $valid_scopes = [
		'account_read',
		'account_update',
		'contact_data',
		'campaign_data',
		'offline_access'
	];

	/**
	 * Constant Contact's API Key
	 * @since 2.0.0
	 * @var string
	 */
	private string $client_api_key = 'a001418d-73c6-4ecb-9f8b-d5773d29b6e4'; // Managed by Constant Contact. Plain text OK due to PCKE auth method.

	/**
	 * OAuth2 redirect URI
	 * @since 2.0.0
	 * @var string
	 */
	private string $redirect_URI = 'https://app.constantcontact.com/pages/dma/portal/oauth2';

	/**
	 * Current User ID
	 * @since 2.0.0
	 * @var int
	 */
	public int $this_user_id = 0;

	/**
	 * Whether the last get_lists() call received a list collection from the API.
	 * @since 2.22.4
	 * @var bool
	 */
	private bool $lists_retrieved = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param object $plugin Parent plugin class.
	 */
	public function __construct( object $plugin ) {
		$this->plugin = $plugin;
		$this->scopes = array_flip( $this->valid_scopes );

		add_action( 'init', [ $this, 'ctct_init' ] );
		add_action( 'ctct_access_token_acquired', [ $this, 'clear_missed_api_requests' ] );

		/*
		 * Finding #1: the plugin removed its WP-Cron based refresh in favor of
		 * refreshing "live" (only when a real request happens to call
		 * get_api_token()). That leaves no background safety net -- a
		 * low-traffic site can sit with a dead token for a long stretch until
		 * a visitor happens to trigger an API call. The 'ctct_refresh_token_job'
		 * hook already existed in the codebase (referenced only by cleanup
		 * code on disconnect/deactivate/uninstall) but was never actually
		 * scheduled or hooked to a callback. Wire it up here so it does what
		 * its name always implied.
		 */
		add_action( 'ctct_refresh_token_job', [ $this, 'maybe_refresh_token_via_cron' ] );
	}

	/**
	 * Cron callback: periodically checks whether the access token is due for
	 * a refresh, independent of live site traffic.
	 *
	 * @since 2.22.0
	 *
	 * @return void
	 */
	public function maybe_refresh_token_via_cron(): void {
		if ( ! $this->is_connected() ) {
			return;
		}

		add_filter( 'constant_contact_force_logging', '__return_true' );
		constant_contact_maybe_log_it( 'API', 'Cron-based token health check running.' );

		// get_api_token() already contains the "is this token due for a
		// refresh" threshold check (see Finding #3); running it here gives
		// that check a chance to fire even when no live request does.
		$this->get_api_token();
	}

	/**
	 * Init
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 */
	public function ctct_init(): bool {

		// Early exit for heartbeat API.
		if ( ! empty( $_POST['action'] ) && 'heartbeat' === sanitize_text_field( $_POST['action'] ) ) {
			return false;
		}

		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return false;
		}

		$this->this_user_id = get_current_user_id();

		$this->expires_in    = constant_contact()->get_connect()->e_get( '_ctct_expires_in' );
		$this->refresh_token = constant_contact()->get_connect()->e_get( '_ctct_refresh_token' );
		$this->access_token  = constant_contact()->get_connect()->e_get( '_ctct_access_token' );

		if ( ! empty( $this->access_token ) ) {
			$api_utility    = constant_contact()->get_api_utility();
			$account_domain = $api_utility->parse_access_token_data( $this->access_token );
			$current_hash   = '';
			$saved_hash     = '';
			if ( ! empty( $account_domain ) ) {
				$current_hash = $api_utility->get_account_domain_hash( $account_domain );
				$saved_hash   = (string) get_option( 'ctct_account_domain_hash', '' );
			}

			// A hash stored before 2.22.0 is for the same site, so store it in the current format.
			if (
				! empty( $saved_hash ) &&
				! empty( $current_hash ) &&
				! hash_equals( $saved_hash, $current_hash ) &&
				$api_utility->is_legacy_account_domain_hash( $saved_hash, (string) ( $account_domain['account'] ?? '' ) )
			) {
				update_option( 'ctct_account_domain_hash', $current_hash );
				$saved_hash = $current_hash;

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'API', 'Updated the stored domain hash from the format used before version 2.22.0 for: ' . $account_domain['site'] );
			}

			if ( is_admin() ) {
				if ( ! empty( $saved_hash ) && ! empty( $current_hash ) ) {
					if ( ! hash_equals( $saved_hash, $current_hash ) ) {
						add_action( 'admin_notices', function () use ( $account_domain ) {
							wp_admin_notice(
								sprintf(
									esc_html__( 'Constant Contact Forms has detected a different domain from the one originally connected to. We have force disconnected this install to preserve that original connection. Original connecting account is %s', 'constant-contact-forms' ),
									$account_domain['account']
								),
								[ 'dismissible' => true ]
							);
						} );
						add_filter( 'constant_contact_force_logging', '__return_true' );
						constant_contact_maybe_log_it( 'API', 'Hashed domain mismatch. The following domain does not match the original connecting domain value: ' . esc_html( $account_domain['site'] ) );
						// Temporarily skip actually disconnecting from this point in code.
						constant_contact()->get_connect()->force_disconnect( true );
						return false;
					}
				}
			}
		}

		// Attempt to acquire access token if we don't have it already.
		// This fixes an issue where authorization does not work sometimes when switching between different accounts.
		if (
			empty( $this->refresh_token ) ||
			empty( $this->access_token )
		) {
			$success = $this->acquire_access_token();
			if ( $success ) {
				// @todo maybe offset by 1min earlier?
				update_option( 'ctct_access_token_timestamp', time() );
			}
		}

		return true;
	}

	/**
	 * Get new instance of ConstantContact.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @return object ConstantContact_Client.
	 */
	public function cc(): ConstantContact_Client {
		return new ConstantContact_Client( $this->get_api_token() );
	}

	/**
	 * Returns API token string to access API.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @return string Access API token.
	 */
	public function get_api_token(): string {
		$token = '';

		// Fetch current access token, expired or not.
		if ( constant_contact()->get_connect()->e_get( '_ctct_access_token' ) ) {
			$token = constant_contact()->get_connect()->e_get( '_ctct_access_token' );
		}

		// We are accepting that we may still have "one hour" of potential valid access token time.
		// We would rather refresh early than risk getting expired.
		$issued_time = (int) get_option( 'ctct_access_token_timestamp', 0 );
		$current     = time();
		$threshold   = $current - $issued_time;

		/*
		 * Finding #3: base the refresh threshold on the token's actual reported
		 * lifetime (`_ctct_expires_in`, in seconds) instead of a hardcoded
		 * 23-hour (82800s) guess. If Constant Contact issues shorter-lived
		 * tokens than that, the hardcoded value let an already-dead token sit
		 * unrefreshed for hours, relying entirely on the reactive 401-retry
		 * path in the meantime. Refresh a few minutes early, and fall back to
		 * the old 23-hour value only when we have no expires_in on record
		 * (e.g. a token acquired before this fix was deployed).
		 */
		$expires_in     = (int) constant_contact()->get_connect()->e_get( '_ctct_expires_in' );
		$refresh_buffer = 5 * MINUTE_IN_SECONDS;
		$refresh_after  = $expires_in > $refresh_buffer ? ( $expires_in - $refresh_buffer ) : 82800;

		// Check if we should attempt a refresh, beyond just cron checks.
		if ( $issued_time > 0 && $threshold >= $refresh_after ) {
			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_maybe_log_it( 'API', 'Attempting refresh in get_api_token.' );

			// Locking, including stale-lock recovery, is handled inside refresh_token().
			$result = $this->refresh_token();

			if ( $result['success'] ) {
				$token = constant_contact()->get_connect()->e_get( '_ctct_access_token' );
			} elseif ( $result['reason'] ) {
				// Keep the existing token: refreshes start early, so it is often still valid,
				// and if it has expired the reactive 401 retry path handles it.
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'API', 'Refresh token attempt failed in get_api_token. ' . $result['reason'] );
			}
		}

		return $token;
	}

	/**
	 * Exchange an authorization code for an access token.
	 *
	 * The API response will contain an 'access_token' and 'refresh_token'
	 *
	 * @throws Exception
	 * @return bool
	 */
	public function acquire_access_token(): bool {

		// A lock older than 60 seconds is stale (e.g. the holding process died) and is reclaimed.
		$lock_age = time() - (int) get_option( 'ctct_acquiring_token_time', 0 );
		if ( 'true' === get_option( 'ctct_acquiring_token', 'false' ) && $lock_age < 60 ) {
			return false;
		}

		// Don't try anything on Heartbeat API
		if ( ! empty( $_POST['action'] ) && 'heartbeat' === sanitize_text_field( $_POST['action'] ) ) {
			return false;
		}

		// Don't try anything if intentionally disconnecting.
		if ( ! empty( $_POST['ctct-disconnect'] ) && 'true' === sanitize_text_field( $_POST['ctct-disconnect'] ) ) {
			return false;
		}

		// Don't try anything if we don't have options as a whole.
		$options = get_option( 'ctct_options_settings' );
		if ( empty( $options ) ) {
			return false;
		}

		// Don't try anything if we don't have the state/authcode value.
		if ( empty( $options['_ctct_form_state_authcode'] ) ) {
			return false;
		}

		$code_state = $options['_ctct_form_state_authcode'];

		// Authorization codes are single-use: clear the pasted value now so no later
		// request replays it, whether this attempt succeeds, fails or is rejected below.
		constant_contact_delete_option( '_ctct_form_state_authcode' );

		parse_str( $code_state, $parsed_code_state );
		$parsed_code_state = array_values( $parsed_code_state );

		if ( empty( $parsed_code_state[0] ) || empty( $parsed_code_state[1] ) ) {
			$this->last_error  = 'Invalid state or auth code';
			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_maybe_log_it( 'Error: ', $this->last_error );

			return false;
		} else {
			$code  = $parsed_code_state[0];
			$state = $parsed_code_state[1];
		}

		$expected_state = get_option( 'CtctConstantContactState' );

		if ( ( $state ?? 'undefined' ) != $expected_state ) {
			$this->last_error  = 'state is not correct';
			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_maybe_log_it( 'Error: ', $this->last_error );

			return false;
		}

		update_option( 'ctct_acquiring_token', 'true', false );
		update_option( 'ctct_acquiring_token_time', time(), false );

		add_filter( 'constant_contact_force_logging', '__return_true' );
		constant_contact_maybe_log_it( 'API', 'Access token triggered' );
		// Create full request URL
		$body = [
			'client_id'    => $this->client_api_key,
			'code'         => $code,
			'redirect_uri' => $this->redirect_URI,
			'grant_type'   => 'authorization_code',
		];

		$body['code_verifier'] = get_option( 'CtctConstantContactcode_verifier' );

		$headers = $this->set_authorization();

		$url = $this->oauth2_url;

		$options = [
			'body'    => $body,
			'headers' => $headers,
			/**
			 * Sets the HTTP timeout, in seconds, for the request.
			 *
			 * @since 2.20.0
			 *
			 * @param int    30           The timeout limit, in seconds. Defaults to 30.
			 * @param string $request_url The request URL.
			 *
			 * @return int
			 */
			'timeout' => apply_filters( 'http_request_timeout', 30, $url )
		];

		try {
			// This will be either true or false.
			$result = $this->exec( $url, $options, 'access' );

			if ( false === $result ) {
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'Access Token:', 'Authentication to get access token error occurred' );
				if ( ! empty( $this->last_error ) ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'Access Token:', 'Error: ' . $this->last_error );
				}

				// Discard the cached authorization URL and its state/verifier pair so the next
				// Connect Now builds a fresh, consistent set instead of reusing one that failed
				// (e.g. "PKCE verification failed" after a stale object cache read).
				delete_option( 'ctct_auth_url' );
				delete_option( 'CtctConstantContactState' );
				delete_option( 'CtctConstantContactcode_verifier' );

				constant_contact_set_needs_manual_reconnect( 'true' );
			} else {
				// This state/verifier pair has been used; the next Connect link generates a new one.
				delete_option( 'CtctConstantContactState' );
				delete_option( 'CtctConstantContactcode_verifier' );

				/**
				 * Fires after successful access token acquisition.
				 * @since 2.3.0
				 */
				do_action( 'ctct_access_token_acquired' );

				constant_contact_set_needs_manual_reconnect( 'false' );
			}
		} finally {
			update_option( 'ctct_acquiring_token', 'false', false );
		}

		return $result;
	}

	/**
	 * Refresh the access token.
	 *
	 * @since 2.0.0
	 *
	 * @return array
	 * @throws Exception
	 */
	public function refresh_token(): array {

		$status   = [];
		$failures = (int) get_option( 'ctct_refresh_failures', 0 );

		// Only require manual reconnect after multiple consecutive failures.
		// This prevents a single transient error (network blip, brief API outage,
		// container restart) from permanently breaking the connection.
		if ( constant_contact_get_needs_manual_reconnect() ) {
			$status['success'] = false;
			$status['reason']  = 'manual_reconnect';

			return $status;
		}

		$token = constant_contact()->get_connect()->e_get( '_ctct_refresh_token' );
		if ( empty( $token ) ) {
			$status['success'] = false;
			$status['reason']  = 'no available token';

			return $status;
		}

		/*
		 * Finding #6: guard against two near-simultaneous requests (e.g. two
		 * form submissions racing) both refreshing at once. This check
		 * previously only existed on the caller side in get_api_token(), so
		 * the reactive 401-retry callers throughout this class never checked
		 * it at all and could race each other directly. Constant Contact
		 * refresh tokens are single-use/rotating, so the loser of such a
		 * race would fail with invalid_grant and could wrongly trip a
		 * "manual reconnect required" state even though the connection was
		 * actually fine. The lock is timestamped so a process that dies
		 * mid-refresh (e.g. a killed container) can't leave it stuck
		 * forever -- a lock older than 60 seconds is treated as stale and
		 * reclaimed. WordPress options don't offer a true atomic
		 * compare-and-swap, so a small race window remains, but a losing
		 * request now backs off instead of hitting the API concurrently.
		 */
		$lock_age = time() - (int) get_option( 'ctct_refreshing_token_time', 0 );
		if ( 'true' === get_option( 'ctct_refreshing_token', 'false' ) && $lock_age < 60 ) {
			$status['success'] = $this->wait_for_concurrent_refresh( $token );
			$status['reason']  = $status['success'] ? 'refreshed_by_concurrent_request' : 'already_refreshing';

			return $status;
		}

		add_filter( 'constant_contact_force_logging', '__return_true' );
		constant_contact_maybe_log_it( 'Refresh Token:', 'Refresh token triggered' );
		update_option( 'ctct_refreshing_token', 'true', false );
		update_option( 'ctct_refreshing_token_time', time(), false );

		try {
			// Create full request URL
			$body = [
				'client_id'     => $this->client_api_key,
				'refresh_token' => constant_contact()->get_connect()->e_get( '_ctct_refresh_token' ),
				'redirect_uri'  => $this->redirect_URI,
				'grant_type'    => 'refresh_token',
			];

			$url     = $this->oauth2_url;
			$headers = $this->set_authorization();

			$options = [
				'body'    => $body,
				'headers' => $headers,
				/**
				 * Sets the HTTP timeout, in seconds, for the request.
				 *
				 * @since 2.20.0
				 *
				 * @param int    30           The timeout limit, in seconds. Defaults to 30.
				 * @param string $request_url The request URL.
				 *
				 * @return int
				 */
				'timeout' => apply_filters( 'http_request_timeout', 30, $url )
			];

			$result = $this->exec( $url, $options, 'refresh' );

			if ( false === $result ) {
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'Refresh Token:', 'Refresh error occurred' );
				if ( ! empty( $this->last_error ) ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'Refresh Token:', 'Overall error: ' . $this->last_error );
				}

				$failures ++;
				update_option( 'ctct_refresh_failures', $failures );

				// Distinguish between a definitive auth failure and a transient error.
				// Only require manual reconnect for invalid_grant (revoked/expired refresh
				// token) or after 5 consecutive failures of any kind.
				if ( str_contains( $this->last_error, 'invalid_grant' ) ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'Refresh Token:', 'Refresh token revoked (invalid_grant). Manual reconnect required.' );
					constant_contact_set_needs_manual_reconnect( 'true' );
					$status['reason'] = 'expired';
				} elseif ( $failures >= 5 ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'Refresh Token:', 'Refresh failed ' . $failures . ' consecutive times. Manual reconnect required.' );
					constant_contact_set_needs_manual_reconnect( 'true' );
					$status['reason'] = 'max_retries_exceeded';
				} else {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'Refresh Token:', 'Refresh failed (attempt ' . $failures . '/5). Will retry. Attempted at ' . current_datetime()->format( 'Y-n-d, H:i' ) );
					$status['reason'] = 'transient_failure';
					/*
					 * Finding #6: this used to recurse into another synchronous
					 * refresh_token() call immediately, with no delay. Under a
					 * genuine outage that compounds the problem -- every request
					 * hits the failing endpoint again right away, plus unbounded
					 * call-stack recursion if the outage persists -- instead of
					 * backing off. Leave it to the next natural trigger (the next
					 * request's get_api_token() threshold check, or the next
					 * reactive 401) to retry instead.
					 */
				}

				$status['success'] = false;
			} else {
				delete_transient( 'ctct_lists' );
				update_option( 'ctct_access_token_timestamp', time() );
				update_option( 'ctct_refresh_failures', 0 );
				constant_contact_set_needs_manual_reconnect( 'false' );

				$status['success'] = true;
				$status['reason']  = 'refreshed';
			}
		} finally {
			update_option( 'ctct_refreshing_token', 'false', false );
		}

		return $status;
	}

	/**
	 * Wait for another request's in-flight refresh to finish.
	 *
	 * @since 2.22.0
	 *
	 * @param string $old_refresh_token Refresh token stored before waiting.
	 * @param int    $max_wait          Maximum seconds to wait.
	 * @return bool Whether the other request stored a new token.
	 */
	private function wait_for_concurrent_refresh( string $old_refresh_token, int $max_wait = 10 ): bool {
		for ( $i = 0; $i < $max_wait; $i++ ) {
			sleep( 1 );

			// Bypass the object cache so the other request's writes are visible.
			wp_cache_delete( 'ctct_refreshing_token', 'options' );
			wp_cache_delete( '_ctct_refresh_token', 'options' );
			wp_cache_delete( '_ctct_access_token', 'options' );

			if ( 'true' !== get_option( 'ctct_refreshing_token', 'false' ) ) {
				$new_refresh_token = constant_contact()->get_connect()->e_get( '_ctct_refresh_token' );

				return ! empty( $new_refresh_token ) && $old_refresh_token !== $new_refresh_token;
			}
		}

		return false;
	}

	/**
	 * Generate the URL an account owner would use to allow your app
	 * to access their account.
	 * After visiting the URL, the account owner is prompted to log in and allow your app to access their account.
	 *
	 * They are then redirected to your redirect URL with the authorization code appended as a query parameter. e.g.: http://localhost:8888/?code={authorization_code}
	 *
	 * @throws Exception
	 * @return string
	 */
	public function get_authorization_url(): string {

		$auth_url = get_option( 'ctct_auth_url' );

		if ( $auth_url ) {
			return $auth_url;
		}

		$scopes = implode( '+', array_keys( $this->scopes ) );
		[ $code_verifier, $code_challenge ] = $this->code_challenge();

		$state = bin2hex( random_bytes( 8 ) );

		// Not autoloaded: autoloaded options share one 'alloptions' object cache entry,
		// and concurrent writes to it can leave the state, verifier and URL out of sync.
		update_option( 'CtctConstantContactState', $state, false );

		$params = [
			'client_id'             => $this->client_api_key,
			'redirect_uri'          => $this->redirect_URI,
			'response_type'         => 'code',
			'code_challenge'        => $code_challenge,
			'code_challenge_method' => 'S256',
			'state'                 => $state,
			'scope'                 => $scopes,
		];

		// Store generated random state and code challenge based on RFC 7636
		// https://datatracker.ietf.org/doc/html/rfc7636#section-6.1
		update_option( 'CtctConstantContactcode_verifier', $code_verifier, false );

		$url = add_query_arg( $params, $this->authorize_url );

		update_option( 'ctct_auth_url', $url, false );

		return $url;
	}

	/**
	 * Set our authorization headers.
	 *
	 * @since 2.0.0
	 *
	 * @return array
	 */
	private function set_authorization(): array {

		// Set authorization header
		// Make string of "API_KEY:SECRET"
		$auth = $this->client_api_key;
		// Base64 encode it
		$credentials = base64_encode( $auth );
		// Create and set the Authorization header to use the encoded credentials
		return [ 'Authorization: Basic ' . $credentials, 'cache-control: no-cache' ];
	}

	/**
	 * Make sure we don't over-do API requests, helper method to check if we're connected.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @return bool If connected.
	 */
	public function is_connected(): bool {
		return (bool) constant_contact()->get_connect()->e_get( '_ctct_access_token' );
	}

	/**
	 * Execute our API request for token acquisition.
	 *
	 * @since 2.0.0
	 * @since 2.20.0 Added request type parameter.
	 *
	 * @param string $url          URL to make request to.
	 * @param array  $options      Request options.
	 * @param string $request_type Whether it's initial access or refresh request.
	 *
	 * @return bool
	 * @throws Exception
	 */
	private function exec( $url, $options, $request_type = '' ): bool {
		$response = wp_safe_remote_post( $url, $options );

		$this->last_error  = '';

		add_filter( 'constant_contact_force_logging', '__return_true' );

		constant_contact_maybe_log_it( 'Exec: Acquiring ', $request_type );

		if ( ! is_wp_error( $response ) ) {
			if ( empty( $response['body'] ) ) {
				$this->last_error = implode( ":", $response['response'] );
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it(
					'Response error: ', implode( ":", $response['response'] )
				);
				return false;
			}
			$data            = json_decode( $response['body'], true );
			$json_last_error = json_last_error();
			if ( JSON_ERROR_NONE !== $json_last_error ) {
				$this->last_error = json_last_error_msg();
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'JSON error: ', json_last_error_msg() );
			}

			// check if the body contains error
			if ( isset( $data['error'] ) ) {
				if ( 'invalid_grant' === $data['error'] ) {
					$this->api_errors_admin_email();
				}
				$this->last_error = $data['error'] . ': ' . ( $data['error_description'] ?? 'Undefined' );
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'Error: ', $this->last_error );

				return false;
			}

			if ( ! empty( $data['access_token'] ) ) {

				constant_contact_maybe_log_it( 'Refresh Token: ', 'Old Refresh Token: ' . constant_contact()->get_api_utility()->obfuscate_api_data_item( $this->refresh_token ) );
				constant_contact_maybe_log_it( 'Access Token: ', 'Old Access Token: ' . constant_contact()->get_api_utility()->obfuscate_api_data_item( $this->access_token ) );

				constant_contact()->get_connect()->e_set( '_ctct_access_token', $data['access_token'] );
				constant_contact()->get_connect()->e_set( '_ctct_refresh_token', $data['refresh_token'] );
				constant_contact()->get_connect()->e_set( '_ctct_expires_in', (string) $data['expires_in'] );

				$this->access_token  = $data['access_token'];
				$this->refresh_token = $data['refresh_token'] ?? '';
				$this->expires_in    = $data['expires_in'] ?? '';

				delete_option( 'ctct_auth_url' );
				$dateObj    = current_datetime();
				$expDateObj = $dateObj->modify( '+' . $data['expires_in'] . ' seconds' );

				constant_contact_maybe_log_it( 'Refresh Token: ', 'Refresh token successfully received' );
				constant_contact_maybe_log_it( 'Refresh Token: ', 'New Refresh Token: ' . constant_contact()->get_api_utility()->obfuscate_api_data_item( $this->refresh_token ) );
				constant_contact_maybe_log_it( 'Access Token: ', 'New Access Token: ' . constant_contact()->get_api_utility()->obfuscate_api_data_item( $this->access_token ) );
				constant_contact_maybe_log_it(
					'Expiration time:',
					'Current time: ' . $dateObj->format( 'Y-n-d, H:i' ) . ' Estimated expiration time: ' . $expDateObj->format( 'Y-n-d, H:i' )
				);

				$account_domain      = constant_contact()->get_api_utility()->parse_access_token_data( $data['access_token'] );
				$account_domain_hash = constant_contact()->get_api_utility()->get_account_domain_hash( $account_domain );
				constant_contact_maybe_log_it( 'API', 'Hash-stored domain: ' . $account_domain['site'] );
				update_option( 'ctct_account_domain_hash', $account_domain_hash );

				return isset( $data['access_token'], $data['refresh_token'] );
			}
		} else {
			$this->last_error  = $response->get_error_message();
			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_maybe_log_it( 'Error: ', $this->last_error );
		}

		return false;
	}

	/**
	 * Info of the connected CTCT account.
	 *
	 * @since 1.0.0
	 *
	 * @return array Current connected ctct account info.
	 * @throws Exception
	 */
	public function get_account_info(): array {

		if ( ! $this->is_connected() ) {
			return [];
		}

		$acct_data = get_transient( 'constant_contact_acct_info' );

		/**
		 * Filters whether or not to bypass transient with a filter.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $value Whether or not to bypass.
		 */
		$bypass_acct_cache = apply_filters( 'constant_contact_bypass_acct_info_cache', false );

		if ( false === $acct_data || $bypass_acct_cache ) {

			// Fall back to an empty array if the request below throws before assigning $acct_data.
			$acct_data = [];

			try {
				$acct_data = $this->cc()->get_account_info();
				if ( array_key_exists( 'error_key', $acct_data ) && 'unauthorized' === $acct_data['error_key'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Re-attempting account info request.' );
					$status = $this->refresh_token();

					if ( ! $status['success'] ) {
						add_filter( 'constant_contact_force_logging', '__return_true' );
						constant_contact_maybe_log_it( 'API', 'Account info refresh request failed. Reason: ' . $status['reason'] );
					}

					$acct_data = $this->cc()->get_account_info();
				}

				if ( $acct_data && ! array_key_exists( 'error_key', $acct_data ) ) {
					set_transient( 'constant_contact_acct_info', $acct_data, 12 * HOUR_IN_SECONDS );
				}
			} catch ( Throwable $ex ) {
				$error                = new stdClass();
				$error->error_key     = get_class( $ex );
				$error->error_message = $ex->getMessage();

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_forms_maybe_set_exception_notice( $ex );

				$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
				$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
				constant_contact()->get_api_utility()->log_errors( $our_errors );
			}
		}

		return $acct_data;
	}

	/**
	 * Contacts of the connected CTCT account.
	 *
	 * @since 1.0.0
	 *
	 * @return array Current connect ctct account contacts.
	 * @throws Exception
	 */
	public function get_contacts(): array {
		if ( ! $this->is_connected() ) {
			return [];
		}

		$contacts = get_transient( 'ctct_contact' );

		if ( false === $contacts ) {

			// Fall back to an empty array if the request below throws before assigning $contacts.
			$contacts = [];

			try {
				$contacts = $this->cc()->get_contacts();
				if ( array_key_exists( 'error_key', $contacts ) && 'unauthorized' === $contacts['error_key'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Re-attempting get contacts request.' );
					$status = $this->refresh_token();

					if ( ! $status['success'] ) {
						add_filter( 'constant_contact_force_logging', '__return_true' );
						constant_contact_maybe_log_it( 'API', 'Get contacts refresh request failed. Reason: ' . $status['reason'] );
					}

					$contacts = $this->cc()->get_contacts();
				}

				set_transient( 'ctct_contact', $contacts, 1 * DAY_IN_SECONDS );
				return $contacts;
			} catch ( Throwable $ex ) {
				$error                = new stdClass();
				$error->error_key     = get_class( $ex );
				$error->error_message = $ex->getMessage();

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_forms_maybe_set_exception_notice( $ex );

				$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
				$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
				constant_contact()->get_api_utility()->log_errors( $our_errors );
			}
		}

		return $contacts;
	}

	/**
	 * Create a new contact or update an existing contact.
	 * This method uses the email_address string value you include in the
	 * request body to determine if it should create an new contact or update
	 * an existing contact.
	 *
	 * @since 1.0.0
	 * @since 1.3.0 Added $form_id parameter
	 *
	 * @param array $new_contact New contact data.
	 * @param int   $form_id     ID of the form being processed.
	 *
	 * @return array Current connect contact, or an array with `error_key` and `error_message` on failure.
	 * @throws Exception
	 */
	public function add_contact( array $new_contact = [], int $form_id = 0 ): array {

		if ( ! isset( $new_contact['email'] ) ) {
			return [];
		}

		$email = sanitize_email( $new_contact['email'] );

		// Don't send addresses Constant Contact will reject; mirror the API's error shape for callers.
		if ( ! constant_contact_is_valid_email( $email ) ) {
			return [
				'error_key'     => 'contacts.api.validation.error',
				'error_message' => 'Email address is invalid',
			];
		}

		// Set our list data. If we didn't get passed a list and got this far, just generate a random ID.
		$list = $new_contact['list'] ?? 'cc_' . wp_generate_password( 15, false );

		$return_contact = [];

		try {

			// Remove ctct-instance if present to avoid errors.
			if ( array_key_exists( 'ctct-instance', $new_contact ) ) {
				unset( $new_contact['ctct-instance'] );
			}

			$return_contact = $this->create_update_contact( $list, $email, $new_contact, $form_id );
			if ( array_key_exists( 'error_key', $return_contact ) && 'unauthorized' === $return_contact['error_key'] ) {
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'API', 'Re-attempting contact request.' );
				$status = $this->refresh_token();

				if ( ! $status['success'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Add contact refresh request failed. Reason: ' . $status['reason'] );
				}

				$return_contact = $this->create_update_contact( $list, $email, $new_contact, $form_id );
				if ( array_key_exists( 'error_key', $return_contact ) ) {
					// At this point, something is likely going on,
					// so after the 2nd attempt, we will log the attempt for later.
					$this->log_missed_api_request(
						'contact_add_update',
						[
							'list'    => $list,
							'email'   => $email,
							'contact' => $new_contact,
							'form_id' => $form_id
						]
					);
					constant_contact_maybe_log_it( 'API', 'A failed API attempt was caught and will be retried after reconnection.' );
				}
			}

		} catch ( Throwable $ex ) {
			$error                = new stdClass();
			$error->error_key     = get_class( $ex );
			$error->error_message = $ex->getMessage();

			// Surface the failure in the same shape as an API error; this method is typed to return an array.
			$return_contact = [
				'error_key'     => $error->error_key,
				'error_message' => $error->error_message,
			];

			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_forms_maybe_set_exception_notice( $ex );

			$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
			$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
			constant_contact()->get_api_utility()->log_errors( $our_errors );
		}

		if (
			is_array( $return_contact ) &&
			array_key_exists( 'action', $return_contact ) &&
			in_array(
				$return_contact['action'],
				[
					'created',
					'updated'
				],
				true
			)
		) {
			$new_contact = constant_contact()->get_api_utility()->clear_email( $new_contact );
			$new_contact = constant_contact()->get_api_utility()->clear_phone( $new_contact );
			$new_contact = constant_contact()->get_api_utility()->clear_hcaptcha( $new_contact );
			constant_contact_maybe_log_it( 'API', 'Submitted contact data', $new_contact );
		}

		return $return_contact;
	}

	/**
	 * Helper method to update contact.
	 *
	 * @since 1.0.0
	 * @since 1.3.0 Added $form_id parameter.
	 *
	 * @param string|array $list      List name(s).
	 * @param string       $email     Email to be used.
	 * @param array        $user_data User data.
	 * @param string       $form_id   Form ID being processed.
	 *
	 * @return mixed                  Response from API.
	 */
	public function create_update_contact( $list, $email, $user_data, $form_id ): mixed {

		$contact                     = [];
		$contact['email_address']    = sanitize_text_field( $email );
		$contact['list_memberships'] = [];

		$list = is_array( $list ) ? $list : [ $list ];
		foreach ( $list as $list_id ) {
			$contact['list_memberships'][] = esc_attr( $list_id );
		}

		$contact = $this->set_contact_properties( $contact, $user_data, $form_id, true );

		$new_contact = $this->cc()->create_update_contact(
			$contact
		);

		// The client returns error responses as arrays too (API errors, cast WP_Errors), so only
		// add notes when the API actually returned a contact ID. Passing a missing ID into
		// get_contact() throws a TypeError, which would otherwise abort the whole submission.
		if ( ! empty( $new_contact['contact_id'] ) && $this->has_note( $user_data ) ) {
			$fetched_contact = $this->cc()->get_contact( (string) $new_contact['contact_id'], [ 'include' => 'notes' ] );

			// Bail on notes if fetching the contact failed; the contact itself was still created/updated.
			if ( empty( $fetched_contact['contact_id'] ) ) {
				constant_contact_maybe_log_it( 'API', 'Unable to fetch contact to add notes.', $fetched_contact );
				return $new_contact;
			}

			if ( ! isset( $fetched_contact['notes'] ) || ! is_array( $fetched_contact['notes'] ) ) {
				$fetched_contact['notes'] = [];
			}

			foreach ( $this->get_note_contents( $user_data ) as $note_content ) {
				if ( '' === $note_content ) {
					continue;
				}
				$fetched_contact['notes'][] = [ 'content' => $note_content ];
			}

			$fetched_contact['update_source'] = 'Contact';
			$this->cc()->add_note( $fetched_contact );
		}

		return $new_contact;
	}

	/**
	 * Helper method to push as much data from a form as we can into the
	 * Constant Contact contact thats in a list.
	 *
	 * @since 1.0.0
	 * @since 1.3.0 Added $form_id parameter
	 * @since 1.4.5 Added $updated parameter
	 *
	 * @param array  $contact   Contact object.
	 * @param array  $user_data Bunch of user data.
	 * @param string $form_id   Form ID being processed.
	 * @param bool   $updated   Whether or not we are updating a contact. Default false.
	 *
	 * @return array|WP_Error Contact with new properties, or WP_Error
	 * @throws Exception
	 */
	public function set_contact_properties( $contact, $user_data, $form_id, $updated = false ): array {
		if ( empty( $user_data ) || ! is_array( $user_data ) ) {
			return $contact;
		}

		unset( $user_data['list'] );

		$address = [];
		$count   = 1;
		$streets = [];
		if ( ! $updated ) {
			$contact['notes'] = [];
		}

		if ( ! isset( $contact['custom_fields'] ) || ! is_array( $contact['custom_fields'] ) ) {
			$contact['custom_fields'] = [];
		}

		$address_type = get_post_meta( $form_id, '_ctct_address_type', true );
		if ( empty( $address_type ) ) {
			$address_type = 'home';
		}
		foreach ( $user_data as $original => $value ) {
			$key   = sanitize_text_field( $value['key'] ?? false );
			$value = sanitize_text_field( $value['val'] ?? false );

			if ( ! $key || ! $value ) {
				continue;
			}

			switch ( $key ) {
				case 'email':
				case 'custom_text_area':
				case 'lists':
				case 'h-captcha-response':
				case 'g-captcha-response':
				case 'day_anniversary': // Anniversary is already pieced together.
				case 'nonth_anniversary':
				case 'year_anniversary':
					// Do nothing, as we already captured or handled elsewhere.
					break;
				case 'phone_number':
					$contact['phone_number'] = $value;
					break;
				case 'company':
					$contact['company_name'] = $value;
					break;
				case 'street_address':
				case 'line_2_address':
				case 'city_address':
				case 'state_address':
				case 'zip_address':
				case 'country_address':
					$address['kind'] = $address_type;

					switch ( $key ) {
						case 'street_address':
						case 'line_2_address':
							$streets[] = $value;
							break;
						case 'city_address':
							$address['city'] = $value;
							break;
						case 'state_address':
							$address['state'] = $value;
							if ( empty( $address['country'] ) ) {
								$address['country'] = 'United States';
							}
							break;
						case 'zip_address':
							$address['postal_code'] = $value;
							break;
						case 'country_address':
							$address['country'] = $value;
					}
					break;
				case 'month_birthday':
					$contact['birthday_month'] = absint( $value );
					break;
				case 'day_birthday':
					$contact['birthday_day'] = absint( $value );
					break;
				case 'anniversary':
					$contact['anniversary'] = date( 'Y/m/d', strtotime( $value ) );
					break;
				case 'website':
				case 'custom':
					// Dont overload custom fields.
					if ( $count > 50 ) {
						break;
					}

					// Retrieve our original label to send with API request.
					$original_field_data = $this->plugin->get_process_form()->get_original_fields( $form_id );
					$custom_field_name   = '';
					$should_include      = apply_filters( 'constant_contact_include_custom_field_label', false, $form_id );
					$custom_field        = $original_field_data[ $original ] ?? null; // See: https://wordpress.org/support/topic/fatal-typeerror-replaying-missed-api-requests-after-a-forms-fields-were-edited/

					if ( ! is_array( $custom_field ) || empty( $custom_field['name'] ) ) {
						break; // Queued request references a form field that no longer exists on the form.
					}

					$new_custom_field    = '';
					// @todo Fix me.
					if ( str_contains( $original, 'custom___' ) && $should_include ) {
						$custom_field_name .= $custom_field['name'] . ': ';
					}

					if ( 'website' === $key ) {
						$custom_field['name'] = 'User ' . $custom_field['name'];
					}

					if ( ! $this->cc()->custom_field_exists( $custom_field['name'] ) ) {
						$new_custom_field = $this->cc()->add_custom_field( [
							'label' => $custom_field['name'],
							'type'  => 'string',
						] );
					}

					if ( ! empty( $new_custom_field ) ) {
						$contact['custom_fields'][] = [
							'custom_field_id' => $new_custom_field['custom_field_id'],
							'value'           => $value
						];
					} else {
						$custom_field = $this->cc()->get_custom_field_by_name( $custom_field['name'] );

						$contact['custom_fields'][] = [
							'custom_field_id' => $custom_field['custom_field_id'],
							'value'           => $value,
						];
					}

					$count ++;
					break;
				default:
					$contact[ $key ] = $value;
					break;
			} // End switch.
		} // End foreach.

		if ( ! empty( $streets ) ) {
			$address['street'] = implode( ', ', $streets );
		}

		if ( ! empty( $address ) ) {
			$contact['street_address'] = $address;
		}

		return $contact;
	}

	/**
	 * Lists of the connected CTCT account.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @param bool $force_skip_cache Whether or not to skip cache.
	 * @return array Current connect ctct lists.
	 */
	public function get_lists( bool $force_skip_cache = false ): array {

		$this->lists_retrieved = false;

		if ( ! $this->is_connected() ) {
			return [];
		}

		$lists = get_transient( 'ctct_lists' );

		if ( $force_skip_cache ) {
			$lists = false;
		}

		if ( false === $lists ) {

			// Fall back to an empty list set if the request below throws before assigning $lists.
			$lists = [];

			try {
				$results = $this->cc()->get_lists();
				$lists = $results['lists'] ?? [];

				if ( array_key_exists( 'error_key', $results ) && 'unauthorized' === $results['error_key'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Re-attempting get lists request.' );
					$status = $this->refresh_token();

					if ( ! $status['success'] ) {
						add_filter( 'constant_contact_force_logging', '__return_true' );
						constant_contact_maybe_log_it( 'API', 'Get list refresh request failed. Reason: ' . $status['reason'] );
					}

					$results = $this->cc()->get_lists();
					$lists   = $results['lists'] ?? [];
				}

				$this->lists_retrieved = isset( $results['lists'] ) && is_array( $results['lists'] );

				if ( ! empty( $lists ) ) {
					set_transient( 'ctct_lists', $lists, 12 * HOUR_IN_SECONDS );
					return $lists;
				} elseif ( array_key_exists( 'error_key', $results ) ) {
					// Cache the failure only briefly, so an outage doesn't trigger a request on every page load but
					// lists return soon after it ends. Never replace lists we already have with an empty result.
					if ( ! get_transient( 'ctct_lists' ) ) {
						set_transient( 'ctct_lists', $lists, 5 * MINUTE_IN_SECONDS );
					}
					add_filter( 'constant_contact_force_logging', '__return_true' );
					$extra = constant_contact_location_and_line( __METHOD__, __LINE__ );
					$our_errors[] = $extra . $results['error_key'] . ': ' . $results['error_message'];
					constant_contact()->get_api_utility()->log_errors($our_errors);
					constant_contact_forms_maybe_set_exception_notice();
				}
			} catch ( Throwable $ex ) {
				$error                = new stdClass();
				$error->error_key     = get_class( $ex );
				$error->error_message = $ex->getMessage();

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_forms_maybe_set_exception_notice( $ex );

				$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
				$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
				constant_contact()->get_api_utility()->log_errors( $our_errors );
			}
		}

		return $lists;
	}

	/**
	 * Whether the last get_lists() call received a list collection from the API.
	 *
	 * get_lists() returns an empty array both when the request fails and when the account has no lists.
	 * Use this after get_lists( true ) to tell them apart. Always false when get_lists() used its cache.
	 *
	 * @since 2.22.4
	 *
	 * @return bool
	 */
	public function were_lists_retrieved(): bool {
		return $this->lists_retrieved;
	}

	/**
	 * Get v2 to v3 API lists of the connected CTCT account.
	 *
	 * @since 2.0.0
	 *
	 * @param string $old_ids_string   Comma separated list of old (v2 API) list ids.
	 * @param bool   $force_skip_cache Whether or not to skip cache.
	 *
	 * @return false|array API v2 to v3 List ID cross references.
	 */
	public function get_v2_list_id_x_refs( string $old_ids_string, bool $force_skip_cache = false ): false|array {

		if ( ! $this->is_connected() ) {
			return [];
		}

		$list_x_refs = get_transient('ctct_list_xrefs');

		if ( $force_skip_cache ) {
			$list_x_refs = false;
		}

		if ( false === $list_x_refs ) {

			try {
				$list_x_refs = $this->cc()->get_updated_lists_ids( $old_ids_string );
				if ( is_array( $list_x_refs ) ) {
					set_transient('ctct_list_xrefs', $list_x_refs, HOUR_IN_SECONDS );
					return $list_x_refs;
				}
			} catch ( Throwable $ex ) {
				$error                = new stdClass();
				$error->error_key     = get_class( $ex );
				$error->error_message = $ex->getMessage();

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_forms_maybe_set_exception_notice( $ex );

				$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
				$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
				constant_contact()->get_api_utility()->log_errors( $our_errors );
			}
		}

		return $list_x_refs;
	}

	/**
	 * Get an individual list by ID.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @param string $id List ID.
	 * @return array|false
	 */
	public function get_list( string $id ): array|false {

		if ( ! esc_attr( $id ) ) {
			return [];
		}

		if ( ! $this->is_connected() ) {
			return [];
		}

		$list = get_transient( 'ctct_list_' . $id );

		if ( false === $list ) {
			try {
				$list = $this->cc()->get_list( $id );
				if ( array_key_exists( 'error_key', $list ) && 'unauthorized' === $list['error_key'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Re-attempting get single list request.' );
					$status = $this->refresh_token();

					if ( ! $status['success'] ) {
						add_filter( 'constant_contact_force_logging', '__return_true' );
						constant_contact_maybe_log_it( 'API', 'Get single list refresh request failed. Reason: ' . $status['reason'] );
					}

					$list = $this->cc()->get_list( $id );
				}

				set_transient( 'ctct_lists_' . $id, $list, 1 * DAY_IN_SECONDS );
				return $list;
			} catch ( Throwable $ex ) {
				$error                = new stdClass();
				$error->error_key     = get_class( $ex );
				$error->error_message = $ex->getMessage();

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_forms_maybe_set_exception_notice( $ex );

				$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
				$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
				constant_contact()->get_api_utility()->log_errors( $our_errors );
			}
		}

		return $list;
	}


	/**
	 * Add List to the connected CTCT account.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @param array $new_list API data for new list.
	 * @return array Current connect ctct lists.
	 */
	public function add_list( array $new_list = [] ): array {

		if ( empty( $new_list ) ) {
			return [];
		}

		$list        = [];
		$return_list = [];

		if ( ! empty( $new_list['id'] ) ) {
			try {
				$list = $this->cc()->get_list( esc_attr( $new_list['id'] ) );
				if ( array_key_exists( 'error_key', $list ) && 'unauthorized' === $list['error_key'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Re-attempting add list request.' );
					$status = $this->refresh_token();

					if ( ! $status['success'] ) {
						add_filter( 'constant_contact_force_logging', '__return_true' );
						constant_contact_maybe_log_it( 'API', 'Add list refresh request failed. Reason: ' . $status['reason'] );
					}

					$list = $this->cc()->get_list( esc_attr( $new_list['id'] ) );
				}
			} catch ( Throwable $ex ) {
				$error                = new stdClass();
				$error->error_key     = get_class( $ex );
				$error->error_message = $ex->getMessage();

				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_forms_maybe_set_exception_notice( $ex );

				$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
				$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
				constant_contact()->get_api_utility()->log_errors( $our_errors );
			}

			if ( ! isset( $list[0]['error_key'] ) ) {
				return $list;
			}
		}

		try {
			$list['name'] = isset( $new_list['name'] ) ? esc_attr( $new_list['name'] ) : '';

			/**
			 * Filters the list status to use when adding a list.
			 *
			 * @since 1.0.0
			 *
			 * @param string $value List status to use.
			 */
			$list['status'] = apply_filters( 'constant_contact_list_status', 'HIDDEN' );

			$return_list = $this->cc()->add_list( $list );
			if ( isset( $return_list[0]['error_message'] ) ) {
				// TODO: check why it's not going to catch
				throw new Exception( $return_list[0]['error_message'] );
			}
		} catch ( Throwable $ex ) {
			$error                = new stdClass();
			$error->error_key     = get_class( $ex );
			$error->error_message = $ex->getMessage();

			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_forms_maybe_set_exception_notice( $ex );

			$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
			$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
			constant_contact()->get_api_utility()->log_errors( $our_errors );
		}

		return $return_list;
	}

	/**
	 * Update List from the connected CTCT account.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @param array $updated_list api data for list.
	 * @return array current connect ctct list
	 */
	public function update_list( array $updated_list = [] ): array {

		$return_list = [];

		try {

			$list             = [];
			$list['id']       = isset( $updated_list['id'] ) ? esc_attr( $updated_list['id'] ) : '';
			$list['name']     = isset( $updated_list['name'] ) ? esc_attr( $updated_list['name'] ) : '';
			$list['favorite'] = isset( $updated_list['favorite'] ) ? esc_attr( $updated_list['favorite'] ) : false;

			/**
			 * Filters the list status to use when updating a list.
			 *
			 * @since 1.0.0
			 *
			 * @param string $value List status to use.
			 */
			$list['status'] = apply_filters( 'constant_contact_list_status', 'HIDDEN' );

			$return_list = $this->cc()->update_list( $list );
			if ( array_key_exists( 'error_key', $return_list ) && 'unauthorized' === $return_list['error_key'] ) {
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'API', 'Re-attempting update list request.' );
				$status = $this->refresh_token();

				if ( ! $status['success'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Update list refresh request failed. Reason: ' . $status['reason'] );
				}
				$return_list = $this->cc()->update_list( $list );
			}
		} catch ( Throwable $ex ) {
			$error                = new stdClass();
			$error->error_key     = get_class( $ex );
			$error->error_message = $ex->getMessage();

			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_forms_maybe_set_exception_notice( $ex );

			$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
			$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
			constant_contact()->get_api_utility()->log_errors( $our_errors );
		}

		return $return_list;
	}

	/**
	 * Delete List from the connected CTCT account.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @param array $updated_list API data for list.
	 * @return mixed Current connect ctct list.
	 */
	public function delete_list( array $updated_list = [] ): mixed {

		if ( ! isset( $updated_list['id'] ) ) {
			return false;
		}

		$list = false;

		try {
			$list = $this->cc()->delete_list( $updated_list['id'] );
			if ( array_key_exists( 'error_key', $list ) && 'unauthorized' === $list['error_key'] ) {
				add_filter( 'constant_contact_force_logging', '__return_true' );
				constant_contact_maybe_log_it( 'API', 'Re-attempting delete list request.' );
				$status = $this->refresh_token();

				if ( ! $status['success'] ) {
					add_filter( 'constant_contact_force_logging', '__return_true' );
					constant_contact_maybe_log_it( 'API', 'Delete list refresh request failed. Reason: ' . $status['reason'] );
				}
				$list = $this->cc()->delete_list( $updated_list['id'] );
			}
		} catch ( Throwable $ex ) {
			$error                = new stdClass();
			$error->error_key     = get_class( $ex );
			$error->error_message = $ex->getMessage();

			add_filter( 'constant_contact_force_logging', '__return_true' );
			constant_contact_forms_maybe_set_exception_notice( $ex );

			$extra        = constant_contact_location_and_line( __METHOD__, __LINE__ );
			$our_errors[] = $extra . ' - ' . $error->error_key . ' - ' . $error->error_message;
			constant_contact()->get_api_utility()->log_errors( $our_errors );
		}

		return $list;
	}

	/**
	 * Helper method to output a link for our settings page tabs.
	 *
	 * @since 2022-10-24
	 * @return string Settings tab URL.
	 */
	public function get_settings_link( $settings_tab = 'ctct_options_settings_general' ): string {

		return add_query_arg(
			[
				'post_type' => 'ctct_forms',
				'page' => sanitize_text_field( $settings_tab ),
			],
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Maybe get the disclosure address from the API Organization Information.
	 *
	 * @since 1.0.0
	 *
	 * @throws Exception
	 *
	 * @param bool $as_parts If true return an array.
	 * @return string|array
	 */
	public function get_disclosure_info( bool $as_parts = false ): string|array {
		static $address_fields = [ 'address_line1', 'address_line2', 'address_line3', 'city', 'state_code', 'postal_code' ];

		// Grab disclosure info from the API.
		$account_info = $this->get_account_info();

		if ( empty( $account_info ) ) {
			return $as_parts ? [] : '';
		}

		$disclosure = [
			'name'    => empty( $account_info['organization_name'] ) ? constant_contact_get_option( '_ctct_disclose_name', '' ) : $account_info['organization_name'],
			'address' => constant_contact_get_option( '_ctct_disclose_address', '' ),
		];

		if ( empty( $disclosure['name'] ) ) {
			return $as_parts ? [] : '';
		}

		// Determine the address to use for disclosure from the API.
		if (
			isset( $account_info['physical_address'] )
			&& count( $account_info['physical_address'] )
		) {
			$organization_address = $account_info['physical_address'];
			$disclosure_address   = [];

			if ( is_array( $address_fields ) ) {
				foreach ( $address_fields as $field ) {
					if ( isset( $organization_address[ $field ] ) && strlen( $organization_address[ $field ] ) ) {
						$disclosure_address[] = $organization_address[ $field ];
					}
				}
			}

			$disclosure['address'] = implode( ', ', $disclosure_address );
		} elseif ( empty( $disclosure['address'] ) ) {
			unset( $disclosure['address'] );
		}

		if ( ! empty( $account_info['website'] ) ) {
			$disclosure['website'] = $account_info['website'];
		}

		return $as_parts ? $disclosure : implode( ', ', array_values( $disclosure ) );
	}

	/**
	 * Generate code_verifier and code_challenge for rfc7636 PKCE.
	 * https://datatracker.ietf.org/doc/html/rfc7636#appendix-B
	 *
	 * @throws Exception
	 * @return array [code_verifier, code_challenge].
	 */
	private function code_challenge( ?string $code_verifier = null ): array {
		$gen = static function () {
			$strings = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~';
			$length  = random_int( 43, 128 );

			for ( $i = 0; $i < $length; $i++ ) {
				yield $strings[ random_int( 0, 65 ) ];
			}
		};

		$code = $code_verifier ?? implode( '', iterator_to_array( $gen() ) );

		if ( ! \preg_match( '/[A-Za-z0-9-._~]{43,128}/', $code ) ) {
			return [ '', '' ];
		}

		return [ $code, constant_contact()->get_api_utility()->base64url_encode( pack( 'H*', hash( 'sha256', $code ) ) ) ];
	}

	/**
	 * Check if a submission has note data in place.
	 *
	 * @since 2.0.0
	 *
	 * @param array $submission_data Array of form data.
	 *
	 * @return bool
	 */
	private function has_note( array $submission_data ): bool {
		$keys = array_keys( $submission_data );
		$has_text_area = false;
		foreach( $keys as $key ) {
			if (
				str_contains( $key, 'custom_text_area' ) &&
				! empty( $submission_data[ $key ]['val'] )
			) {
				$has_text_area = true;
				break;
			}
		}
		return $has_text_area;
	}

	/**
	 * Get the content of the first found note submitted to a form.
	 *
	 * @since 2.0.0
	 *
	 * @param $submission_data
	 * @return string
	 */
	private function get_note_content( $submission_data ): string {
		$note = '';
		foreach ( $submission_data as $key => $data ) {
			if ( str_contains( $key, 'custom_text_area' ) ) {
				$note .= $data['val'];
				break;
			}
		}
		return $note;
	}

	/**
	 * Get the content of every text area (note) submitted to a form.
	 *
	 * @since 2026-08-18
	 *
	 * @param array $submission_data Array of form data.
	 *
	 * @return array List of note content strings, one per submitted text area.
	 */
	private function get_note_contents( $submission_data ) {
		$notes = [];

		if ( ! is_array( $submission_data ) ) {
			return $notes;
		}

		foreach ( $submission_data as $key => $data ) {
			if ( false === strpos( $key, 'custom_text_area' ) ) {
				continue;
			}

			$content = is_array( $data ) ? ( $data['val'] ?? '' ) : '';
			if ( '' === $content ) {
				continue;
			}

			$notes[] = $content;
		}

		return $notes;
	}

	/**
	 * Logs a missed API request to our overall log of missed requests.
	 *
	 * @since 2.3.0
	 *
	 * @param string $type    API request type.
	 * @param array  $request The request.
	 */
	public function log_missed_api_request( string $type, array $request ): void {
		$missed_api_requests            = get_option( 'ctct_missed_api_requests', [] );
		$missed_api_requests[][ $type ] = $request;
		update_option( 'ctct_missed_api_requests', $missed_api_requests );

		$this->api_errors_admin_email( $request['form_id'] );
	}

	/**
	 * Processes the list of missed API requests after successful reconnect to the API.
	 *
	 * @since 2.3.0
	 */
	public function clear_missed_api_requests(): void {
		// @TODO Make this compatible with other interactions besides just contact adds.
		// For now we can focus on just contact.

		$missed_api_requests = get_option( 'ctct_missed_api_requests', [] );
		if ( empty( $missed_api_requests ) ) {
			return;
		}

		$result = [];
		foreach ( $missed_api_requests as $key => $request ) {
			foreach ( $request as $type => $the_request ) {
				switch ( $type ) {
					case 'list_add':

						break;
					case 'contact_add_update':
						$args = wp_parse_args(
							$the_request,
							[
								'list'    => '',
								'email'   => '',
								'contact' => '',
								'form_id' => ''
							]
						);

						$result = $this->create_update_contact(
							$args['list'],
							$args['email'],
							$args['contact'],
							$args['form_id']
						);
						break;
				}
				if ( ! empty( $result ) && ! array_key_exists( 'error_key', $result ) ) {
					unset( $missed_api_requests[ $key ] );
				}
			}
		}
		update_option( 'ctct_missed_api_requests', $missed_api_requests );
	}

	/**
	 * Email site administrator email and any custom email address set to be notified of new entries.
	 * This method is meant to notify that there are API errors being detected, and that
	 * a new connection should be established. This will be after temporarily storing a
	 * form submission that will be re-processed once new tokens are established or if API
	 * responses are returning errors. We are not going to worry about listing the form name,
	 * because all forms would be affected.
	 *
	 * @since 2.7.0
	 * @since 2.10.0 Re-using for general API request issues.
	 *
	 * @param int $form_id Form ID to use.
	 */
	protected function api_errors_admin_email( int $form_id = 0 ): void {
		$send_to_addresses[] = get_option( 'admin_email' );
		if ( $form_id ) {
			$custom = get_post_meta( $form_id, '_ctct_email_settings', true );
		}
		if ( ! empty( $custom ) ) {
			$send_to_addresses[] = $custom;
		}
		$title = get_bloginfo( 'blogname' );

		$content = esc_html__(
			'We have detected connection errors for your site, %s%s%s. Potentially a failed signup has been detected and will be retried automatically once a new connection has been established. Otherwise, issues with token refreshing have been detected. Please visit your site and perform the steps to reconnect the plugin at your earliest convenience.',
			'constant-contact-forms'
		);
		$content = sprintf(
			$content,
			sprintf(
				'<a href="%1$s">',
				get_bloginfo( 'url' )
			),
			$title,
			'</a>'
		);
		add_filter( 'wp_mail_content_type', [ $this, 'set_email_type' ] );
		foreach ( $send_to_addresses as $address ) {
			wp_mail(
				$address,
				/**
				 * Filters the email subject to be sent to an admin.
				 *
				 * @since 2.7.0
				 *
				 * @param string $value Constructed email subject.
				 * @param string $value Constant Contact Form ID.
				 */
				apply_filters( 'constant_contact_api_errors_admin_email_subject', esc_html__( 'Detected Constant Contact Forms issues.', 'constant-contact-forms' ), $form_id ),
				$content
			);
		}
		remove_filter( 'wp_mail_content_type', [ $this, 'set_email_type' ] );
	}

	/**
	 * Set our email's content type.
	 *
	 * @since 2.7.0
	 *
	 * @return string
	 */
	public function set_email_type(): string {
		return 'text/html';
	}
}
