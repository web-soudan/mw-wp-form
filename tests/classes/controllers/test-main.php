<?php
class MW_WP_Form_Main_Controller_Test extends WP_UnitTestCase {

	public function tear_down() {
		parent::tear_down();
		_delete_all_data();
	}

	/**
	 * Call the protected method.
	 *
	 * @param mixed $form_id Posted form ID.
	 * @return bool
	 */
	protected function _is_published_form( $form_id ) {
		$Main = new class() extends MW_WP_Form_Main_Controller {
			/**
			 * @param mixed $form_id Posted form ID.
			 * @return bool
			 */
			public function is_published_form( $form_id ) {
				return $this->_is_published_form( $form_id );
			}
		};
		return $Main->is_published_form( $form_id );
	}

	/**
	 * Posted data is accepted only for published forms. The other forms are not displayed either.
	 *
	 * @test
	 * @group is_published_form
	 */
	public function posted_data_is_accepted_only_for_published_forms() {
		$statuses = array(
			'publish' => true,
			'draft'   => false,
			'pending' => false,
			'private' => false,
			'future'  => false,
			'trash'   => false,
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );

		foreach ( $statuses as $status => $expected ) {
			$form_id = $this->factory->post->create(
				array(
					'post_type'    => MWF_Config::NAME,
					'post_status'  => 'trash' === $status ? 'publish' : $status,
					'post_date'    => 'future' === $status ? gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) : '',
					'post_content' => '[mwform_text name="a"]',
				)
			);
			if ( 'trash' === $status ) {
				wp_trash_post( $form_id );
			}
			$this->assertSame( $status, get_post_status( $form_id ) );

			$this->assertSame( $expected, $this->_is_published_form( $form_id ), $status );
			$this->assertSame( $expected, $this->_is_published_form( (string) $form_id ), $status );

			// The form is displayed only when posted data is accepted, even for administrators.
			$Exec_Shortcode = new MW_WP_Form_Exec_Shortcode();
			$html           = (string) $Exec_Shortcode->initialize( array( 'key' => $form_id ) );
			MW_WP_Form_Data::connect( MWF_Functions::get_form_key_from_form_id( $form_id ) )->clear_values();
			$this->assertSame( $expected, str_contains( $html, 'name="a"' ), $status );
		}
	}

	/**
	 * @test
	 * @group is_published_form
	 */
	public function posted_data_is_not_accepted_for_invalid_form_ids() {
		$form_id = $this->factory->post->create(
			array(
				'post_type'   => MWF_Config::NAME,
				'post_status' => 'publish',
			)
		);
		$page_id = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		$this->assertTrue( $this->_is_published_form( $form_id ) );
		$this->assertFalse( $this->_is_published_form( $page_id ) );
		$this->assertFalse( $this->_is_published_form( $form_id + 1000 ) );
		$this->assertFalse( $this->_is_published_form( $form_id . 'abc' ) );
		$this->assertFalse( $this->_is_published_form( ' ' . $form_id ) );
		$this->assertFalse( $this->_is_published_form( array( $form_id ) ) );
		$this->assertFalse( $this->_is_published_form( '' ) );
		$this->assertFalse( $this->_is_published_form( '0' ) );
		$this->assertFalse( $this->_is_published_form( null ) );
		$this->assertFalse( $this->_is_published_form( $form_id . "\n" ) );
		$this->assertFalse( $this->_is_published_form( "\n" . $form_id ) );
		$this->assertFalse( $this->_is_published_form( $form_id . "\0" ) );
	}

	/**
	 * Return the URL to which the posted data for the form ID is redirected, when it is not accepted.
	 *
	 * @param mixed $form_id Posted form ID.
	 * @return string|null Null when the posted data is accepted.
	 */
	protected function _get_redirect_url_of_rejected_post( $form_id ) {
		$callback = function ( $location ) {
			throw new \Exception( 'Redirect to ' . $location );
		};
		add_filter( 'wp_redirect', $callback );
		add_action(
			'mwform_start_main_process',
			function () {
				throw new \Exception( 'Accepted' );
			}
		);

		$_POST = array( MWF_Config::NAME . '-form-id' => $form_id );
		$url   = null;
		try {
			$Main = new MW_WP_Form_Main_Controller();
			$Main->_template_redirect();
		} catch ( \Exception $e ) {
			if ( 0 === strpos( $e->getMessage(), 'Redirect to ' ) ) {
				$url = substr( $e->getMessage(), strlen( 'Redirect to ' ) );
			}
		}
		$_POST = array();
		remove_filter( 'wp_redirect', $callback );
		remove_all_actions( 'mwform_start_main_process' );

		return $url;
	}

	/**
	 * Posted data for unpublished forms is redirected in the same way as for missing forms.
	 *
	 * @test
	 * @group is_published_form
	 */
	public function posted_data_for_unpublished_forms_is_redirected_in_the_same_way_as_missing_forms() {
		$form_id  = $this->factory->post->create(
			array(
				'post_type'   => MWF_Config::NAME,
				'post_status' => 'publish',
			)
		);
		$draft_id = $this->factory->post->create(
			array(
				'post_type'   => MWF_Config::NAME,
				'post_status' => 'draft',
			)
		);
		$page_id  = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		$this->assertNull( $this->_get_redirect_url_of_rejected_post( (string) $form_id ) );

		$missing = $this->_get_redirect_url_of_rejected_post( (string) ( $draft_id + $page_id + 1000 ) );
		$this->assertSame( home_url(), $missing );
		$this->assertSame( $missing, $this->_get_redirect_url_of_rejected_post( (string) $draft_id ) );
		$this->assertSame( $missing, $this->_get_redirect_url_of_rejected_post( (string) $page_id ) );
		$this->assertSame( $missing, $this->_get_redirect_url_of_rejected_post( $form_id . "\n" ) );
		$this->assertSame( $missing, $this->_get_redirect_url_of_rejected_post( array( (string) $form_id ) ) );
	}
}
