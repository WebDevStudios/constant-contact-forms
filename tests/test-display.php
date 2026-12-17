<?php
/**
 * @package ConstantContact_Tests
 * @subpackage Display
 * @author Pluginize
 * @since 1.0.0
 */

class ConstantContact_Display_Test extends WP_UnitTestCase {

	function test_class_exists() {
		$this->assertTrue( class_exists( 'ConstantContact_Display' ) );
	}

	function test_class_access() {
		$this->assertTrue( constant_contact()->get_display() instanceof ConstantContact_Display );
	}

	/**
	 * Render the form title with a given stored heading level.
	 *
	 * @param mixed $heading_level Stored meta value.
	 * @return string
	 */
	private function render_title( $heading_level ): string {
		$form_id = 999999;
		$filter  = function ( $value, $object_id, $meta_key ) use ( $form_id, $heading_level ) {
			return $form_id === (int) $object_id && '_ctct_form_title_heading_level' === $meta_key ? [ $heading_level ] : $value;
		};

		$display = new ConstantContact_Display( constant_contact() );

		add_filter( 'get_post_metadata', $filter, 10, 3 );
		$display->set_specific_form_css( $form_id );
		remove_filter( 'get_post_metadata', $filter, 10 );

		$method = new ReflectionMethod( $display, 'set_form_title' );
		$method->setAccessible( true );

		return $method->invoke( $display, true, $form_id );
	}

	function test_form_title_uses_saved_heading_level() {
		$this->assertSame( '<h2></h2>', $this->render_title( 'h2' ) );
		$this->assertSame( '<h3></h3>', $this->render_title( '' ) );
	}

	function test_form_title_ignores_invalid_saved_heading_level() {
		$this->assertSame( '<h3></h3>', $this->render_title( 'img src=x onerror=alert(1)' ) );
		$this->assertSame( '<h3></h3>', $this->render_title( 'script' ) );
	}

	function test_address_ignores_invalid_saved_fields() {
		$form_id = 999999;
		$filter  = function ( $value, $object_id, $meta_key ) use ( $form_id ) {
			return $form_id === (int) $object_id && '_ctct_address_fields_include' === $meta_key ? [ [ 'city', 'x"><img src=x onerror=alert(1)>' ] ] : $value;
		};

		add_filter( 'get_post_metadata', $filter, 10, 3 );
		$markup = ( new ConstantContact_Display( constant_contact() ) )->address( 'Address', 'address___1', [], '', false, '', $form_id );
		remove_filter( 'get_post_metadata', $filter, 10 );

		$this->assertStringContainsString( 'name="city_address___1"', $markup );
		$this->assertStringNotContainsString( '<img', $markup );
	}

	function test_date_fields_escape_label_placement() {
		$display   = new ConstantContact_Display( constant_contact() );
		$placement = 'x" onfocus=alert(1) y="';

		foreach ( [ 'birthday', 'anniversary' ] as $field ) {
			$markup = $display->$field( 'Date', $field . '___1', '', '', false, false, false, 0, $placement );

			$this->assertStringContainsString( "ctct-$field-label-x&quot; onfocus", $markup );
			$this->assertStringNotContainsString( $placement, $markup );
		}
	}
}
