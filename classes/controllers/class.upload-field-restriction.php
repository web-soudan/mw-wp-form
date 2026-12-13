<?php
/**
 * @package mw-wp-form
 * @author websoudan
 * @license GPL-2.0+
 */

/**
 * MW_WP_Form_Upload_Field_Restriction_Controller
 *
 * Since 5.2, the [mwform_file] and [mwform_image] shortcodes can no longer be
 * added to forms. Shortcodes that already exist in a saved form are kept as
 * they are, and any other one is removed when the form is saved.
 */
class MW_WP_Form_Upload_Field_Restriction_Controller {

	/**
	 * Restricted shortcode names.
	 *
	 * @var array
	 */
	const SHORTCODES = array( 'mwform_file', 'mwform_image' );

	/**
	 * Transient key prefix for the notice of removed shortcodes.
	 */
	const NOTICE_KEY = 'mwform_removed_upload_fields_';

	/**
	 * Transient key prefix for the notice of the content that was not saved.
	 */
	const UNCHECKED_NOTICE_KEY = 'mwform_unchecked_content_';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Runs last, so that it also works when another filter changes the post type or the content.
		add_filter( 'wp_insert_post_data', array( $this, '_wp_insert_post_data' ), PHP_INT_MAX, 2 );
		add_action( 'admin_notices', array( $this, '_notice' ) );
	}

	/**
	 * Remove restricted shortcodes that do not exist in the saved form.
	 *
	 * @param array $data    Slashed, sanitized and processed post data.
	 * @param array $postarr Slashed, sanitized and processed post data before processing.
	 * @return array
	 */
	public function _wp_insert_post_data( $data, $postarr ) {
		if ( ! isset( $data['post_type'], $data['post_content'] ) || MWF_Config::NAME !== $data['post_type'] ) {
			return $data;
		}

		$saved_content = '';
		if ( ! empty( $postarr['ID'] ) && MWF_Config::NAME === get_post_type( $postarr['ID'] ) ) {
			$saved_content = (string) get_post_field( 'post_content', $postarr['ID'], 'raw' );
		}

		$removed    = array();
		$is_checked = true;
		$content    = self::filter_content( wp_unslash( $data['post_content'] ), $saved_content, $removed, $is_checked );
		$user_id    = get_current_user_id();

		if ( ! $is_checked ) {
			// The content could not be checked, so it is not saved. The saved content is kept as it is.
			$data['post_content'] = wp_slash( $saved_content );

			if ( $user_id ) {
				set_transient( self::UNCHECKED_NOTICE_KEY . $user_id, 1, MINUTE_IN_SECONDS * 5 );
			}
		} elseif ( $removed ) {
			$data['post_content'] = wp_slash( $content );

			if ( $user_id ) {
				set_transient( self::NOTICE_KEY . $user_id, $removed, MINUTE_IN_SECONDS * 5 );
			}
		}

		return $data;
	}

	/**
	 * Return the content without restricted shortcodes that do not exist in the saved content.
	 *
	 * When the content can not be checked (the regular expression fails, e.g. for a very long attribute),
	 * the saved content is returned as it is, so that a content that is not checked is never saved.
	 *
	 * @param string $content       New content.
	 * @param string $saved_content Saved content.
	 * @param array  $removed       Removed shortcodes.
	 * @param bool   $is_checked    False when the content could not be checked.
	 * @return string
	 */
	public static function filter_content( $content, $saved_content, &$removed = array(), &$is_checked = true ) {
		$content       = (string) $content;
		$saved_content = (string) $saved_content;
		$is_checked    = true;
		$all_removed   = array();

		$matches = self::_find_shortcodes( $saved_content );
		if ( is_null( $matches ) ) {
			$is_checked = false;
			return $saved_content;
		}

		$saved = array();
		foreach ( $matches as $match ) {
			if ( ! self::_is_escaped( $match ) ) {
				$saved[] = $match[0][0];
			}
		}

		// The text around a removed shortcode is joined, so the result is checked again until nothing is removed.
		do {
			$matches = self::_find_shortcodes( $content );
			if ( is_null( $matches ) ) {
				$is_checked = false;
				return $saved_content;
			}

			$permitted   = $saved;
			$has_removed = false;
			$filtered    = '';
			$offset      = 0;

			foreach ( $matches as $match ) {
				list( $shortcode, $position ) = $match[0];

				$is_kept = self::_is_escaped( $match );
				if ( ! $is_kept ) {
					$index = array_search( $shortcode, $permitted, true );
					if ( false !== $index ) {
						unset( $permitted[ $index ] );
						$is_kept = true;
					}
				}

				$filtered .= substr( $content, $offset, $position - $offset );
				if ( $is_kept ) {
					$filtered .= $shortcode;
				} else {
					$all_removed[] = $shortcode;
					$has_removed   = true;
				}
				$offset = $position + strlen( $shortcode );
			}

			$content = $filtered . substr( $content, $offset );
		} while ( $has_removed );

		$removed = array_merge( $removed, $all_removed );
		return $content;
	}

	/**
	 * Find the restricted shortcodes in the content.
	 *
	 * The regular expression can fail, e.g. for a very long attribute. Whether it fails depends on the
	 * settings of PCRE (pcre.jit etc.), so it is tried again without JIT, and null is returned when
	 * it still fails. Callers must not treat a failure as "there is no shortcode".
	 *
	 * @param string $content Content.
	 * @return array|null Matched shortcodes with their offsets (PREG_SET_ORDER | PREG_OFFSET_CAPTURE). Null on failure.
	 */
	protected static function _find_shortcodes( $content ) {
		$regex = get_shortcode_regex( self::SHORTCODES );

		foreach ( array( '', '(*NO_JIT)' ) as $option ) {
			$matches = array();
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failure is handled below.
			$result = @preg_match_all( '/' . $option . $regex . '/', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			if ( false !== $result && PREG_NO_ERROR === preg_last_error() ) {
				return $matches;
			}
		}

		return null;
	}

	/**
	 * Return the names of the upload fields that are displayed in the form content.
	 *
	 * The fields are found by do_shortcode() itself, in the same way as the form is displayed.
	 * e.g. [[mwform_file name="a"]] and <!-- [mwform_file name="a"] --> are not displayed, so they are not returned.
	 * A field in the content of another shortcode is returned, because that shortcode may display it.
	 * Character references in the names are decoded, so the names are the same as the keys of $_FILES.
	 *
	 * @param string $content Form content.
	 * @return array
	 */
	public static function get_displayed_field_names( $content ) {
		global $shortcode_tags;

		$names    = array();
		$callback = function ( $attributes ) use ( &$names ) {
			if ( is_array( $attributes ) && isset( $attributes['name'] ) && '' !== (string) $attributes['name'] ) {
				$name           = self::decode_name( $attributes['name'] );
				$names[ $name ] = $name;
			}
			return '';
		};

		// The displayed form is sanitized by wp_kses_post() before do_shortcode().
		$content = wp_kses_post( $content );

		// Only the upload fields are processed. This is the same way as WP_Embed::run_shortcode().
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$original_shortcode_tags = $shortcode_tags;
		$shortcode_tags          = array_fill_keys( self::SHORTCODES, $callback );
		try {
			// Shortcodes in HTML attributes are skipped, because they are never displayed as upload fields.
			do_shortcode( $content, true );
		} finally {
			$shortcode_tags = $original_shortcode_tags;
		}
		// phpcs:enable

		return array_values( $names );
	}

	/**
	 * Return the names of the upload fields that are written in the saved form content.
	 *
	 * Only shortcodes that are written as they are in the saved content are returned.
	 * The saved content can only have the upload fields that are kept by filter_content().
	 * The displayed content is sanitized and filtered, so it can differ from the saved content.
	 * A shortcode that is only in the displayed content is not returned.
	 *
	 * Character references in the names are decoded. See decode_name().
	 *
	 * @param int|string $form_id Form ID.
	 * @return array Arrays of names for each shortcode name.
	 */
	public static function get_saved_field_names( $form_id ) {
		$names = array_fill_keys( self::SHORTCODES, array() );

		if ( ! $form_id || MWF_Config::NAME !== get_post_type( $form_id ) ) {
			return $names;
		}

		// When the saved content can not be checked, no name is returned, so no upload field works.
		$matches = self::_find_shortcodes( (string) get_post_field( 'post_content', $form_id, 'raw' ) );
		if ( ! $matches ) {
			return $names;
		}

		foreach ( $matches as $match ) {
			if ( self::_is_escaped( $match ) ) {
				continue;
			}

			$attributes = shortcode_parse_atts( $match[3][0] );
			if ( is_array( $attributes ) && isset( $attributes['name'] ) && '' !== (string) $attributes['name'] ) {
				$names[ $match[2][0] ][] = self::decode_name( $attributes['name'] );
			}
		}

		return $names;
	}

	/**
	 * Whether the upload field is written in the saved form content.
	 * The other upload fields are not displayed and files for them are not accepted.
	 *
	 * @param int|string  $form_id        Form ID.
	 * @param string      $name           Field name as it is in the attribute of the shortcode.
	 * @param string|null $shortcode_name Shortcode name. Any restricted shortcode when null.
	 * @return bool
	 */
	public static function is_saved_field( $form_id, $name, $shortcode_name = null ) {
		$names = self::get_saved_field_names( $form_id );
		$name  = self::decode_name( $name );

		if ( ! is_null( $shortcode_name ) ) {
			return isset( $names[ $shortcode_name ] ) && in_array( $name, $names[ $shortcode_name ], true );
		}

		foreach ( $names as $shortcode_names ) {
			if ( in_array( $name, $shortcode_names, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the names of the upload fields whose files are accepted.
	 * They are the fields that are displayed in the form content and written in the saved form content.
	 *
	 * @param int|string $form_id Form ID.
	 * @param string     $content Form content to display.
	 * @return array
	 */
	public static function get_accepted_field_names( $form_id, $content ) {
		$saved_names = array_merge( ...array_values( self::get_saved_field_names( $form_id ) ) );

		// Both of them are already decoded, so they are compared as they are.
		return array_values( array_intersect( self::get_displayed_field_names( $content ), $saved_names ) );
	}

	/**
	 * Decode character references in a field name.
	 *
	 * The displayed form is sanitized by wp_kses_post(), so name="a&b" in the saved content
	 * becomes name="a&amp;b" when the form is displayed. Browsers decode it and send a&b.
	 * So the names are compared after decoding, in the same way as browsers do.
	 *
	 * The decoded name is the key of the posted data and files. It must be decoded only once:
	 * name="a&amp;amp;b" is the field a&amp;b, and it is not the field a&b.
	 *
	 * @param mixed $name Field name as it is in the attribute of the shortcode.
	 * @return string
	 */
	public static function decode_name( $name ) {
		return html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Whether the shortcode is escaped like [[mwform_file]].
	 *
	 * @param array $match Matched shortcode of _find_shortcodes().
	 * @return bool
	 */
	protected static function _is_escaped( $match ) {
		return '[' === $match[1][0] && ']' === $match[6][0];
	}

	/**
	 * Display the removed shortcodes.
	 */
	public function _notice() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		if ( get_transient( self::UNCHECKED_NOTICE_KEY . $user_id ) ) {
			delete_transient( self::UNCHECKED_NOTICE_KEY . $user_id );
			?>
			<div class="notice notice-error">
				<p>
					<strong><?php esc_html_e( 'MW WP Form: The form content was not saved', 'mw-wp-form' ); ?></strong><br>
					<?php esc_html_e( 'The form content could not be checked for the [mwform_file] and [mwform_image] form tags, so the changes to the form content were not saved. The title and the settings of the form were saved.', 'mw-wp-form' ); ?>
				</p>
				<p>
					<?php esc_html_e( 'Please check that the form tags do not have very long attributes, and save the form again. If this message is displayed again after that, the form content that is already saved can not be checked. In that case, please create a new form.', 'mw-wp-form' ); ?>
				</p>
			</div>
			<?php
		}

		$removed = get_transient( self::NOTICE_KEY . $user_id );
		if ( ! $removed || ! is_array( $removed ) ) {
			return;
		}
		delete_transient( self::NOTICE_KEY . $user_id );
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'MW WP Form: Some form tags were removed', 'mw-wp-form' ); ?></strong><br>
				<?php esc_html_e( 'Since version 5.2, the [mwform_file] and [mwform_image] form tags can no longer be added or changed. The following form tags were removed:', 'mw-wp-form' ); ?>
			</p>
			<ul>
				<?php foreach ( $removed as $shortcode ) : ?>
					<li><code><?php echo esc_html( $shortcode ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}
}
