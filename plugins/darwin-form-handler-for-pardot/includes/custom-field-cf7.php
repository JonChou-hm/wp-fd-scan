<?php
/**
 * Custom Contact Form 7 multiple-file upload field with full attachment handling.
 *
 * @package DarwinCF7PardotIntegration
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register stylesheet and script assets for multiple file upload.
 */
function cf7_pardot_multifile_assets() {
	wp_register_style(
		'cf7-pardot-multifile-css',
		plugin_dir_url( __DIR__ ) . 'public/css/multifile.css',
		array(),
		'1.2.0'
	);

	wp_register_script(
		'cf7-pardot-multifile-js',
		plugin_dir_url( __DIR__ ) . 'public/js/multifile.js',
		array(),
		'1.2.0',
		true
	);
}
add_action( 'wp_enqueue_scripts', 'cf7_pardot_multifile_assets' );

/**
 * Enqueue assets only when a form containing a multifile tag is rendered.
 *
 * @param array $scanned_tag The form tag object.
 * @return array The processed form tag.
 */
function cf7_pardot_enqueue_on_multifile_tag( $scanned_tag ) {
	if ( in_array( $scanned_tag['type'], array( 'multifile', 'multifile*' ), true ) ) {
		wp_enqueue_style( 'cf7-pardot-multifile-css' );
		wp_enqueue_script( 'cf7-pardot-multifile-js' );
		// Guard against multiple multifile fields on the same page calling localize twice.
		static $localized = false;
		if ( ! $localized ) {
			wp_localize_script(
				'cf7-pardot-multifile-js',
				'cf7PardotMultifile',
				array(
					/* translators: %d: maximum number of files allowed */
					'tooManyFiles' => __( 'You can only upload a maximum of %d files.', 'darwin-form-handler-for-pardot' ),
					/* translators: 1: File name, 2: Maximum file size in megabytes */
					'fileTooLarge' => __( 'File "%1$s" exceeds the maximum size of %2$d MB.', 'darwin-form-handler-for-pardot' ),
					/* translators: %s: File name */
					'invalidType'  => __( 'File "%s" is not an allowed file type.', 'darwin-form-handler-for-pardot' ),
				)
			);
			$localized = true;
		}
	}
	return $scanned_tag;
}
add_filter( 'wpcf7_form_tag', 'cf7_pardot_enqueue_on_multifile_tag', 10, 1 );

/**
 * Register the multiple file upload tags.
 */
function cf7_pardot_register_multiple_file_tag() {
	wpcf7_add_form_tag(
		array( 'multifile', 'multifile*' ),
		'cf7_pardot_multiple_file_form_tag_handler',
		array(
			'name-attr'      => true,
			'file-uploading' => true,
		)
	);
}
// 1. REGISTER THE TAGS.
add_action( 'wpcf7_init', 'cf7_pardot_register_multiple_file_tag' );

/**
 * Filter form tags to inject default settings for multifile tags.
 *
 * @param array $scanned_tag The form tag object.
 * @return array The filtered form tag.
 */
function cf7_pardot_multifile_form_tag_filter( $scanned_tag ) {
	if ( empty( $scanned_tag['type'] ) || ! in_array( $scanned_tag['type'], array( 'multifile', 'multifile*' ), true ) ) {
		return $scanned_tag;
	}

	$options    = isset( $scanned_tag['options'] ) ? (array) $scanned_tag['options'] : array();
	$file_count = 5;
	$file_size  = 5;

	foreach ( $options as $option ) {
		if ( preg_match( '/^limit:([0-9]+)$/i', $option, $matches ) ) {
			$file_count = max( 1, absint( $matches[1] ) );
		}

		if ( preg_match( '/^file_size:([0-9]+)$/i', $option, $matches ) ) {
			$file_size = max( 1, absint( $matches[1] ) );
		}
	}

	$options = array_values(
		array_filter(
			$options,
			static function ( $option ) {
				return ! preg_match( '/^limit:/i', $option );
			}
		)
	);

	$options[] = 'max_files:' . $file_count;
	$options[] = 'limit:' . $file_size . 'mb';
	$options[] = 'filetypes:jpg|jpeg|png|pdf|doc|docx|xls|xlsx';

	$scanned_tag['options'] = array_values( array_unique( $options ) );

	return $scanned_tag;
}
add_filter( 'wpcf7_form_tag', 'cf7_pardot_multifile_form_tag_filter', 10, 1 );

