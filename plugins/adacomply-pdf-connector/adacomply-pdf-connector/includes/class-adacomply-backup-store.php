<?php
/**
 * Keeps a private copy of each original PDF before the first overwrite.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Backups live in wp-content/uploads/adacomply-originals-<random>/<id>-<random>.pdf.
 *
 * Both random parts are stored only in the database (an option and post meta)
 * and never logged. On a server that ignores .htaccess (nginx), nobody can
 * guess a backup URL, and index.php stops a folder listing.
 */
final class ADAComply_Backup_Store {

	const FOLDER_PREFIX = 'adacomply-originals';
	const FOLDER_OPTION = 'adacomply_backup_folder';
	const META_KEY      = '_adacomply_backup';

	/**
	 * Absolute backup folder path. Makes the random folder name on first use.
	 *
	 * @return string
	 */
	public static function folder() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . self::folder_name();
	}

	/**
	 * Folder name with its random part, from the option.
	 *
	 * Not one of ADAComply_Settings::option_names(): Disconnect and uninstall
	 * keep it, like the backups themselves.
	 *
	 * @return string
	 */
	private static function folder_name() {
		$name = (string) get_option( self::FOLDER_OPTION, '' );
		if ( 1 !== preg_match( '/^' . self::FOLDER_PREFIX . '-[a-z0-9]{32}$/', $name ) ) {
			$name = self::FOLDER_PREFIX . '-' . strtolower( wp_generate_password( 32, false ) );
			update_option( self::FOLDER_OPTION, $name, false );
		}
		return $name;
	}

	/**
	 * Make the original backup once. Never replaces an existing backup.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $current_file  File now in place (the original on first call).
	 * @return string|WP_Error Backup path.
	 */
	public static function ensure_backup( $attachment_id, $current_file ) {
		$existing = (string) get_post_meta( $attachment_id, self::META_KEY, true );
		if ( '' !== $existing ) {
			if ( ! file_exists( $existing ) ) {
				// The file in place may already be a fixed copy, so do not back it up as "original".
				ADAComply_Logger::warning( sprintf( 'Backup for attachment %d is missing', $attachment_id ) );
			}
			return $existing;
		}
		$ready = self::prepare_folder();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		// The random part keeps the name unguessable, even if the deny rules fail.
		// Paths are not logged: a debug.log is often web-readable.
		$path = trailingslashit( self::folder() ) . sprintf( '%d-%s.pdf', $attachment_id, wp_generate_password( 32, false ) );
		if ( ! copy( $current_file, $path ) ) {
			ADAComply_Logger::error( sprintf( 'Could not copy original of attachment %d to the backup folder', $attachment_id ) );
			return new WP_Error( 'backup_failed', 'backup_failed' );
		}
		update_post_meta( $attachment_id, self::META_KEY, $path );
		ADAComply_Logger::info( sprintf( 'Saved original of attachment %d to the backup folder', $attachment_id ) );
		return $path;
	}

	/**
	 * Protected folder for temp files. Never beside the attachment.
	 *
	 * The folder is in uploads, like the attachment, so the final rename stays
	 * on one disk.
	 *
	 * @return string|WP_Error Folder path.
	 */
	public static function temp_folder() {
		$ready = self::prepare_folder();
		return is_wp_error( $ready ) ? $ready : self::folder();
	}

	/**
	 * Create the folder with index.php and a deny-all .htaccess.
	 *
	 * @return true|WP_Error
	 */
	public static function prepare_folder() {
		$dir = self::folder();
		if ( ! wp_mkdir_p( $dir ) ) {
			ADAComply_Logger::error( 'Could not create the backup folder in uploads' );
			return new WP_Error( 'backup_folder_failed', 'backup_folder_failed' );
		}
		$files = array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => self::htaccess(),
		);
		foreach ( $files as $name => $body ) {
			$path = trailingslashit( $dir ) . $name;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( ! file_exists( $path ) && false === file_put_contents( $path, $body ) ) {
				ADAComply_Logger::error( 'Could not write ' . $name . ' in the backup folder' );
				return new WP_Error( 'backup_folder_failed', 'backup_folder_failed' );
			}
		}
		return true;
	}

	/**
	 * Apache rules: 2.4 syntax, with the older 2.2 syntax as fallback.
	 *
	 * @return string
	 */
	private static function htaccess() {
		return "# ADAComply: original PDFs are private.\n"
			. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n"
			. "Options -Indexes\n";
	}
}
