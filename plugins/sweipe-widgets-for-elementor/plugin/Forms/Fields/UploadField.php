<?php
/**
 * Upload Field
 *
 * File upload field with type and size validation.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Fields;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\AjaxHandler;
use MobiusStudio\SweipeWidgets\Forms\Classes\UploadStorage;

/**
 * Class UploadField
 *
 * Handles file upload field type.
 */
class UploadField extends AbstractField {

	/**
	 * The form widget's default for "Allowed File Types".
	 *
	 * @var string
	 */
	const DEFAULT_TYPES = 'jpg,jpeg,png,gif,pdf';

	/**
	 * The form widget's default for "Max File Size (MB)".
	 *
	 * @var int
	 */
	const DEFAULT_MAX_MB = 5;

	/**
	 * Get field type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'upload';
	}

	/**
	 * Get field display name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return __( 'File Upload', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Render the field HTML.
	 *
	 * @param array $item       Field configuration.
	 * @param int   $item_index Field index in the form.
	 * @param mixed $form       Form widget instance.
	 * @return void
	 */
	public function render( array $item, int $item_index, $form ): void {
		$field_id   = ! empty( $item['custom_id'] ) ? $item['custom_id'] : 'field_' . $item_index;
		$input_id   = 'form-field-' . $form->get_id() . '-' . $field_id;
		$input_name = 'form_fields[' . $field_id . ']';

		$extensions = self::allowed_extensions( $item );
		$file_types = implode( ',', $extensions );
		$max_size   = $item['max_file_size'] ?? self::DEFAULT_MAX_MB;
		$multiple   = ! empty( $item['allow_multiple_upload'] ) && 'yes' === $item['allow_multiple_upload'];
		$required   = ! empty( $item['required'] ) && 'yes' === $item['required'];

		// Convert extensions to accept format.
		$accept = '.' . implode( ',.', $extensions );

		if ( $multiple ) {
			$input_name .= '[]';
		}

		$this->render_field_wrapper_start( $item, $item_index, $form->get_id() );
		$this->render_label( $item, $item_index, $form->get_id() );
		?>
		<input
			data-field-input
			type="file"
			id="<?php echo esc_attr( $input_id ); ?>"
			name="<?php echo esc_attr( $input_name ); ?>"
			accept="<?php echo esc_attr( $accept ); ?>"
			data-max-size="<?php echo esc_attr( $max_size ); ?>"
			data-allowed-types="<?php echo esc_attr( $file_types ); ?>"
			<?php echo $multiple ? 'multiple' : ''; ?>
			<?php echo $required ? 'required' : ''; ?>
		/>
		<div class="sweipe-form-upload-info">
			<small>
				<?php
				printf(
					/* translators: 1: allowed file types, 2: max file size */
					esc_html__( 'Allowed types: %1$s. Max size: %2$s MB', 'sweipe-widgets-for-elementor' ),
					esc_html( $file_types ),
					esc_html( $max_size )
				);
				?>
			</small>
		</div>
		<?php
		$this->render_error_placeholder( $item );
		$this->render_field_wrapper_end();
	}