/**
 * Get the maximum number of files allowed for a form tag.
 *
 * @param object $tag The form tag object.
 * @return int Maximum file count.
 */
function cf7_pardot_get_max_files( $tag ) {
	$max_files = $tag->get_option( 'max_files', 'int', true );

	if ( ! $max_files ) {
		$max_files = $tag->get_option( 'limit', 'int', true );
	}

	return $max_files ? $max_files : 5;
}

/**
 * Get the maximum file size in MB allowed for a form tag.
 *
 * @param object $tag The form tag object.
 * @return int Maximum file size.
 */
function cf7_pardot_get_max_file_size_mb( $tag ) {
	$max_size = $tag->get_option( 'file_size', 'int', true );

	if ( ! $max_size ) {
		$limit_bytes = $tag->get_limit_option( 5 * MB_IN_BYTES );
		$max_size    = (int) ceil( $limit_bytes / MB_IN_BYTES );
	}

	return $max_size ? $max_size : 5;
}

/**
 * HTML handler for the input field.
 *
 * @param object $tag The form tag object.
 * @return string HTML output of the field.
 */
function cf7_pardot_multiple_file_form_tag_handler( $tag ) {
	$locale = cf7_pardot_get_current_locale();
	switch_to_locale( $locale );

	// Forcefully load language file for active locale
	$lang_dir = plugin_dir_path( dirname( __FILE__ ) ) . 'languages/';
	$mofile   = $lang_dir . 'darwin-form-handler-for-pardot-' . $locale . '.mo';
	if ( ! file_exists( $mofile ) ) {
		if ( 'fr' === $locale || 0 === strpos( $locale, 'fr_' ) ) {
			$mofile = $lang_dir . 'darwin-form-handler-for-pardot-fr_FR.mo';
		} elseif ( 'de' === $locale || 0 === strpos( $locale, 'de_' ) ) {
			$mofile = $lang_dir . 'darwin-form-handler-for-pardot-de_DE.mo';
		} elseif ( 'zh' === $locale || 0 === strpos( $locale, 'zh_' ) ) {
			$mofile = $lang_dir . 'darwin-form-handler-for-pardot-zh_CN.mo';
		}
	}
	if ( file_exists( $mofile ) ) {
		unload_textdomain( 'darwin-form-handler-for-pardot' );
		load_textdomain( 'darwin-form-handler-for-pardot', $mofile, $locale );
	}

	if ( empty( $tag->name ) ) {
		restore_current_locale();
		return '';
	}
	// Get options from shortcode [multifile file-uploads limit:5 file_size:10 id:my-id class:my-class].
	$max_files = cf7_pardot_get_max_files( $tag );
	$max_size  = cf7_pardot_get_max_file_size_mb( $tag );

	$tag_id    = $tag->get_id_option();
	$tag_class = $tag->get_class_option();

	$name      = $tag->name;
	$name_attr = esc_attr( $name );
	$class     = wpcf7_form_controls_class( $tag->type ) . ' custom-drag-drop-area';
	$class    .= ' ' . $tag_class;

	$atts = array(
		'class'          => trim( $class ),
		'id'             => $tag_id ? $tag_id : 'drop-zone-' . $name,
		'data-max-files' => $max_files,
		'data-max-size'  => $max_size,
	);

	$atts_string = wpcf7_format_atts( $atts );

	$drag_drop_text = esc_html__( 'Drop your files here', 'darwin-form-handler-for-pardot' );
	if ( $tag->is_required() ) {
		$drag_drop_text .= ' *';
	}
	$html  = '<div ' . $atts_string . '>';
	$html .= '  <div class="drop-zone-content">';
	$html .= '    <div class="upload-icon-wrap">';
	$html .= '      <svg class="upload-icon" width="40" height="40" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">';
	$html .= '        <path d="M7 18H5C3.89543 18 3 17.1046 3 16V5C3 3.89543 3.89543 3 5 3H13C14.1046 3 15 3.89543 15 5V7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>';
	$html .= '        <path d="M11 21H19C20.1046 21 21 20.1046 21 19V10L16 5H11C9.89543 5 9 5.89543 9 7V19C9 20.1046 9.89543 21 11 21Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>';
	$html .= '        <path d="M16 5V10H21" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>';
	$html .= '      </svg>';
	$html .= '    </div>';
	$html .= '    <div class="upload-text-wrap">';
	$html .= '      <span class="upload-main-text">' . $drag_drop_text . '</span> ';
	$html .= '      <button type="button" class="browse-btn">' . esc_html__( 'or click to browse', 'darwin-form-handler-for-pardot' ) . '</button>';
	$html .= '    </div>';
	$html .= '    <div class="upload-sub-text">';
	$html .= '      ' . sprintf(
		/* translators: 1: maximum number of files allowed, 2: maximum file size in megabytes. */
		esc_html__( 'Max. %1$d files, max %2$d MB each', 'darwin-form-handler-for-pardot' ),
		$max_files,
		$max_size
	);
	$html .= '    </div>';
	$html .= '    <input type="file" name="' . $name_attr . '[]" multiple="multiple" class="hidden-file-input" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx" />';
	$html .= '  </div>';
	$html .= '  <div class="file-list-info" style="display: none;">' . sprintf(
			/* translators: %d: maximum number of files allowed. */
		esc_html__( '0 of %d', 'darwin-form-handler-for-pardot' ),
		esc_html( $max_files )
	) . '</div>';
	$html .= '</div>';
	$html .= '<p class="file-note">' . esc_html__( 'Allowed file types: jpg, jpeg, png, pdf, doc, docx, xls, xlsx.', 'darwin-form-handler-for-pardot' ) . '</p>';
	$html .= '<div class="file-preview-list"></div>';

	$output = '<span class="wpcf7-form-control-wrap ' . $name_attr . ' wpcf7-multifile" data-name="' . $name_attr . '">' . $html . '</span>';
	restore_current_locale();
	return $output;
}

