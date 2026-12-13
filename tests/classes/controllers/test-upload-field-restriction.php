<?php
class MW_WP_Form_Upload_Field_Restriction_Controller_Test extends WP_UnitTestCase {

	public function tear_down() {
		parent::tear_down();
		_delete_all_data();
	}

	/**
	 * Create a mw-wp-form post saved before 5.2.
	 *
	 * @param string $content Post content.
	 * @return int Post ID.
	 */
	protected function _create_saved_form( $content ) {
		global $wpdb;

		$post_id = $this->factory->post->create( array( 'post_type' => MWF_Config::NAME ) );
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );

		return $post_id;
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function new_form_can_not_have_upload_fields() {
		$post_id = $this->factory->post->create(
			array(
				'post_type'    => MWF_Config::NAME,
				'post_content' => '[mwform_text name="a"][mwform_file name="b"][mwform_image name="c"]',
			)
		);

		$this->assertSame( '[mwform_text name="a"]', get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function saved_upload_fields_are_kept() {
		$post_id = $this->_create_saved_form( '[mwform_file name="a"]<p>[mwform_image name="b"]</p>' );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '[mwform_text name="x"][mwform_file name="a"]<p>[mwform_image name="b"]</p>',
			)
		);

		$this->assertSame(
			'[mwform_text name="x"][mwform_file name="a"]<p>[mwform_image name="b"]</p>',
			get_post_field( 'post_content', $post_id )
		);
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function upload_fields_can_not_be_added_or_changed() {
		$post_id = $this->_create_saved_form( '[mwform_file name="a"]' );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '[mwform_file name="a"][mwform_file name="a"][mwform_file name="b"][mwform_image name="a" show_error="false"]',
			)
		);