	/**
	 * Validate the posted files: there when required, uploaded without error, of a type the
	 * field and WordPress both accept (by content as well as by name), and within the field's
	 * size limit. form.js checks the same list and limit, but only this check counts: a
	 * request that never loads the page never runs the browser's.
	 *
	 * @param array       $field   Field data including value.
	 * @param FormRecord  $record  Form record instance.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function validation( array $field, FormRecord $record, AjaxHandler $handler ): void {
		$field_id = $field['id'];
		$files    = self::posted_files( $field_id );

		if ( ! $files ) {
			if ( $field['required'] ) {
				$handler->add_error( $field_id, $handler->required_message( $field ) );
			}
			return;
		}

		$config     = self::field_config( $field_id, $record );
		$extensions = self::allowed_extensions( $config );
		$mimes      = self::mimes_for( $extensions );
		$max_mb     = self::max_size( $config );

		// A single-file input posts form_fields[<id>]; only a field with "Allow Multiple"
		// on renders form_fields[<id>][]. A list sent to a single-file field did not come
		// from the form.
		if ( ! self::allows_multiple( $config ) && ( self::posted_as_list( $field_id ) || count( $files ) > 1 ) ) {
			$handler->add_error( $field_id, __( 'Only one file can be uploaded here.', 'sweipe-widgets-for-elementor' ) );
			return;
		}

		foreach ( $files as $file ) {
			if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] <= 0 ) {
				$handler->add_error( $field_id, __( 'File upload failed. Please try again.', 'sweipe-widgets-for-elementor' ) );
				return;
			}

			// Handed an empty list, wp_check_filetype_and_ext() falls back to every type
			// WordPress allows, so a field that accepts nothing is refused here.
			$type = $mimes ? wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes ) : array();

			if ( empty( $type['ext'] ) || empty( $type['type'] ) ) {
				$handler->add_error(
					$field_id,
					$extensions
						? sprintf(
							/* translators: %s: comma-separated file extensions */
							__( 'File type not allowed. Allowed: %s', 'sweipe-widgets-for-elementor' ),
							implode( ', ', $extensions )
						)
						: __( 'File type not allowed.', 'sweipe-widgets-for-elementor' )
				);
				return;
			}

			if ( $file['size'] > $max_mb * MB_IN_BYTES ) {
				$handler->add_error(
					$field_id,
					sprintf(
						/* translators: %s: size limit in megabytes */
						__( 'File size must be less than %s MB.', 'sweipe-widgets-for-elementor' ),
						$max_mb
					)
				);
				return;
			}
		}
	}

	/**
	 * Move the validated files into the private upload store (see UploadStorage) and record
	 * them. One file keeps the single-file shape the actions read, several are a list; the
	 * field's value is the stored file's URL, or the URLs joined by commas — the admin screen
	 * turns each into a link to the capability-checked download handler.
	 *
	 * @param array       $field   Field data.
	 * @param FormRecord  $record  Form record instance.
	 * @param AjaxHandler $handler AJAX handler instance.
	 * @return void
	 */
	public function process_field( array $field, FormRecord $record, AjaxHandler $handler ): void {
		$field_id = $field['id'];
		$files    = self::posted_files( $field_id );
		$config   = self::field_config( $field_id, $record );
		$mimes    = self::mimes_for( self::allowed_extensions( $config ) );

		// Nothing posted, or nothing this field may accept (see validation()).
		if ( ! $files || ! $mimes ) {
			return;
		}

		// validation() has refused a list on a single-file field; this only makes sure.
		if ( ! self::allows_multiple( $config ) ) {
			$files = array_slice( $files, 0, 1 );
		}

		if ( ! UploadStorage::protect() ) {
			$handler->add_error( $field_id, __( 'File upload failed. Please try again.', 'sweipe-widgets-for-elementor' ) );
			return;
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$uploaded = array();

		// Scoped to these calls: anything else uploading in this request keeps the normal folder.
		add_filter( 'upload_dir', array( UploadStorage::class, 'filter_upload_dir' ) );

		try {
			foreach ( $files as $file ) {
				if ( UPLOAD_ERR_OK !== $file['error'] ) {
					continue;
				}

				// The override narrows WordPress's own type check to this field's list, and
				// the callback swaps the visitor's file name for a random one.
				$result = wp_handle_upload(
					$file,
					array(
						'test_form'                => false,
						'mimes'                    => $mimes,
						'unique_filename_callback' => array( UploadStorage::class, 'random_filename' ),
					)
				);

				if ( isset( $result['error'] ) ) {
					$handler->add_error( $field_id, $result['error'] );
					continue;
				}

				$uploaded[] = array(
					'file' => $result['file'],
					'url'  => $result['url'],
					'type' => $result['type'],
					'name' => $file['name'],
				);
			}
		} finally {
			remove_filter( 'upload_dir', array( UploadStorage::class, 'filter_upload_dir' ) );
		}

		if ( ! $uploaded ) {
			return;
		}

		$record->add_file( $field_id, 1 === count( $uploaded ) ? $uploaded[0] : $uploaded );
		$record->set_field_value( $field_id, implode( ', ', wp_list_pluck( $uploaded, 'url' ) ) );
	}

	/**
	 * The extensions a field accepts: its "Allowed File Types" list (the widget's default when
	 * left empty), lower-cased, narrowed to the ones WordPress lets this visitor upload.
	 *
	 * @param array $config Field settings.
	 * @return string[]
	 */
	public static function allowed_extensions( array $config ): array {
		$listed = trim( (string) ( $config['file_types'] ?? '' ) );
		$listed = '' !== $listed ? $listed : self::DEFAULT_TYPES;
		$listed = array_map(
			static fn( string $ext ): string => strtolower( ltrim( trim( $ext ), '.' ) ),
			explode( ',', $listed )
		);

		$known = array();
		foreach ( array_keys( get_allowed_mime_types() ) as $pattern ) {
			array_push( $known, ...explode( '|', $pattern ) );
		}

		return array_values( array_unique( array_intersect( array_filter( $listed ), $known ) ) );
	}

	/**
	 * Whether the field's "Allow Multiple" switch is on.
	 *
	 * @param array $config Field settings.
	 * @return bool
	 */
	private static function allows_multiple( array $config ): bool {
		return ! empty( $config['allow_multiple_upload'] ) && 'yes' === $config['allow_multiple_upload'];
	}

	/**
	 * Whether the field's files were posted as a list (form_fields[<id>][]).
	 *
	 * @param string $field_id Field ID.
	 * @return bool
	 */
	private static function posted_as_list( string $field_id ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in AjaxHandler::handle_submit(); only the shape is read.
		return isset( $_FILES['form_fields']['name'][ $field_id ] ) && is_array( $_FILES['form_fields']['name'][ $field_id ] );
	}

	/**
	 * The files posted for one field, one entry per file, empty slots left out.
	 *
	 * PHP files a single input under form_fields[<id>] and a multiple one under
	 * form_fields[<id>][], so each key holds a value or a list of them. tmp_name is kept as
	 * PHP wrote it: it is a server path, and wp_handle_upload() only takes it if
	 * is_uploaded_file() does.
	 *
	 * @param string $field_id Field ID.
	 * @return array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}>
	 */
	private static function posted_files( string $field_id ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in AjaxHandler::handle_submit().
		if ( ! isset(
			$_FILES['form_fields']['name'][ $field_id ],
			$_FILES['form_fields']['type'][ $field_id ],
			$_FILES['form_fields']['tmp_name'][ $field_id ],
			$_FILES['form_fields']['error'][ $field_id ],
			$_FILES['form_fields']['size'][ $field_id ]
		) ) {
			return array();
		}

		$names  = (array) map_deep( $_FILES['form_fields']['name'][ $field_id ], 'sanitize_file_name' );
		$types  = (array) map_deep( $_FILES['form_fields']['type'][ $field_id ], 'sanitize_mime_type' );
		$paths  = (array) $_FILES['form_fields']['tmp_name'][ $field_id ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a server path, see above.
		$errors = (array) map_deep( $_FILES['form_fields']['error'][ $field_id ], 'absint' );
		$sizes  = (array) map_deep( $_FILES['form_fields']['size'][ $field_id ], 'absint' );
		// phpcs:enable

		$files = array();

		foreach ( $names as $i => $name ) {
			$error = $errors[ $i ] ?? UPLOAD_ERR_NO_FILE;

			// An empty slot (no file chosen), or a nesting these inputs never produce.
			if ( ! is_string( $name ) || ! is_int( $error ) || UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}

			$files[] = array(
				'name'     => $name,
				'type'     => is_string( $types[ $i ] ?? null ) ? $types[ $i ] : '',
				'tmp_name' => is_string( $paths[ $i ] ?? null ) ? $paths[ $i ] : '',
				'error'    => $error,
				'size'     => is_int( $sizes[ $i ] ?? null ) ? $sizes[ $i ] : 0,
			);
		}

		return $files;
	}

	/**
	 * The field's settings: the form widget's repeater item it was rendered from.
	 *
	 * @param string     $field_id Field ID.
	 * @param FormRecord $record   Form record instance.
	 * @return array
	 */
	private static function field_config( string $field_id, FormRecord $record ): array {
		foreach ( (array) $record->get_form_setting( 'form_fields', array() ) as $index => $item ) {
			$id = ! empty( $item['custom_id'] ) ? $item['custom_id'] : 'field_' . $index;

			if ( $id === $field_id ) {
				return (array) $item;
			}
		}

		return array();
	}

	/**
	 * The extension => MIME map wp_handle_upload() and wp_check_filetype_and_ext() take,
	 * limited to the given extensions.
	 *
	 * @param string[] $extensions Extensions.
	 * @return array<string, string>
	 */
	private static function mimes_for( array $extensions ): array {
		$mimes = array();

		foreach ( get_allowed_mime_types() as $pattern => $mime ) {
			$matching = array_intersect( explode( '|', $pattern ), $extensions );

			if ( $matching ) {
				$mimes[ implode( '|', $matching ) ] = $mime;
			}
		}

		return $mimes;
	}

	/**
	 * The field's size limit in megabytes (the widget's default when unset).
	 *
	 * @param array $config Field settings.
	 * @return float
	 */
	private static function max_size( array $config ): float {
		$mb = (float) ( $config['max_file_size'] ?? self::DEFAULT_MAX_MB );

		return $mb > 0 ? $mb : (float) self::DEFAULT_MAX_MB;
	}

	/**
	 * Sanitize the field value.
	 *
	 * Files arrive in $_FILES, so anything posted under an upload field's name is not a
	 * file: it was a URL a visitor typed in, which then stood in the submission (and the
	 * admin's notification) as if it had been uploaded. The value is always empty here and
	 * only process_field() fills it, from files that were actually stored.
	 *
	 * @param mixed $value Field value.
	 * @param array $field Field configuration.
	 * @return string
	 */
	public function sanitize_field( $value, array $field ) {
		return '';
	}
}