/**
 * Extract and sanitize the uploaded multiple files.
 *
 * @param string $name Name of the form tag.
 * @return array Sanitized file upload data.
 */
function cf7_pardot_get_multifile_upload( $name ) {
	if ( empty( $name ) ) {
		return array();
	}

	/*
	 * Contact Form 7 verifies submissions before running validation and mail hooks.
	 * The upload array is validated and sanitized before use below.
	 */
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$file = isset( $_FILES[ $name ] ) && is_array( $_FILES[ $name ] ) ? wp_unslash( $_FILES[ $name ] ) : array();
	// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if (
			empty( $file['name'] ) ||
			! is_array( $file['name'] ) ||
			empty( $file['tmp_name'] ) ||
			! is_array( $file['tmp_name'] ) ||
			empty( $file['error'] ) ||
			! is_array( $file['error'] ) ||
			empty( $file['size'] ) ||
			! is_array( $file['size'] )
	) {
		return array();
	}

	$uploaded_files = array(
		'name'     => array(),
		'tmp_name' => array(),
		'error'    => array(),
		'size'     => array(),
	);

	foreach ( $file['name'] as $key => $filename ) {
		$filename = sanitize_file_name( $filename );

		if ( '' === $filename ) {
			continue;
		}

		if (
				! isset( $file['tmp_name'][ $key ] ) ||
				! isset( $file['error'][ $key ] ) ||
				! isset( $file['size'][ $key ] )
		) {
			continue;
		}

		$uploaded_files['name'][]     = $filename;
		$uploaded_files['tmp_name'][] = sanitize_text_field( $file['tmp_name'][ $key ] );
		$uploaded_files['error'][]    = absint( $file['error'][ $key ] );
		$uploaded_files['size'][]     = absint( $file['size'][ $key ] );
	}

	return $uploaded_files;
}

