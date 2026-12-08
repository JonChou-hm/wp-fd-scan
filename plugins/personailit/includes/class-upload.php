<?php
/**
 * Upload handling for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles validation, temporary uploads, final file moves and cleanup.
 *
 * This class knows nothing about "elements" — it only processes files.
 * The caller (typically an image element) is responsible for knowing
 * which field name to use and for passing its own rules (max size,
 * allowed types), so this service can serve any upload element,
 * present or future.
 */
class PersoNailit_Upload {

	private const TEMP_DIR             = 'personailit-uploads-temp';
	private const FINAL_DIR            = 'personailit-uploads';
	private const DEFAULT_MAX_SIZE_MB  = 30;
	private const UPLOAD_EXPIRATION    = 259200;
	private const HTACCESS_PROTECTION  = "Options -Indexes\n<FilesMatch \"\\.(php|php5|phtml)$\">\nDeny from all\n</FilesMatch>";

	/**
	 * Returns the default max upload size (MB), used when the element
	 * has no 'max_size' configured. Exposed as a method (instead of
	 * the constant directly) so other parts of the plugin — like the
	 * hint shown on the frontend — never duplicate this number.
	 *
	 * @return int
	 */
	public static function get_default_max_size_mb() {
		return self::DEFAULT_MAX_SIZE_MB;
	}

	/**
	 * Map of "allowed_types" (value saved in the element's settings) to
	 * accepted file extensions.
	 *
	 * @var array
	 */
	private const ALLOWED_TYPES_MAP = array(
		'png' => array( 'png' ),
		'jpg' => array( 'jpg', 'jpeg' ),
		'gif' => array( 'gif' ),
		// SVG removed by default: without content sanitization, an SVG
		// can contain <script> and other XSS vectors. WordPress core
		// also doesn't allow this mime type by default, so the option
		// never worked reliably. Could be reintroduced in the future if
		// sanitization (e.g. enshrined/svg-sanitize) is added before
		// accepting the file.
		'pdf' => array( 'pdf' ),
	);

	/**
	 * Nonce protecting file uploads on add-to-cart (printed in the box by
	 * PersoNailit_Frontend). Only uploads need it: adding to the cart
	 * without files stays nonce-free, like WooCommerce's own add-to-cart
	 * (so the shop's phone panel can add straight from a product card).
	 */
	private const NONCE_ACTION = 'personailit_add_to_cart';
	private const NONCE_FIELD  = 'personailit_nonce';

	/**
	 * Prints the upload nonce field inside the add-to-cart form.
	 *
	 * @return void
	 */
	public static function render_nonce_field() {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
	}

	/**
	 * Verifies the upload nonce.
	 *
	 * @return bool
	 */
	public static function verify_nonce() {

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return false;
		}

