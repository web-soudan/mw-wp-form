<?php
class MW_WP_Form_Exec_Shortcode_Test extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	protected $form_id;

	/**
	 * @var string
	 */
	protected $form_key;

	/**
	 * @var callable|null
	 */
	protected $pre_kses_callback;

	public function set_up() {
		parent::set_up();

		$this->form_id  = $this->factory->post->create(
			array(
				'post_type'   => MWF_Config::NAME,
				'post_status' => 'publish',
			)
		);
		$this->form_key = MWF_Functions::get_form_key_from_form_id( $this->form_id );

		add_shortcode(
			'mwform_test_sample',
			function () {
				return 'SAMPLE-OUTPUT';
			}
		);
	}

	public function tear_down() {
		MW_WP_Form_Data::connect( $this->form_key )->clear_values();
		remove_shortcode( 'mwform_test_sample' );
		if ( $this->pre_kses_callback ) {
			remove_filter( 'pre_kses', $this->pre_kses_callback );
		}
		parent::tear_down();
		_delete_all_data();
	}

	/**
	 * Render the complete page with the given complete message and value.
	 *
	 * @param string $complete_message Complete message.
	 * @param string $value            Value of name-1.
	 * @return string
	 */
	protected function _render_complete_page( $complete_message, $value ) {
		$Setting = new MW_WP_Form_Setting( $this->form_id );
		$Setting->set( 'complete_message', $complete_message );
		$Setting->save();

		$Data = MW_WP_Form_Data::connect( $this->form_key );
		$Data->set( 'name-1', $value );
		$Data->set_view_flg( 'complete' );

		$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
		return $Exec_Shortcode->initialize( array( 'key' => $this->form_id ) );
	}

	/**
	 * Render the input or confirm page with the given values.
	 *
	 * @param string $view_flg input|confirm.
	 * @param string $value    Value of name-1 and name-2.
	 * @return string
	 */
	protected function _render_form_page( $view_flg, $value ) {
		wp_update_post(
			array(
				'ID'           => $this->form_id,
				'post_content' => '[mwform_text name="name-1"] [mwform_textarea name="name-2"] [mwform_hidden name="name-3"]',
			)
		);

		$Data = MW_WP_Form_Data::connect( $this->form_key );
		$Data->set( 'name-1', $value );
		$Data->set( 'name-2', $value );
		$Data->set( 'name-3', $value );
		$Data->set_view_flg( $view_flg );

		$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
		return $Exec_Shortcode->initialize( array( 'key' => $this->form_id ) );
	}

	/**
	 * Render the page through do_shortcode() like the_content does.
	 *
	 * @param callable $render     Function that returns the output of [mwform_formkey].
	 * @param bool     $run_twice  Whether to run do_shortcode() again on the result (e.g. by a theme).
	 * @return string
	 */
	protected function _render_in_content( $render, $run_twice = false ) {
		add_shortcode( 'mwform_test_formkey', $render );
		$html = do_shortcode( '<p>[mwform_test_formkey]</p>' );
		if ( $run_twice ) {
			$html = do_shortcode( $html );
		}
		remove_shortcode( 'mwform_test_formkey' );
		return $html;
	}

	/**
	 * Add a pre_kses filter that changes the content.
	 */
	protected function _add_pre_kses_filter() {
		$this->pre_kses_callback = function ( $content ) {
			return preg_replace( array( '/&#0*91;/', '/&#0*93;/' ), array( '[', ']' ), $content );
		};
		add_filter( 'pre_kses', $this->pre_kses_callback );
	}

	/**
	 * Values are displayed as text on the complete page.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__value() {
		$html = $this->_render_complete_page( 'Reference: {name-1}', 'value-1' );
		$this->assertStringContainsString( 'Reference: value-1', $html );
	}

	/**
	 * Brackets written in the complete message are displayed as text.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_in_message() {
		$html = $this->_render_complete_page( '[mwform_test_sample] {name-1}', 'value-1' );
		$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
		$this->assertMatchesRegularExpression( '/&#x5B;mwform_test_sample&#x5D; value-1/', $html );
		$this->assertStringContainsString( 'class="mw_wp_form mw_wp_form_complete"', $html );
	}

	/**
	 * Brackets in values are displayed as text.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_in_value() {
		foreach ( $this->_values_with_brackets() as $value ) {
			$html = $this->_render_complete_page( 'Reference: {name-1}', $value );
			$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
			$this->assertMatchesRegularExpression( '/Reference: &#x5[Bb];/', $html );
			$this->assertStringContainsString( '<!-- end .mw_wp_form --></div>', $html );
			$this->assertStringNotContainsString( '[', $html );
		}
	}

	/**
	 * Brackets in values are displayed as text even if the content is changed by the pre_kses filter.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_in_value_with_pre_kses_filter() {
		$this->_add_pre_kses_filter();

		foreach ( $this->_values_with_brackets() as $value ) {
			$html = $this->_render_complete_page( 'Reference: {name-1}', $value );
			$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
			$this->assertMatchesRegularExpression( '/Reference: &#x5[Bb];/', $html );
			$this->assertStringNotContainsString( '[', $html );
		}
	}

	/**
	 * Brackets in values are displayed as text when the page is rendered in the content.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_in_value_in_content() {
		foreach ( array( false, true ) as $run_twice ) {
			foreach ( array_merge( $this->_values_with_brackets(), array( '&lbrack;mwform_test_sample&rbrack;' ) ) as $value ) {
				$html = $this->_render_in_content(
					function () use ( $value ) {
						return $this->_render_complete_page( 'Reference: {name-1}', $value );
					},
					$run_twice
				);
				$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
				$this->assertStringNotContainsString( '[', $html );
				$this->assertStringContainsString( 'class="mw_wp_form mw_wp_form_complete"', $html );
			}
		}
	}

	/**
	 * Character references of brackets are displayed as text. The result does not depend on the version of WordPress.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__character_references_of_brackets_are_displayed_as_text() {
		$cases = array(
			array( 'Reference: {name-1}', '[mwform_test_sample]' ),
			array( 'Reference: {name-1}', '&#91;mwform_test_sample&#93;' ),
			array( 'Reference: &#91;mwform_test_sample&#93; {name-1}', 'value-1' ),
		);

		foreach ( $cases as $case ) {
			$html = $this->_render_in_content(
				function () use ( $case ) {
					return $this->_render_complete_page( $case[0], $case[1] );
				}
			);
			$this->assertStringNotContainsString( '&#91;', $html );
			$this->assertStringNotContainsString( '&#93;', $html );
			$this->assertStringNotContainsString( '[', $html );
			$this->assertStringContainsString( '&#x5B;mwform_test_sample&#x5D;', $html );

			// The output can be processed again, e.g. by themes.
			$html = do_shortcode( do_shortcode( $html ) );
			$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
			$this->assertStringContainsString( '&#x5B;mwform_test_sample&#x5D;', $html );
		}
	}

	/**
	 * Brackets are displayed as text when the output is sanitized again by another shortcode.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_in_value_in_sanitizing_shortcode() {
		add_shortcode(
			'mwform_test_wrapper',
			function ( $attributes, $content ) {
				return wp_kses_post( do_shortcode( $content ) );
			}
		);

		foreach ( $this->_values_with_brackets() as $value ) {
			add_shortcode(
				'mwform_test_formkey',
				function () use ( $value ) {
					return $this->_render_complete_page( 'Reference: {name-1}', $value );
				}
			);
			$html = do_shortcode( '[mwform_test_wrapper][mwform_test_formkey][/mwform_test_wrapper]' );
			$this->assertStringNotContainsString( '[', $html, $value );

			$html = do_shortcode( $html . '[mwform_test_sample]' );
			$this->assertSame( 1, substr_count( $html, 'SAMPLE-OUTPUT' ), $value );
		}

		remove_shortcode( 'mwform_test_formkey' );
		remove_shortcode( 'mwform_test_wrapper' );
	}

	/**
	 * Brackets added by the mwform_complete_content filter are displayed as text.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_added_by_filter_in_content() {
		$callback = function ( $content ) {
			return $content . '&#91;mwform_test_sample&#93;[mwform_test_sample]';
		};
		add_filter( 'mwform_complete_content_' . $this->form_key, $callback );

		$html = $this->_render_in_content(
			function () {
				return $this->_render_complete_page( 'Reference: {name-1}', 'value-1' );
			},
			true
		);

		remove_filter( 'mwform_complete_content_' . $this->form_key, $callback );

		$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
		$this->assertStringContainsString( '&#x5B;mwform_test_sample&#x5D;&#x5B;mwform_test_sample&#x5D;', $html );
	}

	/**
	 * Character references of brackets in values are displayed as text on the input and confirm page.
	 *
	 * @test
	 * @group form_page
	 */
	public function form_page__character_references_in_value_in_content() {
		foreach ( array( 'input', 'confirm' ) as $view_flg ) {
			foreach ( array( '&#91;mwform_test_sample&#93;', '&#091;mwform_test_sample&#093;', '&#x5b;mwform_test_sample&#x5d;', '&lbrack;mwform_test_sample&rbrack;' ) as $value ) {
				$html = $this->_render_in_content(
					function () use ( $view_flg, $value ) {
						return $this->_render_form_page( $view_flg, $value );
					},
					true
				);
				$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
				$this->assertDoesNotMatchRegularExpression( '/&#0*9[13];/', $html );
				$this->assertStringNotContainsString( '[', $html );
				$this->assertStringContainsString( 'mwform_test_sample', $html );
			}
		}
	}

	/**
	 * Brackets written in the complete message are displayed as text when the page is rendered in the content.
	 *
	 * @test
	 * @group complete_page
	 */
	public function complete_page__brackets_in_message_in_content() {
		foreach ( array( false, true ) as $run_twice ) {
			$html = $this->_render_in_content(
				function () {
					return $this->_render_complete_page( '[mwform_test_sample] {name-1}', 'value-1' );
				},
				$run_twice
			);
			$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
			$this->assertStringContainsString( '&#x5B;mwform_test_sample&#x5D; value-1', $html );
		}
	}

	/**
	 * Brackets in values are displayed as text on the input and confirm page.
	 *
	 * @test
	 * @group form_page
	 */
	public function form_page__brackets_in_value_in_content() {
		foreach ( array( 'input', 'confirm' ) as $view_flg ) {
			foreach ( array( false, true ) as $run_twice ) {
				foreach ( array( '[mwform_test_sample]', '[mwform_test_sample][/mwform_test_sample]' ) as $value ) {
					$html = $this->_render_in_content(
						function () use ( $view_flg, $value ) {
							return $this->_render_form_page( $view_flg, $value );
						},
						$run_twice
					);
					$this->assertStringNotContainsString( 'SAMPLE-OUTPUT', $html );
					$this->assertStringContainsString( 'class="mw_wp_form mw_wp_form_' . $view_flg, $html );
					$this->assertStringContainsString( 'value="&#x5B;mwform_test_sample&#x5D;', $html );
					$this->assertStringNotContainsString( '[', $html );
					if ( 'confirm' === $view_flg ) {
						$this->assertMatchesRegularExpression( '@<p>&#x5B;mwform_test_sample&#x5D;(&#x5B;/mwform_test_sample&#x5D;)?\s*<input type="hidden" name="name-1"@', $html );
					} else {
						$this->assertMatchesRegularExpression( '@<textarea[^>]*>&#x5B;mwform_test_sample&#x5D;@', $html );
					}
				}
			}
		}
	}

	/**
	 * @return array
	 */
	protected function _values_with_brackets() {
		return array(
			'[mwform_test_sample]',
			'[/mwform_complete_message][mwform_test_sample]',
			'[mwform_test_sample][/mwform_test_sample]',
			'&#91;/mwform_complete_message&#93;&#91;mwform_test_sample&#93;',
			'&#x5b;/mwform_complete_message&#x5d;&#x5b;mwform_test_sample&#x5d;',
			'&#091;mwform_test_sample&#093;',
			'&#0091;mwform_test_sample&#0093;',
		);
	}
}