/**
 * Validate multiple file upload input fields.
 *
 * @param object $result Validation result object.
 * @param object $tag    The form tag object.
 * @return object Validation result.
 */
function cf7_pardot_multifile_validation_filter( $result, $tag ) {
	$name           = $tag->name;
	$uploaded_files = cf7_pardot_get_multifile_upload( $name );

	// Safety check for the specific file input.
	if ( empty( $uploaded_files ) ) {
		if ( $tag->is_required() ) {
			$result->invalidate( $tag, wpcf7_get_message( 'invalid_required' ) );
		}

		return $result;
	}

	$max_files      = cf7_pardot_get_max_files( $tag );
	$max_size_mb    = cf7_pardot_get_max_file_size_mb( $tag );
	$max_size_bytes = $max_size_mb * 1024 * 1024;

	$has_files = ! empty( $uploaded_files['name'][0] );

	if ( $tag->is_required() && ! $has_files ) {
		$result->invalidate( $tag, wpcf7_get_message( 'invalid_required' ) );
		return $result;
	}

	if ( $has_files ) {
		$file_count = count( $uploaded_files['name'] );

		if ( $file_count > $max_files ) {
			$result->invalidate(
				$tag,
				sprintf(
					/* translators: %d: maximum number of files allowed. */
					esc_html__( 'Too many files uploaded. Maximum allowed: %d', 'darwin-form-handler-for-pardot' ),
					$max_files
				)
			);
			return $result;
		}

		$allowed_filetypes = array(
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'pdf'      => 'application/pdf',
			'doc'      => 'application/msword',
			'docx'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'      => 'application/vnd.ms-excel',
			'xlsx'     => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		);

		foreach ( $uploaded_files['name'] as $key => $filename ) {
			$error    = isset( $uploaded_files['error'][ $key ] ) ? $uploaded_files['error'][ $key ] : 0;
			$size     = isset( $uploaded_files['size'][ $key ] ) ? $uploaded_files['size'][ $key ] : 0;
			$tmp_path = isset( $uploaded_files['tmp_name'][ $key ] ) ? $uploaded_files['tmp_name'][ $key ] : '';

			if ( $error ) {
				if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
					$result->invalidate(
						$tag,
						sprintf(
							/* translators: 1: File name, 2: Maximum file size in megabytes */
							esc_html__( 'File %1$s exceeds maximum size of %2$d MB.', 'darwin-form-handler-for-pardot' ),
							esc_html( $filename ),
							$max_size_mb
						)
					);
				} else {
					$result->invalidate(
						$tag,
						sprintf(
							/* translators: %s: File name */
							esc_html__( 'Upload failed for file %s.', 'darwin-form-handler-for-pardot' ),
							esc_html( $filename )
						)
					);
				}
				return $result;
			}

			$check = wp_check_filetype_and_ext( $tmp_path, $filename, $allowed_filetypes );

			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				$result->invalidate(
					$tag,
					sprintf(
					/* translators: %s: filename */
						esc_html__( 'File %s is not an allowed file type. Allowed file types: JPG, JPEG, PNG, PDF, DOC, DOCX, XLS, XLSX.', 'darwin-form-handler-for-pardot' ),
						esc_html( sanitize_file_name( $filename ) )
					)
				);
				return $result;
			}

			if ( $size > $max_size_bytes ) {
				$result->invalidate(
					$tag,
					sprintf(
					/* translators: 1: File name, 2: Maximum file size in megabytes */
						esc_html__( 'File %1$s exceeds maximum size of %2$d MB.', 'darwin-form-handler-for-pardot' ),
						esc_html( $filename ),
						$max_size_mb
					)
				);
				return $result;
			}
		}
	}

	return $result;
}
// 3. VALIDATION FILTER.
add_filter( 'wpcf7_validate_multifile', 'cf7_pardot_multifile_validation_filter', 10, 2 );
add_filter( 'wpcf7_validate_multifile*', 'cf7_pardot_multifile_validation_filter', 10, 2 );