		return (bool) wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ),
			self::NONCE_ACTION
		);
	}

	/**
	 * Register upload hooks.
	 */
	public function __construct() {

		add_action(
			'woocommerce_checkout_order_processed',
			array( $this, 'move_file_to_final' ),
			10,
			3
		);

		add_action(
			PERSONAILIT_REMOVE_TEMP_FILE_HOOK,
			array( $this, 'delete_temp_file' )
		);

		add_action(
			PERSONAILIT_CLEANUP_CRON_HOOK,
			array( $this, 'cleanup_temp_uploads' )
		);
	}

	/**
	 * Processes the file(s) submitted for a specific element.
	 *
	 * Supports both "personailit[element_id][file]" (single) and
	 * "personailit[element_id][files][]" (multiple) fields, depending
	 * on what the element rendered on the frontend.
	 *
	 * @param string $element_id Stable element id (e.g. 'pi_abc123').
	 * @param array  $settings   Element's already-sanitized settings
	 *                           (uses 'max_size' in MB and 'allowed_types').
	 * @return array {
	 *     @type bool   $valid Whether the upload(s) were processed successfully.
	 *     @type array  $files List of processed files: each with 'file'
	 *                         (path on disk) and 'original' (name sent by
	 *                         the customer). Empty if nothing was sent.
	 *     @type string $error Error message, if !$valid.
	 * }
	 */
	public static function process_element_upload( $element_id, $settings = array() ) {

		$raw_files = self::get_raw_files_for_element( $element_id );

		if ( empty( $raw_files ) ) {
			return array(
				'valid' => true,
				'files' => array(),
				'error' => '',
			);
		}

		if ( ! self::verify_nonce() ) {
			return array(
				'valid' => false,
				'files' => array(),
				'error' => __( 'Security check failed. Please reload the page and try again.', 'personailit' ),
			);
		}

		// Enforced here too: the login prompt on the product page is only UI.
		if ( ! is_user_logged_in() ) {
			return array(
				'valid' => false,
				'files' => array(),
				'error' => __( 'You must be logged in to upload files.', 'personailit' ),
			);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$max_size_mb   = ! empty( $settings['max_size'] ) ? (int) $settings['max_size'] : self::DEFAULT_MAX_SIZE_MB;
		$max_bytes     = $max_size_mb * MB_IN_BYTES;
		$allowed_types = isset( $settings['allowed_types'] ) ? $settings['allowed_types'] : array_keys( self::ALLOWED_TYPES_MAP );
		$allowed_ext   = self::get_allowed_extensions( $allowed_types );

		$processed = array();

		foreach ( $raw_files as $raw_file ) {

			if ( UPLOAD_ERR_OK !== (int) $raw_file['error'] ) {
				return array(
					'valid' => false,
					'files' => array(),
					'error' => __( 'There was an error uploading the file.', 'personailit' ),
				);
			}

			$ext = strtolower( pathinfo( $raw_file['name'], PATHINFO_EXTENSION ) );

			if ( ! in_array( $ext, $allowed_ext, true ) ) {
				return array(
					'valid' => false,
					'files' => array(),
					'error' => sprintf(
						/* translators: %s: comma separated list of allowed extensions. */
						__( 'File type not allowed. Allowed: %s', 'personailit' ),
						implode( ', ', $allowed_ext )
					),
				);
			}

			if ( $raw_file['size'] > $max_bytes ) {
				return array(
					'valid' => false,
					'files' => array(),
					'error' => sprintf(
						/* translators: %d: maximum size in MB. */
						__( 'The file exceeds the maximum size of %d MB.', 'personailit' ),
						$max_size_mb
					),
				);
			}

			$uploaded = self::handle_single_upload( $raw_file );

			if ( isset( $uploaded['error'] ) ) {
				return array(
					'valid' => false,
					'files' => array(),
					'error' => $uploaded['error'],
				);
			}

			self::schedule_cleanup( $uploaded['file'] );

			$processed[] = array(
				'file'     => $uploaded['file'],
				'original' => $raw_file['name'],
			);
		}

		return array(
			'valid' => true,
			'files' => $processed,
			'error' => '',
		);
	}

	/**
	 * Extracts, from the raw $_FILES, the files submitted for a given
	 * element, normalized into the format wp_handle_upload expects
	 * (name, type, tmp_name, error, size), regardless of whether they
	 * came from a single "file" field or a multiple "files[]" field.
	 *
	 * The original name coming from the browser is always passed
	 * through sanitize_file_name() — it is never stored/displayed raw,
	 * since it can be incompatible with the filesystem or manipulated by
	 * the client. The 'type' is never trusted as it came from $_FILES
	 * (also client-controlled) — it is always recalculated from the
	 * file's real extension, via wp_check_filetype().
	 *
	 * @param string $element_id Stable element id.
	 * @return array List of file arrays in the $_FILES format.
	 */
	private static function get_raw_files_for_element( $element_id ) {

		if ( empty( $_FILES['personailit']['name'][ $element_id ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return array();
		}

		$fields = array(
			'name'     => $_FILES['personailit']['name'][ $element_id ], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'type'     => $_FILES['personailit']['type'][ $element_id ], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'tmp_name' => $_FILES['personailit']['tmp_name'][ $element_id ], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'error'    => $_FILES['personailit']['error'][ $element_id ], // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'size'     => $_FILES['personailit']['size'][ $element_id ], // phpcs:ignore WordPress.Security.NonceVerification.Missing
		);

		$files = array();

		// Single field: personailit[element_id][file].
		if ( isset( $fields['name']['file'] ) && '' !== $fields['name']['file'] ) {
			$files[] = self::build_raw_file(
				$fields['name']['file'],
				$fields['tmp_name']['file'],
				$fields['error']['file'],
				$fields['size']['file']
			);
		}

		// Multiple field: personailit[element_id][files][].
		if ( isset( $fields['name']['files'] ) && is_array( $fields['name']['files'] ) ) {
			foreach ( $fields['name']['files'] as $index => $name ) {

				if ( '' === $name ) {
					continue;
				}

				$files[] = self::build_raw_file(
					$name,
					$fields['tmp_name']['files'][ $index ],
					$fields['error']['files'][ $index ],
					$fields['size']['files'][ $index ]
				);
			}
		}

		return $files;
	}

	/**
	 * Normalizes a single raw file from $_FILES: sanitizes the original
	 * name (sanitize_file_name()) and replaces the client-declared
	 * 'type' with a value derived from the file's real extension
	 * (wp_check_filetype()), instead of trusting what the browser sent.
	 *
	 * @param string $name     Original name (not yet sanitized).
	 * @param string $tmp_name Temporary upload path.
	 * @param int    $error    Upload error code.
	 * @param int    $size     Size in bytes.
	 * @return array Array in the $_FILES format.
	 */
	private static function build_raw_file( $name, $tmp_name, $error, $size ) {

		$safe_name = sanitize_file_name( wp_unslash( $name ) );
		$filetype  = wp_check_filetype( $safe_name );

		return array(
			'name'     => $safe_name,
			'type'     => ! empty( $filetype['type'] ) ? $filetype['type'] : 'application/octet-stream',
			'tmp_name' => $tmp_name,
			'error'    => $error,
			'size'     => $size,
		);
	}

	/**
	 * Converts the "allowed_types" configured in the admin (array of
	 * ALLOWED_TYPES_MAP keys — one toggle button per type) into a flat,
	 * deduplicated list of accepted extensions.
	 *
	 * @param array $allowed_types Active keys in the element's settings.
	 * @return array
	 */
	private static function get_allowed_extensions( $allowed_types ) {

		if ( ! is_array( $allowed_types ) || empty( $allowed_types ) ) {
			$allowed_types = array_keys( self::ALLOWED_TYPES_MAP );
		}

		$extensions = array();

		foreach ( $allowed_types as $type ) {
			if ( isset( self::ALLOWED_TYPES_MAP[ $type ] ) ) {
				$extensions = array_merge( $extensions, self::ALLOWED_TYPES_MAP[ $type ] );
			}
		}

		if ( empty( $extensions ) ) {
			foreach ( self::ALLOWED_TYPES_MAP as $exts ) {
				$extensions = array_merge( $extensions, $exts );
			}
		}

		return array_values( array_unique( $extensions ) );
	}

	/**
	 * Uploads a single (already validated) file to the temporary folder.
	 *
	 * @param array $raw_file Array in the $_FILES format (name, type, tmp_name, error, size).
	 * @return array {file: string} or {error: string}
	 */
	private static function handle_single_upload( $raw_file ) {

		// Resolve the real uploads base (wp_upload_dir()) BEFORE our
		// 'upload_dir' filter becomes active — calling it from inside
		// the filter itself (in upload_dir_temp()) would cause infinite
		// recursion, since wp_upload_dir() also fires 'upload_dir'.
		self::prime_uploads_base_cache();

		$raw_file['name'] = self::generate_filename( $raw_file['name'] );

		add_filter( 'upload_dir', array( __CLASS__, 'upload_dir_temp' ) );

		$uploaded = wp_handle_upload(
			$raw_file,
			array(
				'test_form' => false,
			)
		);

		remove_filter( 'upload_dir', array( __CLASS__, 'upload_dir_temp' ) );

		return $uploaded;
	}

	/**
	 * Set the temporary upload directory.
	 *
	 * @param array $dirs Upload directories.
	 * @return array
	 */
	public static function upload_dir_temp( $dirs ) {
		$base_dir = self::get_temp_base_dir();
		$base_url = self::get_temp_base_url();
		$subdir   = self::get_date_subdir();

		$dirs['subdir'] = $subdir;
		$dirs['path']   = $base_dir . $subdir;
		$dirs['url']    = $base_url . $subdir;

		$dirs['basedir'] = $base_dir;
		$dirs['baseurl'] = $base_url;

		self::ensure_directory( $dirs['path'] );

		return $dirs;
	}

	/**
	 * Move temporary files to the final upload directory after checkout.
	 *
	 * Supports both a single path (string) and several paths (array),
	 * stored in each order item's '_file_path' meta, depending on
	 * whether the item has one or several upload elements.
	 *
	 * @param int   $order_id    Order ID.
	 * @param array $posted_data Posted checkout data.
	 * @param mixed $order       WooCommerce order.
	 * @return void
	 */
	public function move_file_to_final( $order_id, $posted_data, $order ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$final_dir = self::get_final_dir();
		self::ensure_directory( $final_dir );

		foreach ( $order->get_items() as $item ) {

			$stored = $item->get_meta( '_file_path' );

			if ( ! $stored ) {
				continue;
			}

			$paths       = is_array( $stored ) ? $stored : array( $stored );
			$moved_paths = array();

			foreach ( $paths as $path ) {

				if ( ! $path || ! file_exists( $path ) ) {
					continue;
				}

				$destination = $final_dir . '/' . basename( $path );

				if ( @rename( $path, $destination ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$moved_paths[] = $destination;
				} else {
					// Real, consequential failure: the file stays in the
					// temp folder, which the periodic cleanup will
					// delete later (see schedule_cleanup()) — the order
					// would end up with a '_file_path' meta pointing to
					// a file that's since been removed, with no record
					// of what happened. Always worth logging.
					self::log_filesystem_failure(
						sprintf(
							'Failed to move file to final folder (order #%d): "%s" -> "%s".',
							$order_id,
							$path,
							$destination
						)
					);
					$moved_paths[] = $path;
				}
			}

			if ( empty( $moved_paths ) ) {
				continue;
			}

			$item->update_meta_data( '_file_path', is_array( $stored ) ? $moved_paths : $moved_paths[0] );
			$item->save();
		}
	}

	/**
	 * Delete a temporary file.
	 *
	 * @param string $filepath File path.
	 * @return void
	 */
	public function delete_temp_file( $filepath ) {
		if ( file_exists( $filepath ) && ! @unlink( $filepath ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			self::log_filesystem_failure( sprintf( 'Failed to delete temporary file "%s".', $filepath ) );
		}
	}

	/**
	 * Delete expired temporary files and empty directories.
	 *
	 * @return void
	 */
	public function cleanup_temp_uploads() {
		$base = self::get_temp_base_dir();

		if ( ! is_dir( $base ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$base,
				RecursiveDirectoryIterator::SKIP_DOTS
			),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $fileinfo ) {
			$this->delete_expired_file( $fileinfo );
			$this->remove_empty_directory( $fileinfo );
		}
	}

	private static function generate_filename( $original ) {
		$ext = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );

		return sprintf(
			'img-%s.%s',
			substr( md5( uniqid( '', true ) ), 0, 12 ),
			$ext
		);
	}

	private static function schedule_cleanup( $filepath ) {
		wp_schedule_single_event(
			time() + self::UPLOAD_EXPIRATION,
			PERSONAILIT_REMOVE_TEMP_FILE_HOOK,
			array(
				$filepath,
			)
		);
	}

	/**
	 * Cache of the real uploads base (basedir/baseurl), resolved via
	 * wp_upload_dir(). Never read directly from inside the 'upload_dir'
	 * filter (see prime_uploads_base_cache()) to avoid infinite
	 * recursion, since wp_upload_dir() fires that same filter.
	 *
	 * @var array|null {basedir: string, baseurl: string}
	 */
	private static $uploads_base_cache = null;

	/**
	 * Ensures the uploads base is cached BEFORE this plugin's
	 * 'upload_dir' filter becomes active. Always called at the start of
	 * handle_single_upload(), before add_filter().
	 *
	 * @return void
	 */
	private static function prime_uploads_base_cache() {

		if ( null !== self::$uploads_base_cache ) {
			return;
		}

		self::$uploads_base_cache = self::resolve_uploads_base();
	}

	/**
	 * Returns the real uploads base (basedir/baseurl), from cache if
	 * already available; otherwise resolves it directly. Calling this
	 * outside the 'upload_dir' filter (e.g. in cleanup_temp_uploads()
	 * or move_file_to_final(), which run outside the upload flow) is
	 * always safe, even without a prior cache.
	 *
	 * @return array {basedir: string, baseurl: string}
	 */
	private static function get_uploads_base() {
		return null !== self::$uploads_base_cache
			? self::$uploads_base_cache
			: self::resolve_uploads_base();
	}

	/**
	 * Resolves the real uploads base via wp_upload_dir() — never a
	 * hardcoded path — to respect custom uploads directories and
	 * multisite installations.
	 *
	 * @return array {basedir: string, baseurl: string}
	 */
	private static function resolve_uploads_base() {
		$uploads = wp_upload_dir();

		return array(
			'basedir' => $uploads['basedir'],
			'baseurl' => $uploads['baseurl'],
		);
	}

	private static function get_temp_base_dir() {
		return self::get_uploads_base()['basedir'] . '/' . self::TEMP_DIR;
	}

	private static function get_temp_base_url() {
		return self::get_uploads_base()['baseurl'] . '/' . self::TEMP_DIR;
	}

	private static function get_final_base_dir() {
		return self::get_uploads_base()['basedir'] . '/' . self::FINAL_DIR;
	}

	private static function get_final_dir() {
		return self::get_final_base_dir() . self::get_date_subdir();
	}

	private static function get_date_subdir() {
		// current_time() (instead of date()) respects the timezone
		// configured in WordPress, not the server's — avoids the day's
		// folder "jumping" at the wrong midnight when the two differ.
		return '/' . current_time( 'm' ) . '/' . current_time( 'd' );
	}

	private static function ensure_directory( $dir ) {
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$htaccess = $dir . '/.htaccess';

		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, self::HTACCESS_PROTECTION ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	private function delete_expired_file( $fileinfo ) {
		if ( ! $fileinfo->isFile() ) {
			return;
		}

		if ( time() - $fileinfo->getMTime() > self::UPLOAD_EXPIRATION ) {
			if ( ! @unlink( $fileinfo->getRealPath() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				self::log_filesystem_failure( sprintf( 'Failed to delete expired file "%s" during periodic cleanup.', $fileinfo->getRealPath() ) );
			}
		}
	}

	/**
	 * Deliberately does NOT log failures here: this method runs for
	 * EVERY directory visited by the cleanup iterator, and most of them
	 * aren't empty yet (they have files that haven't expired) — rmdir()
	 * failing in that case is normal, expected behavior, not an error.
	 * Logging it would fill the log with "failures" that aren't
	 * failures at all. If it's ever necessary to tell a "directory not
	 * empty" apart from a real permissions error, compare with
	 * scandir() first.
	 *
	 * @param SplFileInfo $fileinfo Iterator entry.
	 * @return void
	 */
	private function remove_empty_directory( $fileinfo ) {
		if ( $fileinfo->isDir() ) {
			@rmdir( $fileinfo->getRealPath() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * Logs a filesystem operation failure (rename/unlink) only when
	 * WP_DEBUG is active, so it never pollutes the log on production
	 * sites that aren't debugging. Calls to these functions keep the
	 * `@` operator — the plugin's behavior shouldn't change based on
	 * whether the file exists or not — but the failure no longer passes
	 * completely silently when someone is investigating.
	 *
	 * @param string $message Descriptive message, already including the path(s) involved.
	 * @return void
	 */
	private static function log_filesystem_failure( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[PersoNailit] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}