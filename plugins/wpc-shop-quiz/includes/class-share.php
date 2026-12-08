<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Share' ) ) {
    class Wpcsq_Share {
        protected static $instance = null;

        public static function instance() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        /**
         * Check if the share feature is enabled.
         */
        public static function is_enabled() {
            return absint( Wpcsq_Helper::get_setting( 'share_page_id', 0 ) ) > 0;
        }

        function __construct() {
            // AJAX handlers
            add_action( 'wp_ajax_wpcsq_create_share', [ $this, 'ajax_create_share' ] );
            add_action( 'wp_ajax_nopriv_wpcsq_create_share', [ $this, 'ajax_create_share' ] );

            // Shortcode for share page
            add_shortcode( 'wpcsq_share', [ $this, 'shortcode_share' ] );

            // Rewrite rules for pretty share URLs
            add_action( 'init', [ $this, 'add_rewrite_rules' ] );
            add_filter( 'query_vars', [ $this, 'add_query_vars' ] );
        }

        /**
         * Create the shares database table.
         */
        public static function create_table() {
            global $wpdb;
            $charset_collate = $wpdb->get_charset_collate();
            $table           = esc_sql( Wpcsq_Helper::table( 'shares' ) );

            $sql = "CREATE TABLE IF NOT EXISTS $table (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				share_key varchar(6) NOT NULL,
				quiz_id bigint(20) NOT NULL DEFAULT 0,
				product_ids text NOT NULL,
				user_id bigint(20) NOT NULL DEFAULT 0,
				email varchar(255) NOT NULL DEFAULT '',
				ip_address varchar(50) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY idx_share_key (share_key)
			) $charset_collate;";

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta( $sql );

            // Fallback to manually add columns if dbDelta fails (which it often does for existing tables)
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table schema migration checks and alteration.
            $check_user_id = $wpdb->get_results( "SHOW COLUMNS FROM $table LIKE 'user_id'" );
            if ( empty( $check_user_id ) ) {
                $wpdb->query( "ALTER TABLE $table ADD COLUMN user_id bigint(20) NOT NULL DEFAULT 0 AFTER product_ids" );
            }

            $check_ip = $wpdb->get_results( "SHOW COLUMNS FROM $table LIKE 'ip_address'" );
            if ( empty( $check_ip ) ) {
                $wpdb->query( "ALTER TABLE $table ADD COLUMN ip_address varchar(50) NOT NULL DEFAULT '' AFTER user_id" );
            }

            $check_email = $wpdb->get_results( "SHOW COLUMNS FROM $table LIKE 'email'" );
            if ( empty( $check_email ) ) {
                $wpdb->query( "ALTER TABLE $table ADD COLUMN email varchar(255) NOT NULL DEFAULT '' AFTER user_id" );
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        /**
         * Generate a unique 6-character share key (uppercase letters + digits).
         */
        protected function generate_share_key() {
            global $wpdb;

            $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            $table = esc_sql( Wpcsq_Helper::table( 'shares' ) );

            do {
                $key = '';

                for ( $i = 0; $i < 6; $i ++ ) {
                    $key .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
                }

                // Ensure it is not purely numeric
                if ( is_numeric( $key ) ) {
                    continue;
                }

                // Ensure uniqueness
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table lookup to ensure unique share key with escaped table name.
                $exists = $wpdb->get_var(
                        $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE share_key = %s", $key )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            } while ( $exists );

            return $key;
        }

        /**
         * AJAX: Create a share link for quiz results.
         */
        function ajax_create_share() {
            check_ajax_referer( 'wpcsq_frontend', 'nonce' );

            if ( ! self::is_enabled() ) {
                wp_send_json_error( esc_html__( 'Share feature is not enabled.', 'wpc-shop-quiz' ) );
            }

            $product_ids = isset( $_POST['product_ids'] ) ? array_map( 'absint', wp_unslash( (array) $_POST['product_ids'] ) ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $quiz_id     = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );

            // Filter out invalid IDs
            $product_ids = array_filter( $product_ids );

            if ( empty( $product_ids ) ) {
                wp_send_json_error( esc_html__( 'No products to share.', 'wpc-shop-quiz' ) );
            }

            global $wpdb;
            $table = esc_sql( Wpcsq_Helper::table( 'shares' ) );

            $user_id    = get_current_user_id();
            $ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

            // Check if the same product set already has a share key for this user/ip
            $ids_string = implode( ',', $product_ids );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table operations for share links and session lookup.
            $existing   = $wpdb->get_var(
                    $wpdb->prepare(
                            "SELECT share_key FROM $table WHERE product_ids = %s AND quiz_id = %d AND user_id = %d AND ip_address = %s LIMIT 1",
                            $ids_string,
                            $quiz_id,
                            $user_id,
                            $ip_address
                    )
            );

            if ( $existing ) {
                $share_key = $existing;
            } else {
                $share_key = $this->generate_share_key();

                // Resolve email: from session's last completed quiz or logged-in user
                $share_email = '';
                if ( $user_id ) {
                    $user_obj    = get_userdata( $user_id );
                    $share_email = $user_obj ? $user_obj->user_email : '';
                } else {
                    // Look for email in the most recent session for this quiz
                    $session_table = esc_sql( Wpcsq_Helper::table( 'sessions' ) );
                    $session_key   = Wpcsq_Helper::get_session_key();
                    $share_email   = $wpdb->get_var( $wpdb->prepare(
                            "SELECT email FROM $session_table WHERE quiz_id = %d AND session_key = %s AND email != '' ORDER BY created_at DESC LIMIT 1",
                            $quiz_id,
                            $session_key
                    ) );
                }

                $wpdb->insert( $table, [
                        'share_key'   => $share_key,
                        'quiz_id'     => $quiz_id,
                        'product_ids' => $ids_string,
                        'user_id'     => $user_id,
                        'email'       => sanitize_email( $share_email ?? '' ),
                        'ip_address'  => $ip_address,
                        'created_at'  => current_time( 'mysql', true ),
                ], [ '%s', '%d', '%s', '%d', '%s', '%s', '%s' ] );
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            // Build the share URL
            $share_url = $this->get_share_url( $share_key );

            wp_send_json_success( [
                    'share_url' => $share_url,
                    'share_key' => $share_key,
            ] );
        }

        /**
         * Build the full share URL for a given key.
         */
        public function get_share_url( $share_key ) {
            $page_id = $this->get_share_page_id();

            if ( $page_id ) {
                $page_url = get_permalink( $page_id );

                // Use pretty URL: page_url/KEY
                if ( get_option( 'permalink_structure' ) ) {
                    return trailingslashit( $page_url ) . $share_key;
                }

                return add_query_arg( 'wpcsq_share_key', $share_key, $page_url );
            }

            // Fallback: home URL with query param
            return add_query_arg( 'wpcsq_share_key', $share_key, home_url( '/' ) );
        }

        /**
         * Get the share page ID from settings.
         */
        protected function get_share_page_id() {
            return absint( Wpcsq_Helper::get_setting( 'share_page_id', 0 ) );
        }

        /**
         * Add rewrite rules for pretty share URLs.
         */
        function add_rewrite_rules() {
            $page_id = $this->get_share_page_id();

            if ( ! $page_id ) {
                return;
            }

            $page_slug = get_post_field( 'post_name', $page_id );

            if ( ! $page_slug ) {
                return;
            }

            add_rewrite_rule(
                    '^' . preg_quote( $page_slug, '/' ) . '/([A-Z0-9]{6})/?$',
                    'index.php?pagename=' . $page_slug . '&wpcsq_share_key=$matches[1]',
                    'top'
            );
        }

        /**
         * Register custom query vars.
         */
        function add_query_vars( $vars ) {
            $vars[] = 'wpcsq_share_key';

            return $vars;
        }

        /**
         * Shortcode: [wpcsq_share]
         * Renders shared product results when accessed via share URL.
         */
        function shortcode_share( $atts ) {
            $share_key = get_query_var( 'wpcsq_share_key', '' );

            if ( empty( $share_key ) ) {
                // No share key in URL — show a message or nothing
                return '<div class="wpcsq-share-empty">' .
                       '<p>' . esc_html__( 'No shared results to display. Use a share link to view product recommendations.', 'wpc-shop-quiz' ) . '</p>' .
                       '</div>';
            }

            $share_key = sanitize_text_field( $share_key );

            // Validate key format: 6 uppercase alphanumeric characters
            if ( ! preg_match( '/^[A-Z0-9]{6}$/', $share_key ) ) {
                return '<div class="wpcsq-share-empty">' .
                       '<p>' . esc_html__( 'Invalid share link.', 'wpc-shop-quiz' ) . '</p>' .
                       '</div>';
            }

            global $wpdb;
            $table = esc_sql( Wpcsq_Helper::table( 'shares' ) );

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table query to fetch shared product recommendations with escaped table name.
            $row = $wpdb->get_row(
                    $wpdb->prepare( "SELECT * FROM $table WHERE share_key = %s LIMIT 1", $share_key )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            if ( ! $row ) {
                return '<div class="wpcsq-share-empty">' .
                       '<p>' . esc_html__( 'This share link has expired or does not exist.', 'wpc-shop-quiz' ) . '</p>' .
                       '</div>';
            }

            $product_ids = array_map( 'absint', explode( ',', $row->product_ids ) );
            $product_ids = array_filter( $product_ids );

            if ( empty( $product_ids ) ) {
                return '<div class="wpcsq-share-empty">' .
                       '<p>' . esc_html__( 'No products found for this share link.', 'wpc-shop-quiz' ) . '</p>' .
                       '</div>';
            }

            // Get quiz settings for result display (fallback to defaults)
            $settings = [
                    'result_layout'    => 'grid',
                    'result_heading'   => '',
                    'result_desc'      => '',
                    'show_add_to_cart' => 'yes',
                    'link_target'      => 'self',
                    'show_retake'      => 'no',
            ];

            if ( $row->quiz_id ) {
                $quiz = Wpcsq_Quiz::get_quiz( $row->quiz_id );

                if ( $quiz ) {
                    $settings = wp_parse_args( $quiz['settings'], $settings );
                }
            }

            ob_start();
            ?>
            <div class="wpcsq-quiz-wrapper wpcsq-share-results">
                <div class="wpcsq-results-container" style="display:block;">
                    <div class="wpcsq-results">
                        <div class="wpcsq-results-header">
                            <div class="wpcsq-results-icon">🔗</div>
                            <h2 class="wpcsq-results-heading">
                                <?php echo esc_html( ! empty( $settings['result_heading'] ) ? $settings['result_heading'] : __( 'Shared Product Recommendations', 'wpc-shop-quiz' ) ); ?>
                            </h2>
                            <p class="wpcsq-results-desc">
                                <?php echo esc_html( ! empty( $settings['result_desc'] ) ? $settings['result_desc'] : __( 'Check out these recommended products!', 'wpc-shop-quiz' ) ); ?>
                            </p>
                        </div>

                        <div class="wpcsq-results-products wpcsq-layout-<?php echo esc_attr( $settings['result_layout'] ); ?>">
                            <?php
                            foreach ( $product_ids as $product_id ) {
                                $product = wc_get_product( $product_id );

                                if ( ! $product ) {
                                    continue;
                                }

                                Wpcsq_Helper::get_template( 'content-product.php', [
                                        '_product' => $product,
                                        'quiz_id'  => $row->quiz_id,
                                        'settings' => $settings,
                                ] );
                            }
                            ?>
                        </div>

                        <div class="wpcsq-results-actions">
                            <?php if ( $row->quiz_id && isset( $quiz ) && $quiz && $quiz['status'] === 'publish' ) : ?>
                                <button type="button" class="wpcsq-btn wpcsq-btn-outline wpcsq-btn"
                                        data-id="<?php echo esc_attr( $row->quiz_id ); ?>"
                                        data-heading="<?php echo esc_attr( $quiz['title'] ); ?>">
                                    🔄 <?php esc_html_e( 'Retake Quiz', 'wpc-shop-quiz' ); ?>
                                </button>
                            <?php endif; ?>

                            <a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"
                               class="wpcsq-btn wpcsq-btn-text">
                                <?php esc_html_e( 'Continue Shopping', 'wpc-shop-quiz' ); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        /**
         * Flush rewrite rules when needed.
         */
        public static function flush_rules() {
            $instance = self::instance();
            $instance->add_rewrite_rules();
            flush_rewrite_rules();
        }
    }
}