/**
 * Handle multiple file attachments and move them to public storage before sending mail.
 *
 * @param object $contact_form The contact form object.
 * @param bool   $abort        Abort status indicator.
 * @param object $submission   Submission object instance.
 */
function cf7_pardot_handle_multifile_attachments( $contact_form, &$abort, $submission ) {
	// Always reset so Pardot submission never reads stale data from a previous request.
	$GLOBALS['cf7_pardot_uploaded_file_urls'] = array();

	if ( ! $submission ) {
		return;
	}

	$uploaded_files = $submission->uploaded_files();
	$wp_upload_dir  = wp_upload_dir();

	if ( ! empty( $wp_upload_dir['error'] ) ) {
		return;
	}

	$public_dir = trailingslashit( $wp_upload_dir['basedir'] ) . 'cf7-pardot-uploads';
	$public_url = trailingslashit( $wp_upload_dir['baseurl'] ) . 'cf7-pardot-uploads';

	if ( ! is_dir( $public_dir ) && ! wp_mkdir_p( $public_dir ) ) {
		return;
	}

	// Prevent script execution in the upload directory.
	$htaccess = trailingslashit( $public_dir ) . '.htaccess';
	if ( ! file_exists( $htaccess ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents(
			$htaccess,
			"Options -Indexes\n<FilesMatch \"\\.(php\\d?|phtml|phar|html?|svg)$\">\n\tDeny from all\n</FilesMatch>\n"
		);
	}

	foreach ( (array) $uploaded_files as $field_name => $field_files ) {
		foreach ( (array) $field_files as $file_path ) {
			if ( ! is_string( $file_path ) || '' === $file_path || ! is_readable( $file_path ) ) {
				continue;
			}

			$filename = sanitize_file_name( basename( $file_path ) );

			if ( '' === $filename || ! preg_match( '/\.(jpe?g|png|pdf|docx?|xlsx?)$/i', $filename ) ) {
				continue;
			}

			// Add a cryptographically secure random suffix to prevent race conditions (TOCTOU)
			// between wp_unique_filename() and copy() under concurrent submissions.
			$filename_parts = pathinfo( $filename );
			$ext            = ! empty( $filename_parts['extension'] ) ? '.' . $filename_parts['extension'] : '';
			$base           = $filename_parts['filename'];
			$random_suffix  = wp_generate_password( 12, false );
			$filename       = $base . '-' . $random_suffix . $ext;

			$dest = trailingslashit( $public_dir ) . $filename;

			if ( copy( $file_path, $dest ) ) {
				$file_url = trailingslashit( $public_url ) . basename( $dest );
				$GLOBALS['cf7_pardot_uploaded_file_urls'][ $field_name ][] = $file_url;
			}
		}
	}
}
// 4. ATTACHMENT HANDLER.
add_action( 'wpcf7_before_send_mail', 'cf7_pardot_handle_multifile_attachments', 10, 3 );

/**
 * Replace the mail tag value with the public URL during CF7 tag replacement.
 *
 * @param string        $replaced  The replaced value.
 * @param mixed         $submitted The submitted value.
 * @param bool          $html      Whether the mail is HTML or plain text.
 * @param WPCF7_MailTag $mail_tag  The mail tag object.
 * @return string The modified replaced value.
 */
function cf7_pardot_mail_tag_replaced_multifile( $replaced, $submitted, $html, $mail_tag ) {
	$field_name = $mail_tag->field_name();
	$pardot_file_urls = isset( $GLOBALS['cf7_pardot_uploaded_file_urls'] ) && is_array( $GLOBALS['cf7_pardot_uploaded_file_urls'] )
		? $GLOBALS['cf7_pardot_uploaded_file_urls']
		: array();

	if ( isset( $pardot_file_urls[ $field_name ] ) ) {
		$separator = $html ? '<br />' : "\n";
		return implode( $separator, $pardot_file_urls[ $field_name ] );
	}

	return $replaced;
}
// 4b. MAIL TAG REPLACEMENT.
add_filter( 'wpcf7_mail_tag_replaced_multifile', 'cf7_pardot_mail_tag_replaced_multifile', 10, 4 );
add_filter( 'wpcf7_mail_tag_replaced_multifile*', 'cf7_pardot_mail_tag_replaced_multifile', 10, 4 );

/**
 * Register multiple file tag generator.
 */
function cf7_pardot_register_multiple_file_tag_generator() {
	if ( ! class_exists( 'WPCF7_TagGenerator' ) ) {
		return;
	}
	WPCF7_TagGenerator::get_instance()->add(
		'multifile',
		__( 'multiple file', 'darwin-form-handler-for-pardot' ),
		'cf7_pardot_multiple_file_tag_generator',
		array( 'version' => class_exists( 'WPCF7_TagGeneratorGenerator' ) ? '2' : '1' )
	);
}
// 5. ADMIN TAG GENERATOR.
add_action( 'wpcf7_admin_init', 'cf7_pardot_register_multiple_file_tag_generator', 50, 0 );

/**
 * HTML content generator for the multiple file upload tag in CF7 editor.
 *
 * @param object $contact_form The contact form object.
 * @param array  $options      Form tag generator options.
 */
function cf7_pardot_multiple_file_tag_generator( $contact_form, $options ) {
	if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
		return;
	}
	if ( class_exists( 'WPCF7_TagGeneratorGenerator' ) ) {
		cf7_pardot_multiple_file_tag_generator_v2( $options );
		return;
	}
	$field_types = array(
		'multifile' => array(
			'label'       => __( 'multiple file', 'darwin-form-handler-for-pardot' ),
			'description' => __( 'Generate a multiple file upload field.', 'darwin-form-handler-for-pardot' ),
		),
	);

	$tagnames = array_keys( $field_types );
	$tagname  = $tagnames[0];
	?>
	<div class="control-box">
		<fieldset>
			<legend><?php echo esc_html( $field_types[ $tagname ]['description'] ); ?></legend>

			<table class="form-table">
				<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Field type', 'darwin-form-handler-for-pardot' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Field type', 'darwin-form-handler-for-pardot' ); ?></legend>
							<label><input type="checkbox"
											name="required"/> <?php esc_html_e( 'Required field', 'darwin-form-handler-for-pardot' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>

				<tr>
					<th scope="row"><label
								for="<?php echo esc_attr( $options['id'] . '-name' ); ?>"><?php esc_html_e( 'Name', 'darwin-form-handler-for-pardot' ); ?></label>
					</th>
					<td><input type="text" name="name" class="tg-name oneline"
								id="<?php echo esc_attr( $options['id'] . '-name' ); ?>" value="file-uploads"/>
						<br />
						<span style="font-size: 11px; color: #666; display: block; margin-top: 4px;"><?php esc_html_e( 'This name must match the External Field Name of your file field in Pardot.', 'darwin-form-handler-for-pardot' ); ?></span>
					</td>
				</tr>

				<tr>
					<th scope="row"><label
								for="<?php echo esc_attr( $options['id'] . '-limit' ); ?>"><?php esc_html_e( 'File count limit', 'darwin-form-handler-for-pardot' ); ?></label>
					</th>
					<td><input type="text" name="limit" class="option oneline"
								id="<?php echo esc_attr( $options['id'] . '-limit' ); ?>" value="5"/></td>
				</tr>

				<tr>
					<th scope="row"><label
								for="<?php echo esc_attr( $options['id'] . '-file_size' ); ?>"><?php esc_html_e( 'Max file size (MB)', 'darwin-form-handler-for-pardot' ); ?></label>
					</th>
					<td><input type="text" name="file_size" class="option oneline"
								id="<?php echo esc_attr( $options['id'] . '-file_size' ); ?>" value="5"/></td>
				</tr>

				<tr>
					<th scope="row"><label
								for="<?php echo esc_attr( $options['id'] . '-id' ); ?>"><?php esc_html_e( 'Id attribute', 'darwin-form-handler-for-pardot' ); ?></label>
					</th>
					<td><input type="text" name="id" class="idvalue oneline"
								id="<?php echo esc_attr( $options['id'] . '-id' ); ?>"/></td>
				</tr>

				<tr>
					<th scope="row"><label
								for="<?php echo esc_attr( $options['id'] . '-class' ); ?>"><?php esc_html_e( 'Class attribute', 'darwin-form-handler-for-pardot' ); ?></label>
					</th>
					<td><input type="text" name="class" class="classvalue oneline"
								id="<?php echo esc_attr( $options['id'] . '-class' ); ?>"/></td>
				</tr>
				</tbody>
			</table>
		</fieldset>
	</div>

	<div class="insert-box">
		<!-- Escaped $tagname below -->
		<input type="text" name="<?php echo esc_attr( $tagname ); ?>" class="tag code" readonly="readonly"
				onfocus="this.select()"/>

		<div class="submitbox">
			<input type="button" class="button button-primary insert-tag"
					value="<?php esc_attr_e( 'Insert Tag', 'darwin-form-handler-for-pardot' ); ?>"/>
		</div>

		<br class="clear"/>

		<p class="description mail-tag">
			<label for="<?php echo esc_attr( $options['id'] . '-mailtag' ); ?>">
				<?php
				printf(
					esc_html(
						/* translators: %s: the form field mail-tag (e.g. [text-123]) */
						__( 'To use the value input through this field in a mail field, you need to insert the corresponding mail-tag (%s) into the field on the Mail tab.', 'darwin-form-handler-for-pardot' )
					),
					'<strong><span class="mail-tag"></span></strong>'
				);
				?>
				<input type="text" class="mail-tag code hiddentext" readonly="readonly"
						id="<?php echo esc_attr( $options['id'] . '-mailtag' ); ?>"/>
			</label>
		</p>

	</div>
	<?php
}

