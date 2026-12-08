<?php
/**
 * The plugin's one data location under uploads: every refreshed
 * dataset (GeoIP, datacenter ranges, crawler segments, the optional
 * GeoLite2 database) lives below uploads/greenpng/, resolved at
 * runtime through wp_upload_dir(), so nothing is ever written to the
 * plugin folder, wp-content, or a hard-coded path.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Path resolver and directory guard for uploads/greenpng/.
 */
final class Gr_Upload_Dir {

    /** Folder name under uploads: the plugin slug. */
    public const BASE = 'greenpng';

    /**
     * Absolute path of uploads/greenpng/, or of one feature folder
     * below it.
     *
     * @param string $sub Feature folder name, '' for the base.
     * @return string
     */
    public static function path( string $sub = '' ): string {
        $uploads = wp_upload_dir( null, false );
        $base    = rtrim( (string) $uploads['basedir'], '/' ) . '/' . self::BASE;

        return '' === $sub ? $base : $base . '/' . $sub;
    }

    /**
     * Creates a feature folder on demand and keeps the whole tree out
     * of direct web access: the datasets are machine inputs, and the
     * GeoLite2 licence does not allow serving its file to visitors.
     *
     * @param string $sub Feature folder name.
     * @return string The folder path; check is_dir() for success.
     */
    public static function ensure( string $sub ): string {
        $dir = self::path( $sub );
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
        }

        $base = self::path();
        if ( is_dir( $base ) ) {
            self::guard( $base );
        }
        if ( is_dir( $dir ) ) {
            self::guard( $dir );
        }

        return $dir;
    }

    /**
     * Drops the deny rule (Apache) and a blank index (directory
     * listing) into one folder, once.
     *
     * @param string $dir Folder path.
     * @return void
     */
    private static function guard( string $dir ): void {
        $files = array(
            '.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
            'index.html' => '',
        );

        foreach ( $files as $name => $body ) {
            $file = $dir . '/' . $name;
            if ( ! file_exists( $file ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- static guard file inside this plugin's own uploads folder, written by an admin-run refresh, never on a front-end request.
                file_put_contents( $file, $body );
            }
        }
    }
}
