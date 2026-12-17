<?php
/**
 * @package ConstantContact_Tests
 * @subpackage API
 * @author Pluginize
 * @since 1.0.0
 */

class ConstantContact_API_Test extends WP_UnitTestCase {

	function test_class_exists() {
		$this->assertTrue( class_exists( 'ConstantContact_API' ) );
	}

	function test_class_access() {
		$this->assertTrue( constant_contact()->get_api() instanceof ConstantContact_API );
	}

	/**
	 * Connect with a fake token and mock every API response.
	 *
	 * @param array|WP_Error $response Response to return. Passed by reference so tests can change it.
	 */
	private function mock_api( &$response ): void {
		constant_contact()->get_connect()->e_set( '_ctct_access_token', 'fake-token' );
		delete_transient( 'ctct_lists' );

		add_filter(
			'pre_http_request',
			function () use ( &$response ) {
				return $response;
			}
		);
	}

	private function json_response( int $code, array $body ): array {
		return [
			'headers'  => [],
			'body'     => wp_json_encode( $body ),
			'response' => [ 'code' => $code, 'message' => '' ],
			'cookies'  => [],
		];
	}

	function test_failed_list_request_is_only_cached_briefly() {
		$failures = [
			new WP_Error( 'http_request_failed', 'Operation timed out' ),
			$this->json_response( 500, [ [ 'error_key' => 'server.error', 'error_message' => 'Server error' ] ] ),
		];

		foreach ( $failures as $response ) {
			$this->mock_api( $response );

			$this->assertSame( [], constant_contact()->get_api()->get_lists() );
			$this->assertSame( [], get_transient( 'ctct_lists' ) );
			$this->assertLessThanOrEqual( time() + 5 * MINUTE_IN_SECONDS, (int) get_option( '_transient_timeout_ctct_lists' ) );
			remove_all_filters( 'pre_http_request' );
		}
	}

	function test_failed_list_request_is_distinguished_from_no_lists() {
		$api       = constant_contact()->get_api();
		$responses = [
			'no lists'      => [ true, $this->json_response( 200, [ 'lists' => [] ] ) ],
			'timeout'       => [ false, new WP_Error( 'http_request_failed', 'Operation timed out' ) ],
			'API error'     => [ false, $this->json_response( 500, [ [ 'error_key' => 'server.error', 'error_message' => 'Server error' ] ] ) ],
			'gateway error' => [ false, array_merge( $this->json_response( 502, [] ), [ 'body' => '<html>Bad Gateway</html>' ] ) ],
		];

		foreach ( $responses as $label => [ $expected, $response ] ) {
			$this->mock_api( $response );

			$this->assertSame( [], $api->get_lists( true ), $label );
			$this->assertSame( $expected, $api->were_lists_retrieved(), $label );
			remove_all_filters( 'pre_http_request' );
		}
	}

	function test_getters_return_arrays_when_a_request_throws() {
		constant_contact()->get_connect()->e_set( '_ctct_access_token', 'fake-token' );

		foreach ( [ new Exception( 'Test exception' ), new TypeError( 'Test error' ) ] as $throwable ) {
			delete_transient( 'constant_contact_acct_info' );
			delete_transient( 'ctct_contact' );
			delete_transient( 'ctct_lists' );
			add_filter(
				'pre_http_request',
				function () use ( $throwable ) {
					throw $throwable;
				}
			);

			$this->assertSame( [], constant_contact()->get_api()->get_account_info() );
			$this->assertSame( [], constant_contact()->get_api()->get_contacts() );
			$this->assertSame( [], constant_contact()->get_api()->get_lists() );
			$this->assertSame( '', constant_contact()->get_api()->get_disclosure_info() );
			remove_all_filters( 'pre_http_request' );
		}

		// A thrown request isn't cached.
		$this->assertFalse( get_transient( 'constant_contact_acct_info' ) );
		$this->assertFalse( get_transient( 'ctct_contact' ) );
	}

	function test_failed_list_request_keeps_cached_lists() {
		$lists    = [ [ 'list_id' => 'abc', 'name' => 'Newsletter' ] ];
		$response = $this->json_response( 200, [ 'lists' => $lists ] );
		$this->mock_api( $response );

		$this->assertSame( $lists, constant_contact()->get_api()->get_lists() );

		// A forced refresh, such as a list sync, fails.
		$response = new WP_Error( 'http_request_failed', 'Operation timed out' );
		constant_contact()->get_api()->get_lists( true );

		$this->assertSame( $lists, constant_contact()->get_api()->get_lists() );
	}
}
