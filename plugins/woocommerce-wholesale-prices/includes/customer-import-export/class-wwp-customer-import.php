<?php
/**
 * Customer import template, CSV parsing and preview.
 *
 * Builds the sample CSV, reads an uploaded CSV into rows keyed by column, and predicts what the
 * import will do with each row before anything is written: New, Will update, Unchanged, Skipped or
 * Invalid (FR3, D8). The preview stores the upload privately and creates the `previewed` job that
 * the import job (#1108) later starts. It never writes users.
 *
 * Implements #1106 for epic #1104.
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 * @see     https://github.com/Rymera-Web-Co/woocommerce-wholesale-prices/issues/1106
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WWP_Customer_Import' ) ) {

    /**
     * Template download, CSV parsing and the import preview.
     *
     * @since 2.4.0
     */
    class WWP_Customer_Import {

        /**
         * File types an upload may be, as `wp_check_filetype_and_ext()` expects them (FR3.1).
         *
         * @since 2.4.0
         */
        const MIME_TYPES = array( 'csv' => 'text/csv' );

        /**
         * Name of the downloaded template file.
         *
         * @since 2.4.0
         */
        const TEMPLATE_FILE_NAME = 'wholesale-customers-template.csv';

        /**
         * The template's second example row: only a few columns filled, to show that every other
         * column is optional and an empty `wholesale_role` uses the default role (FR2.5).
         *
         * @since 2.4.0
         */
        const MINIMAL_EXAMPLE_ROW = array(
            'email'      => 'john@example.com',
            'first_name' => 'John',
            'last_name'  => 'Smith',
        );

        /**
         * How many rows the preview shows as they will be imported (FR3.5).
         *
         * @since 2.4.0
         */
        const PREVIEW_ROW_COUNT = 10;

        /**
         * Values per `IN ( … )` lookup, so a 5,000-row file never builds one huge query.
         *
         * @since 2.4.0
         */
        const LOOKUP_CHUNK_SIZE = 500;

        /**
         * Most entries the preview returns in `invalid_rows`, so a file where every row fails still
         * gets a small response. `invalid_rows_total` counts them all, and the job stores every failed row.
         *
         * @since 2.4.0
         */
        const INVALID_ROWS_LIMIT = 100;

        /**
         * Longest username `wp_insert_user()` accepts.
         *
         * @since 2.4.0
         */
        const MAX_USERNAME_LENGTH = 60;

        /**
         * Characters of a login `wp_insert_user()` builds the nicename from.
         *
         * @since 2.4.0
         */
        const NICENAME_LENGTH = 50;

        /**
         * Bytes read from the start of an upload to find its header row.
         *
         * @since 2.4.0
         */
        const HEADER_READ_BYTES = 65536;

        /**
         * Single main instance of WWP_Customer_Import.
         *
         * @since 2.4.0
         * @access private
         * @var WWP_Customer_Import|null
         */
        private static $_instance = null;

        /**
         * Ensure only one instance is loaded (Singleton Pattern).
         *
         * @since 2.4.0
         * @access public
         *
         * @return WWP_Customer_Import
         */
        public static function instance() {
            if ( ! self::$_instance instanceof self ) {
                self::$_instance = new self();
            }

            return self::$_instance;
        }

        /**
         * Register hooks.
         *
         * @since 2.4.0
         * @access public
         */
        public function run() {
            add_action( 'admin_post_' . WWP_Customer_Import_Export::TEMPLATE_ACTION, array( $this, 'download_template' ) );
        }

        /**
         * Signed link that downloads the import template.
         *
         * Built without wp_nonce_url(), which HTML-escapes the `&` and would break the link in the
         * screen's script data. Escape it with esc_url() where it is printed in HTML.
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public static function get_template_url() {
            return add_query_arg(
                array(
                    'action'   => WWP_Customer_Import_Export::TEMPLATE_ACTION,
                    '_wpnonce' => wp_create_nonce( WWP_Customer_Import_Export::TEMPLATE_ACTION ),
                ),
                admin_url( 'admin-post.php' )
            );
        }

        /**
         * Send the import template as a download. Needs the link's nonce and the import capability.
         *
         * @since 2.4.0
         * @access public
         */
        public function download_template() {
            check_admin_referer( WWP_Customer_Import_Export::TEMPLATE_ACTION );

            if ( ! WWP_Customer_Import_Permissions::can_import() ) {
                wp_die(
                    esc_html__( 'You are not allowed to download the wholesale customer import template.', 'woocommerce-wholesale-prices' ),
                    '',
                    array( 'response' => 403 )
                );
            }

            nocache_headers();
            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename=' . self::TEMPLATE_FILE_NAME );

            echo self::get_template_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download; every cell is formula-escaped by WWP_Customer_Import_CSV::put_row().
            exit;
        }

        /**
         * The import template: a UTF-8 BOM, the import columns (extension columns included) and two
         * example rows (FR2).
         *
         * @since 2.4.0
         * @access public
         *
         * @return string
         */
        public static function get_template_csv() {
            $columns = WWP_Customer_Import_Columns::get_import_columns();
            $minimal = array_fill_keys( array_keys( $columns ), '' );

            foreach ( self::MINIMAL_EXAMPLE_ROW as $key => $value ) {
                if ( isset( $minimal[ $key ] ) ) {
                    $minimal[ $key ] = $value;
                }
            }

            $handle = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            fwrite( $handle, WWP_Customer_Import_CSV::BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            WWP_Customer_Import_CSV::put_row( $handle, array_keys( $columns ) );
            WWP_Customer_Import_CSV::put_row( $handle, wp_list_pluck( $columns, 'example' ) );
            WWP_Customer_Import_CSV::put_row( $handle, $minimal );

            rewind( $handle );
            $csv = (string) stream_get_contents( $handle );
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

            return $csv;
        }

        /**
         * Read CSV text into rows keyed by column.
         *
         * Strips a leading BOM (FR3.2) and matches header names to the import columns ignoring case and
         * surrounding spaces (FR3.3). The first header that matches a column wins; empty header cells
         * are ignored, and every other header is reported as unrecognised. Cells are trimmed and lose
         * the apostrophe a formula-safe export added ({@see WWP_Customer_Import_CSV::unescape_cell()}).
         *
         * Rows are numbered from 1 by their record in the file, header excluded. Records with every cell
         * empty, such as trailing blank lines, keep their number but are left out. The import job's
         * batches read the stored file through this method too, so the preview and the batches always
         * see the same rows under the same numbers.
         *
         * `header` and `cells` keep the file as it was, every column included, so the failed-rows file
         * can give the user back their own columns (FR8.4). Only the rows a batch handles need their
         * cells, so `cells` holds just the `$cells_count` kept rows from position `$cells_from`
         * (0-based, blank records not counted, as the batches slice `rows`), and none by default.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $contents    The file's contents.
         * @param int    $cells_from  Position of the first kept row to keep the cells of.
         * @param int    $cells_count How many kept rows to keep the cells of.
         * @return array{columns:array<int,string>,unrecognized:string[],rows:array<int,array<string,string>>,header:string[],cells:array<int,string[]>}|WP_Error
         *         `columns` maps a file column index to its column key; `rows` maps the row number to
         *         column key => value for the recognised columns; `header` is the file's header row and
         *         `cells` maps the row number to its cells, both as in the file.
         */
        public static function parse( $contents, $cells_from = 0, $cells_count = 0 ) {
            $contents = WWP_Customer_Import_CSV::strip_bom( $contents );

            // A file that isn't UTF-8 would garble names and break the JSON response (FR3.2).
            if ( false === preg_match( '//u', $contents ) ) {
                return new WP_Error(
                    'wwp_customer_import_not_utf8',
                    __( 'The file isn\'t saved as UTF-8. In Excel, choose File > Save As > CSV UTF-8, then upload the new file.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 400 )
                );
            }

            $handle = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            fwrite( $handle, self::normalize_line_endings( $contents ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            rewind( $handle );

            $keys         = array_keys( WWP_Customer_Import_Columns::get_import_columns() );
            $header       = fgetcsv( $handle, 0, ',', '"', '' );
            $columns      = array();
            $unrecognized = array();

            foreach ( is_array( $header ) ? $header : array() as $index => $name ) {
                $name = trim( (string) $name );

                if ( '' === $name ) {
                    continue;
                }

                $key = strtolower( $name );

                if ( in_array( $key, $keys, true ) && ! in_array( $key, $columns, true ) ) {
                    $columns[ $index ] = $key;
                } else {
                    $unrecognized[] = $name;
                }
            }

            if ( ! in_array( 'email', $columns, true ) ) {
                fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

                return new WP_Error(
                    'wwp_customer_import_missing_email_column',
                    __( 'The file has no email column. Add a column named "email" to the first row, as in the sample CSV, then upload the file again.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 400 )
                );
            }

            $rows   = array();
            $raw    = array();
            $number = 0;

            while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
                ++$number;

                if ( '' === trim( implode( '', array_map( 'strval', $cells ) ) ) ) {
                    continue;
                }

                $row = array();

                foreach ( $columns as $index => $key ) {
                    $row[ $key ] = WWP_Customer_Import_CSV::unescape_cell( trim( isset( $cells[ $index ] ) ? (string) $cells[ $index ] : '' ) );
                }

                $position = count( $rows );

                if ( $position >= $cells_from && $position < $cells_from + $cells_count ) {
                    $raw[ $number ] = array_map( 'strval', $cells );
                }

                $rows[ $number ] = $row;
            }

            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

            return array(
                'columns'      => $columns,
                'unrecognized' => $unrecognized,
                'rows'         => $rows,
                'header'       => array_map( 'strval', $header ),
                'cells'        => $raw,
            );
        }

        /**
         * Preview an uploaded CSV and create its `previewed` job. Never writes users (FR3.7).
         *
         * Rejects anything that isn't a CSV, by extension and detected MIME type (FR3.1). Then stores
         * the file privately, creates the job with the original file name and the upload options, and
         * stores every failed row on the job so the batches skip it.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $file_path Path of the uploaded file.
         * @param string $file_name The file's original name.
         * @param array  $options {
         *     Upload options.
         *
         *     @type string $default_role    Wholesale role key or name for rows with no `wholesale_role`. Required.
         *     @type bool   $send_invitation Email each created customer an invitation. Default true.
         *     @type bool   $update_profile  Update profile fields of matched customers. Default false.
         *     @type string $source          Entry point that opened the screen. Default ''.
         * }
         * @return array{job:WWP_Customer_Import_Job,preview:array}|WP_Error The job and the preview
         *         (`counts`, `first_rows`, `invalid_rows`, `invalid_rows_total`, `unrecognized_columns`), or the error that
         *         stopped the preview.
         */
        public function preview( $file_path, $file_name, $options = array() ) {
            $file_type = self::check_csv_type( $file_path, $file_name );

            if ( 'csv' !== strtolower( (string) $file_type['ext'] ) ) {
                return new WP_Error(
                    'wwp_customer_import_not_csv',
                    __( 'Only CSV files can be imported. To save an Excel sheet as CSV, choose File > Save As > CSV UTF-8, then upload the new file.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 400 )
                );
            }

            $contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

            if ( false === $contents ) {
                return new WP_Error(
                    'wwp_customer_import_unreadable',
                    __( 'The uploaded file could not be read. Upload it again.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 400 )
                );
            }

            return $this->preview_contents( $contents, $file_name, $options );
        }

        /**
         * Preview CSV contents and create their `previewed` job. Never writes users (FR3.7).
         *
         * Stores the contents privately, creates the job with the given file name and options, and
         * stores every failed row on the job so the batches skip it. {@see self::preview()} calls it
         * for an upload, and the `import-wholesale-customers` ability for the rows it is given.
         *
         * @since 2.4.0
         * @access public
         *
         * @param string $contents  CSV contents.
         * @param string $file_name File name the import log shows.
         * @param array  $options   Options, as {@see self::preview()} takes them.
         * @return array{job:WWP_Customer_Import_Job,preview:array}|WP_Error As {@see self::preview()}.
         */
        public function preview_contents( $contents, $file_name, $options = array() ) {
            $options = wp_parse_args(
                $options,
                array(
                    'default_role'    => '',
                    'send_invitation' => true,
                    'update_profile'  => false,
                    'source'          => '',
                )
            );

            $default_role = WWP_Customer_Import_Roles::resolve_role( $options['default_role'] );

            if ( '' === $default_role ) {
                return new WP_Error(
                    'wwp_customer_import_invalid_default_role',
                    __( 'Choose a default wholesale role.', 'woocommerce-wholesale-prices' ),
                    array( 'status' => 400 )
                );
            }

            $parsed = self::parse( $contents );

            if ( is_wp_error( $parsed ) ) {
                return $parsed;
            }

            $result = self::build_preview( $parsed, $default_role, (bool) $options['update_profile'] );
            $path   = WWP_Customer_Import_Storage::generate_path( 'csv' );

            if ( is_wp_error( $path ) ) {
                return $path;
            }

            if ( ! WWP_Customer_Import_Storage::put_contents( $path, $contents ) ) {
                return new WP_Error( 'wwp_customer_import_storage', __( 'The uploaded file could not be saved.', 'woocommerce-wholesale-prices' ) );
            }

            $job = WWP_Customer_Import_Job::create(
                array(
                    'file_name'       => $file_name,
                    'file_path'       => $path,
                    'total_rows'      => count( $parsed['rows'] ),
                    'default_role'    => $default_role,
                    'send_invitation' => (bool) $options['send_invitation'],
                    'update_profile'  => (bool) $options['update_profile'],
                    'source'          => $options['source'],
                )
            );

            if ( is_wp_error( $job ) ) {
                WWP_Customer_Import_Storage::delete_file( $path );

                return $job;
            }

            $stored = $job->set_rejected_rows( $result['rejected'] );

            if ( is_wp_error( $stored ) ) {
                WWP_Customer_Import_Storage::delete_file( $path );
                wp_delete_post( $job->get_id(), true );

                return $stored;
            }

            return array(
                'job'     => $job,
                'preview' => $result['preview'],
            );
        }

        /**
         * Checks that an upload is a CSV by extension and content.
         *
         * The file never enters the media library, so the site's media upload allowlist (a multisite network's
         * upload_filetypes, or a hardening plugin) must not reject it. The extension must still be csv and
         * the detected content type one WordPress accepts for a CSV (FR3.1).
         *
         * A cell with markup, such as a rich-text notes column, makes the content read as HTML. Such a
         * .csv is accepted only when its first record has an email column. That can't prove the file
         * isn't a web page, but the file is stored privately, never served, and only ever parsed as CSV,
         * so a page that gets through just gives rows that fail validation.
         *
         * @since 2.4.0
         *
         * @param string $file_path Path of the uploaded file.
         * @param string $file_name Original file name.
         *
         * @return array The wp_check_filetype_and_ext() result.
         */
        private static function check_csv_type( $file_path, $file_name ) {
            $allow_csv = static function ( $mimes ) {
                return array_merge( (array) $mimes, self::MIME_TYPES );
            };

            add_filter( 'upload_mimes', $allow_csv, PHP_INT_MAX );

            $file_type = wp_check_filetype_and_ext( $file_path, $file_name, self::MIME_TYPES );

            remove_filter( 'upload_mimes', $allow_csv, PHP_INT_MAX );

            if (
                false === $file_type['ext']
                && 'csv' === strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) )
                && self::reads_as_html( $file_path )
                && self::has_email_header( $file_path )
            ) {
                $file_type = array(
                    'ext'             => 'csv',
                    'type'            => self::MIME_TYPES['csv'],
                    'proper_filename' => false,
                );
            }

            return $file_type;
        }

        /**
         * Whether fileinfo reads a file as HTML, as it does a CSV with markup in a cell.
         *
         * @since 2.4.0
         *
         * @param string $file_path Path of the uploaded file.
         *
         * @return bool
         */
        private static function reads_as_html( $file_path ) {
            if ( ! function_exists( 'finfo_open' ) ) {
                return false;
            }

            $finfo = finfo_open( FILEINFO_MIME_TYPE );

            if ( false === $finfo ) {
                return false;
            }

            $type = finfo_file( $finfo, $file_path );

            finfo_close( $finfo );

            return 'text/html' === $type;
        }

        /**
         * Turn CRLF and bare CR line endings into LF.
         *
         * PHP 8's fgetcsv() no longer ends a line at a bare CR, as Excel for Mac's "Macintosh Comma
         * Separated" writes.
         *
         * @since 2.4.0
         *
         * @param string $text CSV text.
         *
         * @return string
         */
        private static function normalize_line_endings( $text ) {
            return preg_replace( "/\r\n?/", "\n", $text );
        }

        /**
         * Whether a file's first record has an email column, as an import CSV must.
         *
         * @since 2.4.0
         *
         * @param string $file_path Path of the uploaded file.
         *
         * @return bool
         */
        private static function has_email_header( $file_path ) {
            $head = file_get_contents( $file_path, false, null, 0, self::HEADER_READ_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

            if ( false === $head ) {
                return false;
            }

            // Read as parse() does, so a CR-only file and a quoted header cell with a line break give the same first record.
            $handle = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            fwrite( $handle, self::normalize_line_endings( WWP_Customer_Import_CSV::strip_bom( $head ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
            rewind( $handle );

            $header = fgetcsv( $handle, 0, ',', '"', '' );

            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

            if ( ! is_array( $header ) ) {
                return false;
            }

            foreach ( $header as $name ) {
                if ( 'email' === strtolower( trim( (string) $name ) ) ) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Loads the matched users of a chunk of rows into the object cache.
         *
         * @since 2.4.0
         *
         * @param array $rows           A chunk of parsed rows.
         * @param array $users_by_email User ids keyed by lowercase email.
         *
         * @return int[] The ids that were loaded.
         */
        private static function prime_users( $rows, $users_by_email ) {
            $user_ids = array();

            foreach ( $rows as $row ) {
                $email_lc = strtolower( $row['email'] );

                if ( isset( $users_by_email[ $email_lc ] ) ) {
                    $user_ids[ $users_by_email[ $email_lc ] ] = $users_by_email[ $email_lc ];
                }
            }

            $user_ids = array_values( $user_ids );

            cache_users( $user_ids );

            return $user_ids;
        }

        /**
         * Drops users loaded by prime_users() from the object cache.
         *
         * @since 2.4.0
         *
         * @param int[] $user_ids The ids to evict.
         *
         * @return void
         */
        private static function evict_users( $user_ids ) {
            foreach ( $user_ids as $user_id ) {
                wp_cache_delete( $user_id, 'user_meta' );
                wp_cache_delete( $user_id, 'users' );
            }
        }

        /**
         * Predict each row's outcome.
         *
         * A row with an error is Invalid (failed). Otherwise an unmatched email is New (created), and a
         * matched user gets the FR5 role decision, with the current user as the importer: change is
         * Will update, same is Unchanged (D8), skip is Skipped. A same-role row is Will update instead
         * when profile updates are on, the importer may update profiles, and a profile cell differs,
         * as the import will report it.
         *
         * The first row with a valid email claims it, and the first row with a valid email that matches
         * no account claims its username, even when that row fails for another reason. A later row with
         * the same email or username is Invalid (FR8.3). A row with an invalid email claims nothing: its
         * account can't be identified, so its username isn't checked.
         *
         * Only failed rows are stored on the job. `invalid_rows` also lists Skipped rows with their
         * reason and a `status` that tells the two apart, but the batches decide Skipped rows again at
         * write time.
         *
         * Each of the first {@see self::PREVIEW_ROW_COUNT} rows is returned with its row number, its
         * predicted result (a {@see WWP_Customer_Import_Export::COUNT_KEYS} key), the matched account's
         * current role name, the wholesale role it will get ('' when its role cell names no wholesale
         * role), and its cells as in the file. The cells are nested, so an add-on column can't clash
         * with the other keys.
         *
         * @since 2.4.0
         * @access public
         *
         * @param array  $parsed         Result of {@see self::parse()}.
         * @param string $default_role   Registered wholesale role for rows with no `wholesale_role`.
         * @param bool   $update_profile Whether the import updates matched customers' profile fields.
         * @return array{preview:array,rejected:array} The preview, and the failed rows to store on the job.
         */
        public static function build_preview( $parsed, $default_role, $update_profile ) {
            // The importer is the current user, as in decide_role() below.
            $update_profile = $update_profile && WWP_Customer_Import_Row_Processor::can_update_profile( get_current_user_id() );

            $rows      = $parsed['rows'];
            $emails    = array();
            $usernames = array();

            foreach ( $rows as $row ) {
                if ( is_email( $row['email'] ) ) {
                    $emails[] = strtolower( $row['email'] );
                }

                if ( isset( $row['username'] ) && '' !== $row['username'] ) {
                    $usernames[] = self::login_key( $row['username'] );
                }
            }

            $users_by_email = self::find_user_ids( 'user_email', array_unique( $emails ) );
            $users_by_login = self::find_user_ids( 'user_login', array_unique( $usernames ) );

            /** This filter is documented in wp-includes/user.php */
            $illegal_logins = array_map( 'strtolower', (array) apply_filters( 'illegal_user_logins', array() ) );

            $counts        = array_fill_keys( WWP_Customer_Import_Export::COUNT_KEYS, 0 );
            $first_rows    = array();
            $invalid_rows  = array();
            $invalid_total = 0;
            $rejected      = array();
            $email_rows    = array();
            $username_rows = array();
            $roles         = array( '' => $default_role );

            $position = 0;
            $primed   = array();

            foreach ( $rows as $number => $row ) {
                // Load each chunk's matched users and roles in a few queries, then evict them so a large file never holds every user's meta at once.
                if ( 0 === $position % self::LOOKUP_CHUNK_SIZE ) {
                    self::evict_users( $primed );
                    $primed = self::prime_users( array_slice( $rows, $position, self::LOOKUP_CHUNK_SIZE ), $users_by_email );
                }

                ++$position;

                $errors   = array();
                $email_lc = strtolower( $row['email'] );
                $error    = self::email_error( $row['email'], $email_rows );

                if ( '' !== $error ) {
                    $errors['email'] = $error;
                } else {
                    $email_rows[ $email_lc ] = $number;
                }

                $role_cell = isset( $row['wholesale_role'] ) ? $row['wholesale_role'] : '';

                if ( ! isset( $roles[ $role_cell ] ) ) {
                    $roles[ $role_cell ] = WWP_Customer_Import_Roles::resolve_role( $role_cell );
                }

                $role = $roles[ $role_cell ];

                if ( '' === $role ) {
                    /* translators: %s: the wholesale_role cell's value. */
                    $errors['wholesale_role'] = sprintf( __( '"%s" isn\'t a wholesale role. Use a wholesale role\'s key or name, or leave the cell empty to use the default role.', 'woocommerce-wholesale-prices' ), $role_cell );
                }

                $user_id  = isset( $errors['email'] ) || ! isset( $users_by_email[ $email_lc ] ) ? 0 : $users_by_email[ $email_lc ];
                $username = isset( $row['username'] ) ? $row['username'] : '';

                if ( '' !== $username && ! isset( $errors['email'] ) ) {
                    $username_lc = self::login_key( $username );
                    $owner_id    = isset( $users_by_login[ $username_lc ] ) ? $users_by_login[ $username_lc ] : 0;
                    $error       = self::username_error( $username, $username_lc, $owner_id, $user_id, $username_rows, $illegal_logins );

                    if ( '' !== $error ) {
                        $errors['username'] = $error;
                    } elseif ( ! $user_id ) {
                        $username_rows[ $username_lc ] = $number;
                    }
                }

                $errors      = self::validate_row( $errors, $row, $number );
                $user        = false;
                $role_change = false;

                if ( ! empty( $errors ) ) {
                    $result = WWP_Customer_Import_Row_Processor::RESULT_FAILED;

                    foreach ( $errors as $column => $reason ) {
                        $entry = self::invalid_entry( $number, $column, $reason, $result );

                        $rejected[] = $entry;

                        if ( $invalid_total < self::INVALID_ROWS_LIMIT ) {
                            $invalid_rows[] = $entry;
                        }

                        ++$invalid_total;
                    }
                } else {
                    $user = $user_id ? get_userdata( $user_id ) : false;

                    if ( ! $user instanceof WP_User ) {
                        $result = WWP_Customer_Import_Row_Processor::RESULT_CREATED;
                    } else {
                        $decision = WWP_Customer_Import_Roles::decide_role( $user, $role );

                        if ( WWP_Customer_Import_Roles::DECISION_CHANGE === $decision ) {
                            $result      = WWP_Customer_Import_Row_Processor::RESULT_UPDATED;
                            $role_change = true;
                        } elseif ( WWP_Customer_Import_Roles::DECISION_SAME === $decision ) {
                            // WC_Customer reads its fields through get_user_meta(), primed and evicted above, plus one uncached usermeta query in read_meta_data().
                            $profile_changed = $update_profile && WWP_Customer_Import_Row_Processor::apply_profile( new WC_Customer( $user->ID ), $row );

                            $result = $profile_changed ? WWP_Customer_Import_Row_Processor::RESULT_UPDATED : WWP_Customer_Import_Row_Processor::RESULT_UNCHANGED;
                        } else {
                            $result = WWP_Customer_Import_Row_Processor::RESULT_SKIPPED;

                            if ( $invalid_total < self::INVALID_ROWS_LIMIT ) {
                                $invalid_rows[] = self::invalid_entry( $number, 'email', WWP_Customer_Import_Roles::get_skip_reason( $user ), $result );
                            }

                            ++$invalid_total;
                        }
                    }
                }

                ++$counts[ $result ];

                if ( count( $first_rows ) < self::PREVIEW_ROW_COUNT ) {
                    $first_rows[] = array(
                        'row'          => $number,
                        'result'       => $result,
                        'current_role' => $user instanceof WP_User ? self::get_role_name( $user ) : '',
                        'role_change'  => $role_change,
                        'role'         => $role,
                        'cells'        => $row,
                    );
                }
            }

            self::evict_users( $primed );

            return array(
                'preview'  => array(
                    'counts'               => $counts,
                    'first_rows'           => $first_rows,
                    'invalid_rows'         => $invalid_rows,
                    'invalid_rows_total'   => $invalid_total,
                    'unrecognized_columns' => $parsed['unrecognized'],
                ),
                'rejected' => $rejected,
            );
        }

        /**
         * The error for a row's email cell.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string $email      The email cell's value.
         * @param array  $email_rows Row number of each email already claimed, keyed by lowercase email.
         * @return string The message, or an empty string when the email is valid and unclaimed.
         */
        private static function email_error( $email, $email_rows ) {
            $email_lc = strtolower( $email );

            if ( '' === $email ) {
                return __( 'The email is empty. Add the customer\'s email address.', 'woocommerce-wholesale-prices' );
            }

            if ( ! is_email( $email ) ) {
                /* translators: %s: the email cell's value. */
                return sprintf( __( '"%s" isn\'t a valid email address. Correct the email address.', 'woocommerce-wholesale-prices' ), $email );
            }

            if ( isset( $email_rows[ $email_lc ] ) ) {
                /* translators: %d: number of the earlier row with the same email address. */
                return sprintf( __( 'This email address is already on row %d. Remove one of the two rows.', 'woocommerce-wholesale-prices' ), $email_rows[ $email_lc ] );
            }

            return '';
        }

        /**
         * The error for a row's username cell, matching the checks `wp_insert_user()` makes on a login.
         *
         * Every check but the first two only matters when the row creates an account: a matched
         * customer keeps their login.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string   $username       The username cell's value.
         * @param string   $username_lc    Its login key, from {@see self::login_key()}.
         * @param int      $owner_id       ID of the user who has that login, or 0.
         * @param int      $user_id        ID of the user the row's email matches, or 0.
         * @param array    $username_rows  Row number of each username already claimed, keyed by login key.
         * @param string[] $illegal_logins Lowercase logins the site doesn't allow.
         * @return string The message, or an empty string when the username can be used.
         */
        private static function username_error( $username, $username_lc, $owner_id, $user_id, $username_rows, $illegal_logins ) {
            if ( '' === $username_lc ) {
                /* translators: %s: the username cell's value. */
                return sprintf( __( 'The username "%s" has no characters a username can use. Change it, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username );
            }

            if ( $owner_id && $owner_id !== $user_id ) {
                /* translators: %s: the username cell's value. */
                return sprintf( __( 'The username "%s" belongs to another account. Change it, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username );
            }

            if ( $user_id ) {
                return '';
            }

            /** This filter is documented in wp-includes/user.php */
            $nicename = apply_filters( 'pre_user_nicename', sanitize_title( mb_substr( $username_lc, 0, self::NICENAME_LENGTH ) ) );

            // wp_insert_user() refuses a login or a nicename that empty() treats as empty, such as "0".
            if ( '0' === $username_lc || empty( $nicename ) ) {
                /* translators: %s: the username cell's value. */
                return sprintf( __( 'WordPress can\'t create the username "%s". Use at least one letter or a number other than 0, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username );
            }

            if ( mb_strlen( $username_lc ) > self::MAX_USERNAME_LENGTH ) {
                /* translators: 1: the username cell's value, 2: the longest username allowed, in characters. */
                return sprintf( __( 'The username "%1$s" is longer than %2$d characters. Shorten it, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username, self::MAX_USERNAME_LENGTH );
            }

            if ( in_array( $username_lc, $illegal_logins, true ) ) {
                /* translators: %s: the username cell's value. */
                return sprintf( __( 'The username "%s" isn\'t allowed on this site. Change it, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username );
            }

            if ( isset( $username_rows[ $username_lc ] ) ) {
                /* translators: 1: the username cell's value, 2: number of the earlier row with the same username. */
                return sprintf( __( 'The username "%1$s" is already on row %2$d. Change it, or leave the cell empty to create one from the email address.', 'woocommerce-wholesale-prices' ), $username, $username_rows[ $username_lc ] );
            }

            return '';
        }

        /**
         * One `invalid_rows` entry.
         *
         * @since 2.4.0
         * @access private
         *
         * @param int        $number Row number.
         * @param string|int $column Column key.
         * @param string     $reason What to change.
         * @param string     $status `failed` for an Invalid row, `skipped` for a Skipped one.
         * @return array{row:int,column:string,reason:string,status:string}
         */
        private static function invalid_entry( $number, $column, $reason, $status ) {
            return array(
                'row'    => $number,
                'column' => (string) $column,
                'reason' => $reason,
                'status' => $status,
            );
        }

        /**
         * Display name of a user's current role on this site, translated, or '' when they have none here.
         *
         * @since 2.4.0
         * @access private
         *
         * @param WP_User $user The user.
         * @return string
         */
        private static function get_role_name( WP_User $user ) {
            $role  = (string) current( array_values( (array) $user->roles ) );
            $names = wp_roles()->get_names();

            return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : '';
        }

        /**
         * Add the errors extensions report for a row (FR7.2).
         *
         * The built-in errors are passed in and always kept: an extension can add an error for another
         * column but can't remove or replace one.
         *
         * @since 2.4.0
         * @access private
         *
         * @param array $errors     Built-in errors, column key => message.
         * @param array $row        Column key => cell value.
         * @param int   $row_number 1-based data row number.
         * @return array<string,string> Column key => message.
         */
        private static function validate_row( $errors, $row, $row_number ) {
            /**
             * Filters a row's validation errors.
             *
             * Return errors as column key => message. The message should say what to change. A row with
             * any error is shown as invalid in the preview, isn't imported, and is listed in the
             * failed-rows file.
             *
             * @since 2.4.0
             *
             * @param array $errors     Column key => message. The built-in errors can't be removed.
             * @param array $row        Column key => cell value, as parsed.
             * @param int   $row_number 1-based data row number (the header isn't counted).
             */
            $filtered = apply_filters( WWP_Customer_Import_Hooks::VALIDATE_ROW, $errors, $row, $row_number );

            foreach ( is_array( $filtered ) ? $filtered : array() as $column => $message ) {
                $column  = sanitize_key( (string) $column );
                $message = is_scalar( $message ) ? sanitize_text_field( (string) $message ) : '';

                if ( '' !== $message && ! isset( $errors[ $column ] ) ) {
                    $errors[ $column ] = $message;
                }
            }

            return $errors;
        }

        /**
         * The lowercase login WordPress will save for a username cell, so the preview matches what the import creates.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string $username The username cell's value.
         * @return string Lowercase sanitized login, or an empty string when nothing usable is left.
         */
        private static function login_key( $username ) {
            /** This filter is documented in wp-includes/user.php */
            return strtolower( trim( (string) apply_filters( 'pre_user_login', sanitize_user( $username, true ) ) ) );
        }

        /**
         * Find users by email or username, case-insensitively, in chunked queries.
         *
         * @since 2.4.0
         * @access private
         *
         * @param string   $field  'user_email' or 'user_login'.
         * @param string[] $values Lowercase values to look up.
         * @return array<string,int> Lowercase value => ID of the first (oldest) user with it.
         */
        private static function find_user_ids( $field, $values ) {
            global $wpdb;

            if ( ! in_array( $field, array( 'user_email', 'user_login' ), true ) ) {
                return array();
            }

            $found = array();

            foreach ( array_chunk( array_values( $values ), self::LOOKUP_CHUNK_SIZE ) as $chunk ) {
                $placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );

                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $field is one of two allowlisted column names and $placeholders is a %s list built per chunk; every value is bound by prepare().
                $results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off preview lookup; caching it would risk a stale match.
                    $wpdb->prepare( "SELECT ID, {$field} AS value FROM {$wpdb->users} WHERE {$field} IN ( $placeholders ) ORDER BY ID", $chunk )
                );
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

                foreach ( (array) $results as $result ) {
                    $key = strtolower( $result->value );

                    if ( ! isset( $found[ $key ] ) ) {
                        $found[ $key ] = (int) $result->ID;
                    }
                }
            }

            return $found;
        }
    }
}