/**
 * Render the multiple-file editor using Contact Form 7's version 2 generator.
 *
 * @param array $options Form tag generator options.
 */
function cf7_pardot_multiple_file_tag_generator_v2( $options ) {
	$generator = new WPCF7_TagGeneratorGenerator( $options['content'] );
	?>
	<header class="description-box">
		<h3><?php esc_html_e( 'multiple file', 'darwin-form-handler-for-pardot' ); ?></h3>
		<p><?php esc_html_e( 'Generate a multiple file upload field.', 'darwin-form-handler-for-pardot' ); ?></p>
	</header>
	<div class="control-box">
		<?php
		$generator->print(
			'field_type',
			array(
				'with_required'  => true,
				'select_options' => array( 'multifile' => __( 'multiple file', 'darwin-form-handler-for-pardot' ) ),
			)
		);
		$generator->print( 'field_name' );
		?>
		<p><?php esc_html_e( 'This name must match the External Field Name of your file field in Pardot.', 'darwin-form-handler-for-pardot' ); ?></p>
		<fieldset>
			<legend><?php esc_html_e( 'File count limit', 'darwin-form-handler-for-pardot' ); ?></legend>
			<input type="number" min="1" value="5" data-tag-part="option" data-tag-option="limit:"
				aria-label="<?php esc_attr_e( 'File count limit', 'darwin-form-handler-for-pardot' ); ?>" />
		</fieldset>
		<fieldset>
			<legend><?php esc_html_e( 'Max file size (MB)', 'darwin-form-handler-for-pardot' ); ?></legend>
			<input type="number" min="1" value="5" data-tag-part="option" data-tag-option="file_size:"
				aria-label="<?php esc_attr_e( 'Max file size (MB)', 'darwin-form-handler-for-pardot' ); ?>" />
		</fieldset>
		<fieldset>
			<legend><?php esc_html_e( 'Id attribute', 'darwin-form-handler-for-pardot' ); ?></legend>
			<input type="text" data-tag-part="option" data-tag-option="id:"
				aria-label="<?php esc_attr_e( 'Id attribute', 'darwin-form-handler-for-pardot' ); ?>" />
		</fieldset>
		<?php $generator->print( 'class_attr' ); ?>
	</div>
	<footer class="insert-box">
		<?php
		$generator->print( 'insert_box_content' );
		$generator->print( 'mail_tag_tip' );
		?>
	</footer>
	<?php
}
