<?php
/**
 * @package ConstantContact_Tests
 * @subpackage ProcessForm
 * @author Pluginize
 * @since 1.0.0
 */

class ConstantContact_Process_Form_Test extends WP_UnitTestCase {

	function test_class_exists() {
		$this->assertTrue( class_exists( 'ConstantContact_Process_Form' ) );
	}

	function test_class_access() {
		$this->assertTrue( constant_contact()->get_process_form() instanceof ConstantContact_Process_Form );
	}

	function test_non_ajax_submission_keeps_apostrophes_without_slashes() {
		$process_form = constant_contact()->get_process_form();
		$form_id      = self::factory()->post->create( [ 'post_type' => 'ctct_forms' ] );

		update_post_meta( $form_id, '_ctct_verify_key', 'verify' );
		update_post_meta(
			$form_id,
			'custom_fields_group',
			[
				[ '_ctct_map_select' => 'email', '_ctct_field_label' => 'Email' ],
				[ '_ctct_map_select' => 'last_name', '_ctct_field_label' => 'Last name' ],
			]
		);

		[ $email_key, $name_key ] = array_keys( $process_form->get_original_fields( $form_id ) );

		// WordPress slashes $_POST on every request.
		$_POST = wp_slash(
			[
				'ctct-submitted' => 'Send',
				'ctct-id'        => (string) $form_id,
				'ctct-verify'    => 'verify',
				'ctct_time'      => (string) ( current_time( 'timestamp' ) - MINUTE_IN_SECONDS ),
				$email_key       => "o'brien@example.com",
				$name_key        => "O'Brien",
			]
		);

		$result = $process_form->process_form();
		$_POST  = [];

		$this->assertSame( 'success', $result['status'] );

		$values = wp_list_pluck( $result['values'], 'value', 'key' );
		$this->assertSame( "o'brien@example.com", $values[ $email_key ] );
		$this->assertSame( "O'Brien", $values[ $name_key ] );
	}
}
