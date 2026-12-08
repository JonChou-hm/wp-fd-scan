<?php
/**
 * Settings Dashboard view for Mira LLM Optimizer v2
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;
$table = esc_sql( $wpdb->prefix . 'mirallmopt_cache' );

// Fetch current state
$settings = get_option( 'mirallmopt_generator_settings', array() );
$siteurl  = get_option( 'siteurl' );
$domain   = $siteurl ? wp_parse_url( $siteurl, PHP_URL_HOST ) : 'localhost';

// Files status checks
$upload_dir       = wp_upload_dir();
$file_exists_txt  = file_exists( $upload_dir['basedir'] . '/mirallmopt/' . $domain . '.llms.txt' );
$file_exists_full = file_exists( $upload_dir['basedir'] . '/mirallmopt/' . $domain . '.llms-full.txt' );

$mirallmopt_url_txt  = home_url( '/llms.txt' );
$mirallmopt_url_full = home_url( '/llms-full.txt' );

// Verify URL reachability via cached transient
$mirallmopt_url_status = get_transient( 'mirallmopt_url_status' );
if ( false === $mirallmopt_url_status ) {
    $head_txt  = wp_remote_head( $mirallmopt_url_txt,  array( 'timeout' => 4, 'sslverify' => false ) );
    $head_full = wp_remote_head( $mirallmopt_url_full, array( 'timeout' => 4, 'sslverify' => false ) );
    $mirallmopt_url_status = array(
        'txt'  => ! is_wp_error( $head_txt )  && 200 === (int) wp_remote_retrieve_response_code( $head_txt ),
        'full' => ! is_wp_error( $head_full ) && 200 === (int) wp_remote_retrieve_response_code( $head_full ),
    );
    set_transient( 'mirallmopt_url_status', $mirallmopt_url_status, 2 * MINUTE_IN_SECONDS );
}
$url_ok_txt  = ! empty( $mirallmopt_url_status['txt'] );
$url_ok_full = ! empty( $mirallmopt_url_status['full'] );

// Live stats from cache table
$stats_indexed  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE `show` = 1 AND `status` = 'publish'", $table ) ); // phpcs:ignore
$stats_excluded = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE `show` = 0 AND `status` = 'publish'", $table ) ); // phpcs:ignore
$stats_scored   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE `score` IS NOT NULL AND `show` = 1", $table ) ); // phpcs:ignore
$stats_avg      = (float) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(`score`) FROM %i WHERE `score` IS NOT NULL AND `show` = 1", $table ) ); // phpcs:ignore

// Current mode
$current_mode = isset( $settings['optimization_mode'] ) ? $settings['optimization_mode'] : 'balanced';

// Success notices — read-only $_GET flags set by WordPress options-save redirect.
// These are not form submissions; nonce verification is handled by options.php.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
if ( isset( $_GET['settings-updated'] ) && $_GET['settings-updated'] === 'true' ) {
    echo '<div class="notice notice-success is-dismissible mirallmopt-notice"><p>' . esc_html__( 'Settings saved. Files will regenerate automatically.', 'mira-llm-optimizer' ) . '</p></div>';
}
if ( isset( $_GET['optimization_done'] ) && $_GET['optimization_done'] === 'true' ) {
    echo '<div class="notice notice-success is-dismissible mirallmopt-notice"><p><strong>' . esc_html__( 'Files generated successfully!', 'mira-llm-optimizer' ) . '</strong> ' . esc_html__( 'Your AI-ready index files are live.', 'mira-llm-optimizer' ) . '</p></div>';
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
?>

<div class="wrap mirallmopt-wrap">

    <!-- Dashboard Header -->
    <header class="mirallmopt-header">
        <div class="mirallmopt-logo">
            <span class="mirallmopt-logo-dot"></span>
            <span>m<span class="logo-iiii">[iiii]</span>ra LLM Optimizer</span>
        </div>
        <span class="mirallmopt-version-badge">v<?php echo esc_html( MIRALLMOPT_VERSION ); ?></span>
    </header>

    <div class="mirallmopt-container">

        <!-- ==================== LEFT COLUMN: MAIN ==================== -->
        <main class="mirallmopt-column mirallmopt-column-main">

            <!-- Status Card -->
            <div class="mirallmopt-card mirallmopt-status-card">
                <?php if ( $file_exists_txt || $file_exists_full ) : ?>
                    <div class="mirallmopt-status-grid">
                        <div class="mirallmopt-status-item <?php echo $url_ok_txt ? 'ok' : 'warn'; ?>">
                            <span class="mirallmopt-status-icon dashicons <?php echo $url_ok_txt ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                            <div>
                                <strong>llms.txt</strong>
                                <a href="<?php echo esc_url( $mirallmopt_url_txt ); ?>" target="_blank" class="mirallmopt-file-link"><?php echo esc_html( $mirallmopt_url_txt ); ?> ↗</a>
                            </div>
                        </div>
                        <div class="mirallmopt-status-item <?php echo $url_ok_full ? 'ok' : 'warn'; ?>">
                            <span class="mirallmopt-status-icon dashicons <?php echo $url_ok_full ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"></span>
                            <div>
                                <strong>llms-full.txt</strong>
                                <a href="<?php echo esc_url( $mirallmopt_url_full ); ?>" target="_blank" class="mirallmopt-file-link"><?php echo esc_html( $mirallmopt_url_full ); ?> ↗</a>
                            </div>
                        </div>
                        <div class="mirallmopt-status-item ok">
                            <span class="mirallmopt-status-icon dashicons dashicons-yes-alt"></span>
                            <div>
                                <strong><?php esc_html_e( 'robots.txt', 'mira-llm-optimizer' ); ?></strong>
                                <span class="mirallmopt-file-link"><?php esc_html_e( 'Sitemap directive active', 'mira-llm-optimizer' ); ?></span>
                            </div>
                        </div>
                    </div>
                <?php else : ?>
                    <div class="mirallmopt-not-generated">
                        <span class="dashicons dashicons-info-outline" style="font-size:28px; width:28px; height:28px; color:#94a3b8;"></span>
                        <p><?php esc_html_e( 'No index files generated yet. Click "Generate Now" to build your AI-ready files.', 'mira-llm-optimizer' ); ?></p>
                    </div>
                <?php endif; ?>

                <!-- Generate Button + Progress -->
                <div class="mirallmopt-generate-area">
                    <div class="mirallmopt-generate-row">
                        <button class="mirallmopt-btn mirallmopt-btn-primary mirallmopt-btn-generate" type="button" id="mirallmopt-generate-btn">
                            <span class="dashicons dashicons-update"></span>
                            <span><?php esc_html_e( 'Generate Now', 'mira-llm-optimizer' ); ?></span>
                        </button>
                        <button class="mirallmopt-btn mirallmopt-btn-danger mirallmopt-btn-generate mirallmopt-btn-reset" type="button" id="mirallmopt-rebuild-btn">
                            <span class="dashicons dashicons-image-rotate"></span>
                            <span><?php esc_html_e( 'Clear & Rebuild', 'mira-llm-optimizer' ); ?></span>
                        </button>
                    </div>
                    <div class="mirallmopt-progress-container" style="display:none;">
                        <div class="mirallmopt-progress-bar-wrap">
                            <div class="mirallmopt-progress-bar-fill"></div>
                        </div>
                        <div class="mirallmopt-progress-text">0%</div>
                    </div>
                </div>
            </div>

            <!-- Settings Form -->
            <form method="post" action="options.php">
                <?php
                settings_fields( 'mirallmopt_generator_settings' );
                $post_types = get_post_types( array( 'public' => true ), 'objects' );
                $ordered_types = array_flip( isset( $settings['post_types'] ) ? $settings['post_types'] : array( 'page', 'post' ) );

                $unordered_types = array();
                foreach ( $post_types as $pt ) {
                    if ( in_array( $pt->name, array( 'attachment', 'mirallmopt_txt' ), true ) ) continue;
                    if ( ! isset( $ordered_types[ $pt->name ] ) ) {
                        $unordered_types[] = $pt;
                    }
                }
                ?>

                <div class="mirallmopt-card">
                    <h2><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'Settings', 'mira-llm-optimizer' ); ?></h2>

                    <!-- Content Sources -->
                    <div class="mirallmopt-field-section">
                        <label class="mirallmopt-field-label"><?php esc_html_e( 'Content Sources', 'mira-llm-optimizer' ); ?></label>
                        <p class="mirallmopt-field-desc"><?php esc_html_e( 'Select which post types to include. Drag to set priority order.', 'mira-llm-optimizer' ); ?></p>

                        <div id="mirallmopt-post-types-sortable" class="mirallmopt-sortable-list">
                            <?php
                            // Render ordered (enabled) post types
                            foreach ( array_keys( $ordered_types ) as $type_name ) {
                                if ( isset( $post_types[ $type_name ] ) ) {
                                    $pt        = $post_types[ $type_name ];
                                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                    $count_all = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status = 'publish'", $wpdb->posts, $pt->name ) );
                                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                    $count_idx = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = %s AND `show` = 1 AND `status` = 'publish'", $table, $pt->name ) );
                                    ?>
                                    <div class="mirallmopt-sortable-item is-checked" data-post-type="<?php echo esc_attr( $pt->name ); ?>">
                                        <span class="mirallmopt-drag-handle dashicons dashicons-menu"></span>
                                        <label class="mirallmopt-checkbox-label">
                                            <input type="checkbox" name="mirallmopt_generator_settings[post_types][]" value="<?php echo esc_attr( $pt->name ); ?>" checked />
                                            <span class="mirallmopt-type-name"><?php echo esc_html( $pt->labels->name ); ?></span>
                                        </label>
                                        <span class="mirallmopt-type-count"><?php echo intval( $count_idx ) . ' / ' . intval( $count_all ); ?></span>
                                    </div>
                                    <?php
                                }
                            }
                            // Render unordered (disabled) post types
                            foreach ( $unordered_types as $pt ) {
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                $count_all = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status = 'publish'", $wpdb->posts, $pt->name ) );
                                ?>
                                <div class="mirallmopt-sortable-item" data-post-type="<?php echo esc_attr( $pt->name ); ?>">
                                    <span class="mirallmopt-drag-handle dashicons dashicons-menu"></span>
                                    <label class="mirallmopt-checkbox-label">
                                        <input type="checkbox" name="mirallmopt_generator_settings[post_types][]" value="<?php echo esc_attr( $pt->name ); ?>" />
                                        <span class="mirallmopt-type-name"><?php echo esc_html( $pt->labels->name ); ?></span>
                                    </label>
                                    <span class="mirallmopt-type-count"><?php echo intval( $count_all ); ?></span>
                                </div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>

                    <!-- Content Limit -->
                    <div class="mirallmopt-field-section">
                        <label class="mirallmopt-field-label" for="mirallmopt-max-posts">
                            <?php esc_html_e( 'Content Limit Per Type', 'mira-llm-optimizer' ); ?>
                        </label>
                        <p class="mirallmopt-field-desc"><?php esc_html_e( 'Maximum number of entries per content type in the generated files.', 'mira-llm-optimizer' ); ?></p>
                        <input type="number" id="mirallmopt-max-posts" name="mirallmopt_generator_settings[max_posts]" value="<?php echo esc_attr( $settings['max_posts'] ?? 200 ); ?>" min="1" max="100000" class="mirallmopt-number-input" />
                    </div>

                    <!-- Update Frequency -->
                    <div class="mirallmopt-field-section">
                        <label class="mirallmopt-field-label"><?php esc_html_e( 'Update Frequency', 'mira-llm-optimizer' ); ?></label>
                        <p class="mirallmopt-field-desc"><?php esc_html_e( 'How often index files regenerate when content changes.', 'mira-llm-optimizer' ); ?></p>
                        <div class="mirallmopt-radio-group">
                            <?php
                            $freq_options = array(
                                'immediate' => __( 'Immediate — upon post saving', 'mira-llm-optimizer' ),
                                'daily'     => __( 'Daily', 'mira-llm-optimizer' ),
                                'weekly'    => __( 'Weekly', 'mira-llm-optimizer' ),
                            );
                            $current_freq = $settings['update_frequency'] ?? 'immediate';
                            foreach ( $freq_options as $val => $label ) :
                            ?>
                            <label class="mirallmopt-radio-label">
                                <input type="radio" name="mirallmopt_generator_settings[update_frequency]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $current_freq, $val ); ?> />
                                <span><?php echo esc_html( $label ); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- AI Optimization Mode -->
                    <div class="mirallmopt-field-section">
                        <label class="mirallmopt-field-label"><?php esc_html_e( 'AI Optimization Mode', 'mira-llm-optimizer' ); ?></label>
                        <p class="mirallmopt-field-desc"><?php esc_html_e( 'Controls which content is included based on a smart relevance score. Higher signal = fewer, more curated entries.', 'mira-llm-optimizer' ); ?></p>
                        <div class="mirallmopt-mode-group">

                            <label class="mirallmopt-mode-card <?php echo $current_mode === 'high_signal' ? 'is-active' : ''; ?>">
                                <input type="radio" name="mirallmopt_generator_settings[optimization_mode]" value="high_signal" <?php checked( $current_mode, 'high_signal' ); ?> />
                                <div class="mirallmopt-mode-content">
                                    <div class="mirallmopt-mode-title">
                                        <span class="mirallmopt-mode-icon">⚡</span>
                                        <?php esc_html_e( 'High Signal', 'mira-llm-optimizer' ); ?>
                                    </div>
                                    <p class="mirallmopt-mode-desc"><?php esc_html_e( 'Only high-value pages. Lean, precise, maximum signal-to-noise.', 'mira-llm-optimizer' ); ?></p>
                                </div>
                            </label>

                            <label class="mirallmopt-mode-card is-recommended <?php echo $current_mode === 'balanced' ? 'is-active' : ''; ?>">
                                <input type="radio" name="mirallmopt_generator_settings[optimization_mode]" value="balanced" <?php checked( $current_mode, 'balanced' ); ?> />
                                <div class="mirallmopt-mode-content">
                                    <div class="mirallmopt-mode-title">
                                        <span class="mirallmopt-mode-icon">✦</span>
                                        <?php esc_html_e( 'Balanced', 'mira-llm-optimizer' ); ?>
                                        <span class="mirallmopt-recommended-badge"><?php esc_html_e( 'Recommended', 'mira-llm-optimizer' ); ?></span>
                                    </div>
                                    <p class="mirallmopt-mode-desc"><?php esc_html_e( 'Smart defaults. Best for most sites. Curated but comprehensive.', 'mira-llm-optimizer' ); ?></p>
                                </div>
                            </label>

                            <label class="mirallmopt-mode-card <?php echo $current_mode === 'comprehensive' ? 'is-active' : ''; ?>">
                                <input type="radio" name="mirallmopt_generator_settings[optimization_mode]" value="comprehensive" <?php checked( $current_mode, 'comprehensive' ); ?> />
                                <div class="mirallmopt-mode-content">
                                    <div class="mirallmopt-mode-title">
                                        <span class="mirallmopt-mode-icon">◈</span>
                                        <?php esc_html_e( 'Comprehensive', 'mira-llm-optimizer' ); ?>
                                    </div>
                                    <p class="mirallmopt-mode-desc"><?php esc_html_e( 'Maximum coverage. Full content depth. Best for knowledge bases.', 'mira-llm-optimizer' ); ?></p>
                                </div>
                            </label>

                        </div>
                    </div>

                    <!-- Advanced Options (collapsed) -->
                    <div class="mirallmopt-advanced-panel">
                        <button type="button" class="mirallmopt-advanced-toggle" id="mirallmopt-advanced-toggle" aria-expanded="false">
                            <span class="dashicons dashicons-warning" style="color:#b45309;"></span>
                            <?php esc_html_e( 'Advanced Options', 'mira-llm-optimizer' ); ?>
                            <span class="mirallmopt-advanced-note"><?php esc_html_e( '— only change these if you know what you\'re doing', 'mira-llm-optimizer' ); ?></span>
                            <span class="mirallmopt-advanced-chevron dashicons dashicons-arrow-down-alt2"></span>
                        </button>
                        <div class="mirallmopt-advanced-body" id="mirallmopt-advanced-body" style="display:none;">
                            <div class="mirallmopt-field-section" style="border-top:none; padding-top:0;">
                                <label class="mirallmopt-field-label" for="mirallmopt-max-words">
                                    <?php esc_html_e( 'Max Words Per Entry (llms-full.txt)', 'mira-llm-optimizer' ); ?>
                                </label>
                                <p class="mirallmopt-field-desc"><?php esc_html_e( 'Truncates body content in llms-full.txt to this many words per entry. Default: 500.', 'mira-llm-optimizer' ); ?></p>
                                <input type="number" id="mirallmopt-max-words" name="mirallmopt_generator_settings[max_words]" value="<?php echo esc_attr( $settings['max_words'] ?? 500 ); ?>" min="50" max="100000" class="mirallmopt-number-input" />
                            </div>
                        </div>
                    </div>

                    <div class="mirallmopt-form-footer">
                        <input type="submit" class="mirallmopt-btn mirallmopt-btn-primary" value="<?php esc_attr_e( 'Save Settings', 'mira-llm-optimizer' ); ?>" />
                    </div>
                </div>
            </form>

        </main><!-- /left column -->

        <!-- ==================== RIGHT COLUMN: SIDEBAR ==================== -->
        <aside class="mirallmopt-column mirallmopt-column-sidebar">

            <!-- Live Stats Card -->
            <div class="mirallmopt-card mirallmopt-stats-card">
                <h2><span class="dashicons dashicons-chart-bar"></span> <?php esc_html_e( 'Index Stats', 'mira-llm-optimizer' ); ?></h2>
                <div class="mirallmopt-stats-grid">
                    <div class="mirallmopt-stat">
                        <div class="mirallmopt-stat-value"><?php echo esc_html( number_format( $stats_indexed ) ); ?></div>
                        <div class="mirallmopt-stat-label"><?php esc_html_e( 'Indexed', 'mira-llm-optimizer' ); ?></div>
                    </div>
                    <div class="mirallmopt-stat">
                        <div class="mirallmopt-stat-value"><?php echo esc_html( number_format( $stats_excluded ) ); ?></div>
                        <div class="mirallmopt-stat-label"><?php esc_html_e( 'Excluded', 'mira-llm-optimizer' ); ?></div>
                    </div>
                    <div class="mirallmopt-stat">
                        <div class="mirallmopt-stat-value"><?php echo $stats_scored > 0 ? esc_html( round( $stats_avg ) ) : '—'; ?></div>
                        <div class="mirallmopt-stat-label"><?php esc_html_e( 'Avg. Score', 'mira-llm-optimizer' ); ?></div>
                    </div>
                </div>
                <?php if ( $stats_indexed > 0 ) : ?>
                <div class="mirallmopt-mode-active-badge">
                    <span class="dashicons dashicons-saved"></span>
                    <?php
                    $mode_labels = array(
                        'high_signal'   => __( 'High Signal mode active', 'mira-llm-optimizer' ),
                        'balanced'      => __( 'Balanced mode active', 'mira-llm-optimizer' ),
                        'comprehensive' => __( 'Comprehensive mode active', 'mira-llm-optimizer' ),
                    );
                    echo esc_html( $mode_labels[ $current_mode ] ?? $mode_labels['balanced'] );
                    ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- AI Visibility Auditor -->
            <div class="mirallmopt-card mirallmopt-amber-card">
                <h2><span class="dashicons dashicons-visibility"></span> <?php esc_html_e( 'AI Visibility Auditor', 'mira-llm-optimizer' ); ?></h2>
                <p><?php esc_html_e( 'See how your site looks to ChatGPT, Claude, Gemini, and Perplexity. Free audit tool.', 'mira-llm-optimizer' ); ?></p>
                <a href="https://miiiira.com/tools/llm-visibility" target="_blank" class="mirallmopt-btn mirallmopt-btn-amber mirallmopt-btn-full">
                    <span class="dashicons dashicons-external"></span>
                    <span><?php esc_html_e( 'Audit AI Visibility', 'mira-llm-optimizer' ); ?></span>
                </a>
            </div>

            <!-- Support Card -->
            <div class="mirallmopt-card mirallmopt-donate-card">
                <h2><span class="dashicons dashicons-heart"></span> <?php esc_html_e( 'Support The Author', 'mira-llm-optimizer' ); ?></h2>
                <p><?php esc_html_e( "Hi, I'm Mira! If this plugin helps your site get discovered by AI, please consider buying me a coffee ☕", 'mira-llm-optimizer' ); ?></p>
                <a href="https://buymeacoffee.com/miiiira" target="_blank" class="coffee-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle; margin-right:6px;"><path d="M18 8h1a4 4 0 0 1 0 8h-1"></path><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"></path><line x1="6" y1="1" x2="6" y2="4"></line><line x1="10" y1="1" x2="10" y2="4"></line><line x1="14" y1="1" x2="14" y2="4"></line></svg>
                    <?php esc_html_e( 'Buy Me A Coffee', 'mira-llm-optimizer' ); ?>
                </a>
            </div>

        </aside><!-- /sidebar -->

    </div><!-- /container -->
</div><!-- /wrap -->
