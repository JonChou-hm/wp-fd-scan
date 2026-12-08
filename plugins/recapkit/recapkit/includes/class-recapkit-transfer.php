<?php
/**
 * Template export and import: a JSON file that carries templates from one site to another.
 *
 * Import reads the uploaded file (never stored), cleans every template with RecapKit_Templates::sanitize(), shows
 * what it found, and creates the templates only after a confirmation.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Export and import.
 */
final class RecapKit_Transfer {

	const FORMAT   = 'recapkit-templates';
	const VERSION  = 1;
	const MAX_SIZE = 1048576; // 1 MB
	const MAX      = 50;      // templates per file

	/** Hooks. */
	public static function init() {
		add_action( 'admin_post_recapkit_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_recapkit_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_recapkit_import_confirm', array( __CLASS__, 'handle_confirm' ) );
		add_action( 'recapkit_templates_title_actions', array( __CLASS__, 'title_actions' ) );
		add_action( 'recapkit_template_row_actions', array( __CLASS__, 'row_action' ) );
		add_action( 'recapkit_templates_after_starters', array( __CLASS__, 'import_hint' ) );
		add_action( 'recapkit_templates_notices', array( __CLASS__, 'notices' ) );
	}

	/** Export URL for one template, or all (0). */
	private static function export_url( $id = 0 ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=recapkit_export&template=' . (int) $id ), 'recapkit_export' );
	}

	/** "Import" and "Export all" next to the page title. */
	public static function title_actions() {
		echo '<a class="page-title-action" href="' . esc_url( RecapKit_Plugin::url( 'recapkit-templates', array( 'action' => 'import' ) ) ) . '">' . esc_html__( 'Import', 'recapkit' ) . '</a>';
		echo '<a class="page-title-action" href="' . esc_url( self::export_url() ) . '">' . esc_html__( 'Export all', 'recapkit' ) . '</a>';
	}

	/** "Export" in a template's row. */
	public static function row_action( $template ) {
		echo '<a href="' . esc_url( self::export_url( $template['id'] ) ) . '">' . esc_html__( 'Export', 'recapkit' ) . '<span class="screen-reader-text"> ' . esc_html( $template['name'] ) . '</span></a>';
	}

	/** Under the starters: import a file instead. */
	public static function import_hint() {
		echo '<p>' . esc_html__( 'Have a template file from another site?', 'recapkit' ) . ' <a href="' . esc_url( RecapKit_Plugin::url( 'recapkit-templates', array( 'action' => 'import' ) ) ) . '">' . esc_html__( 'Import templates', 'recapkit' ) . '</a></p>';
	}

