<?php
class MW_WP_Form_Form_Test extends WP_UnitTestCase {

	public function tear_down() {
		parent::tear_down();
		_delete_all_data();
	}

	/**
	 * datepicker / monthpicker のオプションは script 要素内で安全な JSON として出力されること。
	 *
	 * @test
	 * @group picker
	 */
	public function picker_options_are_output_as_safe_json() {
		$Form = new MW_WP_Form_Form();
		$js   = json_encode(
			array(
				'dateFormat' => "yy</script><b>'&\"",
				'changeYear' => 'true',
			)
		);

		foreach ( array( 'datepicker', 'monthpicker' ) as $method ) {
			$html = $Form->$method( 'name-1', array( 'js' => $js ) );
			preg_match( '/<script[^>]*>(.*)<\/script>/s', $html, $matches );
			$this->assertNotEmpty( $matches, $method );
			$script = $matches[1];
			$this->assertStringNotContainsString( '<', $script, $method );
			$this->assertStringNotContainsString( '>', $script, $method );
			$this->assertStringNotContainsString( "'&", $script, $method );
			$this->assertStringContainsString( '"changeYear":"true"', $script, $method );

			preg_match( '/\.(?:datepicker|MonthPicker)\((\{.*?\})\);/s', $script, $json );
			$this->assertSame(
				array(
					'dateFormat' => "yy</script><b>'&\"",
					'changeYear' => 'true',
				),
				json_decode( $json[1], true ),
				$method
			);
		}

		// js 属性の書式（JSON 以外）も受け付けること
		$html = $Form->datepicker( 'name-1', array( 'js' => 'showMonthAfterYear: true, changeYear: false' ) );
		$this->assertStringContainsString( '{"showMonthAfterYear":true,"changeYear":false}', $html );

		// 空の場合
		$html = $Form->monthpicker( 'name-1', array( 'js' => '' ) );
		$this->assertStringContainsString( '.MonthPicker({});', $html );
	}

	/**
	 * @test
	 * @group separator
	 */
	public function separator() {
		$Form = new MW_WP_Form_Form();
		$this->assertEquals(
			$Form->hidden( 'name-1[separator]', ',' ),
			$Form->separator( 'name-1', ',' )
		);
	}

	/**
	 * @test
	 * @group children
	 */
	public function children() {
		$Form = new MW_WP_Form_Form();
		$children = array(
			'value-1' => 'value-1-label',
		);
		$this->assertEquals(
			$Form->hidden( '__children[name-1][]', json_encode( $children ) ),
			$Form->children( 'name-1', $children )
		);
	}

	/**
	 * @test
	 * @group generate_attributes
	 */
	public function generate_attributes() {
		$Form = new MW_WP_Form_Form();
		// Pattern: conv-half-alphanumeric
		$this->assertEquals(
			'data-conv-half-alphanumeric="true"',
			trim( $Form->generate_attributes( array(
				'conv-half-alphanumeric' => 'true',
			) ) )
		);

		// Pattern: null
		$this->assertEquals(
			'',
			trim( $Form->generate_attributes( array(
				'conv-half-alphanumeric' => null,
			) ) )
		);

		// Pattern: other
		$this->assertEquals(
			'size="10" maxlength="10"',
			trim( $Form->generate_attributes( array(
				'size'      => 10,
				'maxlength' => 10,
			) ) )
		);
	}

	/**
	 * @test
	 * @group remove_newline_space
	 */
	public function remove_newline_space() {
		$Form = new MW_WP_Form_Form();
		$this->assertEquals(
			'<input type="text" name="name-1" />' . "\n" . '     <input type="text" name="name-1" />',
			$Form->remove_newline_space(
				'<input type="text"      name="name-1" />' . "\n" . '     <input type="text" name="name-1"      />'
			)
		);
	}
}
