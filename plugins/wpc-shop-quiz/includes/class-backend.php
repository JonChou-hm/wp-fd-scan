<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Backend' ) ) {
    class Wpcsq_Backend {
        protected static $instance = null;

        public static function instance() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        function __construct() {
            add_action( 'admin_init', [ $this, 'register_settings' ] );
            add_action( 'admin_menu', [ $this, 'admin_menu' ] );
            add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
            add_filter( 'plugin_action_links', [ $this, 'action_links' ], 10, 2 );

            // AJAX handlers
            add_action( 'wp_ajax_wpcsq_save_quiz', [ $this, 'ajax_save_quiz' ] );
            add_action( 'wp_ajax_wpcsq_preview_quiz', [ $this, 'ajax_preview_quiz' ] );
            add_action( 'wp_ajax_wpcsq_preview_saved_quiz', [ $this, 'ajax_preview_saved_quiz' ] );
            add_action( 'wp_ajax_wpcsq_clear_cache', [ $this, 'ajax_clear_cache' ] );
            add_action( 'wp_ajax_wpcsq_export_quiz', [ $this, 'ajax_export_quiz' ] );
            add_action( 'wp_ajax_wpcsq_import_quiz', [ $this, 'ajax_import_quiz' ] );
        }

        function register_settings() {
            register_setting( 'wpcsq_settings', 'wpcsq_settings', [
                    'type'              => 'array',
                    'sanitize_callback' => [ Wpcsq_Helper::class, 'sanitize_array' ],
            ] );
        }

        function admin_menu() {
            add_submenu_page(
                    'wpclever',
                    esc_html__( 'WPC Shop Quiz', 'wpc-shop-quiz' ),
                    esc_html__( 'Smart Quiz', 'wpc-shop-quiz' ),
                    'manage_options',
                    'wpclever-wpcsq',
                    [ $this, 'admin_menu_content' ]
            );
        }

        function admin_enqueue_scripts( $hook ) {
            if ( strpos( $hook, 'wpclever-wpcsq' ) === false ) {
                return;
            }

            wp_enqueue_style( 'hint-css', WPCSQ_URI . 'assets/css/hint.min.css', [], '2.7' );
            wp_enqueue_style( 'wpcsq-backend', WPCSQ_URI . 'assets/css/backend.css', [
                    'woocommerce_admin_styles',
                    'hint-css'
            ], WPCSQ_VERSION );
            wp_enqueue_script( 'wpcsq-backend', WPCSQ_URI . 'assets/js/backend.js', [
                    'jquery',
                    'jquery-ui-sortable',
                    'selectWoo'
            ], WPCSQ_VERSION, true );
            wp_enqueue_style( 'select2' );
            wp_enqueue_media(); // For image uploads

            // Backend nonce for AJAX
            wp_localize_script( 'wpcsq-backend', 'wpcsq_admin', [
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'nonce'    => wp_create_nonce( 'wpcsq_admin' ),
            ] );

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'quizzes' ) );

            // Load frontend assets for quiz preview
            if ( in_array( $tab, [ 'edit', 'quizzes' ], true ) ) {
                wp_enqueue_style( 'wpcsq-frontend', WPCSQ_URI . 'assets/css/frontend.css', [], WPCSQ_VERSION );
                wp_enqueue_script( 'wpcsq-frontend', WPCSQ_URI . 'assets/js/frontend.js', [ 'jquery' ], WPCSQ_VERSION, true );

                wp_localize_script( 'wpcsq-frontend', 'wpcsq_vars', [
                        'ajax_url' => admin_url( 'admin-ajax.php' ),
                        'nonce'    => wp_create_nonce( 'wpcsq_frontend' ),
                        'i18n'     => [
                                'loading'      => esc_html__( 'Finding your perfect match...', 'wpc-shop-quiz' ),
                                'error'        => esc_html__( 'Something went wrong. Please try again.', 'wpc-shop-quiz' ),
                                'no_results'   => esc_html__( 'No products found matching your preferences.', 'wpc-shop-quiz' ),
                                'required'     => esc_html__( 'Please select an answer to continue.', 'wpc-shop-quiz' ),
                                'next'         => esc_html__( 'Next', 'wpc-shop-quiz' ),
                                'prev'         => esc_html__( 'Back', 'wpc-shop-quiz' ),
                                'submit'       => esc_html__( 'See My Results', 'wpc-shop-quiz' ),
                                'retake'       => esc_html__( 'Retake Quiz', 'wpc-shop-quiz' ),
                                'add_all'      => esc_html__( 'Add All to Cart', 'wpc-shop-quiz' ),
                                'share'        => esc_html__( 'Share Results', 'wpc-shop-quiz' ),
                                'share_copied' => esc_html__( 'Link copied!', 'wpc-shop-quiz' ),
                                'share_copy'   => esc_html__( 'Copy', 'wpc-shop-quiz' ),
                        ],
                ] );
            }

            // Get product taxonomies and terms
            $taxonomies = get_object_taxonomies( 'product', 'objects' );
            $tax_data   = [];
            foreach ( $taxonomies as $tax ) {
                $terms = get_terms( [
                        'taxonomy'   => $tax->name,
                        'hide_empty' => false,
                ] );

                $term_data = [];
                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                    foreach ( $terms as $term ) {
                        $term_data[] = [
                                'id'   => $term->slug,
                                'text' => $term->name,
                        ];
                    }
                }

                // Only add taxonomies that have terms
                if ( ! empty( $term_data ) ) {
                    $tax_data[ $tax->name ] = [
                            'label' => $tax->label,
                            'terms' => $term_data,
                    ];
                }
            }

            wp_localize_script( 'wpcsq-backend', 'wpcsq_admin', [
                    'ajax_url'              => admin_url( 'admin-ajax.php' ),
                    'nonce'                 => wp_create_nonce( 'wpcsq_admin' ),
                    'search_products_nonce' => wp_create_nonce( 'search-products' ),
                    'tax_data'              => $tax_data,
                    'i18n'                  => [
                            'saved' => esc_html__( 'Saved successfully!', 'wpc-shop-quiz' ),
                            'error' => esc_html__( 'Error saving. Please try again.', 'wpc-shop-quiz' ),
                    ]
            ] );
        }

        function admin_menu_content() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $active_tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'quizzes' ) );
            ?>
            <div class="wrap wpcsq-settings-wrap">
                <div class="wpcsq-settings-header">
                    <div class="wpcsq-settings-header-inner">
                        <div class="wpcsq-header-left">
                            <div class="wpcsq-logo">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                                     stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                                    <rect x="8" y="2" width="8" height="4" rx="1"/>
                                    <path d="m9 12 2 2 4-4"/>
                                    <line x1="9" y1="18" x2="15" y2="18"/>
                                </svg>
                            </div>
                            <div>
                                <h1>
                                    <?php echo esc_html__( 'WPC Shop Quiz', 'wpc-shop-quiz' ) . ' ' . esc_html( WPCSQ_VERSION ); ?>
                                </h1>
                                <p class="wpcsq-tagline">
                                    <?php esc_html_e( 'Guided selling quiz builder for WooCommerce.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </div>
                        </div>
                        <?php
                        $title_badge = __( 'Quizzes', 'wpc-shop-quiz' );
                        if ( $active_tab === 'shares' ) {
                            $title_badge = __( 'Shared Pages', 'wpc-shop-quiz' );
                        } elseif ( $active_tab === 'settings' ) {
                            $title_badge = __( 'Settings', 'wpc-shop-quiz' );
                        } elseif ( $active_tab === 'analytics' ) {
                            $title_badge = __( 'Analytics', 'wpc-shop-quiz' );
                        } elseif ( $active_tab === 'rest-api' ) {
                            $title_badge = __( 'REST API', 'wpc-shop-quiz' );
                        } elseif ( $active_tab === 'edit' ) {
                            $title_badge = __( 'Edit Quiz', 'wpc-shop-quiz' );
                        }
                        ?>
                        <div class="wpcsq-settings-status-badge">
                            <?php echo esc_html( $title_badge ); ?>
                        </div>
                    </div>
                </div>

                <div class="wpcsq-admin-nav">
                    <div class="wpcsq-nav-container">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes' ) ); ?>"
                           class="wpcsq-nav-item <?php echo $active_tab === 'quizzes' || $active_tab === 'edit' ? 'active' : ''; ?>">
                            <?php esc_html_e( 'Quizzes', 'wpc-shop-quiz' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=shares' ) ); ?>"
                           class="wpcsq-nav-item <?php echo $active_tab === 'shares' ? 'active' : ''; ?>">
                            <?php esc_html_e( 'Shared Pages', 'wpc-shop-quiz' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=settings' ) ); ?>"
                           class="wpcsq-nav-item <?php echo $active_tab === 'settings' ? 'active' : ''; ?>">
                            <?php esc_html_e( 'Settings', 'wpc-shop-quiz' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=analytics' ) ); ?>"
                           class="wpcsq-nav-item <?php echo $active_tab === 'analytics' ? 'active' : ''; ?>">
                            <?php esc_html_e( 'Analytics', 'wpc-shop-quiz' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=rest-api' ) ); ?>"
                           class="wpcsq-nav-item <?php echo $active_tab === 'rest-api' ? 'active' : ''; ?>">
                            <?php esc_html_e( 'REST API', 'wpc-shop-quiz' ); ?>
                        </a>
                    </div>
                </div>

                <?php if ( isset( $_GET['settings-updated'] ) && sanitize_text_field( wp_unslash( $_GET['settings-updated'] ?? '' ) ) ): // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e( 'Settings saved successfully.', 'wpc-shop-quiz' ); ?></p>
                    </div>
                <?php endif; ?>

                <div class="wpcsq-settings-page-content">
                    <?php
                    if ( $active_tab === 'quizzes' ) {
                        $this->render_quizzes_tab();
                    // phpcs:disable WordPress.Security.NonceVerification.Recommended
                    } elseif ( $active_tab === 'edit' && isset( $_GET['id'] ) ) {
                        $this->render_builder( absint( wp_unslash( $_GET['id'] ?? '' ) ) );
                    // phpcs:enable WordPress.Security.NonceVerification.Recommended
                    } elseif ( $active_tab === 'shares' ) {
                        $this->render_shares_tab();
                    } elseif ( $active_tab === 'settings' ) {
                        $this->render_settings_tab();
                    } elseif ( $active_tab === 'analytics' ) {
                        $this->render_analytics_tab();
                    } elseif ( $active_tab === 'rest-api' ) {
                        $this->render_rest_api_tab();
                    }
                    ?>
                </div>
            </div>
            <?php
        }

        protected function render_quizzes_tab() {
            // Handle actions
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            if ( isset( $_GET['action'] ) ) {
                $action = sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) );
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

                if ( $action === 'new' ) {
                    // Show template picker
                    $this->render_template_picker();

                    return;
                }

                check_admin_referer( 'wpcsq_quiz_action' );

                if ( $action === 'new_blank' ) {
                    $new_id = Wpcsq_Quiz::create_quiz();
                    if ( ! is_wp_error( $new_id ) ) {
                        wp_safe_redirect( admin_url( 'admin.php?page=wpclever-wpcsq&tab=edit&id=' . $new_id ) );
                        exit;
                    }
                } elseif ( $action === 'use_template' && isset( $_GET['template'] ) ) {
                    $slug   = sanitize_text_field( wp_unslash( $_GET['template'] ?? '' ) );
                    $new_id = Wpcsq_Quiz::create_from_template( $slug );
                    if ( $new_id && ! is_wp_error( $new_id ) ) {
                        wp_safe_redirect( admin_url( 'admin.php?page=wpclever-wpcsq&tab=edit&id=' . $new_id ) );
                        exit;
                    }
                    // Fallback: invalid template → show picker again
                    $this->render_template_picker();

                    return;
                } elseif ( $action === 'duplicate' && isset( $_GET['id'] ) ) {
                    Wpcsq_Quiz::duplicate_quiz( absint( wp_unslash( $_GET['id'] ?? '' ) ) );
                    wp_safe_redirect( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes' ) );
                    exit;
                } elseif ( $action === 'delete' && isset( $_GET['id'] ) ) {
                    wp_trash_post( absint( wp_unslash( $_GET['id'] ?? '' ) ) );
                    wp_safe_redirect( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes' ) );
                    exit;
                } elseif ( $action === 'export_emails' && isset( $_GET['id'] ) ) {
                    $this->export_emails_csv( absint( wp_unslash( $_GET['id'] ?? '' ) ) );
                    exit;
                }
            }

            $quizzes = Wpcsq_Quiz::get_all_quizzes();
            ?>
            <div class="wpcsq-card">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
                    <div>
                        <h2 class="wpcsq-card-title"><?php esc_html_e( 'Your Quizzes', 'wpc-shop-quiz' ); ?></h2>
                        <p class="wpcsq-card-desc" style="margin:0;">
                            <?php esc_html_e( 'Create and manage your quizzes.', 'wpc-shop-quiz' ); ?>
                        </p>
                    </div>
                    <div class="wpcsq-quiz-actions-bar">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes&action=new' ) ); ?>"
                           class="wpcsq-btn-admin primary">
                            + <?php esc_html_e( 'Create New Quiz', 'wpc-shop-quiz' ); ?>
                        </a>
                        <button type="button" id="wpcsq-import-quiz" class="wpcsq-btn-admin">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" x2="12" y1="3" y2="15"/>
                            </svg>
                            <?php esc_html_e( 'Import Quiz', 'wpc-shop-quiz' ); ?>
                        </button>
                        <input type="file" id="wpcsq-import-file" accept=".json" style="display:none;">
                    </div>
                </div>

                <table class="wpcsq-table wpcsq-quiz-list">
                    <thead>
                    <tr>
                        <th><?php esc_html_e( 'Quiz Name', 'wpc-shop-quiz' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'wpc-shop-quiz' ); ?></th>
                        <th><?php esc_html_e( 'Stats (Last 30d)', 'wpc-shop-quiz' ); ?></th>
                        <th style="text-align:right"><?php esc_html_e( 'Actions', 'wpc-shop-quiz' ); ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ( empty( $quizzes ) ): ?>
                        <tr>
                            <td colspan="4" style="text-align:center; padding:30px;">
                                <p><?php esc_html_e( 'No quizzes found. Create your first quiz!', 'wpc-shop-quiz' ); ?></p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ( $quizzes as $post ):
                            $stats = Wpcsq_Analytics::get_summary( $post->ID );
                            ?>
                            <tr>
                                <td class="wpcsq-quiz-title">
                                    <div style="font-weight: 600; color: #111827; margin-bottom: 6px;">
                                        <?php echo esc_html( $post->post_title ); ?>
                                    </div>
                                    <span class="wpcsq-shortcode-field">[wpcsq_quiz id="<?php echo esc_attr( $post->ID ); ?>"]</span>
                                </td>
                                <td>
                                    <?php if ( $post->post_status === 'publish' ): ?>
                                        <span
                                                class="wpcsq-status-badge wpcsq-status-publish"><?php esc_html_e( 'Published', 'wpc-shop-quiz' ); ?></span>
                                    <?php else: ?>
                                        <span
                                                class="wpcsq-status-badge wpcsq-status-draft"><?php esc_html_e( 'Draft', 'wpc-shop-quiz' ); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-size:12px; color:#6b7280; line-height: 1.6;">
                                        <div><strong
                                                    style="color:#111827;"><?php echo esc_html( number_format_i18n( $stats['starts'] ) ); ?></strong>
                                            <?php esc_html_e( 'views', 'wpc-shop-quiz' ); ?></div>
                                        <div><strong
                                                    style="color:#111827;"><?php echo esc_html( number_format_i18n( $stats['completions'] ) ); ?></strong>
                                            <?php esc_html_e( 'completions', 'wpc-shop-quiz' ); ?></div>
                                        <?php if ( class_exists( 'Wpcsq_Share' ) && Wpcsq_Share::is_enabled() ): ?>
                                            <div><strong
                                                        style="color:#111827;"><?php echo esc_html( number_format_i18n( $stats['shares'] ) ); ?></strong>
                                                <?php esc_html_e( 'shares', 'wpc-shop-quiz' ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="wpcsq-quiz-actions" style="text-align:right">
                                    <a href="#" class="wpcsq-action-icon hint--top hint--bounce wpcsq-list-preview"
                                       data-quiz-id="<?php echo esc_attr( $post->ID ); ?>"
                                       aria-label="<?php esc_attr_e( 'Preview', 'wpc-shop-quiz' ); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                    </a>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=edit&id=' . $post->ID ) ); ?>"
                                       class="wpcsq-action-icon hint--top hint--bounce"
                                       aria-label="<?php esc_attr_e( 'Edit', 'wpc-shop-quiz' ); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
                                            <path d="m15 5 4 4"/>
                                        </svg>
                                    </a>
                                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes&action=duplicate&id=' . $post->ID ), 'wpcsq_quiz_action' ) ); ?>"
                                       class="wpcsq-action-icon hint--top hint--bounce"
                                       aria-label="<?php esc_attr_e( 'Duplicate', 'wpc-shop-quiz' ); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <rect width="14" height="14" x="8" y="8" rx="2"/>
                                            <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>
                                        </svg>
                                    </a>
                                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes&action=export_emails&id=' . $post->ID ), 'wpcsq_quiz_action' ) ); ?>"
                                       class="wpcsq-action-icon hint--top hint--bounce"
                                       aria-label="<?php esc_attr_e( 'Export Emails', 'wpc-shop-quiz' ); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                            <polyline points="22,6 12,13 2,6"/>
                                        </svg>
                                    </a>
                                    <a href="#" class="wpcsq-action-icon hint--top hint--bounce wpcsq-export-quiz"
                                       data-id="<?php echo esc_attr( $post->ID ); ?>"
                                       aria-label="<?php esc_attr_e( 'Export', 'wpc-shop-quiz' ); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                            <polyline points="7 10 12 15 17 10"/>
                                            <line x1="12" x2="12" y1="15" y2="3"/>
                                        </svg>
                                    </a>
                                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes&action=delete&id=' . $post->ID ), 'wpcsq_quiz_action' ) ); ?>"
                                       class="wpcsq-action-icon wpcsq-action-delete hint--top hint--bounce"
                                       aria-label="<?php esc_attr_e( 'Delete', 'wpc-shop-quiz' ); ?>"
                                       onclick="return confirm('<?php esc_attr_e( 'Are you sure?', 'wpc-shop-quiz' ); ?>');">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                             stroke-linejoin="round">
                                            <path d="M3 6h18"/>
                                            <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>
                                            <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
                                            <line x1="10" x2="10" y1="11" y2="17"/>
                                            <line x1="14" x2="14" y1="11" y2="17"/>
                                        </svg>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Preview Modal (reused on quiz list) -->
            <div class="wpcsq-preview-overlay" id="wpcsq-preview-overlay" style="display:none;">
                <div class="wpcsq-preview-modal">
                    <div class="wpcsq-preview-header">
                        <div class="wpcsq-preview-header-left">
							<span class="wpcsq-preview-icon" style="display:flex;"><svg width="20" height="20"
                                                                                        viewBox="0 0 24 24"
                                                                                        fill="none"
                                                                                        stroke="currentColor"
                                                                                        stroke-width="2"
                                                                                        stroke-linecap="round"
                                                                                        stroke-linejoin="round">
									<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
									<circle cx="12" cy="12" r="3"/>
								</svg></span>
                            <h3 class="wpcsq-preview-title"><?php esc_html_e( 'Quiz Preview', 'wpc-shop-quiz' ); ?></h3>
                            <span class="wpcsq-preview-badge"><?php esc_html_e( 'Live Preview', 'wpc-shop-quiz' ); ?></span>
                        </div>
                        <div class="wpcsq-preview-header-right">
                            <div class="wpcsq-preview-device-switcher">
                                <button type="button" class="wpcsq-preview-device hint--bottom hint--bounce active"
                                        data-device="desktop"
                                        aria-label="<?php esc_attr_e( 'Desktop', 'wpc-shop-quiz' ); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="2" y="3" width="20" height="14" rx="2"/>
                                        <line x1="8" x2="16" y1="21" y2="21"/>
                                        <line x1="12" x2="12" y1="17" y2="21"/>
                                    </svg>
                                </button>
                                <button type="button" class="wpcsq-preview-device hint--bottom hint--bounce"
                                        data-device="tablet"
                                        aria-label="<?php esc_attr_e( 'Tablet', 'wpc-shop-quiz' ); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="4" y="2" width="16" height="20" rx="2"/>
                                        <line x1="12" x2="12.01" y1="18" y2="18"/>
                                    </svg>
                                </button>
                                <button type="button" class="wpcsq-preview-device hint--bottom hint--bounce"
                                        data-device="mobile"
                                        aria-label="<?php esc_attr_e( 'Mobile', 'wpc-shop-quiz' ); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="5" y="2" width="14" height="20" rx="2"/>
                                        <line x1="12" x2="12.01" y1="18" y2="18"/>
                                    </svg>
                                </button>
                            </div>
                            <button type="button" class="wpcsq-preview-close">&times;</button>
                        </div>
                    </div>
                    <div class="wpcsq-preview-body" id="wpcsq-preview-body">
                        <div class="wpcsq-preview-frame" id="wpcsq-preview-frame"></div>
                    </div>
                    <div class="wpcsq-preview-footer">
						<span class="wpcsq-preview-notice">
							⚡
							<?php esc_html_e( 'This is a preview of your saved quiz. Submit quiz will not record analytics.', 'wpc-shop-quiz' ); ?>
						</span>
                    </div>
                </div>
            </div>
            <?php
        }

        private function export_emails_csv( $quiz_id ) {
            if ( ! current_user_can( 'manage_options' ) ) {
                return;
            }

            global $wpdb;
            $table = Wpcsq_Helper::table( 'sessions' );
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT quiz_id, email, result_ids, created_at FROM $table WHERE quiz_id = %d AND email != '' ORDER BY created_at DESC",
                $quiz_id
            ) );

            $quiz_name = get_the_title( $quiz_id );
            $filename = 'quiz-' . $quiz_id . '-emails-' . gmdate( 'Y-m-d' ) . '.csv';

            // Clean output buffer before sending headers
            if ( ob_get_level() ) {
                ob_end_clean();
            }

            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
            header( 'Pragma: no-cache' );
            header( 'Expires: 0' );

            $output = fopen( 'php://output', 'w' );
            
            // Add BOM for Excel UTF-8 compatibility
            fputs( $output, $bom = ( chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) ) );
            
            fputcsv( $output, [ 'Quiz ID', 'Quiz Name', 'Email', 'Product IDs', 'Created At' ] );

            foreach ( $results as $row ) {
                $product_ids = '';
                if ( ! empty( $row->result_ids ) ) {
                    $decoded = json_decode( $row->result_ids, true );
                    if ( is_array( $decoded ) ) {
                        $product_ids = implode( ', ', $decoded );
                    }
                }
                
                fputcsv( $output, [ 
                    $row->quiz_id, 
                    $quiz_name, 
                    $row->email, 
                    $product_ids, 
                    $row->created_at 
                ] );
            }

            fclose( $output );
            exit;
        }

        protected function render_builder( $quiz_id ) {
            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz ) {
                echo '<div class="error"><p>' . esc_html__( 'Quiz not found.', 'wpc-shop-quiz' ) . '</p></div>';

                return;
            }

            // Extract for template use
            $steps    = $quiz['steps'];
            $settings = $quiz['settings'];
            $rules    = $quiz['result_rules'];
            ?>
            <div class="wpcsq-builder-wrap" data-quiz-id="<?php echo esc_attr( $quiz_id ); ?>">
                <div class="wpcsq-builder-header">
                    <input type="text" id="wpcsq-quiz-title" value="<?php echo esc_attr( $quiz['title'] ); ?>"
                           placeholder="<?php esc_attr_e( 'Quiz Title', 'wpc-shop-quiz' ); ?>">
                    <div style="display:flex; gap:10px;">
                        <select id="wpcsq-quiz-status" style="height:38px;">
                            <option value="draft" <?php selected( $quiz['status'], 'draft' ); ?>>
                                <?php esc_html_e( 'Draft', 'wpc-shop-quiz' ); ?>
                            </option>
                            <option value="publish" <?php selected( $quiz['status'], 'publish' ); ?>>
                                <?php esc_html_e( 'Published', 'wpc-shop-quiz' ); ?>
                            </option>
                        </select>
                        <button type="button" id="wpcsq-preview-quiz" class="wpcsq-btn-admin secondary"
                                style="display:flex;align-items:center;gap:6px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="2"
                                 stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <?php esc_html_e( 'Preview', 'wpc-shop-quiz' ); ?>
                        </button>
                        <button type="button" id="wpcsq-save-quiz-top"
                                class="wpcsq-btn-admin primary"><?php esc_html_e( 'Save Quiz', 'wpc-shop-quiz' ); ?></button>
                    </div>
                </div>

                <div class="wpcsq-settings-tabs">
                    <button type="button" class="wpcsq-settings-tab active"
                            data-tab="steps"><?php esc_html_e( 'Questions & Logic', 'wpc-shop-quiz' ); ?></button>
                    <button type="button" class="wpcsq-settings-tab"
                            data-tab="results"><?php esc_html_e( 'Result Rules', 'wpc-shop-quiz' ); ?></button>
                    <button type="button" class="wpcsq-settings-tab"
                            data-tab="design"><?php esc_html_e( 'Design & Settings', 'wpc-shop-quiz' ); ?></button>
                </div>

                <!-- TAB: STEPS -->
                <div class="wpcsq-settings-tab-content active" data-tab="steps">
                    <div class="wpcsq-card wpcsq-welcome-card">
                        <label class="wpcsq-welcome-toggle">
                            <input type="checkbox" id="wpcsq-welcome-enabled"
                                    <?php checked( $settings['welcome_enabled'] ?? 'no', 'yes' ); ?> />
                            <?php esc_html_e( 'Enable Welcome Screen', 'wpc-shop-quiz' ); ?>
                        </label>
                        <div class="wpcsq-welcome-fields"
                             style="<?php echo ( $settings['welcome_enabled'] ?? 'no' ) === 'yes' ? '' : 'display:none;'; ?>">
                            <table class="wpcsq-form-table">
                                <tr>
                                    <th scope="row"><?php esc_html_e( 'Heading', 'wpc-shop-quiz' ); ?></th>
                                    <td>
                                        <input type="text" id="wpcsq-welcome-heading"
                                               value="<?php echo esc_attr( $settings['welcome_heading'] ?? '' ); ?>"
                                               placeholder="<?php esc_attr_e( 'Find Your Perfect Product', 'wpc-shop-quiz' ); ?>"
                                               style="width:100%;"/>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e( 'Description', 'wpc-shop-quiz' ); ?></th>
                                    <td>
									<textarea id="wpcsq-welcome-desc" rows="3"
                                              placeholder="<?php esc_attr_e( 'Answer a few quick questions and we\'ll recommend the best products for you.', 'wpc-shop-quiz' ); ?>"
                                              style="width:100%;"><?php echo esc_textarea( $settings['welcome_desc'] ?? '' ); ?></textarea>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?php esc_html_e( 'Start Button Text', 'wpc-shop-quiz' ); ?></th>
                                    <td>
                                        <input type="text" id="wpcsq-welcome-btn"
                                               value="<?php echo esc_attr( $settings['welcome_btn'] ?? '' ); ?>"
                                               placeholder="<?php esc_attr_e( 'Start Quiz', 'wpc-shop-quiz' ); ?>"/>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <div class="wpcsq-steps-list">
                        <!-- Initial steps JSON data block -->
                        <script type="application/json" id="wpcsq-initial-steps">
                            <?php echo wp_json_encode( $steps ); ?>
                        </script>
                    </div>
                    <button type="button" class="wpcsq-add-step">+
                        <?php esc_html_e( 'Add New Question', 'wpc-shop-quiz' ); ?></button>
                </div>

                <!-- TAB: RESULT RULES -->
                <div class="wpcsq-settings-tab-content" data-tab="results">
                    <div class="wpcsq-card">
                        <h2 class="wpcsq-card-title"><?php esc_html_e( 'Result Mapping Rules', 'wpc-shop-quiz' ); ?></h2>
                        <p class="wpcsq-card-desc">
                            <?php esc_html_e( 'How should answers determine the recommended products?', 'wpc-shop-quiz' ); ?>
                        </p>

                        <table class="wpcsq-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Mapping Mode', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-rule-mode">
                                        <option value="weighted" <?php selected( $rules['mode'], 'weighted' ); ?>>
                                            <?php esc_html_e( 'Weighted Scoring (Recommended)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="direct" <?php selected( $rules['mode'], 'direct' ); ?>>
                                            <?php esc_html_e( 'Direct Mapping (Exact Match)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Weighted scoring ranks products based on scores assigned to answers. Direct mapping requires exact answer combinations.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                        <hr style="border:0; border-top:1px solid #e5e7eb; margin:20px 0;">

                        <div id="wpcsq-direct-rules-ui"
                             style="display: <?php echo $rules['mode'] === 'direct' ? 'block' : 'none'; ?>">
                            <h3 style="margin-top:0;"><?php esc_html_e( 'Direct Mapping Rules', 'wpc-shop-quiz' ); ?></h3>
                            <p class="description" style="margin-bottom:16px;">
                                <?php esc_html_e( 'If a user selects the specified combination of answers, recommend these exact products. If multiple rules are satisfied, all their recommended products will be merged and deduplicated.', 'wpc-shop-quiz' ); ?>
                            </p>

                            <div class="wpcsq-rules-list">
                                <!-- Initial direct rules JSON data block -->
                                <?php
                                $direct_rules = $rules['direct_rules'] ?? [];
                                foreach ( $direct_rules as &$rule ) {
                                    $rule['products_info'] = [];
                                    if ( ! empty( $rule['products'] ) ) {
                                        foreach ( $rule['products'] as $pid ) {
                                            $prod = wc_get_product( $pid );
                                            if ( $prod ) {
                                                $rule['products_info'][] = [
                                                        'id'   => $pid,
                                                        'text' => wp_strip_all_tags( $prod->get_formatted_name() )
                                                ];
                                            }
                                        }
                                    }
                                }
                                ?>
                                <script type="application/json" id="wpcsq-initial-rules">
                                    <?php echo wp_json_encode( $direct_rules ); ?>
                                </script>
                            </div>

                            <button type="button" class="wpcsq-add-rule wpcsq-btn-admin secondary"
                                    style="margin-top:16px; width:100%; border:2px dashed #d1d5db; background:none;">
                                + <?php esc_html_e( 'Add Mapping Rule', 'wpc-shop-quiz' ); ?>
                            </button>
                        </div>

                        <div id="wpcsq-weighted-rules-ui"
                             style="display: <?php echo $rules['mode'] !== 'direct' ? 'block' : 'none'; ?>">
                            <div
                                    style="background:#fef3c7; border:1px solid #f59e0b; padding:12px 16px; border-radius:8px; color:#92400e;">
                                <strong style="display:block; margin-bottom:4px;">💡
                                    <?php esc_html_e( 'How Weighted Scoring Works', 'wpc-shop-quiz' ); ?></strong>
                                <?php esc_html_e( 'To define how products are recommended, go to the "Questions & Logic" tab, expand your answers, and assign points by clicking "+ Add Score".', 'wpc-shop-quiz' ); ?>
                                <br><br>
                                <strong><?php esc_html_e( 'Example:', 'wpc-shop-quiz' ); ?></strong>
                                <?php esc_html_e( 'If an answer implies a preference for a Blue, Large item:', 'wpc-shop-quiz' ); ?>
                                <br>
                                <span style="display:inline-block; margin-left:10px;">•
									<?php esc_html_e( 'Assign +100 to pa_color:blue (All blue products get 100 points)', 'wpc-shop-quiz' ); ?></span><br>
                                <span style="display:inline-block; margin-left:10px;">•
									<?php esc_html_e( 'Assign +50 to pa_size:large (All large products get 50 points)', 'wpc-shop-quiz' ); ?></span><br>
                                <?php esc_html_e( 'Products that are BOTH Blue and Large will accumulate 150 points and appear at the top of the results!', 'wpc-shop-quiz' ); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB: SETTINGS & DESIGN -->
                <div class="wpcsq-settings-tab-content" data-tab="design">
                    <div class="wpcsq-card">
                        <h2 class="wpcsq-card-title"><?php esc_html_e( 'Quiz Settings', 'wpc-shop-quiz' ); ?></h2>
                        <table class="wpcsq-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Results Layout', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-result-layout">
                                        <option value="grid" <?php selected( $settings['result_layout'], 'grid' ); ?>>
                                            <?php esc_html_e( 'Grid', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="list" <?php selected( $settings['result_layout'], 'list' ); ?>>
                                            <?php esc_html_e( 'List', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Max Results', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <input type="number" id="wpcsq-set-max-results"
                                           value="<?php echo esc_attr( $settings['max_results'] ); ?>" min="1" max="20">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Allowed Roles', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <?php
                                    $allowed      = isset( $settings['allowed_roles'] ) && is_array( $settings['allowed_roles'] ) ? $settings['allowed_roles'] : [ 'all' ];
                                    $role_options = [
                                            'all'   => esc_html__( 'All (Everyone)', 'wpc-shop-quiz' ),
                                            'users' => esc_html__( 'Users (Logged in)', 'wpc-shop-quiz' ),
                                            'guest' => esc_html__( 'Guest (Not logged in)', 'wpc-shop-quiz' ),
                                    ];

                                    // Add all registered WordPress roles
                                    $wp_roles = wp_roles()->roles;
                                    foreach ( $wp_roles as $role_slug => $role_data ) {
                                        $role_options[ $role_slug ] = translate_user_role( $role_data['name'] );
                                    }
                                    ?>
                                    <select id="wpcsq-set-allowed-roles" class="wpcsq-selectwoo" multiple="multiple"
                                            data-placeholder="Select roles..." style="width:100%;">
                                        <?php foreach ( $role_options as $val => $label ): ?>
                                            <option value="<?php echo esc_attr( $val ); ?>" <?php echo in_array( $val, $allowed, true ) ? 'selected' : ''; ?>>
                                                <?php echo esc_html( $label ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Select which user roles can view this quiz. Choose "All" for everyone.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Add to Cart Button', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-add-to-cart">
                                        <option value="yes" <?php selected( $settings['show_add_to_cart'] ?? 'yes', 'yes' ); ?>>
                                            <?php esc_html_e( 'Show', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="no" <?php selected( $settings['show_add_to_cart'] ?? 'yes', 'no' ); ?>>
                                            <?php esc_html_e( 'Hide', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Show Add to Cart button on each product in results.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Product Link Target', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-link-target">
                                        <option value="self" <?php selected( $settings['link_target'] ?? 'self', 'self' ); ?>>
                                            <?php esc_html_e( 'Same tab', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="blank" <?php selected( $settings['link_target'] ?? 'self', 'blank' ); ?>>
                                            <?php esc_html_e( 'New tab', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <?php if ( function_exists( 'woosq_init' ) ): ?>
                                            <option value="quick_view" <?php selected( $settings['link_target'] ?? 'self', 'quick_view' ); ?>><?php esc_html_e( 'Quick View Popup', 'wpc-shop-quiz' ); ?></option>
                                        <?php endif; ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Choose how product links open in the results.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Exclude Out of Stock', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-exclude-oos">
                                        <option value="yes" <?php selected( $settings['exclude_oos'] ?? 'yes', 'yes' ); ?>>
                                            <?php esc_html_e( 'Yes', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="no" <?php selected( $settings['exclude_oos'] ?? 'yes', 'no' ); ?>>
                                            <?php esc_html_e( 'No', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Hide out of stock products from quiz results.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Exclude Product Types', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <?php
                                    $excluded_types = isset( $settings['exclude_types'] ) && is_array( $settings['exclude_types'] ) ? $settings['exclude_types'] : [];
                                    $product_types  = wc_get_product_types();
                                    ?>
                                    <select id="wpcsq-set-exclude-types" class="wpcsq-selectwoo" multiple="multiple"
                                            data-placeholder="Select product types..." style="width:100%;">
                                        <?php foreach ( $product_types as $type_slug => $type_label ): ?>
                                            <option value="<?php echo esc_attr( $type_slug ); ?>" <?php echo in_array( $type_slug, $excluded_types, true ) ? 'selected' : ''; ?>>
                                                <?php echo esc_html( $type_label ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Products of selected types will be excluded from quiz results.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Show Results Filter', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-show-filter">
                                        <option value="no" <?php selected( $settings['show_filter'] ?? 'no', 'no' ); ?>>
                                            <?php esc_html_e( 'Hide', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="yes" <?php selected( $settings['show_filter'] ?? 'no', 'yes' ); ?>>
                                            <?php esc_html_e( 'Show', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Show a sort dropdown in quiz results when there are multiple products.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Results Heading', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <input type="text" id="wpcsq-set-heading"
                                           value="<?php echo esc_attr( $settings['result_heading'] ); ?>"
                                           style="width:100%;">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Results Description', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <input type="text" id="wpcsq-set-desc"
                                           value="<?php echo esc_attr( $settings['result_desc'] ); ?>"
                                           style="width:100%;">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Quiz Theme', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-quiz-theme">
                                        <option value="default" <?php selected( $settings['quiz_theme'] ?? 'default', 'default' ); ?>>
                                            <?php esc_html_e( 'Indigo (Default)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="emerald" <?php selected( $settings['quiz_theme'] ?? 'default', 'emerald' ); ?>>
                                            <?php esc_html_e( 'Emerald', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="rose" <?php selected( $settings['quiz_theme'] ?? 'default', 'rose' ); ?>>
                                            <?php esc_html_e( 'Rose', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="amber" <?php selected( $settings['quiz_theme'] ?? 'default', 'amber' ); ?>>
                                            <?php esc_html_e( 'Amber', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="cyan" <?php selected( $settings['quiz_theme'] ?? 'default', 'cyan' ); ?>>
                                            <?php esc_html_e( 'Cyan', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="slate" <?php selected( $settings['quiz_theme'] ?? 'default', 'slate' ); ?>>
                                            <?php esc_html_e( 'Slate (Dark)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="custom" <?php selected( $settings['quiz_theme'] ?? 'default', 'custom' ); ?>>
                                            <?php esc_html_e( 'Custom Color', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                </td>
                            </tr>
                            <tr class="wpcsq-custom-color-row"
                                style="<?php echo ( $settings['quiz_theme'] ?? 'default' ) === 'custom' ? '' : 'display:none;'; ?>">
                                <th scope="row"><?php esc_html_e( 'Primary Color', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <input type="color" id="wpcsq-set-quiz-primary"
                                           value="<?php echo esc_attr( $settings['quiz_primary'] ?? '#6366f1' ); ?>">
                                    <code id="wpcsq-primary-hex"><?php echo esc_html( $settings['quiz_primary'] ?? '#6366f1' ); ?></code>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Step Transition', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-quiz-transition">
                                        <option value="slide" <?php selected( $settings['quiz_transition'] ?? 'slide', 'slide' ); ?>>
                                            <?php esc_html_e( 'Slide', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="fade" <?php selected( $settings['quiz_transition'] ?? 'slide', 'fade' ); ?>>
                                            <?php esc_html_e( 'Fade', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="none" <?php selected( $settings['quiz_transition'] ?? 'slide', 'none' ); ?>>
                                            <?php esc_html_e( 'None', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Progress Format', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-progress-format">
                                        <option value="percent" <?php selected( $settings['progress_format'], 'percent' ); ?>>
                                            <?php esc_html_e( 'Percentage (e.g. 60%)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="step" <?php selected( $settings['progress_format'], 'step' ); ?>>
                                            <?php esc_html_e( 'Step count (e.g. 3/5)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Email Gate', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-email-gate">
                                        <option value="no" <?php selected( $settings['email_gate'] ?? 'no', 'no' ); ?>>
                                            <?php esc_html_e( 'Disabled', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="yes" <?php selected( $settings['email_gate'] ?? 'no', 'yes' ); ?>>
                                            <?php esc_html_e( 'Enabled', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Require email before showing results. Only applies to guest (non-logged-in) users — logged-in users will skip the email form automatically.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Auto Generate Coupon', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-coupon-enabled">
                                        <option value="no" <?php selected( $settings['coupon_enabled'] ?? 'no', 'no' ); ?>>
                                            <?php esc_html_e( 'Disabled', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="yes" <?php selected( $settings['coupon_enabled'] ?? 'no', 'yes' ); ?>>
                                            <?php esc_html_e( 'Enabled', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Automatically generate a unique WooCommerce coupon when user completes the quiz.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr class="wpcsq-coupon-detail"
                                style="<?php echo ( $settings['coupon_enabled'] ?? 'no' ) === 'yes' ? '' : 'display:none;'; ?>">
                                <th scope="row"><?php esc_html_e( 'Discount Type', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <select id="wpcsq-set-coupon-type">
                                        <option value="percent" <?php selected( $settings['coupon_type'] ?? 'percent', 'percent' ); ?>>
                                            <?php esc_html_e( 'Percentage (%)', 'wpc-shop-quiz' ); ?>
                                        </option>
                                        <option value="fixed_cart" <?php selected( $settings['coupon_type'] ?? 'percent', 'fixed_cart' ); ?>>
                                            <?php esc_html_e( 'Fixed Cart Discount', 'wpc-shop-quiz' ); ?>
                                        </option>
                                    </select>
                                </td>
                            </tr>
                            <tr class="wpcsq-coupon-detail"
                                style="<?php echo ( $settings['coupon_enabled'] ?? 'no' ) === 'yes' ? '' : 'display:none;'; ?>">
                                <th scope="row"><?php esc_html_e( 'Discount Value', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <input type="number" id="wpcsq-set-coupon-value" step="any" min="0"
                                           value="<?php echo esc_attr( $settings['coupon_value'] ?? '' ); ?>"
                                           placeholder="10">
                                    <p class="description">
                                        <?php esc_html_e( 'Enter the discount amount. e.g. 10 for 10% or $10.', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr class="wpcsq-coupon-detail"
                                style="<?php echo ( $settings['coupon_enabled'] ?? 'no' ) === 'yes' ? '' : 'display:none;'; ?>">
                                <th scope="row"><?php esc_html_e( 'Coupon Prefix', 'wpc-shop-quiz' ); ?></th>
                                <td>
                                    <input type="text" id="wpcsq-set-coupon-prefix"
                                           value="<?php echo esc_attr( $settings['coupon_prefix'] ?? 'QUIZ' ); ?>"
                                           placeholder="QUIZ" style="text-transform:uppercase;">
                                    <p class="description">
                                        <?php esc_html_e( 'Generated coupon code will be PREFIX-XXXXXX. e.g. QUIZ-A3B7K9', 'wpc-shop-quiz' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="wpcsq-save-bar">
                    <button type="button" id="wpcsq-save-quiz-bottom" class="wpcsq-btn-admin primary"
                            style="font-size:15px; padding:10px 24px;">
                        <?php esc_html_e( 'Save Quiz', 'wpc-shop-quiz' ); ?>
                    </button>
                    <span id="wpcsq-save-msg" style="color:#059669; font-weight:500; display:none;"></span>
                </div>
            </div>

            <!-- Preview Modal -->
            <div class="wpcsq-preview-overlay" id="wpcsq-preview-overlay" style="display:none;">
                <div class="wpcsq-preview-modal">
                    <div class="wpcsq-preview-header">
                        <div class="wpcsq-preview-header-left">
							<span class="wpcsq-preview-icon" style="display:flex;"><svg width="20" height="20"
                                                                                        viewBox="0 0 24 24"
                                                                                        fill="none"
                                                                                        stroke="currentColor"
                                                                                        stroke-width="2"
                                                                                        stroke-linecap="round"
                                                                                        stroke-linejoin="round">
									<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
									<circle cx="12" cy="12" r="3"/>
								</svg></span>
                            <h3 class="wpcsq-preview-title"><?php esc_html_e( 'Quiz Preview', 'wpc-shop-quiz' ); ?></h3>
                            <span class="wpcsq-preview-badge"><?php esc_html_e( 'Live Preview', 'wpc-shop-quiz' ); ?></span>
                        </div>
                        <div class="wpcsq-preview-header-right">
                            <div class="wpcsq-preview-device-switcher">
                                <button type="button" class="wpcsq-preview-device hint--bottom hint--bounce active"
                                        data-device="desktop"
                                        aria-label="<?php esc_attr_e( 'Desktop', 'wpc-shop-quiz' ); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="2" y="3" width="20" height="14" rx="2"/>
                                        <line x1="8" x2="16" y1="21" y2="21"/>
                                        <line x1="12" x2="12" y1="17" y2="21"/>
                                    </svg>
                                </button>
                                <button type="button" class="wpcsq-preview-device hint--bottom hint--bounce"
                                        data-device="tablet"
                                        aria-label="<?php esc_attr_e( 'Tablet', 'wpc-shop-quiz' ); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="4" y="2" width="16" height="20" rx="2"/>
                                        <line x1="12" x2="12.01" y1="18" y2="18"/>
                                    </svg>
                                </button>
                                <button type="button" class="wpcsq-preview-device hint--bottom hint--bounce"
                                        data-device="mobile"
                                        aria-label="<?php esc_attr_e( 'Mobile', 'wpc-shop-quiz' ); ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="5" y="2" width="14" height="20" rx="2"/>
                                        <line x1="12" x2="12.01" y1="18" y2="18"/>
                                    </svg>
                                </button>
                            </div>
                            <button type="button" class="wpcsq-preview-close">&times;</button>
                        </div>
                    </div>
                    <div class="wpcsq-preview-body" id="wpcsq-preview-body">
                        <div class="wpcsq-preview-frame" id="wpcsq-preview-frame">
                            <div class="wpcsq-loading">
                                <div class="wpcsq-spinner"></div>
                                <p><?php esc_html_e( 'Generating preview...', 'wpc-shop-quiz' ); ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="wpcsq-preview-footer">
						<span class="wpcsq-preview-notice">
							⚡
							<?php esc_html_e( 'This preview uses your current unsaved builder state. Submit quiz will not record analytics.', 'wpc-shop-quiz' ); ?>
						</span>
                    </div>
                </div>
            </div>
            <?php
        }

        protected function render_template_picker() {
            $categories = Wpcsq_Templates::get_all();
            ?>
            <div class="wpcsq-card">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
                    <div>
                        <h2 class="wpcsq-card-title"><?php esc_html_e( 'Choose a Template', 'wpc-shop-quiz' ); ?></h2>
                        <p class="wpcsq-card-desc" style="margin:0;">
                            <?php esc_html_e( 'Start with a pre-built template or create from scratch.', 'wpc-shop-quiz' ); ?>
                        </p>
                    </div>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes' ) ); ?>"
                       class="wpcsq-btn-admin secondary">
                        ← <?php esc_html_e( 'Back', 'wpc-shop-quiz' ); ?>
                    </a>
                </div>

                <!-- Start from scratch card -->
                <div class="wpcsq-template-grid" style="margin-bottom:32px;">
                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes&action=new_blank' ), 'wpcsq_quiz_action' ) ); ?>"
                       class="wpcsq-template-card wpcsq-template-card--blank">
                        <div class="wpcsq-template-icon">✏️</div>
                        <div class="wpcsq-template-info">
                            <h3 class="wpcsq-template-title"><?php esc_html_e( 'Start from Scratch', 'wpc-shop-quiz' ); ?></h3>
                            <p class="wpcsq-template-desc"><?php esc_html_e( 'Create a blank quiz and build your own questions.', 'wpc-shop-quiz' ); ?></p>
                        </div>
                    </a>
                </div>

                <?php foreach ( $categories as $cat_key => $cat ): ?>
                    <h3 class="wpcsq-template-category">
                        <span><?php echo esc_html( $cat['icon'] ); ?></span>
                        <?php echo esc_html( $cat['label'] ); ?>
                    </h3>
                    <div class="wpcsq-template-grid">
                        <?php foreach ( $cat['templates'] as $slug => $tpl ): ?>
                            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wpclever-wpcsq&tab=quizzes&action=use_template&template=' . $slug ), 'wpcsq_quiz_action' ) ); ?>"
                               class="wpcsq-template-card">
                                <div class="wpcsq-template-icon"><?php echo esc_html( $tpl['icon'] ); ?></div>
                                <div class="wpcsq-template-info">
                                    <h3 class="wpcsq-template-title"><?php echo esc_html( $tpl['title'] ); ?></h3>
                                    <p class="wpcsq-template-desc"><?php echo esc_html( $tpl['description'] ); ?></p>
                                    <span class="wpcsq-template-meta">
										<?php echo esc_html( sprintf(
                                                /* translators: %d: number of questions */
                                                _n( '%d question', '%d questions', count( $tpl['steps'] ), 'wpc-shop-quiz' ),
                                                count( $tpl['steps'] )
                                        ) ); ?>
										· <?php esc_html_e( 'Weighted Scoring', 'wpc-shop-quiz' ); ?>
									</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php
        }

        /**
         * AJAX: Clear all quiz result caches.
         */
        public function ajax_clear_cache() {
            check_ajax_referer( 'wpcsq_admin', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Permission denied' );
            }

            global $wpdb;

            // Delete all wpcsq result transients
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct deletion needed to clear transient options by prefix wildcard.
            $count = $wpdb->query(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wpcsq_res_%' OR option_name LIKE '_transient_timeout_wpcsq_res_%'"
            );

            $deleted = intval( $count / 2 ); // Each transient has value + timeout

            wp_send_json_success( [
                    'deleted' => $deleted,
                    'message' => sprintf(
                    /* translators: %d: number of cached entries cleared */
                            __( 'Cleared %d cached entries.', 'wpc-shop-quiz' ),
                            $deleted
                    ),
            ] );
        }

        /**
         * AJAX: Export quiz as JSON.
         */
        public function ajax_export_quiz() {
            check_ajax_referer( 'wpcsq_admin', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Permission denied' );
            }

            $quiz_id = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );
            $quiz    = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz ) {
                wp_send_json_error( 'Quiz not found' );
            }

            $export = [
                    '_wpcsq_export' => true,
                    'version'       => WPCSQ_VERSION,
                    'exported_at'   => current_time( 'mysql' ),
                    'title'         => $quiz['title'],
                    'steps'         => $quiz['steps'],
                    'settings'      => $quiz['settings'],
                    'result_rules'  => $quiz['result_rules'],
            ];

            wp_send_json_success( $export );
        }

        /**
         * AJAX: Import quiz from JSON file.
         */
        public function ajax_import_quiz() {
            check_ajax_referer( 'wpcsq_admin', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Permission denied' );
            }

            if ( empty( $_FILES['file'] ) ) {
                wp_send_json_error( __( 'No file uploaded.', 'wpc-shop-quiz' ) );
            }

            $file_name = isset( $_FILES['file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ) : '';
            $file_type = isset( $_FILES['file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['file']['type'] ) ) : '';
            $tmp_name  = isset( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) : '';

            // Validate file type
            if ( $file_type !== 'application/json' && pathinfo( $file_name, PATHINFO_EXTENSION ) !== 'json' ) {
                wp_send_json_error( __( 'Invalid file type. Please upload a .json file.', 'wpc-shop-quiz' ) );
            }

            // Read and parse JSON
            $contents = ! empty( $tmp_name ) && file_exists( $tmp_name ) ? file_get_contents( $tmp_name ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $data     = json_decode( $contents, true );

            if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
                wp_send_json_error( __( 'Invalid JSON file.', 'wpc-shop-quiz' ) );
            }

            // Validate export format
            if ( empty( $data['_wpcsq_export'] ) || empty( $data['title'] ) ) {
                wp_send_json_error( __( 'Invalid quiz export file. Missing required data.', 'wpc-shop-quiz' ) );
            }

            // Create the quiz
            $title   = sanitize_text_field( $data['title'] ) . ' (Imported)';
            $quiz_id = Wpcsq_Quiz::create_quiz( $title );

            if ( is_wp_error( $quiz_id ) ) {
                wp_send_json_error( $quiz_id->get_error_message() );
            }

            // Save quiz data
            Wpcsq_Quiz::save_quiz( $quiz_id, [
                    'steps'        => $data['steps'] ?? [],
                    'settings'     => Wpcsq_Helper::sanitize_array( $data['settings'] ?? [] ),
                    'result_rules' => Wpcsq_Helper::sanitize_array( $data['result_rules'] ?? [] ),
            ] );

            wp_send_json_success( [
                    'quiz_id'  => $quiz_id,
                    'title'    => $title,
                    'message'  => sprintf(
                    /* translators: %s: quiz title */
                            __( 'Quiz "%s" imported successfully!', 'wpc-shop-quiz' ),
                            $title
                    ),
                    'edit_url' => admin_url( 'admin.php?page=wpclever-wpcsq&tab=edit&id=' . $quiz_id ),
            ] );
        }

        protected function render_settings_tab() {
            ?>
            <form method="post" action="options.php">
                <?php settings_fields( 'wpcsq_settings' ); ?>

                <div class="wpcsq-card">
                    <h2 class="wpcsq-card-title"><?php esc_html_e( 'Global Settings', 'wpc-shop-quiz' ); ?></h2>
                    <table class="wpcsq-form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Data Retention', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <select name="wpcsq_settings[session_retention]">
                                    <?php $retention = Wpcsq_Helper::get_setting( 'session_retention', 90 ); ?>
                                    <option value="30" <?php selected( $retention, 30 ); ?>>
                                        <?php esc_html_e( '30 Days', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="90" <?php selected( $retention, 90 ); ?>>
                                        <?php esc_html_e( '90 Days', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="180" <?php selected( $retention, 180 ); ?>>
                                        <?php esc_html_e( '180 Days', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="365" <?php selected( $retention, 365 ); ?>>
                                        <?php esc_html_e( '1 Year', 'wpc-shop-quiz' ); ?>
                                    </option>
                                </select>
                                <p class="description">
                                    <?php esc_html_e( 'How long to keep anonymous session data for analytics before auto-deletion.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Floating Quiz Button', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <select name="wpcsq_settings[floating_quiz_id]">
                                    <option value="0"><?php esc_html_e( '- Disabled -', 'wpc-shop-quiz' ); ?></option>
                                    <?php
                                    $quizzes  = Wpcsq_Quiz::get_all_quizzes( 'publish' );
                                    $selected = Wpcsq_Helper::get_setting( 'floating_quiz_id', 0 );
                                    foreach ( $quizzes as $q ) {
                                        echo '<option value="' . esc_attr( $q->ID ) . '" ' . selected( $selected, $q->ID, false ) . '>' . esc_html( $q->post_title ) . '</option>';
                                    }
                                    ?>
                                </select>
                                <p class="description">
                                    <?php esc_html_e( 'Select a quiz to display globally as a floating button in the bottom right corner.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Floating Button Text', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <input type="text" name="wpcsq_settings[floating_button_text]"
                                       value="<?php echo esc_attr( Wpcsq_Helper::get_setting( 'floating_button_text', '' ) ); ?>"
                                       placeholder="🔍 Find Your Match">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Share Results Page', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <?php
                                $share_page = absint( Wpcsq_Helper::get_setting( 'share_page_id', 0 ) );
                                wp_dropdown_pages( [
                                        'name'              => 'wpcsq_settings[share_page_id]',
                                        'show_option_none'  => esc_html__( '— Disabled —', 'wpc-shop-quiz' ),
                                        'option_none_value' => '0',
                                        'selected'          => absint( $share_page ),
                                ] );
                                ?>
                                <p class="description">
                                    <?php esc_html_e( 'Select a page to enable the Share Results feature. You must add the shortcode [wpcsq_share] to the selected page.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Result Cache Duration', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <select name="wpcsq_settings[cache_ttl]">
                                    <?php $cache_ttl = Wpcsq_Helper::get_setting( 'cache_ttl', 3600 ); ?>
                                    <option value="0" <?php selected( $cache_ttl, 0 ); ?>>
                                        <?php esc_html_e( 'Disabled', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="3600" <?php selected( $cache_ttl, 3600 ); ?>>
                                        <?php esc_html_e( '1 Hour', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="21600" <?php selected( $cache_ttl, 21600 ); ?>>
                                        <?php esc_html_e( '6 Hours', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="43200" <?php selected( $cache_ttl, 43200 ); ?>>
                                        <?php esc_html_e( '12 Hours', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="86400" <?php selected( $cache_ttl, 86400 ); ?>>
                                        <?php esc_html_e( '24 Hours', 'wpc-shop-quiz' ); ?>
                                    </option>
                                    <option value="604800" <?php selected( $cache_ttl, 604800 ); ?>>
                                        <?php esc_html_e( '7 Days', 'wpc-shop-quiz' ); ?>
                                    </option>
                                </select>
                                <p class="description">
                                    <?php esc_html_e( 'Cache quiz results based on identical answers. Improves performance for repeated quizzes.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Clear Result Cache', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <button type="button" id="wpcsq-clear-cache" class="wpcsq-btn-admin">
                                    <?php esc_html_e( 'Clear All Cache', 'wpc-shop-quiz' ); ?>
                                </button>
                                <span id="wpcsq-cache-status"></span>
                                <p class="description">
                                    <?php esc_html_e( 'Manually clear all cached quiz results. Use after updating products or quiz rules.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>

                    </table>
                </div>

                <div class="wpcsq-card">
                    <h2 class="wpcsq-card-title"><?php esc_html_e( 'Webhooks', 'wpc-shop-quiz' ); ?></h2>
                    <p class="wpcsq-card-desc">
                        <?php esc_html_e( 'Send real-time notifications to external services when quiz events occur.', 'wpc-shop-quiz' ); ?>
                    </p>
                    <table class="wpcsq-form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Webhook URL', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <input type="url" name="wpcsq_settings[webhook_url]"
                                       value="<?php echo esc_attr( Wpcsq_Helper::get_setting( 'webhook_url', '' ) ); ?>"
                                       placeholder="https://example.com/webhook"
                                       style="width:100%; max-width:500px;"/>
                                <p class="description">
                                    <?php esc_html_e( 'The endpoint URL that will receive POST requests with JSON payloads.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Signing Secret', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <input type="text" name="wpcsq_settings[webhook_secret]"
                                       value="<?php echo esc_attr( Wpcsq_Helper::get_setting( 'webhook_secret', '' ) ); ?>"
                                       placeholder="whsec_..."
                                       style="width:100%; max-width:500px;"/>
                                <p class="description">
                                    <?php esc_html_e( 'Optional. Used to generate an HMAC-SHA256 signature in the X-WPCSQ-Signature header for payload verification.', 'wpc-shop-quiz' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Events', 'wpc-shop-quiz' ); ?></th>
                            <td>
                                <?php $events = Wpcsq_Helper::get_setting( 'webhook_events', [] ); ?>
                                <label class="wpcsq-checkbox-label">
                                    <input type="checkbox" name="wpcsq_settings[webhook_events][]"
                                           value="quiz.completed"
                                            <?php checked( in_array( 'quiz.completed', (array) $events ) ); ?> />
                                    <code>quiz.completed</code>
                                    — <?php esc_html_e( 'When a user finishes a quiz', 'wpc-shop-quiz' ); ?>
                                </label><br>
                                <label class="wpcsq-checkbox-label">
                                    <input type="checkbox" name="wpcsq_settings[webhook_events][]"
                                           value="quiz.conversion"
                                            <?php checked( in_array( 'quiz.conversion', (array) $events ) ); ?> />
                                    <code>quiz.conversion</code>
                                    — <?php esc_html_e( 'When a recommended product is added to cart', 'wpc-shop-quiz' ); ?>
                                </label><br>
                                <label class="wpcsq-checkbox-label">
                                    <input type="checkbox" name="wpcsq_settings[webhook_events][]"
                                           value="quiz.coupon_used"
                                            <?php checked( in_array( 'quiz.coupon_used', (array) $events ) ); ?> />
                                    <code>quiz.coupon_used</code>
                                    — <?php esc_html_e( 'When a quiz-generated coupon is redeemed', 'wpc-shop-quiz' ); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="wpcsq-submit-row">
                    <?php submit_button( esc_html__( 'Save Changes', 'wpc-shop-quiz' ), 'primary', 'submit', false ); ?>
                </div>
            </form>
            <?php
        }

        /**
         * Render Analytics tab (Premium feature upsell notice).
         */
        protected function render_analytics_tab() {
            include WPCSQ_DIR . 'templates/admin/analytics.php';
        }

        /**
         * AJAX: Preview quiz using current unsaved builder data.
         */
        function ajax_preview_quiz() {
            check_ajax_referer( 'wpcsq_admin', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Permission denied.' );
            }

            $quiz_id  = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );
            $title    = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
            $raw_steps = isset( $_POST['steps'] ) ? sanitize_textarea_field( wp_unslash( $_POST['steps'] ) ) : '';
            $steps     = ! empty( $raw_steps ) ? json_decode( $raw_steps, true ) : [];
            $steps     = is_array( $steps ) ? (array) map_deep( $steps, 'sanitize_text_field' ) : [];
            $settings  = isset( $_POST['settings'] ) ? (array) map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : [];

            if ( empty( $steps ) ) {
                wp_send_json_error( esc_html__( 'No steps to preview. Add at least one question.', 'wpc-shop-quiz' ) );
            }

            // Merge with defaults
            $default_settings = [
                    'result_layout'    => 'grid',
                    'max_results'      => 5,
                    'show_explanation' => 'yes',
                    'show_progress'    => 'yes',
                    'allowed_roles'    => [ 'all' ],
                    'exclude_oos'      => 'yes',
                    'exclude_types'    => [],
                    'show_filter'      => 'no',
                    'result_heading'   => '',
                    'result_desc'      => '',
                    'show_retake'      => 'yes',
                    'show_share'       => 'no',
                    'show_add_to_cart' => 'yes',
                    'progress_format'  => 'percent',
            ];
            $settings         = wp_parse_args( $settings, $default_settings );

            // Build a virtual quiz array (unsaved)
            $quiz = [
                    'id'       => $quiz_id,
                    'title'    => $title,
                    'status'   => 'publish',
                    'steps'    => $steps,
                    'settings' => $settings,
            ];

            // Use the frontend renderer
            $frontend = Wpcsq_Frontend::instance();
            ob_start();
            $frontend->render_quiz( $quiz );
            $html = ob_get_clean();

            wp_send_json_success( [ 'html' => $html ] );
        }

        /**
         * AJAX: Preview a saved quiz by ID (from quiz list).
         */
        function ajax_preview_saved_quiz() {
            check_ajax_referer( 'wpcsq_admin', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Permission denied.' );
            }

            $quiz_id = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );

            if ( ! $quiz_id ) {
                wp_send_json_error( esc_html__( 'Invalid quiz ID.', 'wpc-shop-quiz' ) );
            }

            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz ) {
                wp_send_json_error( esc_html__( 'Quiz not found.', 'wpc-shop-quiz' ) );
            }

            if ( empty( $quiz['steps'] ) ) {
                wp_send_json_error( esc_html__( 'No steps to preview. Add at least one question.', 'wpc-shop-quiz' ) );
            }

            $frontend = Wpcsq_Frontend::instance();
            ob_start();
            $frontend->render_quiz( $quiz );
            $html = ob_get_clean();

            wp_send_json_success( [ 'html' => $html ] );
        }

        function ajax_save_quiz() {
            check_ajax_referer( 'wpcsq_admin', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Permission denied.' );
            }

            $quiz_id = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );

            if ( ! $quiz_id ) {
                wp_send_json_error( 'Invalid quiz ID.' );
            }

            $data = [
                    'title'        => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
                    'status'       => sanitize_text_field( wp_unslash( $_POST['status'] ?? 'draft' ) ),
                    'steps'        => ! empty( $_POST['steps'] ) ? (array) map_deep( (array) json_decode( sanitize_textarea_field( wp_unslash( $_POST['steps'] ) ), true ), 'sanitize_text_field' ) : [],
                    'settings'     => isset( $_POST['settings'] ) ? (array) map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : [],
                    'result_rules' => isset( $_POST['rules'] ) ? (array) map_deep( wp_unslash( $_POST['rules'] ), 'sanitize_text_field' ) : [],
            ];

            // Validate and save status too
            wp_update_post( [
                    'ID'          => $quiz_id,
                    'post_status' => $data['status'],
            ] );

            Wpcsq_Quiz::save_quiz( $quiz_id, $data );

            wp_send_json_success( 'Saved successfully' );
        }

        function action_links( $links, $file ) {
            if ( $file === plugin_basename( WPCSQ_FILE ) ) {
                $links[] = '<a href="' . admin_url( 'admin.php?page=wpclever-wpcsq' ) . '">' . esc_html__( 'Settings', 'wpc-shop-quiz' ) . '</a>';
            }

            return $links;
        }

        /**
         * Render REST API tab (Premium feature upsell notice).
         */
        protected function render_rest_api_tab() {
            include WPCSQ_DIR . 'templates/admin/rest-api.php';
        }

        protected function render_shares_tab() {
            require_once WPCSQ_DIR . 'includes/class-shares-table.php';

            $shares_table = new Wpcsq_Shares_Table();

            // Handle bulk delete
            $bulk_action  = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
            $bulk_action2 = isset( $_REQUEST['action2'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action2'] ) ) : '';
            if ( $bulk_action === 'delete' || $bulk_action2 === 'delete' ) {
                $nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
                if ( wp_verify_nonce( $nonce, 'bulk-shared_pages' ) ) {
                    $ids = isset( $_REQUEST['share'] ) ? array_map( 'absint', wp_unslash( (array) $_REQUEST['share'] ) ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    if ( ! empty( $ids ) ) {
                        global $wpdb;
                        $table = esc_sql( Wpcsq_Helper::table( 'shares' ) );
                        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table direct deletion with prepared placeholders and escaped table name.
                        $wpdb->query(
                            $wpdb->prepare(
                                "DELETE FROM $table WHERE id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ")",
                                $ids
                            )
                        );
                        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

                        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Shared pages deleted successfully.', 'wpc-shop-quiz' ) . '</p></div>';
                    }
                }
            }

            $shares_table->prepare_items();
            ?>
            <div class="wpcsq-shares-wrap">
                <div class="wpcsq-card" style="padding:20px;">
                    <div class="wpcsq-card-header" style="margin-bottom: 20px;">
                        <div>
                            <h2 class="wpcsq-card-title"><?php esc_html_e( 'Shared Pages', 'wpc-shop-quiz' ); ?></h2>
                            <p class="wpcsq-card-desc">
                                <?php esc_html_e( 'Manage product result links that were shared by users.', 'wpc-shop-quiz' ); ?>
                            </p>
                        </div>
                    </div>

                    <div class="wpcsq-card-body">
                        <form id="wpcsq-shares-filter" method="get">
                            <input type="hidden" name="page" value="wpclever-wpcsq"/>
                            <input type="hidden" name="tab" value="shares"/>
                            <?php
                            $shares_table->display();
                            ?>
                        </form>
                    </div>
                </div>
            </div>
            <?php
        }
    }
}
