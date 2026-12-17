<?php
/**
 * @package ConstantContact_Tests
 * @subpackage BuilderFields
 * @author Pluginize
 * @since 1.0.0
 */

class ConstantContact_Builder_Fields_Test extends WP_UnitTestCase {

	function test_class_exists() {
		$this->assertTrue( class_exists( 'ConstantContact_Builder_Fields' ) );
	}

	function test_class_access() {
		$this->assertTrue( constant_contact()->get_builder_fields() instanceof ConstantContact_Builder_Fields );
	}

	function test_heading_level_is_restricted_on_save() {
		( new ConstantContact_Builder_Fields( constant_contact() ) )->custom_input_css_metabox();

		$field = cmb2_get_metabox( 'ctct_1_custom_input_css_metabox', 999999, 'post' )->get_field( '_ctct_form_title_heading_level' );

		$this->assertSame( 'h2', $field->sanitization_cb( 'h2' ) );
		$this->assertSame( 'h3', $field->sanitization_cb( 'img src=x onerror=alert(1)' ) );
		$this->assertSame( 'h3', $field->sanitization_cb( [ 'h1' ] ) );
	}
}