	/** Import errors. */
	public static function notices() {
		$error = sanitize_key( wp_unslash( $_GET['import_error'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
		$text  = array(
			'file'    => __( 'Choose a template file (.json) to import.', 'recapkit' ),
			'size'    => __( 'That file is too large for a template file (1 MB at most).', 'recapkit' ),
			'format'  => __( 'That isn\'t a RecapKit template file.', 'recapkit' ),
			'empty'   => __( 'The file has no templates in it.', 'recapkit' ),
			'expired' => __( 'The import took too long and expired. Upload the file again.', 'recapkit' ),
		);
		if ( isset( $text[ $error ] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $text[ $error ] ) . '</p></div>';
		}
	}

	/* ------------------------------------------------------------------ export */

	/** Downloads one template, or all, as JSON. */
	public static function handle_export() {
		check_admin_referer( 'recapkit_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t export templates.', 'recapkit' ), 403 );
		}
		$id        = absint( $_GET['template'] ?? 0 );
		$templates = $id ? array_filter( array( RecapKit_Templates::get( $id ) ) ) : RecapKit_Templates::all();
		$out       = array(
			'format'    => self::FORMAT,
			'version'   => self::VERSION,
			'exported'  => gmdate( 'c' ),
			'templates' => array(),
		);
		foreach ( $templates as $t ) {
			$out['templates'][] = array(
				'name'        => $t['name'],
				'description' => $t['description'],
				'cover'       => $t['cover'],
				'sections'    => $t['sections'],
			);
		}
		$name = 1 === count( $templates ) ? sanitize_title( reset( $templates )['name'] ) : 'recapkit-templates';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . ( '' !== $name ? $name : 'recapkit-template' ) . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON download, not HTML
		exit;
	}

	/* ------------------------------------------------------------------ import */

	/** Reports › Templates › Import: upload, or confirm what was found. */
	public static function page() {
		$token = '';
		$found = false;
		if ( isset( $_GET['token'], $_GET['_wpnonce'] ) && current_user_can( 'manage_options' ) ) {
			$token = sanitize_key( wp_unslash( $_GET['token'] ) );
			if ( wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'recapkit_import_review_' . $token ) ) {
				$found = get_transient( self::key( $token ) );
			}
		}
		?>
		<div class="wrap recapkit-wrap">
			<p class="recapkit-back"><a href="<?php echo esc_url( RecapKit_Plugin::url( 'recapkit-templates' ) ); ?>">&larr; <?php esc_html_e( 'All templates', 'recapkit' ); ?></a></p>
			<h1><?php esc_html_e( 'Import templates', 'recapkit' ); ?></h1>
			<?php self::notices(); ?>
			<?php if ( is_array( $found ) ) : ?>
				<p class="recapkit-lead"><?php esc_html_e( 'This file has the templates below. Pick the ones to add. They\'re added as new templates; nothing on this site is replaced.', 'recapkit' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="recapkit_import_confirm">
					<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
					<?php wp_nonce_field( 'recapkit_import_confirm' ); ?>
					<table class="widefat striped">
						<thead><tr><td class="check-column"></td><th scope="col"><?php esc_html_e( 'Template', 'recapkit' ); ?></th><th scope="col"><?php esc_html_e( 'Sections', 'recapkit' ); ?></th><th scope="col"><?php esc_html_e( 'Blocks', 'recapkit' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $found as $i => $t ) : ?>
								<tr>
									<th scope="row" class="check-column"><input type="checkbox" id="recapkit-import-<?php echo esc_attr( (string) $i ); ?>" name="pick[]" value="<?php echo esc_attr( (string) $i ); ?>" checked></th>
									<td><label for="recapkit-import-<?php echo esc_attr( (string) $i ); ?>"><strong><?php echo esc_html( $t['name'] ); ?></strong></label><?php echo '' !== $t['description'] ? '<p class="recapkit-muted">' . esc_html( $t['description'] ) . '</p>' : ''; ?></td>
									<td><?php echo esc_html( implode( ', ', wp_list_pluck( $t['sections'], 'title' ) ) ); ?></td>
									<td><?php echo esc_html( (string) RecapKit_Templates::block_count( $t ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Add these templates', 'recapkit' ) ); ?>
				</form>
			<?php else : ?>
				<p class="recapkit-lead"><?php esc_html_e( 'Add templates exported from RecapKit on another site. They\'re checked and cleaned before anything is added, and you see them first.', 'recapkit' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="recapkit-panel recapkit-import">
					<input type="hidden" name="action" value="recapkit_import">
					<?php wp_nonce_field( 'recapkit_import' ); ?>
					<p><label for="recapkit-import-file"><strong><?php esc_html_e( 'Template file (.json)', 'recapkit' ); ?></strong></label></p>
					<p><input type="file" id="recapkit-import-file" name="file" accept=".json,application/json" required></p>
					<?php submit_button( __( 'Check the file', 'recapkit' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Transient key of a pending import (per user). */
	private static function key( $token ) {
		return 'recapkit_import_' . get_current_user_id() . '_' . $token;
	}

	/** Back to the import screen with an error. */
	private static function fail( $error ) {
		wp_safe_redirect(
			RecapKit_Plugin::url(
				'recapkit-templates',
				array(
					'action'       => 'import',
					'import_error' => $error,
				)
			)
		);
		exit;
	}

	/** Reads and cleans the uploaded file, then shows what it holds. */
	public static function handle_import() {
		check_admin_referer( 'recapkit_import' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t import templates.', 'recapkit' ), 403 );
		}
		$file = $_FILES['file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- the upload is read below, never stored or echoed
		if ( ! is_array( $file ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::fail( 'file' );
		}
		if ( (int) $file['size'] > self::MAX_SIZE || filesize( $file['tmp_name'] ) > self::MAX_SIZE ) {
			self::fail( 'size' );
		}
		$data = json_decode( (string) file_get_contents( $file['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the uploaded temp file
		$list = self::parse( $data );
		if ( null === $list ) {
			self::fail( 'format' );
		}
		if ( ! $list ) {
			self::fail( 'empty' );
		}
		$token = strtolower( wp_generate_password( 20, false ) );
		set_transient( self::key( $token ), $list, HOUR_IN_SECONDS );
		wp_safe_redirect(
			RecapKit_Plugin::url(
				'recapkit-templates',
				array(
					'action'   => 'import',
					'token'    => $token,
					'_wpnonce' => wp_create_nonce( 'recapkit_import_review_' . $token ),
				)
			)
		);
		exit;
	}

	/**
	 * The templates in an export, cleaned; null when it isn't one.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array[]|null [ name, description, cover, sections ]
	 */
	public static function parse( $data ) {
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || ! is_array( $data['templates'] ?? null ) || (int) ( $data['version'] ?? 0 ) > self::VERSION ) {
			return null;
		}
		$out = array();
		foreach ( array_slice( array_values( $data['templates'] ), 0, self::MAX ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$name = RecapKit_Blocks::line( $raw['name'] ?? '', 120 );
			$def  = RecapKit_Templates::sanitize( $raw );
			if ( '' === $name || ! $def['sections'] ) {
				continue;
			}
			$out[] = array( 'name' => $name ) + $def;
		}
		return $out;
	}

	/** Creates the picked templates. */
	public static function handle_confirm() {
		check_admin_referer( 'recapkit_import_confirm' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can\'t import templates.', 'recapkit' ), 403 );
		}
		$token = sanitize_key( wp_unslash( $_POST['token'] ?? '' ) );
		$found = get_transient( self::key( $token ) );
		if ( ! is_array( $found ) ) {
			self::fail( 'expired' );
		}
		$pick     = array_map( 'absint', (array) ( $_POST['pick'] ?? array() ) );
		$existing = wp_list_pluck( RecapKit_Templates::all(), 'name' );
		foreach ( $found as $i => $t ) {
			if ( ! in_array( $i, $pick, true ) ) {
				continue;
			}
			$name = $t['name'];
			if ( in_array( $name, $existing, true ) ) {
				/* translators: %s: template name */
				$name = sprintf( __( '%s (imported)', 'recapkit' ), $name );
			}
			RecapKit_Templates::save( 0, $name, $t, true );
			$existing[] = $name;
		}
		delete_transient( self::key( $token ) );
		wp_safe_redirect( RecapKit_Plugin::url( 'recapkit-templates', array( 'done' => 'imported' ) ) );
		exit;
	}
}
