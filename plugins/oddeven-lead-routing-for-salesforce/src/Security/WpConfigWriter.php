<?php
/**
 * Writes the encryption key constant into the site's wp-config.php.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Puts a generated key where it has to live, for the administrator who cannot.
 *
 * Most sites this plugin is installed on are managed by somebody with a wp-admin login
 * and no hosting access at all, so "add this line to wp-config.php" is an instruction
 * they cannot follow. This does it for them, through WP_Filesystem, into the one file
 * WordPress itself designates for constants -- never into the database, which is the
 * thing the key exists to be separate from.
 *
 * The path is WordPress's, not ours: the same two locations `wp-load.php` checks,
 * in the same order. That is what keeps this inside the posture rule that forbids
 * writing to a path the plugin chose.
 *
 * It refuses, and says why, rather than trying harder:
 *
 * - `DISALLOW_FILE_MODS` is the site owner saying nothing may write files. Honoured.
 * - Only the `direct` filesystem method is used. Prompting for FTP credentials in the
 *   middle of a status region is a worse experience than showing the key.
 * - The file is written to a sibling temporary `.php` file and moved over the
 *   original, so a failure part way through leaves the original untouched and never
 *   leaves a copy the web server would serve as text.
 * - The result is read back and checked before success is reported.
 */
final class WpConfigWriter {

	/**
	 * Path to wp-config.php.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * A WP_Filesystem implementation, or anything with the same five methods.
	 *
	 * @var object
	 */
	private $filesystem;

	/**
	 * Constructor.
	 *
	 * @param string $path       Path to wp-config.php.
	 * @param object $filesystem WP_Filesystem_Base, or a double with `exists`,
	 *                           `is_writable`, `get_contents`, `put_contents` and
	 *                           `move`.
	 */
	public function __construct( string $path, object $filesystem ) {
		$this->path       = $path;
		$this->filesystem = $filesystem;
	}

	/**
	 * A writer for this site, or the reason there cannot be one.
	 *
	 * @return Result Ok with a WpConfigWriter; fail with `file_mods_disallowed`,
	 *                `not_found` or `not_direct`.
	 */
	public static function for_site(): Result {
		if ( ! wp_is_file_mod_allowed( 'lbsf_write_wp_config' ) ) {
			return Result::fail( 'file_mods_disallowed', 'DISALLOW_FILE_MODS is set, so this site does not allow files to be changed from the admin.' );
		}

		$path = self::locate();

		if ( null === $path ) {
			return Result::fail( 'not_found', 'wp-config.php was not found in either place WordPress looks for it.' );
		}

		if ( ! function_exists( 'get_filesystem_method' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( 'direct' !== get_filesystem_method( array(), dirname( $path ), false ) || ! WP_Filesystem() ) {
			return Result::fail( 'not_direct', 'The web server cannot write files directly on this host.' );
		}

		global $wp_filesystem;

		if ( ! is_object( $wp_filesystem ) ) {
			return Result::fail( 'not_direct', 'The web server cannot write files directly on this host.' );
		}

		return Result::ok( new self( $path, $wp_filesystem ) );
	}

	/**
	 * Where wp-config.php is, by the rules wp-load.php uses.
	 *
	 * @return string|null Null when neither location has it.
	 */
	public static function locate(): ?string {
		$in_root = ABSPATH . 'wp-config.php';

		if ( file_exists( $in_root ) ) {
			return $in_root;
		}

		$above = dirname( ABSPATH ) . '/wp-config.php';

		// One directory up counts only when that directory is not another WordPress
		// install, which is the same guard wp-load.php applies.
		if ( file_exists( $above ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return $above;
		}

		return null;
	}

	/**
	 * The path this writer would change.
	 *
	 * @return string
	 */
	public function get_path(): string {
		return $this->path;
	}

	/**
	 * Define the key in wp-config.php.
	 *
	 * @param string $key Base64 key.
	 * @return Result Ok with the path written; fail with `not_writable`, `read_failed`,
	 *                `no_anchor`, `bad_key`, `write_failed` or `verify_failed`.
	 */
	public function write_key( string $key ): Result {
		$fs = $this->filesystem;

		if ( ! $fs->exists( $this->path ) || ! $fs->is_writable( $this->path ) || ! $fs->is_writable( dirname( $this->path ) ) ) {
			return Result::fail( 'not_writable', 'wp-config.php is not writable by the web server.' );
		}

		$contents = $fs->get_contents( $this->path );

		if ( ! is_string( $contents ) || '' === $contents ) {
			return Result::fail( 'read_failed', 'wp-config.php could not be read.' );
		}

		$edited = WpConfigEditor::with_key( $contents, $key );

		if ( ! $edited->is_ok() ) {
			return $edited;
		}

		// A sibling .php file, so that if the move fails and the temporary file is
		// left behind, the web server executes it as PHP rather than serving the
		// database password as text.
		$temporary = $this->path . '.lbsf-' . bin2hex( random_bytes( 4 ) ) . '.php';
		$mode      = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : false;

		if ( ! $fs->put_contents( $temporary, (string) $edited->get_value(), $mode ) ) {
			return Result::fail( 'write_failed', 'The new wp-config.php could not be written.' );
		}

		if ( ! $fs->move( $temporary, $this->path, true ) ) {
			$fs->delete( $temporary );

			return Result::fail( 'write_failed', 'The new wp-config.php could not be moved into place.' );
		}

		$written = $fs->get_contents( $this->path );

		if ( ! is_string( $written ) || ! WpConfigEditor::defines( $written, $key ) ) {
			return Result::fail( 'verify_failed', 'wp-config.php was written but does not read back with the key in it.' );
		}

		return Result::ok( $this->path );
	}
}
