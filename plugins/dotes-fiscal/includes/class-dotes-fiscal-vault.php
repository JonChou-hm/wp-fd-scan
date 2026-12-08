<?php
/**
 * Private folder of the certificate.
 *
 * Default: wp-content/dotes-fiscal-privado/, closed to the web by .htaccess
 * (Apache) and an empty index.php. Nginx and some other servers ignore
 * .htaccess, so after preparing the folder the plugin asks the site itself for
 * a sentinel file and warns when it is served. The safest place is outside
 * the public folder: define DOTES_FISCAL_DIR in wp-config.php.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private folder.
 */
class Dotes_Fiscal_Vault {

	const DEFAULT_FOLDER = 'dotes-fiscal-privado';
	const SENTINEL       = 'dotes-fiscal-sentinel.txt';
	const CHECK_OPTION   = 'dotes_fiscal_vault_check';
	const FILE_PREFIX    = 'dotes-fiscal-cert-';

	/**
	 * Absolute path of the folder (no trailing slash).
	 *
	 * @return string
	 */
	public static function dir() {
		if ( defined( 'DOTES_FISCAL_DIR' ) && '' !== (string) constant( 'DOTES_FISCAL_DIR' ) ) {
			return untrailingslashit( wp_normalize_path( (string) constant( 'DOTES_FISCAL_DIR' ) ) );
		}
		return untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ) . '/' . self::DEFAULT_FOLDER;
	}

	/**
	 * Whether the folder was set with DOTES_FISCAL_DIR.
	 *
	 * @return bool
	 */
	public static function is_custom() {
		return defined( 'DOTES_FISCAL_DIR' ) && '' !== (string) constant( 'DOTES_FISCAL_DIR' );
	}

	/**
	 * Direct file system access (the folder is private: FTP methods do not apply).
	 *
	 * @return WP_Filesystem_Direct
	 */
	public static function fs() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new WP_Filesystem_Direct( null );
	}

	/**
	 * Public URL of the folder, or '' when it is outside the site folders.
	 *
	 * @return string
	 */
	public static function public_url() {
		$dir     = self::dir();
		$content = untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$root    = untrailingslashit( wp_normalize_path( ABSPATH ) );
		if ( 0 === strpos( $dir . '/', $content . '/' ) ) {
			return content_url( ltrim( substr( $dir, strlen( $content ) ), '/' ) );
		}
		if ( 0 === strpos( $dir . '/', $root . '/' ) ) {
			return site_url( ltrim( substr( $dir, strlen( $root ) ), '/' ) );
		}
		return '';
	}

	/**
	 * Creates the folder with the files that close it to the web.
	 * Apache 2.4 reads "Require", Apache 2.2 reads "Deny"; each ignores the
	 * other inside IfModule.
	 *
	 * @return bool Whether the folder is writable.
	 */
	public static function prepare() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$fs = self::fs();
		if ( ! $fs->exists( $dir . '/.htaccess' ) ) {
			$fs->put_contents(
				$dir . '/.htaccess',
				implode(
					"\n",
					array(
						'<IfModule mod_authz_core.c>',
						'    Require all denied',
						'</IfModule>',
						'<IfModule !mod_authz_core.c>',
						'    Order deny,allow',
						'    Deny from all',
						'</IfModule>',
						'',
					)
				),
				0644
			);
		}
		if ( ! $fs->exists( $dir . '/index.php' ) ) {
			$fs->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", 0644 );
		}
		return $fs->is_writable( $dir );
	}

	/**
	 * Asks the site for a sentinel file of the folder. Stores and returns the
	 * result: "outside" (not under the site folders), "protected", "exposed"
	 * (the file was served) or "unknown" (the site did not answer).
	 *
	 * @return array{status:string,checked:int,url:string}
	 */
	public static function check() {
		$url    = self::public_url();
		$result = array(
			'status'  => 'outside',
			'checked' => time(),
			'url'     => $url,
			'dir'     => self::dir(),
		);

		if ( '' !== $url && self::prepare() ) {
			$fs    = self::fs();
			$file  = self::dir() . '/' . self::SENTINEL;
			$token = wp_generate_password( 24, false );
			$fs->put_contents( $file, $token, 0644 );

			$response = wp_remote_get(
				$url . '/' . self::SENTINEL,
				array(
					'timeout'     => 10,
					'redirection' => 0,
				)
			);
			wp_delete_file( $file );

			if ( is_wp_error( $response ) ) {
				$result['status'] = 'unknown';
			} else {
				$served           = 200 === (int) wp_remote_retrieve_response_code( $response ) && false !== strpos( (string) wp_remote_retrieve_body( $response ), $token );
				$result['status'] = $served ? 'exposed' : 'protected';
			}
		}

		update_option( self::CHECK_OPTION, $result, false );
		return $result;
	}

	/**
	 * Last check, redone when the folder changed.
	 *
	 * @return array{status:string,checked:int,url:string}|null Null when never checked.
	 */
	public static function last_check() {
		$check = get_option( self::CHECK_OPTION );
		if ( ! is_array( $check ) || ( $check['dir'] ?? '' ) !== self::dir() ) {
			return null;
		}
		return $check;
	}

	/**
	 * Nginx rule that closes the folder.
	 *
	 * @return string
	 */
	public static function nginx_rule() {
		$path = wp_parse_url( self::public_url(), PHP_URL_PATH );
		$path = $path ? $path : '/wp-content/' . self::DEFAULT_FOLDER;
		return 'location ^~ ' . untrailingslashit( $path ) . '/ { deny all; return 404; }';
	}

	/**
	 * Deletes the certificates (uninstall). The default folder goes away with
	 * everything in it; a folder set with DOTES_FISCAL_DIR may be shared, so
	 * only the files of the plugin are deleted there.
	 */
	public static function delete_all() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		if ( ! self::is_custom() ) {
			self::fs()->delete( $dir, true );
			return;
		}
		foreach ( (array) glob( $dir . '/' . self::FILE_PREFIX . '*' ) as $file ) {
			wp_delete_file( $file );
		}
	}
}
