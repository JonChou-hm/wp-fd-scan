<?php
/**
 * Admin UI: the export row action, the import screen and its handler.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 */
final class SynWP_CT_Admin {

	const PAGE_SLUG     = 'synwp-ct-import';
	const EXPORT_ACTION = 'synwp_ct_export';
	const IMPORT_ACTION = 'synwp_ct_import';
	const RESULT_TTL    = HOUR_IN_SECONDS;

	/**
	 * Registers admin hooks.
	 */
	public static function register() {
		add_filter( 'page_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'load-edit.php', array( __CLASS__, 'register_list_screen' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SYNWP_CT_FILE ), array( __CLASS__, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Adds an "Import" link to the plugin's row on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function plugin_action_links( $links ) {
		if ( self::current_user_can_import() ) {
			array_unshift(
				$links,
				sprintf( '<a href="%s">%s</a>', esc_url( SynWP_CT_Plugin::import_page_url() ), esc_html__( 'Import', 'synapsewp-content-transfer-for-elementor' ) )
			);
		}

		return $links;
	}

	/**
	 * Adds Docs and, without the add-on, a Pro link under the plugin's description.
	 *
	 * @param array  $meta Row meta links.
	 * @param string $file Plugin basename.
	 * @return array
	 */
	public static function plugin_row_meta( $meta, $file ) {
		if ( plugin_basename( SYNWP_CT_FILE ) !== $file ) {
			return $meta;
		}

		$meta[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( SynWP_CT_Plugin::DOCS_URL ), esc_html__( 'Docs', 'synapsewp-content-transfer-for-elementor' ) );

		if ( ! SynWP_CT_Plugin::is_pro_active() ) {
			$meta[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer"><strong>%s</strong></a>', esc_url( SynWP_CT_Plugin::pro_url( 'plugins-list' ) ), esc_html__( 'Get Pro: bulk export, .zip files with media, snapshots', 'synapsewp-content-transfer-for-elementor' ) );
		}

		return $meta;
	}

	/**
	 * Adds "Export Elementor Page" (or Post) to the row actions.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'trash' === $post->post_status || ! SynWP_CT_Plugin::is_supported_post_type( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::EXPORT_ACTION,
					'post_id' => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::EXPORT_ACTION . '_' . $post->ID
		);

		$actions['synwp_ct_export'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			/* translators: %s: post title. */
			esc_attr( sprintf( __( 'Export &#8220;%s&#8221; to a JSON file', 'synapsewp-content-transfer-for-elementor' ), get_the_title( $post ) ) ),
			esc_html( self::export_label( $post->post_type ) )
		);

		return $actions;
	}

	/**
	 * Hooks the "Import Elementor Page" button into a supported list screen.
	 */
	public static function register_list_screen() {
		global $typenow;

		if ( ! $typenow || ! SynWP_CT_Plugin::is_supported_post_type( $typenow ) ) {
			return;
		}

		// Users without unfiltered_html can't run an import, so they don't get the button.
		if ( self::current_user_can_import() && current_user_can( 'unfiltered_html' ) ) {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_import_button_script' ) );
		}
	}

	/**
	 * Adds an "Import Elementor Page" button next to "Add New".
	 *
	 * WordPress has no hook for that spot, so a few lines of script move the
	 * link into place.
	 */
	public static function enqueue_import_button_script() {
		global $typenow;

		$config = array(
			'url'   => SynWP_CT_Plugin::import_button_url( (string) $typenow ),
			'label' => self::import_label( (string) $typenow ),
		);

		wp_enqueue_script( 'synwp-ct-import-button', SYNWP_CT_URL . 'assets/js/import-button.js', array(), SYNWP_CT_VERSION, true );
		wp_add_inline_script( 'synwp-ct-import-button', 'var synwpCtImportButton = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Streams a single-post export.
	 */
	public static function handle_export() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;

		check_admin_referer( self::EXPORT_ACTION . '_' . $post_id );

		$post = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			wp_die( esc_html__( 'You are not allowed to export this item.', 'synapsewp-content-transfer-for-elementor' ), '', array( 'response' => 403 ) );
		}

		if ( ! SynWP_CT_Plugin::is_supported_post_type( $post->post_type ) ) {
			wp_die( esc_html__( 'This type of content cannot be exported.', 'synapsewp-content-transfer-for-elementor' ), '', array( 'response' => 400 ) );
		}

		SynWP_CT_Exporter::stream( SynWP_CT_Exporter::build_payload( array( $post ) ), SynWP_CT_Exporter::filename( array( $post ) ) );
	}

	/**
	 * Whether the current user may open the import screen.
	 *
	 * @return bool
	 */
	private static function current_user_can_import() {
		foreach ( SynWP_CT_Plugin::supported_post_types() as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( $object && current_user_can( $object->cap->create_posts ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Label of the export row action for a post type.
	 *
	 * @param string $post_type Post type name.
	 * @return string
	 */
	private static function export_label( $post_type ) {
		if ( 'page' === $post_type ) {
			return __( 'Export Elementor Page', 'synapsewp-content-transfer-for-elementor' );
		}

		if ( 'post' === $post_type ) {
			return __( 'Export Elementor Post', 'synapsewp-content-transfer-for-elementor' );
		}

		$object = get_post_type_object( $post_type );

		/* translators: %s: singular post type name, such as "Event". */
		return sprintf( __( 'Export %s', 'synapsewp-content-transfer-for-elementor' ), $object ? $object->labels->singular_name : $post_type );
	}

	/**
	 * Label of the import button on a list screen.
	 *
	 * @param string $post_type Post type of the list screen.
	 * @return string
	 */
	private static function import_label( $post_type ) {
		if ( 'page' === $post_type ) {
			return __( 'Import Elementor Page', 'synapsewp-content-transfer-for-elementor' );
		}

		if ( 'post' === $post_type ) {
			return __( 'Import Elementor Post', 'synapsewp-content-transfer-for-elementor' );
		}

		return __( 'Import', 'synapsewp-content-transfer-for-elementor' );
	}

	/**
	 * Registers Tools → Import Elementor Content.
	 */
	public static function add_menu() {
		add_management_page(
			__( 'Import Elementor Content', 'synapsewp-content-transfer-for-elementor' ),
			__( 'Import Elementor Content', 'synapsewp-content-transfer-for-elementor' ),
			'edit_posts',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Renders the import screen (form, errors, or results).
	 */
	public static function render_page() {
		if ( ! self::current_user_can_import() ) {
			wp_die( esc_html__( 'You are not allowed to import content.', 'synapsewp-content-transfer-for-elementor' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only; the token is tied to the current user.
		$token = isset( $_GET['synwp_ct_result'] ) ? sanitize_key( wp_unslash( $_GET['synwp_ct_result'] ) ) : '';
		// phpcs:enable

		$stored = $token ? get_transient( self::result_key( $token ) ) : false;

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Import Elementor Content', 'synapsewp-content-transfer-for-elementor' ) . '</h1>';

		if ( is_array( $stored ) && isset( $stored['error'] ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $stored['error'] ) );
		} elseif ( is_array( $stored ) && isset( $stored['result'] ) ) {
			self::render_results( $stored['result'] );
			self::render_disclaimer();
			echo '</div>';
			return;
		}

		self::render_form();
		self::render_disclaimer();
		echo '</div>';
	}

	/**
	 * Prints the trademark disclaimer at the foot of the plugin's screens.
	 */
	public static function render_disclaimer() {
		if ( ! SynWP_CT_Plugin::is_pro_active() ) {
			printf(
				'<p class="description" style="margin-top:2em">%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
				esc_html__( 'Content Transfer Pro is a separate add-on with bulk export from list screens, .zip files with bundled media, an import preview with per-item conflict handling, snapshots and site-to-site push.', 'synapsewp-content-transfer-for-elementor' ),
				esc_url( SynWP_CT_Plugin::pro_url( 'import-screen' ) ),
				esc_html__( 'Learn more', 'synapsewp-content-transfer-for-elementor' )
			);
		}

		echo '<p class="description" style="margin-top:2em">' . esc_html__( 'Not affiliated with or endorsed by Elementor.', 'synapsewp-content-transfer-for-elementor' ) . '</p>';
	}

	/**
	 * Renders the upload form.
	 */
	private static function render_form() {
		$can_unfiltered = current_user_can( 'unfiltered_html' );
		$can_upload     = current_user_can( 'upload_files' );
		$max_size       = SynWP_CT_Plugin::max_upload_size();

		if ( ! $can_unfiltered ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Importing is disabled for your account: imported content can contain raw HTML and JavaScript (for example in HTML widgets), which requires the "unfiltered_html" capability. Ask an administrator to run the import.', 'synapsewp-content-transfer-for-elementor' )
			);
		}

		if ( ! SynWP_CT_Elementor::is_active() ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'The Elementor plugin is not active. Pages and posts can still be imported, but Elementor content will not render as designed until Elementor is activated.', 'synapsewp-content-transfer-for-elementor' )
			);
		}

		$targets = self::overwrite_targets();
		?>
		<p><?php esc_html_e( 'Upload a .json file exported with SynapseWP Content Transfer for Elementor on this or another site. Every item in the file is imported.', 'synapsewp-content-transfer-for-elementor' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>">
			<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) $max_size ); ?>">
			<?php wp_nonce_field( self::IMPORT_ACTION ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="synwp-ct-file"><?php esc_html_e( 'Export file', 'synapsewp-content-transfer-for-elementor' ); ?></label></th>
					<td>
						<input type="file" id="synwp-ct-file" name="synwp_ct_file" accept=".json,application/json" required>
						<p class="description">
							<?php
							/* translators: %s: maximum file size, such as "20 MB". */
							echo esc_html( sprintf( __( 'A .json file, up to %s.', 'synapsewp-content-transfer-for-elementor' ), size_format( $max_size ) ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Mode', 'synapsewp-content-transfer-for-elementor' ); ?></th>
					<td>
						<fieldset>
							<label><input type="radio" name="synwp_ct_mode" value="<?php echo esc_attr( SynWP_CT_Importer::MODE_CREATE ); ?>" checked> <?php esc_html_e( 'Create new', 'synapsewp-content-transfer-for-elementor' ); ?></label><br>
							<label><input type="radio" name="synwp_ct_mode" value="<?php echo esc_attr( SynWP_CT_Importer::MODE_OVERWRITE ); ?>" <?php disabled( empty( $targets ) ); ?>> <?php esc_html_e( 'Overwrite an existing page or post:', 'synapsewp-content-transfer-for-elementor' ); ?></label>
							<label for="synwp-ct-target" class="screen-reader-text"><?php esc_html_e( 'Page or post to overwrite', 'synapsewp-content-transfer-for-elementor' ); ?></label>
							<select id="synwp-ct-target" name="synwp_ct_target">
								<option value="0"><?php esc_html_e( '— Select —', 'synapsewp-content-transfer-for-elementor' ); ?></option>
								<?php foreach ( $targets as $label => $posts ) : ?>
									<optgroup label="<?php echo esc_attr( $label ); ?>">
										<?php foreach ( $posts as $post ) : ?>
											<option value="<?php echo esc_attr( (string) $post->ID ); ?>">
												<?php
												/* translators: 1: post title, 2: post ID, 3: post status. */
												echo esc_html( sprintf( __( '%1$s (#%2$d, %3$s)', 'synapsewp-content-transfer-for-elementor' ), self::post_label( $post ), $post->ID, $post->post_status ) );
												?>
											</option>
										<?php endforeach; ?>
									</optgroup>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Overwriting replaces the title, content and all Elementor data of the chosen page or post. It keeps its URL. The file must contain exactly one item.', 'synapsewp-content-transfer-for-elementor' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'synapsewp-content-transfer-for-elementor' ); ?></th>
					<td>
						<fieldset>
							<label><input type="radio" name="synwp_ct_status" value="<?php echo esc_attr( SynWP_CT_Importer::STATUS_DRAFT ); ?>" checked> <?php esc_html_e( 'Draft', 'synapsewp-content-transfer-for-elementor' ); ?></label><br>
							<label><input type="radio" name="synwp_ct_status" value="<?php echo esc_attr( SynWP_CT_Importer::STATUS_SOURCE ); ?>"> <?php esc_html_e( 'Same as exported', 'synapsewp-content-transfer-for-elementor' ); ?></label>
							<p class="description"><?php esc_html_e( 'With "Draft", an overwritten page or post keeps its current status.', 'synapsewp-content-transfer-for-elementor' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', 'synapsewp-content-transfer-for-elementor' ); ?></th>
					<td>
						<fieldset>
							<label>
								<input type="checkbox" name="synwp_ct_import_media" value="1" <?php checked( $can_upload ); ?> <?php disabled( ! $can_upload ); ?>>
								<?php esc_html_e( 'Import images into Media Library', 'synapsewp-content-transfer-for-elementor' ); ?>
							</label>
							<?php if ( ! $can_upload ) : ?>
								<p class="description"><?php esc_html_e( 'You need the "upload_files" capability to import images.', 'synapsewp-content-transfer-for-elementor' ); ?></p>
							<?php endif; ?>
							<br>
							<label>
								<input type="checkbox" name="synwp_ct_replace_urls" value="1" checked>
								<?php esc_html_e( 'Replace source site URLs with this site\'s URL', 'synapsewp-content-transfer-for-elementor' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>
			</table>

			<?php
			/**
			 * Fires at the end of the import form, before the submit button.
			 * Add-ons print extra fields here and read them through the
			 * `synwp_ct_import_options_fields` filter.
			 */
			do_action( 'synwp_ct_import_screen' );
			?>

			<?php submit_button( __( 'Import', 'synapsewp-content-transfer-for-elementor' ), 'primary', 'submit', true, $can_unfiltered ? array() : array( 'disabled' => 'disabled' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Posts that can be picked as an overwrite target, grouped by post type label.
	 *
	 * @return array<string, WP_Post[]>
	 */
	private static function overwrite_targets() {
		$groups = array();

		foreach ( SynWP_CT_Plugin::supported_post_types() as $post_type ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded list for a dropdown.
					'orderby'        => 'title',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);

			$posts = array_values(
				array_filter(
					$posts,
					function ( $post ) {
						return current_user_can( 'edit_post', $post->ID );
					}
				)
			);

			if ( $posts ) {
				$groups[ get_post_type_object( $post_type )->labels->name ] = $posts;
			}
		}

		return $groups;
	}

	/**
	 * Title for display, with a fallback for untitled posts.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function post_label( WP_Post $post ) {
		$title = get_the_title( $post );
		return '' !== $title ? $title : __( '(no title)', 'synapsewp-content-transfer-for-elementor' );
	}

	/**
	 * Handles the upload, runs the import and redirects to the results.
	 */
	public static function handle_import() {
		if ( ! self::current_user_can_import() ) {
			wp_die( esc_html__( 'You are not allowed to import content.', 'synapsewp-content-transfer-for-elementor' ), '', array( 'response' => 403 ) );
		}

		// When the body exceeds post_max_size PHP drops $_POST entirely, nonce included.
		$content_length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( empty( $_POST ) && $content_length > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nothing is processed.
			self::redirect_with_error( __( 'The file is larger than this server accepts.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		check_admin_referer( self::IMPORT_ACTION );

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			self::redirect_with_error( __( 'Import refused: imported content can contain raw HTML and JavaScript, which requires the "unfiltered_html" capability. Ask an administrator to run the import.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		$raw = self::read_upload();
		if ( is_wp_error( $raw ) ) {
			self::redirect_with_error( $raw->get_error_message() );
		}

		$payload = SynWP_CT_Importer::parse( $raw );
		unset( $raw );

		if ( is_wp_error( $payload ) ) {
			self::redirect_with_error( $payload->get_error_message() );
		}

		$mode   = isset( $_POST['synwp_ct_mode'] ) && SynWP_CT_Importer::MODE_OVERWRITE === sanitize_key( wp_unslash( $_POST['synwp_ct_mode'] ) ) ? SynWP_CT_Importer::MODE_OVERWRITE : SynWP_CT_Importer::MODE_CREATE;
		$status = isset( $_POST['synwp_ct_status'] ) && SynWP_CT_Importer::STATUS_SOURCE === sanitize_key( wp_unslash( $_POST['synwp_ct_status'] ) ) ? SynWP_CT_Importer::STATUS_SOURCE : SynWP_CT_Importer::STATUS_DRAFT;
		$target = isset( $_POST['synwp_ct_target'] ) ? absint( $_POST['synwp_ct_target'] ) : 0;

		if ( SynWP_CT_Importer::MODE_OVERWRITE === $mode ) {
			if ( ! $target ) {
				self::redirect_with_error( __( 'Choose the page or post to overwrite.', 'synapsewp-content-transfer-for-elementor' ) );
			}

			if ( 1 !== count( $payload['pages'] ) ) {
				/* translators: %d: number of items in the file. */
				self::redirect_with_error( sprintf( __( 'Overwrite mode needs a file with exactly one item, but this file has %d. Use "Create new" instead.', 'synapsewp-content-transfer-for-elementor' ), count( $payload['pages'] ) ) );
			}

			if ( ! current_user_can( 'edit_post', $target ) ) {
				self::redirect_with_error( __( 'You are not allowed to edit the page or post you chose to overwrite.', 'synapsewp-content-transfer-for-elementor' ) );
			}
		}

		$options = array(
			'mode'         => $mode,
			'target_id'    => $target,
			'status'       => $status,
			'import_media' => ! empty( $_POST['synwp_ct_import_media'] ) && current_user_can( 'upload_files' ),
			'replace_urls' => ! empty( $_POST['synwp_ct_replace_urls'] ),
		);

		/**
		 * Filters the import options read from the import form. Add-ons that
		 * render extra fields (see `synwp_ct_import_screen`) read them here.
		 * The nonce has already been verified.
		 *
		 * @param array $options Import options.
		 * @param array $payload Parsed import file.
		 */
		$options = (array) apply_filters( 'synwp_ct_import_options_fields', $options, $payload );

		$importer = new SynWP_CT_Importer( $options );

		self::redirect_with( array( 'result' => $importer->run( $payload ) ) );
	}

	/**
	 * Reads and validates the uploaded file, then deletes it.
	 *
	 * @return string|WP_Error File contents.
	 */
	private static function read_upload() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Nonce checked by the caller; tmp_name is validated with is_uploaded_file().
		if ( empty( $_FILES['synwp_ct_file'] ) || ! is_array( $_FILES['synwp_ct_file'] ) ) {
			return new WP_Error( 'synwp_ct_no_file', __( 'Choose a file to import.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		$file  = $_FILES['synwp_ct_file'];
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp   = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name  = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		// phpcs:enable

		$result = self::validate_upload( $error, $tmp, $name, $size );

		if ( ! is_wp_error( $result ) ) {
			$result = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temp file.
			if ( false === $result ) {
				$result = new WP_Error( 'synwp_ct_read_failed', __( 'The uploaded file could not be read.', 'synapsewp-content-transfer-for-elementor' ) );
			}
		}

		if ( '' !== $tmp && is_uploaded_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}

		return $result;
	}

	/**
	 * Checks upload error, origin, size, extension and MIME type.
	 *
	 * @param int    $error PHP upload error code.
	 * @param string $tmp   Temp path.
	 * @param string $name  Original filename.
	 * @param int    $size  Size in bytes.
	 * @return true|WP_Error
	 */
	private static function validate_upload( $error, $tmp, $name, $size ) {
		$max_size = SynWP_CT_Plugin::max_upload_size();

		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $size > $max_size ) {
			/* translators: %s: maximum file size. */
			return new WP_Error( 'synwp_ct_too_large', sprintf( __( 'The file is too large. The maximum is %s.', 'synapsewp-content-transfer-for-elementor' ), size_format( $max_size ) ) );
		}

		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return new WP_Error( 'synwp_ct_no_file', __( 'Choose a file to import.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'synwp_ct_upload_failed', __( 'The upload failed. Please try again.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			return new WP_Error( 'synwp_ct_bad_extension', __( 'Only .json files can be imported.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = $finfo ? finfo_file( $finfo, $tmp ) : false;
			if ( $finfo ) {
				finfo_close( $finfo );
			}

			// libmagic labels JSON as text/plain, or as text/html when it holds markup, so
			// accept any text type and reject binaries. The JSON parser does the real check.
			if ( $mime && 0 !== strpos( $mime, 'text/' ) && ! in_array( $mime, array( 'application/json', 'application/x-empty' ), true ) ) {
				/* translators: %s: detected MIME type. */
				return new WP_Error( 'synwp_ct_bad_mime', sprintf( __( 'The file does not look like JSON (detected type: %s).', 'synapsewp-content-transfer-for-elementor' ), $mime ) );
			}
		}

		return true;
	}

	/**
	 * Redirects to the import screen with an error message, and exits.
	 *
	 * @param string $message Error message.
	 */
	private static function redirect_with_error( $message ) {
		self::redirect_with( array( 'error' => $message ) );
	}

	/**
	 * Stores data for the current user and redirects to the import screen.
	 *
	 * @param array $data Data to show.
	 */
	private static function redirect_with( array $data ) {
		$token = strtolower( wp_generate_password( 12, false ) );
		set_transient( self::result_key( $token ), $data, self::RESULT_TTL );

		wp_safe_redirect( SynWP_CT_Plugin::import_page_url( array( 'synwp_ct_result' => $token ) ) );
		exit;
	}

	/**
	 * Transient key for a result token, scoped to the current user.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function result_key( $token ) {
		return 'synwp_ct_result_' . get_current_user_id() . '_' . $token;
	}

	/**
	 * Renders the import results.
	 *
	 * @param array $result From SynWP_CT_Importer::run().
	 */
	private static function render_results( array $result ) {
		$pages    = isset( $result['pages'] ) ? (array) $result['pages'] : array();
		$imported = count( array_filter( wp_list_pluck( $pages, 'post_id' ) ) );

		printf(
			'<div class="notice notice-%1$s"><p>%2$s</p></div>',
			esc_attr( $imported ? 'success' : 'error' ),
			esc_html(
				sprintf(
					/* translators: 1: number of items imported, 2: number of items in the file. */
					_n( 'Imported %1$d of %2$d item.', 'Imported %1$d of %2$d items.', count( $pages ), 'synapsewp-content-transfer-for-elementor' ),
					$imported,
					count( $pages )
				)
			)
		);

		if ( ! empty( $result['file_warnings'] ) ) {
			echo '<div class="notice notice-warning"><ul>';
			foreach ( $result['file_warnings'] as $warning ) {
				echo '<li>' . esc_html( $warning ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Title', 'synapsewp-content-transfer-for-elementor' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'synapsewp-content-transfer-for-elementor' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Links', 'synapsewp-content-transfer-for-elementor' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Warnings', 'synapsewp-content-transfer-for-elementor' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $pages as $page ) {
			$post_id = isset( $page['post_id'] ) ? (int) $page['post_id'] : 0;
			$post    = $post_id ? get_post( $post_id ) : null;
			$title   = isset( $page['title'] ) && '' !== $page['title'] ? $page['title'] : __( '(no title)', 'synapsewp-content-transfer-for-elementor' );

			echo '<tr><td><strong>' . esc_html( $title ) . '</strong>';
			if ( $post ) {
				echo ' <span class="description">#' . esc_html( (string) $post_id ) . '</span>';
			}
			echo '</td><td>';

			if ( ! empty( $page['error'] ) ) {
				echo '<span style="color:#d63638">' . esc_html__( 'Failed', 'synapsewp-content-transfer-for-elementor' ) . '</span>';
			} elseif ( $post ) {
				echo esc_html( get_post_status_object( $post->post_status ) ? get_post_status_object( $post->post_status )->label : $post->post_status );
			}

			echo '</td><td>';
			if ( $post ) {
				$links = array();

				$elementor_url = SynWP_CT_Elementor::edit_url( $post_id );
				if ( $elementor_url ) {
					$links[] = '<a class="button button-primary" href="' . esc_url( $elementor_url ) . '">' . esc_html__( 'Edit with Elementor', 'synapsewp-content-transfer-for-elementor' ) . '</a>';
				}

				$edit_url = get_edit_post_link( $post_id, 'raw' );
				if ( $edit_url ) {
					$links[] = '<a class="button" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'synapsewp-content-transfer-for-elementor' ) . '</a>';
				}

				$view_url = 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post );
				if ( $view_url ) {
					$links[] = '<a class="button" href="' . esc_url( $view_url ) . '">' . esc_html( 'publish' === $post->post_status ? __( 'View', 'synapsewp-content-transfer-for-elementor' ) : __( 'Preview', 'synapsewp-content-transfer-for-elementor' ) ) . '</a>';
				}

				echo implode( ' ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each link is escaped above.
			}
			echo '</td><td>';

			if ( ! empty( $page['error'] ) ) {
				echo '<p>' . esc_html( $page['error'] ) . '</p>';
			}

			if ( ! empty( $page['warnings'] ) ) {
				echo '<ul style="margin:0;list-style:disc;padding-left:1.2em">';
				foreach ( $page['warnings'] as $warning ) {
					echo '<li>' . esc_html( $warning ) . '</li>';
				}
				echo '</ul>';
			} elseif ( empty( $page['error'] ) ) {
				echo '&mdash;';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';

		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( SynWP_CT_Plugin::import_page_url() ),
			esc_html__( 'Import another file', 'synapsewp-content-transfer-for-elementor' )
		);
	}
}
