<?php
/**
 * Private file storage for customer imports.
 *
 * Uploaded CSVs and failed-rows files hold customer personal data, so they live in
 * `uploads/wwp-customer-imports/` with a deny-all `.htaccess`, an empty `index.html` and random
 * 32-character file names, and are only ever served through a nonce-checked download. The
 * `.htaccess` doesn't protect Nginx sites; the random names are what keep the files unguessable
 * there. Follows WooCommerce's CSVUploadHelper (`FilesystemUtil::mkdir_p_not_indexable()`).
 *
 * Scaffold for epic #1104. Consumed by: preview (#1106, stores the upload), import job (#1108,
 * writes and cleans up failed-rows files) and uninstall cleanup (#1114, removes the folder).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1105
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import_Storage' ) ) {

    /**
     * Creates, names and removes the private import files.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import_Storage {

        /**
         * Folder name under the uploads directory.
         *
         * @since 2.4.0
         */
        const DIR_NAME = 'wwp-customer-imports';

        /**
         * Length of the random part of each file name.
         *
         * @since 2.4.0
         */
        const NAME_LENGTH = 32;

        /**
         * Absolute path of the private folder, without a trailing slash.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public static function get_dir() {
            $uploads = wp_upload_dir( null, false );

            return trailingslashit( $uploads['basedir'] ) . self::DIR_NAME;
        }

        /**
         * Create the private folder and its access-blocking files if they are missing.
         *
         * @since 2.4.0
         * @access public
         *
         * @return true|WP_Error
         */
        public static function ensure_dir() {
            $dir = self::get_dir();

            if ( ! wp_mkdir_p( $dir ) ) {
                return new WP_Error( 'wwp_customer_import_storage', __( 'The import folder could not be created in the uploads directory.', 'woocommerce-wholesale-prices' ) );
            }

            $filesystem = self::filesystem();
            $guards     = array(
                '.htaccess'  => 'deny from all',
                'index.html' => '',
            );

            foreach ( $guards as $name => $content ) {
                $path = trailingslashit( $dir ) . $name;

                if ( ! $filesystem->exists( $path ) && ! $filesystem->put_contents( $path, $content, FS_CHMOD_FILE ) ) {
                    return new WP_Error( 'wwp_customer_import_storage', __( 'The import folder could not be protected.', 'woocommerce-wholesale-prices' ) );
                }
            }

            return true;
        }

        /**
         * A new, unused path inside the private folder with a random 32-character name.
         *
         * Creates the folder first. The file itself isn't created.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $extension File extension, without the dot.
         * @return string|WP_Error
         */
        public static function generate_path( $extension = 'csv' ) {
            $ready = self::ensure_dir();

            if ( is_wp_error( $ready ) ) {
                return $ready;
            }

            do {
                $path = trailingslashit( self::get_dir() ) . wp_generate_password( self::NAME_LENGTH, false, false ) . '.' . sanitize_key( $extension );
            } while ( file_exists( $path ) );

            return $path;
        }

        /**
         * Whether a path points to a file directly inside the private folder.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path File path.
         * @return bool
         */
        public static function is_inside( $path ) {
            if ( ! is_string( $path ) || '' === $path ) {
                return false;
            }

            return wp_normalize_path( dirname( $path ) ) === wp_normalize_path( self::get_dir() )
                && '.' !== substr( wp_basename( $path ), 0, 1 );
        }

        /**
         * Delete one stored file. Refuses any path outside the private folder.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path File path.
         * @return bool True when the file is gone afterwards.
         */
        public static function delete_file( $path ) {
            if ( ! self::is_inside( $path ) ) {
                return false;
            }

            if ( ! file_exists( $path ) ) {
                return true;
            }

            return self::filesystem()->delete( $path );
        }

        /**
         * Write a stored file. Refuses any path outside the private folder.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path     File path.
         * @param string $contents File contents.
         * @return bool True when the file was written.
         */
        public static function put_contents( $path, $contents ) {
            if ( ! self::is_inside( $path ) ) {
                return false;
            }

            $filesystem = self::filesystem();

            return $filesystem->put_contents( $path, $contents, FS_CHMOD_FILE );
        }

        /**
         * Add to the end of a stored file, creating it when missing. Refuses any path outside the
         * private folder. WP_Filesystem has no append, so this writes directly.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path     File path.
         * @param string $contents Contents to add.
         * @return bool True when the contents were written.
         */
        public static function append_contents( $path, $contents ) {
            if ( ! self::is_inside( $path ) ) {
                return false;
            }

            $handle = fopen( $path, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            if ( false === $handle ) {
                return false;
            }

            $written = fwrite( $handle, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

            return strlen( $contents ) === $written;
        }

        /**
         * Read a stored file. Refuses any path outside the private folder.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $path File path.
         * @return string The contents, or '' when the file is missing or outside the folder.
         */
        public static function get_contents( $path ) {
            if ( ! self::is_inside( $path ) || ! file_exists( $path ) ) {
                return '';
            }

            $contents = self::filesystem()->get_contents( $path );

            return is_string( $contents ) ? $contents : '';
        }

        /**
         * Remove the private folder and everything in it.
         *
         * @since 2.4.0
         * @access public
         *
         * @return bool True when the folder is gone afterwards.
         */
        public static function remove_dir() {
            $dir = self::get_dir();

            if ( ! file_exists( $dir ) ) {
                return true;
            }

            return self::filesystem()->rmdir( $dir, true );
        }

        /**
         * A direct filesystem instance. The folder is local uploads storage, so no credentials are
         * needed, and batches run in cron where a credentials prompt is impossible.
         *
         * @since 2.4.0
         * @access private
         *
         * @return WP_Filesystem_Direct
         */
        private static function filesystem() {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

            if ( ! defined( 'FS_CHMOD_FILE' ) ) {
                define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) );
            }

            return new WP_Filesystem_Direct( null );
        }
    }
}
