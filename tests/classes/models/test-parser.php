<?php
class MW_WP_Form_Parser_Test extends WP_UnitTestCase {

	protected function _create_form() {
		return $this->factory->post->create(
			array(
				'post_type' => MWF_Config::NAME,
			)
		);
	}

	public function tear_down() {
		parent::tear_down();
		_delete_all_data();
	}

	/**
	 * @test
	 * @group replace_for_mail_destination
	 */
	public function replace_for_mail_destination() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );

		$Data->set( 'name-1', 'value-1' );
		$content = 'abcde {name-1} fghijk {name-2} lmnopq';
		$this->assertEquals( 'abcde  fghijk  lmnopq', $Parser->replace_for_mail_destination( $content ) );

		add_filter( 'mwform_custom_mail_tag', function( $value, $name, $saved_mail_id ) {
			if ( 'name-1' === $name ) {
				return 'custom-value-1';
			}
			return $value;
		}, 10, 3 );
		$this->assertEquals( 'abcde custom-value-1 fghijk  lmnopq', $Parser->replace_for_mail_destination( $content ) );
	}

	/**
	 * @test
	 * @group replace_for_mail_content
	 */
	public function replace_for_mail_content() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );

		$Data->set( 'name-1', 'value-1' );
		$content = 'abcde {name-1} fghijk {name-2} lmnopq';
		$this->assertEquals( 'abcde value-1 fghijk  lmnopq', $Parser->replace_for_mail_content( $content ) );

		add_filter( 'mwform_custom_mail_tag', function( $value, $name, $saved_mail_id ) {
			if ( 'name-1' === $name ) {
				return 'custom-value-1';
			}
		}, 10, 3 );
		$this->assertEquals( 'abcde custom-value-1 fghijk  lmnopq', $Parser->replace_for_mail_content( $content ) );
	}

	/**
	 * 正常系: 完了画面向けの置換。通常の値はそのまま差し込まれ、
	 * 未入力のタグは空文字になる（replace_for_mail_content と同じ挙動）。
	 *
	 * @test
	 * @group replace_for_complete_page
	 */
	public function replace_for_complete_page__normal() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );

		$Data->set( 'name-1', 'value-1' );
		$content = 'abcde {name-1} fghijk {name-2} lmnopq';
		$this->assertEquals( 'abcde value-1 fghijk  lmnopq', $Parser->replace_for_complete_page( $content ) );

		// ブラケットを含まない custom mail tag の値もそのまま反映される。
		add_filter( 'mwform_custom_mail_tag', function( $value, $name, $saved_mail_id ) {
			if ( 'name-1' === $name ) {
				return 'custom-value-1';
			}
			return $value;
		}, 10, 3 );
		$this->assertEquals( 'abcde custom-value-1 fghijk  lmnopq', $Parser->replace_for_complete_page( $content ) );
	}

	/**
	 * 異常系: 送信値にショートコード構文が含まれていても、
	 * 置換後にブラケットが無効化され do_shortcode で実行されないこと。
	 * ラッパー [mwform_complete_message] の閉じタグによるブレイクアウトや、
	 * フォームが宣言していないキー経由の値も同様に無効化される。
	 *
	 * @test
	 * @group replace_for_complete_page
	 */
	public function replace_for_complete_page__neutralizes_shortcode_syntax() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );

		// 単純なショートコード構文を含む値。
		$Data->set( 'name-1', '[caption]x[/caption]' );
		$this->assertEquals(
			'Reference: &#91;caption&#93;x&#91;/caption&#93;',
			$Parser->replace_for_complete_page( 'Reference: {name-1}' )
		);

		// ラッパーの閉じタグによるブレイクアウトを狙った値。
		$Data->set( 'name-2', '[/mwform_complete_message][caption caption="XSS"]x[/caption]' );
		$replaced = $Parser->replace_for_complete_page( '{name-2}' );
		$this->assertStringNotContainsString( '[', $replaced );
		$this->assertStringNotContainsString( ']', $replaced );
		$this->assertEquals(
			'&#91;/mwform_complete_message&#93;&#91;caption caption="XSS"&#93;x&#91;/caption&#93;',
			$replaced
		);

		// フォームが宣言していないキー（$_POST 直渡し）経由の値も無効化される。
		$Data->set( 'undeclared', '[caption]y[/caption]' );
		$replaced = $Parser->replace_for_complete_page( '{undeclared}' );
		$this->assertStringNotContainsString( '[', $replaced );
		$this->assertStringNotContainsString( ']', $replaced );

		// custom mail tag 経由でブラケットが返された場合も無効化される。
		add_filter( 'mwform_custom_mail_tag', function( $value, $name, $saved_mail_id ) {
			if ( 'evil' === $name ) {
				return '[caption]z[/caption]';
			}
			return $value;
		}, 10, 3 );
		$replaced = $Parser->replace_for_complete_page( '{evil}' );
		$this->assertStringNotContainsString( '[', $replaced );
		$this->assertStringNotContainsString( ']', $replaced );

		// 実際に do_shortcode を通しても、無効化済みのためショートコードが展開されないこと。
		$Data->set( 'name-3', '[/mwform_complete_message][caption caption="EXECUTED"]x[/caption]' );
		$wrapped = sprintf(
			'[mwform_complete_message]%s[/mwform_complete_message]',
			$Parser->replace_for_complete_page( 'Reference: {name-3}' )
		);
		add_shortcode( 'mwform_complete_message', function( $atts, $content = '' ) {
			return $content;
		} );
		$this->assertStringNotContainsString( 'wp-caption', do_shortcode( $wrapped ) );
		remove_shortcode( 'mwform_complete_message' );
	}

	/**
	 * @test
	 * @group replace_for_page
	 */
	public function replace_for_page() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );

		$user      = wp_get_current_user();
		$post_id   = $this->factory->post->create( array( 'post_title' => 'title', 'post_type' => 'post' ) );
		$author_id = $this->factory->user->create( array( 'display_name' => 'user' ) );
		$this->go_to( get_permalink( $post_id ) );
		$Data->set( 'display_name', 'dummy' );
		$this->go_to( get_permalink($post_id) );

		$content = 'abcde {display_name} fghijk {name-1} lmnopq';
		$this->assertEquals(
			'abcde ' . get_the_author_meta( 'display_name', $user ) . ' fghijk  lmnopq',
			$Parser->replace_for_page( $content )
		);

		$content = 'abcde {post_title} fghijk {name-1} lmnopq';
		$this->assertEquals(
			'abcde title fghijk  lmnopq',
			$Parser->replace_for_page( $content )
		);

		$this->go_to( home_url( '?post_id=' . $post_id ) );
		$this->assertEquals(
			'abcde  fghijk  lmnopq',
			$Parser->replace_for_page( $content )
		);

		$Setting->set( 'querystring', 1 );
		$this->go_to( home_url( '?post_id=' . $post_id ) );
		$this->assertEquals(
			'abcde title fghijk  lmnopq',
			$Parser->replace_for_page( $content )
		);
	}

	/**
	 * @test
	 * @group replace_for_page
	 */
	public function replace_for_page__querystring_does_not_expose_non_public_post() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );
		$Setting->set( 'querystring', 1 );

		$content = 'name: {name} / email: {email} / message: {message} / title: {post_title}';

		// お問い合わせデータ（公開されない投稿タイプ・post_status は publish）
		$contact_data_post_type = MWF_Functions::get_contact_data_post_type_from_form_id( $form_id );
		register_post_type(
			$contact_data_post_type,
			array(
				'public'  => false,
				'show_ui' => true,
			)
		);
		$contact_data_id = $this->factory->post->create(
			array(
				'post_type'   => $contact_data_post_type,
				'post_status' => 'publish',
				'post_title'  => 'Inquiry',
			)
		);
		update_post_meta( $contact_data_id, 'name', 'Bob Victim' );
		update_post_meta( $contact_data_id, 'email', 'bob@victim.test' );
		update_post_meta( $contact_data_id, 'message', 'This is Bob private message.' );

		$this->go_to( home_url( '?post_id=' . $contact_data_id ) );
		$replaced = $Parser->replace_for_page( $content );
		$this->assertEquals( 'name:  / email:  / message:  / title: ', $replaced );
		$this->assertStringNotContainsString( 'bob@victim.test', $replaced );

		// 公開されていない投稿（下書き）
		$draft_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_title'  => 'Draft',
			)
		);
		update_post_meta( $draft_id, 'email', 'draft@example.test' );
		$this->go_to( home_url( '?post_id=' . $draft_id ) );
		$this->assertEquals( 'name:  / email:  / message:  / title: ', $Parser->replace_for_page( $content ) );

		// 非公開投稿（private）
		$private_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'private',
				'post_title'  => 'Private',
			)
		);
		update_post_meta( $private_id, 'email', 'private@example.test' );
		$this->go_to( home_url( '?post_id=' . $private_id ) );
		$this->assertEquals( 'name:  / email:  / message:  / title: ', $Parser->replace_for_page( $content ) );

		// 公開投稿は引き続き参照できること
		$public_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Public',
			)
		);
		update_post_meta( $public_id, 'email', 'public-owner@site.test' );
		$this->go_to( home_url( '?post_id=' . $public_id ) );
		$this->assertEquals(
			'name:  / email: public-owner@site.test / message:  / title: Public',
			$Parser->replace_for_page( $content )
		);

		_unregister_post_type( $contact_data_post_type );
	}

	/**
	 * 投稿のプロパティ・カスタムフィールドの値は HTML としてエスケープされ、
	 * ショートコードのブラケットも無効化された状態で差し込まれること。
	 *
	 * @test
	 * @group replace_for_page
	 */
	public function replace_for_page__escapes_post_property() {
		$form_id = $this->_create_form();
		$Setting = new MW_WP_Form_Setting( $form_id );
		$Parser  = new MW_WP_Form_Parser( $Setting );

		$title   = 'A [caption]x[/caption] "B" <b>C</b>';
		$post_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);
		// wp_insert_post のフィルターを通さずに値を設定する。
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
		update_post_meta( $post_id, 'field-1', $title );
		update_post_meta( $post_id, 'field-2', array( 'a' => 'b' ) );

		$content  = '[mwform_hidden name="t" value="{post_title}"]|{field-1}|{field-2}|{post_category}';
		$expected = '[mwform_hidden name="t" value="A &#91;caption&#93;x&#91;/caption&#93; &quot;B&quot; &lt;b&gt;C&lt;/b&gt;"]'
			. '|A &#91;caption&#93;x&#91;/caption&#93; &quot;B&quot; &lt;b&gt;C&lt;/b&gt;||';

		// 投稿のクエリ文字列を有効化しているとき
		$Setting->set( 'querystring', 1 );
		$this->go_to( home_url( '?post_id=' . $post_id ) );
		$this->assertEquals( $expected, $Parser->replace_for_page( $content ) );

		// 表示中の投稿を参照するとき
		$Setting->set( 'querystring', 0 );
		$this->go_to( get_permalink( $post_id ) );
		$this->assertEquals( $expected, $Parser->replace_for_page( $content ) );

		// 実際に do_shortcode を通したとき、差し込んだ値の中のショートコードは実行されないこと
		$executed = 0;
		add_shortcode( 'caption', function() use ( &$executed ) {
			$executed++;
			return '';
		} );
		add_shortcode( 'mwform_hidden', function( $atts ) {
			return '<input type="hidden" value="' . esc_attr( $atts['value'] ) . '">';
		} );
		$output = do_shortcode( $Parser->replace_for_page( $content ) );
		$this->assertSame( 0, $executed );
		$this->assertStringNotContainsString( '<b>', $output );
		preg_match( '/value="([^"]*)"/', $output, $value );
		$this->assertSame( $title, html_entity_decode( $value[1], ENT_QUOTES ) );
		remove_shortcode( 'caption' );
		remove_shortcode( 'mwform_hidden' );

		// 通常の値・記号は表示上変わらないこと
		wp_update_post( array( 'ID' => $post_id, 'post_title' => 'Tom & Jerry' ) );
		$this->go_to( get_permalink( $post_id ) );
		$this->assertEquals( 'Tom &amp; Jerry', $Parser->replace_for_page( '{post_title}' ) );
	}

	/**
	 * ログインユーザーのプロパティも同様にエスケープされること。
	 *
	 * @test
	 * @group replace_for_page
	 */
	public function replace_for_page__escapes_user_property() {
		$form_id = $this->_create_form();
		$Setting = new MW_WP_Form_Setting( $form_id );
		$Parser  = new MW_WP_Form_Parser( $Setting );

		$user_id = $this->factory->user->create();
		global $wpdb;
		$wpdb->update( $wpdb->users, array( 'display_name' => '[caption]x[/caption] "A"' ), array( 'ID' => $user_id ) );
		clean_user_cache( $user_id );
		wp_set_current_user( $user_id );

		$this->assertEquals(
			'&#91;caption&#93;x&#91;/caption&#93; &quot;A&quot;',
			$Parser->replace_for_page( '{display_name}' )
		);
	}

	/**
	 * @test
	 * @group search
	 */
	public function search() {
		$content = 'abcde {name-1} fghijk {name-2} lmnopq';
		$matches = MW_WP_Form_Parser::search( $content );
		$this->assertEquals( '{name-1}', $matches[0][0] );
		$this->assertEquals( '{name-2}', $matches[0][1] );
	}

	/**
	 * @test
	 * @group parse
	 */
	public function parse() {
		$form_id  = $this->_create_form();
		$form_key = MWF_Functions::get_form_key_from_form_id( $form_id );
		$Setting  = new MW_WP_Form_Setting( $form_id );
		$Data     = MW_WP_Form_Data::connect( $form_key );
		$Parser   = new MW_WP_Form_Parser( $Setting );

		// Pattern: Tracking number
		$value = $Parser->parse( MWF_Config::TRACKINGNUMBER );
		$this->assertEquals( 1, $value );

		// Pattern: custom mail tag
		add_filter( 'mwform_custom_mail_tag', function( $value, $name, $saved_mail_id ) {
			if ( 'name-1' === $name ) {
				return 'custom-value-1';
			}
			return $value;
		}, 10, 3 );
		$value = $Parser->parse( 'name-1' );
		$this->assertEquals( 'custom-value-1', $value );

		// Pattern: default
		$Data->set( 'name-1', 'value-1' );
		$Data->set( 'name-2', 'value-2' );
		$value = $Parser->parse( 'name-1' );
		$this->assertEquals( 'custom-value-1', $value );
		$value = $Parser->parse( 'name-2' );
		$this->assertEquals( 'value-2', $value );
	}
}