		$this->assertSame( '[mwform_file name="a"]', get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function upload_fields_can_be_removed() {
		$post_id = $this->_create_saved_form( '[mwform_file name="a"][mwform_image name="b"]' );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '[mwform_image name="b"]',
			)
		);
		$this->assertSame( '[mwform_image name="b"]', get_post_field( 'post_content', $post_id ) );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '[mwform_image name="b"][mwform_file name="a"]',
			)
		);
		$this->assertSame( '[mwform_image name="b"]', get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function other_content_is_not_changed() {
		$content = '[[mwform_file name="a"]][mwform_filepicker name="b"]<p>"quote" \\backslash</p>';
		$post_id = $this->factory->post->create(
			array(
				'post_type'    => MWF_Config::NAME,
				'post_content' => wp_slash( $content ),
			)
		);
		$this->assertSame( $content, get_post_field( 'post_content', $post_id ) );

		$post_id = $this->factory->post->create(
			array(
				'post_type'    => MWF_Config::NAME,
				'post_content' => wp_slash( $content . '[mwform_file name="c"]' ),
			)
		);
		$this->assertSame( $content, get_post_field( 'post_content', $post_id ) );

		$post_id = $this->factory->post->create(
			array(
				'post_type'    => 'post',
				'post_content' => '[mwform_file name="a"]',
			)
		);
		$this->assertSame( '[mwform_file name="a"]', get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function nested_upload_fields_are_removed() {
		$contents = array(
			'[mwform_[mwform_file]file name="b"]'                       => '',
			'[mwform_[mwform_image]file name="b"]'                      => '',
			'[mwform_[mwform_[mwform_file]file]image name="b"]'         => '',
			'[mwform_[mwform_file name="c"]file name="b"]'              => '',
			'[mwform_file [mwform_image] name="b"]'                     => ' name="b"]',
			'[mwform_[mwform_file]file name="a"][mwform_file name="a"]' => '[mwform_file name="a"]',
			'[mwform_[mwform_file]file name="a"]'                       => '[mwform_file name="a"]',
		);

		foreach ( $contents as $content => $expected ) {
			$removed = array();
			$this->assertSame(
				$expected,
				MW_WP_Form_Upload_Field_Restriction_Controller::filter_content( $content, '[mwform_file name="a"]', $removed ),
				$content
			);
			$this->assertNotEmpty( $removed, $content );
		}

		// The saved one is kept, and the outer brackets are not a shortcode.
		$content = '[mwform_[mwform_file name="a"]file name="b"]';
		$this->assertSame(
			$content,
			MW_WP_Form_Upload_Field_Restriction_Controller::filter_content( $content, '[mwform_file name="a"]' )
		);
		$this->assertSame(
			array( 'a' ),
			MW_WP_Form_Upload_Field_Restriction_Controller::get_displayed_field_names( $content )
		);

		$post_id = $this->factory->post->create(
			array(
				'post_type'    => MWF_Config::NAME,
				'post_content' => wp_slash( '[mwform_text name="a"][mwform_[mwform_file]file name="b"]' ),
			)
		);
		$this->assertSame( '[mwform_text name="a"]', get_post_field( 'post_content', $post_id ) );
		$this->assertSame(
			array(),
			MW_WP_Form_Upload_Field_Restriction_Controller::get_displayed_field_names( get_post_field( 'post_content', $post_id ) )
		);
	}

	/**
	 * @test
	 * @group get_displayed_field_names
	 */
	public function get_displayed_field_names() {
		$contents = array(
			'[mwform_file name="a"]'                                => array( 'a' ),
			'[mwform_image name="a"]'                               => array( 'a' ),
			"[mwform_file name='a'] [mwform_image name=b]"          => array( 'a', 'b' ),
			'[mwform_file id="x" name="a" /]'                       => array( 'a' ),
			"<p>[mwform_file\nname=\"a\"]</p>"                    => array( 'a' ),
			'[mwform_file name="a"][mwform_file name="a"]'          => array( 'a' ),
			'[mwform_file name="1"]'                                => array( '1' ),
			'[mwform_file]'                                         => array(),
			'[mwform_file name=""]'                                 => array(),
			'[mwform_text name="a"]'                                => array(),
			'[mwform_filepicker name="a"]'                          => array(),
			'[mwform_file-x name="a"]'                              => array(),
			'[mwform_file name="a"'                                 => array(),
			// Displayed as text.
			'[[mwform_file name="a"]]'                              => array(),
			'[[mwform_image name="a"]] [mwform_file name="b"]'      => array( 'b' ),
			'&#91;mwform_file name="a"&#93;'                        => array(),
			'&#091;mwform_file name="a"&#093;'                      => array(),
			// Shortcodes in HTML attributes are not displayed as upload fields.
			'<a href="#" title=\'[mwform_file name="a"]\'>link</a>' => array(),
			'<input title=\'[mwform_file name="a"]\' />'            => array(),
			// HTML comments are not displayed.
			'<!-- [mwform_file name="a"] -->'                       => array(),
			"<!--\n[mwform_image name=\"a\"]\n-->[mwform_file name=\"b\"]" => array( 'b' ),
			// The outer brackets are not a shortcode.
			'[mwform_[mwform_file]file name="a"]'                   => array(),
			'[mwform_[mwform_file name="b"]file name="a"]'          => array( 'b' ),
			// Not escaped because there is a closing tag.
			'[[mwform_file name="a"]] [/mwform_file]'               => array( 'a' ),
		);

		foreach ( $contents as $content => $expected ) {
			$this->assertSame(
				$expected,
				MW_WP_Form_Upload_Field_Restriction_Controller::get_displayed_field_names( $content ),
				$content
			);
		}
	}

	/**
	 * @test
	 * @group get_displayed_field_names
	 */
	public function get_displayed_field_names__shortcodes_are_restored() {
		global $shortcode_tags;

		$called = 0;
		add_shortcode(
			'mwform_test_other',
			function () use ( &$called ) {
				$called++;
				return '[mwform_file name="c"]';
			}
		);
		$before = $shortcode_tags;

		$this->assertSame(
			array( 'a' ),
			MW_WP_Form_Upload_Field_Restriction_Controller::get_displayed_field_names( '[mwform_test_other][mwform_file name="a"]' )
		);
		$this->assertSame( 0, $called );
		$this->assertSame( $before, $shortcode_tags );

		remove_shortcode( 'mwform_test_other' );
	}

	/**
	 * The result must be the same as the upload fields in the displayed form.
	 *
	 * @test
	 * @group get_displayed_field_names
	 */
	public function get_displayed_field_names__same_as_displayed_form() {
		$contents = array(
			'[mwform_file name="a"] [mwform_image name="b"]',
			"[mwform_file name='a'] [mwform_image name=b]",
			'[[mwform_file name="a"]] [mwform_image name="b"]',
			'<!-- [mwform_file name="a"] --> [mwform_text name="b"]',
			'<p>[mwform_file name="a"]</p><!-- [mwform_image name="b"] -->',
			'[mwform_[mwform_file]file name="a"]',
			'[mwform_[mwform_file name="b"]file name="a"]',
			'[[mwform_file name="a"]] [/mwform_file]',
			'&#91;mwform_file name="a"&#93; [mwform_text name="b"]',
			'<script>[mwform_file name="a"]</script>',
			'<input title=\'[mwform_file name="a"]\' /> [mwform_text name="b"]',
			'<a href="#" title=\'[mwform_file name="a"]\'>link</a>',
			"[mwform_file\nname=\"a\"]\n\n[mwform_image name=\"b\"]",
		);

		foreach ( $contents as $content ) {
			$form_id = $this->_create_saved_form( $content );
			wp_publish_post( $form_id );
			$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );

			$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
			$html           = $Exec_Shortcode->initialize( array( 'key' => $form_id ) );
			MW_WP_Form_Data::connect( $form_key )->clear_values();

			preg_match_all( '/<input type="file" name="([^"]+)"/', $html, $matches );
			$displayed = array_values( array_unique( $matches[1] ) );
			sort( $displayed );

			$names = MW_WP_Form_Upload_Field_Restriction_Controller::get_displayed_field_names( $content );
			sort( $names );

			$this->assertSame( $displayed, $names, $content );
		}
	}

	/**
	 * Return the names of the fields whose files are passed to the upload process.
	 *
	 * @param int      $form_id  Form ID.
	 * @param string[] $names    Names of the posted files.
	 * @param callable $callback Function that is called while the token is set.
	 * @return string[]
	 */
	protected function _get_names_passed_to_upload( $form_id, array $names, $callback = null ) {
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );

		MW_WP_Form_Csrf::save_token();

		// An image is used, because it is an allowed file type on every site (e.g. txt is not allowed on old multisite).
		$tmp_file = wp_tempnam( 'mwform-test.png' );
		file_put_contents(
			$tmp_file,
			base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' )
		);
		$files = array();
		foreach ( $names as $name ) {
			$files[ $name ] = array(
				'name'     => 'test.png',
				'type'     => 'image/png',
				'tmp_name' => $tmp_file,
				'error'    => UPLOAD_ERR_OK,
				'size'     => filesize( $tmp_file ),
			);
		}

		$Main = new class() extends MW_WP_Form_Main_Controller {
			/**
			 * Run the upload process.
			 *
			 * @param string $form_key Form key.
			 * @param array  $files    $_FILES.
			 */
			public function file_upload( $form_key, $files ) {
				$this->Data       = MW_WP_Form_Data::connect( $form_key, array(), $files );
				$this->Validation = new MW_WP_Form_Validation( $form_key );
				$this->_file_upload();
			}
		};
		$Main->file_upload( $form_key, $files );

		// The temporary directory of a field is created when its file is passed to the upload process.
		$passed = array();
		foreach ( $names as $name ) {
			if ( is_dir( MW_WP_Form_Directory::generate_user_file_dirpath( $form_id, $name ) ) ) {
				$passed[] = $name;
			}
		}

		MW_WP_Form_Directory::do_empty( MW_WP_Form_Directory::generate_user_dirpath( $form_id ), true );
		unlink( $tmp_file );
		MW_WP_Form_Data::connect( $form_key )->clear_values();

		return $passed;
	}

	/**
	 * Return the names of the upload fields in the displayed form.
	 *
	 * @param int    $form_id  Form ID.
	 * @param string $view_flg input|confirm.
	 * @return string[]
	 */
	protected function _get_names_in_displayed_form( $form_id, $view_flg = 'input' ) {
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );

		MW_WP_Form_Data::connect( $form_key )->set_view_flg( $view_flg );
		$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
		$html           = $Exec_Shortcode->initialize( array( 'key' => $form_id ) );
		MW_WP_Form_Data::connect( $form_key )->clear_values();

		$this->assertStringContainsString( 'class="mw_wp_form mw_wp_form_' . $view_flg, $html );

		preg_match_all( '/<input type="file" name="([^"]+)"/', $html, $matches );
		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Files are passed to the upload process only when the field is displayed in the form.
	 *
	 * @test
	 * @group file_upload
	 */
	public function files_of_fields_that_are_not_displayed_are_not_uploaded() {
		$form_id = $this->_create_saved_form(
			'[mwform_file name="displayed"] [[mwform_file name="escaped"]] <!-- [mwform_file name="commented"] -->'
			. ' [mwform_[mwform_text]file name="nested"] [mwform_text name="text"]'
		);
		wp_publish_post( $form_id );

		$this->assertSame(
			array( 'displayed' ),
			$this->_get_names_passed_to_upload( $form_id, array( 'displayed', 'escaped', 'commented', 'nested', 'text', 'unknown' ) )
		);
	}

	/**
	 * Form contents whose upload fields are not written as they are in the saved content.
	 *
	 * @return array
	 */
	protected function _contents_without_saved_upload_fields() {
		return array(
			'unknown HTML tag'      => '[mwform_<x>file name="b"]',
			'script tag'            => '[mwform_<script></script>file name="b"]',
			'control character'     => "[mwform_\x01file name=\"b\"]",
			'closing tag'           => '[[mwform_file name="b"]] [/mwform_<x>file]',
			'{name}'                => '[mwform_{zzz}file name="b"]',
			'unknown HTML tag, img' => '[mwform_<x>image name="b"]',
			'with a saved field'    => '[mwform_file name="a"] [mwform_<x>file name="b"]',
			'other shortcode name'  => '[mwform_image name="a"] [mwform_<x>file name="a"]',
		);
	}

	/**
	 * Upload fields that are not written in the saved content are not displayed, and their files are not accepted.
	 *
	 * @test
	 * @group saved_field
	 */
	public function upload_fields_that_are_not_in_saved_content_do_not_work() {
		foreach ( $this->_contents_without_saved_upload_fields() as $label => $content ) {
			$form_id = $this->_create_saved_form( $content );
			wp_publish_post( $form_id );

			// The saved fields are still displayed and accepted.
			$saved = array();
			foreach ( MW_WP_Form_Upload_Field_Restriction_Controller::get_saved_field_names( $form_id ) as $shortcode_name => $names ) {
				$this->assertNotContains( 'b', $names, $label );
				if ( 'mwform_file' === $shortcode_name || ! str_contains( $content, '[mwform_<x>file name="a"]' ) ) {
					$saved = array_merge( $saved, $names );
				}
			}

			foreach ( array( 'input', 'confirm' ) as $view_flg ) {
				$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
				MW_WP_Form_Data::connect( $form_key )->set_view_flg( $view_flg );
				$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
				$html           = $Exec_Shortcode->initialize( array( 'key' => $form_id ) );
				MW_WP_Form_Data::connect( $form_key )->clear_values();

				$this->assertStringContainsString( 'class="mw_wp_form mw_wp_form_' . $view_flg, $html, $label );
				$this->assertSame(
					'input' === $view_flg ? substr_count( $content, '[mwform_file name="a"]' ) + substr_count( $content, '[mwform_image name="a"]' ) : 0,
					substr_count( $html, 'type="file"' ),
					$label . ' ' . $view_flg
				);
			}

			$this->assertSame(
				str_contains( $content, 'name="a"' ) ? array( 'a' ) : array(),
				$this->_get_names_passed_to_upload( $form_id, array( 'a', 'b' ) ),
				$label
			);
		}
	}

	/**
	 * Upload fields that are added by filters or other shortcodes are not displayed, and their files are not accepted.
	 *
	 * @test
	 * @group saved_field
	 */
	public function upload_fields_added_by_filters_or_other_shortcodes_do_not_work() {
		$form_id = $this->_create_saved_form( '[mwform_file name="a"] [mwform_test_fields]' );
		wp_publish_post( $form_id );
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );

		add_shortcode(
			'mwform_test_fields',
			function () {
				return do_shortcode( '[mwform_file name="shortcode"][mwform_text name="text"]' );
			}
		);
		$raw_filter = function ( $content ) {
			return $content . '[mwform_file name="raw_filter"]';
		};
		$filter     = function ( $content ) {
			return $content . '[mwform_image name="filter"]';
		};
		add_filter( 'mwform_post_content_raw_' . $form_key, $raw_filter );
		add_filter( 'mwform_post_content_' . $form_key, $filter );

		$displayed = $this->_get_names_in_displayed_form( $form_id );
		$passed    = $this->_get_names_passed_to_upload( $form_id, array( 'a', 'shortcode', 'raw_filter', 'filter' ) );

		remove_filter( 'mwform_post_content_raw_' . $form_key, $raw_filter );
		remove_filter( 'mwform_post_content_' . $form_key, $filter );
		remove_shortcode( 'mwform_test_fields' );

		$this->assertSame( array( 'a' ), $displayed );
		$this->assertSame( array( 'a' ), $passed );
	}

	/**
	 * Upload fields that are written in the saved content keep working.
	 *
	 * @test
	 * @group saved_field
	 */
	public function upload_fields_in_saved_content_keep_working() {
		$contents = array(
			'[mwform_file name="a"] [mwform_image name="b"]',
			"[mwform_file name='a'] [mwform_image name=b]",
			'<p>[mwform_file name="a" id="x" class="y" show_error="false"]</p><div>[mwform_image name="b" /]</div>',
			"[mwform_file\nname=\"a\"]\n\n[mwform_image name=\"b\"]",
			'[mwform_text name="t"] [mwform_file name="a"] [[mwform_file name="c"]] [mwform_image name="b"] <!-- [mwform_image name="d"] -->',
			'[mwform_file name="a"][mwform_file name="a"][mwform_image name="b"]',
		);

		foreach ( $contents as $content ) {
			$form_id = $this->_create_saved_form( $content );
			wp_publish_post( $form_id );

			$this->assertTrue( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, 'a', 'mwform_file' ), $content );
			$this->assertTrue( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, 'b', 'mwform_image' ), $content );
			$this->assertFalse( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, 'c' ), $content );
			$this->assertSame( array( 'a', 'b' ), $this->_get_names_in_displayed_form( $form_id ), $content );
			$this->assertSame(
				array( 'a', 'b' ),
				$this->_get_names_passed_to_upload( $form_id, array( 'a', 'b', 'c', 'd', 't' ) ),
				$content
			);

			// The fields keep working after the form is saved again.
			wp_update_post(
				array(
					'ID'           => $form_id,
					'post_content' => wp_slash( $content ),
				)
			);
			$this->assertSame( $content, get_post_field( 'post_content', $form_id, 'raw' ), $content );
			$this->assertSame( array( 'a', 'b' ), $this->_get_names_in_displayed_form( $form_id ), $content );
		}
	}

	/**
	 * Saved upload fields keep working when wp_kses_post() changes their names in the displayed form.
	 * e.g. name="a&b" becomes name="a&amp;b", and browsers send a&b.
	 *
	 * @test
	 * @group saved_field
	 */
	public function upload_fields_whose_names_are_changed_by_kses_keep_working() {
		// Name in the saved content => name that browsers send.
		$names = array(
			'a&b'       => 'a&b',
			'a>b'       => 'a>b',
			'Q&A'       => 'Q&A',
			'a&amp;b'   => 'a&b',
			'a&#38;b'   => 'a&b',
			'a b&c>d'   => 'a b&c>d',
			'ファイル&画像' => 'ファイル&画像',
		);

		foreach ( $names as $name => $sent_name ) {
			foreach ( array( 'mwform_file', 'mwform_image' ) as $shortcode_name ) {
				$content = '<p>[' . $shortcode_name . ' name="' . $name . '"]</p>';
				$form_id = $this->_create_saved_form( $content );
				wp_publish_post( $form_id );
				$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );

				MW_WP_Form_Data::connect( $form_key )->set_view_flg( 'input' );
				$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
				$html           = $Exec_Shortcode->initialize( array( 'key' => $form_id ) );
				MW_WP_Form_Data::connect( $form_key )->clear_values();

				$this->assertSame( 1, preg_match_all( '/<input type="file" name="([^"]+)"/', $html, $matches ), $content );
				$this->assertSame( $sent_name, html_entity_decode( $matches[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $content );
				$this->assertSame(
					array( $sent_name ),
					MW_WP_Form_Upload_Field_Restriction_Controller::get_accepted_field_names( $form_id, $content ),
					$content
				);
				$this->assertSame(
					array( $sent_name ),
					$this->_get_names_passed_to_upload( $form_id, array( $sent_name, 'a', 'b', 'a&amp;b', 'a&gt;b' ) ),
					$content
				);
			}
		}
	}

	/**
	 * Field names are compared after their character references are decoded once.
	 *
	 * @test
	 * @group saved_field
	 */
	public function upload_field_names_are_compared_after_decoding_once() {
		// Saved content => names of the fields that are displayed and accepted.
		$contents = array(
			'[mwform_<x>file name="&#97;"]'                                => array(),
			'[mwform_<x>file name="a&amp;b"]'                              => array(),
			'[mwform_file name="a"] [mwform_<x>file name="&#98;"]'         => array( 'a' ),
			'[mwform_file name="a"] [mwform_<x>file name="&amp;#97;"]'     => array( 'a' ),
			'[mwform_file name="a&b"] [mwform_<x>file name="a&amp;amp;b"]' => array( 'a&b' ),
			'[mwform_file name="a&b"] [mwform_<x>file name="a&#38;#38;b"]' => array( 'a&b' ),
			'[mwform_file name="a&amp;b"] [mwform_<x>file name="a&amp;amp;b"]' => array( 'a&b' ),
			'[mwform_image name="a&b"] [mwform_<x>file name="a&amp;b"]'    => array( 'a&b' ),
			'[[mwform_file name="a&b"]] [mwform_<x>file name="a&amp;b"]'   => array(),
		);
		$sent     = array( 'a', 'b', 'a&b', 'a&amp;b', 'a&amp;amp;b', '&#97;', '&#98;', '&amp;#97;', 'a&#38;b' );

		foreach ( $contents as $content => $expected ) {
			$form_id = $this->_create_saved_form( $content );
			wp_publish_post( $form_id );

			// The names that a browser sends. Old WordPress decodes "&amp;#97;" once more in wp_kses_post(),
			// so the same name as a saved field can be displayed twice there, but no other name is displayed.
			$displayed = array();
			foreach ( $this->_get_names_in_displayed_form( $form_id ) as $name ) {
				$displayed[] = html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}

			$this->assertSame( $expected, array_values( array_unique( $displayed ) ), $content );
			$this->assertSame( $expected, $this->_get_names_passed_to_upload( $form_id, $sent ), $content );
		}
	}

	/**
	 * Render the confirm page of the form whose field has an uploaded file.
	 *
	 * @param string $content Saved form content.
	 * @param string $name    Name of the field that has an uploaded file.
	 * @return string
	 */
	protected function _render_confirm_page_with_uploaded_file( $content, $name, $view_flg = 'confirm' ) {
		$form_id = $this->_create_saved_form( $content );
		wp_publish_post( $form_id );
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );

		MW_WP_Form_Csrf::save_token();

		$filename = 'uploaded-test.png';
		wp_mkdir_p( MW_WP_Form_Directory::generate_user_file_dirpath( $form_id, $name ) );
		file_put_contents( MW_WP_Form_Directory::generate_user_filepath( $form_id, $name, $filename ), 'test' );

		$Data = MW_WP_Form_Data::connect( $form_key );
		$Data->set( $name, $filename );
		$Data->set( MWF_Config::UPLOAD_FILE_KEYS, array( $name ) );
		$Data->set_view_flg( $view_flg );

		$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
		$html           = $Exec_Shortcode->initialize( array( 'key' => $form_id ) );

		$Data->clear_values();
		MW_WP_Form_Directory::do_empty( MW_WP_Form_Directory::generate_user_dirpath( $form_id ), true );

		$this->assertStringContainsString( 'class="mw_wp_form mw_wp_form_' . $view_flg, $html, $content );
		return $html;
	}

	/**
	 * Upload fields that are not written in the saved content are not displayed on the confirm page,
	 * even if a file of the same name is uploaded for a saved field.
	 *
	 * @test
	 * @group saved_field
	 */
	public function confirm_page__upload_fields_that_are_not_in_saved_content_are_not_displayed() {
		// Saved content => array( number of file fields, number of image fields ).
		$contents = array(
			'[mwform_file name="a"]'                             => array( 1, 0 ),
			'[mwform_image name="a"]'                            => array( 0, 1 ),
			'[mwform_file name="a"] [mwform_image name="a"]'     => array( 1, 1 ),
			'[mwform_image name="a"] [mwform_<x>file name="a"]'  => array( 0, 1 ),
			'[mwform_file name="a"] [mwform_<x>image name="a"]'  => array( 1, 0 ),
			'[mwform_text name="a"] [mwform_<x>file name="a"]'   => array( 0, 0 ),
			'[mwform_text name="a"] [mwform_<x>image name="a"]'  => array( 0, 0 ),
			'[[mwform_file name="a"]] [mwform_<x>file name="a"]' => array( 0, 0 ),
		);

		foreach ( $contents as $content => $expected ) {
			$html = $this->_render_confirm_page_with_uploaded_file( $content, 'a' );

			$this->assertSame( $expected[0], substr_count( $html, 'class="mw-wp-form_file"' ), $content );
			$this->assertSame( $expected[1], substr_count( $html, 'class="mw-wp-form_image"' ), $content );
			$this->assertSame(
				$expected[0] + $expected[1] + substr_count( $content, '[mwform_text name="a"]' ),
				substr_count( $html, 'name="a" value="uploaded-test.png"' ),
				$content
			);
		}
	}

	/**
	 * An upload field whose name is digits works. The name is an integer when it is a key of $_FILES.
	 *
	 * @test
	 * @group saved_field
	 */
	public function upload_fields_whose_names_are_digits_work() {
		$form_id = $this->_create_saved_form( '[mwform_file name="123"] [mwform_image name="045"] [mwform_<x>file name="678"]' );
		wp_publish_post( $form_id );

		$this->assertSame( array( '123', '045' ), $this->_get_names_in_displayed_form( $form_id ) );

		// PHP changes '123' and '678' into integers as array keys of $_FILES.
		$this->assertSame(
			array( '123', '045' ),
			$this->_get_names_passed_to_upload( $form_id, array( '123', '045', '678', '45' ) )
		);
	}

	/**
	 * Upload fields are removed when another filter changes the post type after the default priority.
	 *
	 * @test
	 * @group upload_field_restriction
	 */
	public function upload_fields_are_removed_when_post_type_is_changed_by_filter() {
		$callback = function ( $data ) {
			if ( 'page' === $data['post_type'] ) {
				$data['post_type'] = MWF_Config::NAME;
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $callback, 9999 );

		$post_id = $this->factory->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[mwform_text name="a"][mwform_file name="b"]',
			)
		);
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => '[mwform_text name="a"][mwform_file name="b"][mwform_image name="c"]',
			)
		);

		remove_filter( 'wp_insert_post_data', $callback, 9999 );

		$this->assertSame( MWF_Config::NAME, get_post_type( $post_id ) );
		$this->assertSame( '[mwform_text name="a"]', get_post_field( 'post_content', $post_id, 'raw' ) );
	}

	/**
	 * @test
	 * @group saved_field
	 */
	public function is_saved_field() {
		$form_id = $this->_create_saved_form( '[mwform_file name="a"] [mwform_image name="b"] [[mwform_file name="c"]] [mwform_file name="1"]' );
		$post_id = $this->factory->post->create( array( 'post_content' => '[mwform_file name="a"]' ) );
		$class   = 'MW_WP_Form_Upload_Field_Restriction_Controller';

		$this->assertTrue( $class::is_saved_field( $form_id, 'a' ) );
		$this->assertTrue( $class::is_saved_field( $form_id, 'a', 'mwform_file' ) );
		$this->assertFalse( $class::is_saved_field( $form_id, 'a', 'mwform_image' ) );
		$this->assertTrue( $class::is_saved_field( $form_id, 'b' ) );
		$this->assertTrue( $class::is_saved_field( $form_id, 'b', 'mwform_image' ) );
		$this->assertFalse( $class::is_saved_field( $form_id, 'b', 'mwform_file' ) );
		$this->assertFalse( $class::is_saved_field( $form_id, 'c' ) );
		$this->assertTrue( $class::is_saved_field( $form_id, 1 ) );
		$this->assertFalse( $class::is_saved_field( $form_id, '' ) );
		$this->assertFalse( $class::is_saved_field( $form_id, 'a', 'mwform_text' ) );
		$this->assertFalse( $class::is_saved_field( $post_id, 'a' ) );
		$this->assertFalse( $class::is_saved_field( 0, 'a' ) );
		$this->assertFalse( $class::is_saved_field( null, 'a' ) );
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function removed_fields_are_noticed_once() {
		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$this->factory->post->create(
			array(
				'post_type'    => MWF_Config::NAME,
				'post_content' => '[mwform_file name="b"]',
			)
		);

		$controller = new MW_WP_Form_Upload_Field_Restriction_Controller();

		ob_start();
		$controller->_notice();
		$output = (string) ob_get_clean();
		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertStringContainsString( esc_html( '[mwform_file name="b"]' ), $output );

		ob_start();
		$controller->_notice();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	/**
	 * @test
	 * @group upload_field_restriction
	 */
	public function upload_fields_are_not_in_tag_generator() {
		$file  = new MW_WP_Form_Field_File();
		$image = new MW_WP_Form_Field_Image();
		$text  = new MW_WP_Form_Field_Text();

		$file->add_tag_generator();
		$image->add_tag_generator();
		$text->add_tag_generator();

		$this->assertFalse( has_action( 'mwform_tag_generator_input_option', array( $file, '_mwform_tag_generator_option' ) ) );
		$this->assertFalse( has_action( 'mwform_tag_generator_input_option', array( $image, '_mwform_tag_generator_option' ) ) );
		$this->assertFalse( has_action( 'mwform_tag_generator_dialog', array( $file, '_mwform_tag_generator_dialog' ) ) );
		$this->assertNotFalse( has_action( 'mwform_tag_generator_input_option', array( $text, '_mwform_tag_generator_option' ) ) );
	}

	/**
	 * Return a content that has an upload field with a very long attribute.
	 * The regular expression of shortcodes fails for it.
	 * - 10000:  fails only when JIT of PCRE is enabled (JIT stack limit).
	 * - 200000: fails also without JIT (pcre.recursion_limit).
	 *
	 * @param int    $length Number of repeats in the attribute.
	 * @param string $name   Field name.
	 * @return string
	 */
	protected function _upload_field_with_long_attribute( $length, $name = 'added' ) {
		return '[mwform_file name="' . $name . '" x="' . str_repeat( '/a', $length ) . '"]';
	}

	/**
	 * A content that can not be checked is never saved. The saved content is kept.
	 *
	 * @test
	 * @group regex_failure
	 */
	public function content_that_can_not_be_checked_is_not_saved() {
		$user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$saved_content = '[mwform_text name="a"] [mwform_file name="b"]';

		// The content that WordPress passes to the plugin. On some sites it is already changed by wp_kses().
		$received_content = '';
		$callback         = function ( $data ) use ( &$received_content ) {
			$received_content = wp_unslash( $data['post_content'] );
			return $data;
		};
		add_filter( 'wp_insert_post_data', $callback, 1 );

		foreach ( array( 10000, 200000 ) as $length ) {
			$added = $this->_upload_field_with_long_attribute( $length );

			// The places of the added field.
			$new_contents = array(
				$saved_content . ' ' . $added,
				$added . ' ' . $saved_content,
				'[mwform_text name="c"] ' . $added,
				'[mwform_' . $added . 'file name="nested"] ' . $saved_content,
				// The long attribute is in an HTML tag or an HTML comment in the attribute.
				$saved_content . ' [mwform_file name="added" x="<x y=\'' . str_repeat( '/a', $length ) . '\'>"]',
				$saved_content . ' [mwform_file name="added" x="<!--' . str_repeat( '/a', $length ) . '-->"]',
				'[mwform_file name="added" x="<x y=\'' . str_repeat( '/a', $length ) . '\'>"] ' . $saved_content,
			);

			foreach ( $new_contents as $new_content ) {
				// Existing form.
				$form_id = $this->_create_saved_form( $saved_content );
				wp_update_post(
					array(
						'ID'           => $form_id,
						'post_content' => wp_slash( $new_content ),
					)
				);
				$content = get_post_field( 'post_content', $form_id, 'raw' );
				$this->assertStringNotContainsString( 'name="added"', $content, $length );
				$this->assertStringNotContainsString( 'name="nested"', $content, $length );
				// The saved field is kept, unless it is removed from the new content and the content can be checked.
				$saved_names = str_contains( $content, '[mwform_file name="b"]' ) ? array( 'b' ) : array();
				if ( str_contains( $received_content, $saved_content ) ) {
					$this->assertSame( array( 'b' ), $saved_names, $length );
				}
				$this->assertSame(
					array(
						'mwform_file'  => $saved_names,
						'mwform_image' => array(),
					),
					MW_WP_Form_Upload_Field_Restriction_Controller::get_saved_field_names( $form_id ),
					$length
				);

				// New form.
				$form_id = wp_insert_post(
					array(
						'post_type'    => MWF_Config::NAME,
						'post_title'   => 'new',
						'post_content' => wp_slash( $new_content ),
					)
				);
				$this->assertGreaterThan( 0, $form_id );
				$content = get_post_field( 'post_content', $form_id, 'raw' );
				$this->assertStringNotContainsString( 'mwform_file', $content, $length );
				$this->assertSame(
					array(
						'mwform_file'  => array(),
						'mwform_image' => array(),
					),
					MW_WP_Form_Upload_Field_Restriction_Controller::get_saved_field_names( $form_id ),
					$length
				);
			}
		}

		remove_filter( 'wp_insert_post_data', $callback, 1 );
		delete_transient( MW_WP_Form_Upload_Field_Restriction_Controller::NOTICE_KEY . $user_id );
		delete_transient( MW_WP_Form_Upload_Field_Restriction_Controller::UNCHECKED_NOTICE_KEY . $user_id );
	}

	/**
	 * When the content can not be checked, the saved content is kept as it is and the user is noticed.
	 *
	 * @test
	 * @group regex_failure
	 */
	public function content_that_can_not_be_checked__saved_content_is_kept_and_noticed() {
		$user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$saved_content = '[mwform_text name="a"] <p class="x">[mwform_file name="b"]</p>';
		$new_content   = '[mwform_text name="changed"] ' . $this->_upload_field_with_long_attribute( 200000 );

		// filter_content() returns the saved content.
		$removed    = array();
		$is_checked = true;
		$this->assertSame(
			$saved_content,
			MW_WP_Form_Upload_Field_Restriction_Controller::filter_content( $new_content, $saved_content, $removed, $is_checked )
		);
		$this->assertFalse( $is_checked );
		$this->assertSame( array(), $removed );

		// It is the same when the saved content can not be checked.
		$broken_content = $saved_content . $this->_upload_field_with_long_attribute( 200000 );
		$this->assertSame(
			$broken_content,
			MW_WP_Form_Upload_Field_Restriction_Controller::filter_content( '[mwform_file name="c"]', $broken_content, $removed, $is_checked )
		);
		$this->assertFalse( $is_checked );

		// A content that can be checked.
		$this->assertSame(
			'[mwform_text name="a"] [mwform_file name="b"]',
			MW_WP_Form_Upload_Field_Restriction_Controller::filter_content( '[mwform_text name="a"] [mwform_file name="b"][mwform_file name="c"]', $saved_content, $removed, $is_checked )
		);
		$this->assertTrue( $is_checked );
		$this->assertSame( array( '[mwform_file name="c"]' ), $removed );

		// Saving. The title is saved, and the content is kept.
		$form_id = $this->_create_saved_form( $saved_content );
		wp_update_post(
			array(
				'ID'           => $form_id,
				'post_title'   => 'changed title',
				'post_content' => wp_slash( $new_content ),
			)
		);
		$this->assertSame( $saved_content, get_post_field( 'post_content', $form_id, 'raw' ) );
		$this->assertSame( 'changed title', get_post_field( 'post_title', $form_id, 'raw' ) );
		$this->assertFalse( get_transient( MW_WP_Form_Upload_Field_Restriction_Controller::NOTICE_KEY . $user_id ) );

		// The notice is displayed once.
		$controller = new MW_WP_Form_Upload_Field_Restriction_Controller();
		ob_start();
		$controller->_notice();
		$output = ob_get_clean();
		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertStringContainsString( 'The form content was not saved', $output );
		$this->assertStringContainsString( 'The title and the settings of the form were saved.', $output );
		$this->assertStringContainsString( 'please create a new form', $output );

		ob_start();
		$controller->_notice();
		$this->assertSame( '', ob_get_clean() );

		// Saving again with the saved content is not noticed.
		wp_update_post(
			array(
				'ID'           => $form_id,
				'post_content' => wp_slash( $saved_content ),
			)
		);
		$this->assertFalse( get_transient( MW_WP_Form_Upload_Field_Restriction_Controller::UNCHECKED_NOTICE_KEY . $user_id ) );
	}

	/**
	 * Autosaves and revisions can not save a content that can not be checked.
	 *
	 * @test
	 * @group regex_failure
	 */
	public function content_that_can_not_be_checked_is_not_saved_by_autosave_and_revision() {
		$author_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$other_id  = $this->factory->user->create( array( 'role' => 'editor' ) );

		$saved_content = '[mwform_text name="a"] [mwform_file name="b"]';
		$new_content   = '[mwform_text name="a"] ' . $this->_upload_field_with_long_attribute( 200000 );

		foreach ( array( $author_id, $other_id ) as $user_id ) {
			wp_set_current_user( $author_id );
			$form_id = $this->_create_saved_form( $saved_content );
			wp_update_post(
				array(
					'ID'          => $form_id,
					'post_author' => $author_id,
					'post_status' => 'draft',
				)
			);

			// The autosave of the author updates the draft, and the one of another user makes a revision.
			wp_set_current_user( $user_id );
			$autosave_id = wp_create_post_autosave(
				array(
					'post_ID'      => $form_id,
					'post_type'    => MWF_Config::NAME,
					'post_title'   => 'autosave',
					'post_content' => wp_slash( $new_content ),
					'post_excerpt' => '',
				)
			);
			if ( $autosave_id && ! is_wp_error( $autosave_id ) && (int) $autosave_id !== (int) $form_id ) {
				wp_restore_post_revision( $autosave_id );
			}

			wp_update_post(
				array(
					'ID'           => $form_id,
					'post_content' => wp_slash( $new_content ),
				)
			);

			$this->assertSame( $saved_content, get_post_field( 'post_content', $form_id, 'raw' ) );

			delete_transient( MW_WP_Form_Upload_Field_Restriction_Controller::UNCHECKED_NOTICE_KEY . $user_id );
		}
	}

	/**
	 * The saved content is kept byte for byte when the new content can not be checked.
	 *
	 * @test
	 * @group regex_failure
	 */
	public function content_that_can_not_be_checked__saved_content_is_kept_byte_for_byte() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		$saved_contents = array(
			'<p>back\\slash \\\\double \\\' \\" \\0 \\n</p> [mwform_file name="b"]',
			"'single' \"double\" `backquote` [mwform_text name='a' value=\"it's\"] [mwform_file name=\"b\"]",
			'%s %d %1$s %% 100% [mwform_image name="b"] {name} $1 \\1',
			"line 1\r\nline 2\n\tline 3 \xE6\x97\xA5\xE6\x9C\xAC\xE8\xAA\x9E [mwform_file name=\"b\"]",
		);

		foreach ( $saved_contents as $saved_content ) {
			$form_id = $this->_create_saved_form( $saved_content );
			$this->assertSame( $saved_content, get_post_field( 'post_content', $form_id, 'raw' ) );

			wp_update_post(
				array(
					'ID'           => $form_id,
					'post_title'   => 'changed',
					'post_content' => wp_slash( 'changed ' . $this->_upload_field_with_long_attribute( 200000 ) ),
				)
			);

			clean_post_cache( $form_id );
			$this->assertSame( 'changed', get_post_field( 'post_title', $form_id, 'raw' ) );
			$this->assertSame( $saved_content, get_post_field( 'post_content', $form_id, 'raw' ), $saved_content );
		}
	}

	/**
	 * When the content that is already saved can not be checked, no upload field is counted as a saved one,
	 * and the content is kept as it is when the form is saved.
	 *
	 * @test
	 * @group regex_failure
	 */
	public function saved_content_that_can_not_be_checked__no_upload_field_is_counted_as_saved() {
		$user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$saved_content = '[mwform_file name="a"] [mwform_image name="b"] ' . $this->_upload_field_with_long_attribute( 200000 );
		$new_contents  = array(
			'[mwform_file name="a"] [mwform_image name="b"]',
			'[mwform_file name="a"] [mwform_image name="b"] [mwform_file name="c"]',
			'[mwform_text name="t"]',
			$saved_content,
		);

		foreach ( $new_contents as $new_content ) {
			$form_id = $this->_create_saved_form( $saved_content );
			wp_publish_post( $form_id );

			wp_update_post(
				array(
					'ID'           => $form_id,
					'post_content' => wp_slash( $new_content ),
				)
			);
			clean_post_cache( $form_id );

			$this->assertSame( $saved_content, get_post_field( 'post_content', $form_id, 'raw' ) );
			$this->assertSame(
				array(
					'mwform_file'  => array(),
					'mwform_image' => array(),
				),
				MW_WP_Form_Upload_Field_Restriction_Controller::get_saved_field_names( $form_id )
			);
			foreach ( array( 'a', 'b', 'c', 'added' ) as $name ) {
				$this->assertFalse( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, $name ) );
			}
			$this->assertSame( array(), $this->_get_names_passed_to_upload( $form_id, array( 'a', 'b', 'c', 'added' ) ) );
			$this->assertSame( 1, get_transient( MW_WP_Form_Upload_Field_Restriction_Controller::UNCHECKED_NOTICE_KEY . $user_id ) );

			delete_transient( MW_WP_Form_Upload_Field_Restriction_Controller::UNCHECKED_NOTICE_KEY . $user_id );
		}
	}

	/**
	 * When the saved content can not be checked, no upload field works.
	 * When it can be checked without JIT, the result does not depend on the setting of JIT.
	 * The check without JIT is tested only when JIT is enabled (pcre.jit=1), as it is by default.
	 *
	 * @test
	 * @group regex_failure
	 */
	public function upload_fields_do_not_work_when_saved_content_can_not_be_checked() {
		$empty = array(
			'mwform_file'  => array(),
			'mwform_image' => array(),
		);

		// The content can not be checked: nothing works, including the other fields.
		$form_id = $this->_create_saved_form(
			'[mwform_file name="a"] [mwform_image name="b"] ' . $this->_upload_field_with_long_attribute( 200000 )
		);
		wp_publish_post( $form_id );

		$this->assertSame( $empty, MW_WP_Form_Upload_Field_Restriction_Controller::get_saved_field_names( $form_id ) );
		foreach ( array( 'a', 'b', 'added' ) as $name ) {
			$this->assertFalse( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, $name ) );
			$this->assertFalse( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, $name, 'mwform_file' ) );
			$this->assertFalse( MW_WP_Form_Upload_Field_Restriction_Controller::is_saved_field( $form_id, $name, 'mwform_image' ) );
		}
		$this->assertSame(
			array(),
			MW_WP_Form_Upload_Field_Restriction_Controller::get_accepted_field_names( $form_id, '[mwform_file name="a"] [mwform_image name="b"] [mwform_file name="added"]' )
		);
		$this->assertSame( array(), $this->_get_names_passed_to_upload( $form_id, array( 'a', 'b', 'added' ) ) );

		// The content can be checked without JIT: the saved fields are found with any setting of JIT.
		$form_id = $this->_create_saved_form(
			'[mwform_file name="a"] [mwform_image name="b"] ' . $this->_upload_field_with_long_attribute( 10000, 'long' )
		);
		$this->assertSame(
			array(
				'mwform_file'  => array( 'a', 'long' ),
				'mwform_image' => array( 'b' ),
			),
			MW_WP_Form_Upload_Field_Restriction_Controller::get_saved_field_names( $form_id )
		);
	}

	/**
	 * The file names are displayed on the confirm page and the input page for any field name,
	 * and the files are in the temporary directory of the form.
	 *
	 * @test
	 * @group saved_field
	 */
	public function uploaded_file_names_are_displayed_for_names_with_character_references() {
		// Name in the saved content => key of the posted data and files.
		$names = array(
			'normal'     => 'normal',
			'123'        => '123',
			'a&b'        => 'a&b',
			'a&amp;b'    => 'a&b',
			'a&amp;amp;b' => 'a&amp;b',
			'a>b'        => 'a>b',
			'a&gt;b'     => 'a>b',
			'a&quot;b'   => 'a"b',
			'Q&A'        => 'Q&A',
			'日本語'     => '日本語',
		);

		foreach ( $names as $name => $key ) {
			$name = (string) $name;
			foreach ( array( 'file', 'image' ) as $type ) {
				$content = '[mwform_' . $type . ' name="' . $name . '"]';

				foreach ( array( 'confirm', 'input' ) as $view_flg ) {
					$html = $this->_render_confirm_page_with_uploaded_file( $content, $key, $view_flg );
					$this->assertSame( 1, substr_count( $html, 'class="mw-wp-form_' . $type . '"' ), $content . ' ' . $view_flg );
					$this->assertSame( 1, preg_match( '/<input type="hidden" name="([^"]*)" value="uploaded-test.png"/', $html, $match ), $content . ' ' . $view_flg );

					// Browsers decode the name once and send it.
					$this->assertSame( $key, html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $content . ' ' . $view_flg );
				}

				// The file of another key is not displayed. The name is decoded only once.
				foreach ( array( $name, html_entity_decode( $key, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), esc_html( $name ) ) as $other_key ) {
					if ( $other_key === $key ) {
						continue;
					}
					$html = $this->_render_confirm_page_with_uploaded_file( $content, $other_key );
					$this->assertStringNotContainsString( 'uploaded-test.png', $html, $content . ' ' . $other_key );
				}
			}

			// The temporary directory of the field is in the one of the form.
			$form_id = $this->_create_saved_form( '[mwform_file name="' . $name . '"]' );
			MW_WP_Form_Csrf::save_token();
			$this->assertSame(
				wp_normalize_path( untrailingslashit( MW_WP_Form_Directory::generate_user_dirpath( $form_id ) ) ),
				wp_normalize_path( dirname( MW_WP_Form_Directory::generate_user_file_dirpath( $form_id, $key ) ) ),
				$name
			);
		}
	}

	/**
	 * A field that is not in the saved content is not displayed for a name that is decoded twice.
	 *
	 * @test
	 * @group saved_field
	 */
	public function uploaded_file_names_are_not_displayed_for_names_that_are_decoded_twice() {
		$content = '[mwform_file name="a&b"] [mwform_<x>file name="a&amp;amp;b"]';

		foreach ( array( 'confirm', 'input' ) as $view_flg ) {
			// The saved field.
			$html = $this->_render_confirm_page_with_uploaded_file( $content, 'a&b', $view_flg );
			$this->assertSame( 1, substr_count( $html, 'class="mw-wp-form_file"' ), $view_flg );
			$this->assertSame( 1, substr_count( $html, 'uploaded-test.png</' ) + substr_count( $html, "uploaded-test.png\n" ), $view_flg );

			// The field that is not in the saved content.
			foreach ( array( 'a&amp;b', 'a&amp;amp;b' ) as $key ) {
				$html = $this->_render_confirm_page_with_uploaded_file( $content, $key, $view_flg );
				$this->assertStringNotContainsString( 'uploaded-test.png', $html, $key . ' ' . $view_flg );
				$this->assertStringNotContainsString( 'class="mw-wp-form_file"', $html, $key . ' ' . $view_flg );
			}
		}

		// Names that are outside of the temporary directory after decoding are rejected.
		$form_id = $this->_create_saved_form( '[mwform_file name="&#46;&#46;"] [mwform_file name="a&#47;b"] [mwform_file name="&#46;&#46;&#47;x"]' );
		MW_WP_Form_Csrf::save_token();
		foreach ( array( '..', 'a/b', '../x', '.', '/etc' ) as $key ) {
			try {
				MW_WP_Form_Directory::generate_user_file_dirpath( $form_id, $key );
				$this->fail( $key );
			} catch ( \RuntimeException $e ) {
				$this->assertStringContainsString( 'Invalid file reference', $e->getMessage() );
			}
		}
	}
}
