<?php
/**
 * @package mw-wp-form
 * @author websoudan
 * @license GPL-2.0+
 */

/**
 * MW_WP_Form_Field_Image
 */
class MW_WP_Form_Field_Image extends MW_WP_Form_Abstract_Form_Field {

	/**
	 * Types of form type.
	 * input|select|button|input_button|error|other.
	 *
	 * @var string
	 */
	public $type = 'input';

	/**
	 * Set shortcode_name and display_name.
	 * Overwrite required for each child class.
	 *
	 * @return array
	 */
	protected function set_names() {
		return array(
			'shortcode_name' => 'mwform_image',
			'display_name'   => __( 'Image', 'mw-wp-form' ),
		);
	}

	/**
	 * Set default attributes.
	 *
	 * @return array
	 */
	protected function set_defaults() {
		return array(
			'name'       => '',
			'id'         => null,
			'class'      => null,
			'show_error' => 'true',
		);
	}

	/**
	 * Callback of add shortcode for input page.
	 *
	 * @return string
	 */
	protected function input_page() {
		if ( ! $this->_is_saved_upload_field() ) {
			return '';
		}

		$_ret  = $this->Form->file(
			$this->atts['name'],
			array(
				'id'    => $this->atts['id'],
				'class' => $this->atts['class'],
			)
		);
		$value = $this->_get_uploaded_file_name( true );
		if ( '' !== $value ) {
			$_ret .= sprintf(
				'<div class="%s_image">
					%s
					%s
				</div>',
				esc_attr( MWF_Config::NAME ),
				esc_html( $value ),
				$this->Form->hidden( $this->atts['name'], $value )
			);
		}
		if ( 'false' !== $this->atts['show_error'] ) {
			$_ret .= $this->get_error( $this->_get_upload_field_key() );
		}
		return $_ret;
	}

	/**
	 * Callback of add shortcode for confirm page.
	 *
	 * @return string
	 */
	protected function confirm_page() {
		if ( ! $this->_is_saved_upload_field() ) {
			return '';
		}

		$value = $this->_get_uploaded_file_name();
		if ( '' !== $value ) {
			return sprintf(
				'<div class="%s_image">
					%s
					%s
				</div>',
				esc_attr( MWF_Config::NAME ),
				esc_html( $value ),
				$this->Form->hidden( $this->atts['name'], $value )
			);
		}
	}

	/**
	 * Display tag generator dialog.
	 * Overwrite required for each child class.
	 *
	 * @param array $options Options.
	 */
	public function mwform_tag_generator_dialog( array $options = array() ) {
		?>
		<p>
			<strong>name<span class="mwf_require">*</span></strong>
			<?php $name = $this->get_value_for_generator( 'name', $options ); ?>
			<input type="text" name="name" value="<?php echo esc_attr( $name ); ?>" />
		</p>
		<p>
			<strong>id</strong>
			<?php $id = $this->get_value_for_generator( 'id', $options ); ?>
			<input type="text" name="id" value="<?php echo esc_attr( $id ); ?>" />
		</p>
		<p>
			<strong>class</strong>
			<?php $class = $this->get_value_for_generator( 'class', $options ); ?>
			<input type="text" name="class" value="<?php echo esc_attr( $class ); ?>" />
		</p>
		<p>
			<strong><?php esc_html_e( 'Display error', 'mw-wp-form' ); ?></strong>
			<?php $show_error = $this->get_value_for_generator( 'show_error', $options ); ?>
			<label><input type="checkbox" name="show_error" value="false" <?php checked( 'false', $show_error ); ?> /> <?php esc_html_e( 'Don\'t display error.', 'mw-wp-form' ); ?></label>
		</p>
		<?php
	}

	/**
	 * Since 5.2, this form tag can no longer be added from the tag generator.
	 */
	public function add_tag_generator() {
	}
}
