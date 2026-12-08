<?php

namespace JobMonetizer\Modules\Settings;

use JobMonetizer\API\Client;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SettingsPage {

    private const OPTION_KEY = 'jobmo_settings';
    private const NONCE_ACTION = 'jobmo_save_settings';
    private const NONCE_FIELD = 'jobmo_settings_nonce';

    public function init(): void {
        add_action( 'admin_menu', [ $this, 'add_menu_page' ] );
        add_action( 'admin_init', [ $this, 'handle_save' ] );
    }

    public function add_menu_page(): void {
        add_menu_page(
            __( 'Job Monetizer', 'job-monetizer' ),
            __( 'Job Monetizer', 'job-monetizer' ),
            'manage_options',
            'job-monetizer',
            [ $this, 'render_page' ],
            'dashicons-businessman',
            30
        );
    }

    public function handle_save(): void {
        if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings = [
            'default_location'   => isset( $_POST['default_location'] ) ? sanitize_text_field( wp_unslash( $_POST['default_location'] ) ) : 'US',
            'default_niche_keywords' => isset( $_POST['default_niche_keywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['default_niche_keywords'] ) ) : Client::get_default_niche_keywords(),
            'default_sort_by'    => isset( $_POST['default_sort_by'] ) && in_array( $_POST['default_sort_by'], [ 'most_relevant', 'newest', 'high_cpa' ], true ) ? sanitize_text_field( wp_unslash( $_POST['default_sort_by'] ) ) : 'most_relevant',
            'default_job_type'   => isset( $_POST['default_job_type'] ) ? sanitize_text_field( wp_unslash( $_POST['default_job_type'] ) ) : 'all',
            'jobs_per_page'      => isset( $_POST['jobs_per_page'] ) ? absint( $_POST['jobs_per_page'] ) : 12,
            'default_layout'     => isset( $_POST['default_layout'] ) ? sanitize_text_field( wp_unslash( $_POST['default_layout'] ) ) : 'list',
            'default_columns'    => isset( $_POST['default_columns'] ) ? absint( $_POST['default_columns'] ) : 3,
            'primary_color'      => isset( $_POST['primary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['primary_color'] ) ) : '#2563eb',
            'secondary_color'    => isset( $_POST['secondary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['secondary_color'] ) ) : '#1e40af',
        ];

        update_option( self::OPTION_KEY, $settings );

        add_settings_error( 'jobmo_settings', 'jobmo_saved', __( 'Settings saved successfully.', 'job-monetizer' ), 'updated' );
    }

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings = get_option( self::OPTION_KEY, [] );
        $defaults = [
            'default_location'   => 'US',
            'default_niche_keywords' => Client::get_default_niche_keywords(),
            'default_sort_by'    => 'most_relevant',
            'default_job_type'   => 'all',
            'jobs_per_page'      => 12,
            'default_layout'     => 'list',
            'default_columns'    => 3,
            'primary_color'      => '#2563eb',
            'secondary_color'    => '#1e40af',
        ];
        $settings = wp_parse_args( $settings, $defaults );
        ?>
        <div class="wrap jobmo-admin-wrap">

            <!-- Header -->
            <div class="jobmo-admin-header">
                <h1>
                    <span class="jobmo-logo-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    </span>
                    <?php esc_html_e( 'Job Monetizer', 'job-monetizer' ); ?>
                </h1>
                <p class="jobmo-subtitle"><?php esc_html_e( 'Configure your job feed settings, display preferences, and branding.', 'job-monetizer' ); ?></p>
            </div>

            <?php settings_errors( 'jobmo_settings' ); ?>

            <!-- Tab Navigation -->
            <nav class="jobmo-tabs">
                <button type="button" class="jobmo-tab jobmo-tab--active" data-tab="settings">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                    <?php esc_html_e( 'Settings', 'job-monetizer' ); ?>
                </button>
                <button type="button" class="jobmo-tab" data-tab="usage">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
                    <?php esc_html_e( 'How to Use', 'job-monetizer' ); ?>
                </button>
                <button type="button" class="jobmo-tab" data-tab="faq">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <?php esc_html_e( 'FAQ', 'job-monetizer' ); ?>
                </button>
            </nav>

            <!-- ============ TAB: SETTINGS ============ -->
            <div class="jobmo-tab-panel jobmo-tab-panel--active" id="jobmo-panel-settings">
                <div class="jobmo-settings-grid">
                    <form method="post" action="" id="jobmo-settings-form">
                        <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>

                        <div class="jobmo-s-card">
                            <!-- Section: Job Filters -->
                            <div class="jobmo-s-section-header">
                                <div class="jobmo-s-section-icon icon-filters">
                                    <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M3 4a1 1 0 0 1 1-1h16a1 1 0 0 1 .8 1.6L15 12.33V19a1 1 0 0 1-.55.9l-4 2A1 1 0 0 1 9 21v-8.67L3.2 4.6A1 1 0 0 1 3 4z"/></svg>
                                </div>
                                <h2><?php esc_html_e( 'Job Filters', 'job-monetizer' ); ?></h2>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label for="default_location"><?php esc_html_e( 'Default Location', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Country code or location name for job results.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <input type="text" id="default_location" name="default_location"
                                           value="<?php echo esc_attr( $settings['default_location'] ); ?>" />
                                </div>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label for="default_niche_keywords"><?php esc_html_e( 'Niche Keywords', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Comma-separated keywords to target relevant jobs. More keywords = broader results.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <textarea id="default_niche_keywords" name="default_niche_keywords" rows="3"
                                              placeholder="e.g. software, technology, data science, marketing ..."><?php echo esc_textarea( $settings['default_niche_keywords'] ); ?></textarea>
                                </div>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label><?php esc_html_e( 'Default Sort Order', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'How job results are sorted by default.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <div class="jobmo-radio-group">
                                        <label class="jobmo-radio-option">
                                            <input type="radio" name="default_sort_by" value="most_relevant" <?php checked( $settings['default_sort_by'], 'most_relevant' ); ?> />
                                            <span><?php esc_html_e( 'Most Relevant', 'job-monetizer' ); ?></span>
                                        </label>
                                        <label class="jobmo-radio-option">
                                            <input type="radio" name="default_sort_by" value="newest" <?php checked( $settings['default_sort_by'], 'newest' ); ?> />
                                            <span><?php esc_html_e( 'Newest First', 'job-monetizer' ); ?></span>
                                        </label>
                                        <label class="jobmo-radio-option">
                                            <input type="radio" name="default_sort_by" value="high_cpa" <?php checked( $settings['default_sort_by'], 'high_cpa' ); ?> />
                                            <span><?php esc_html_e( 'Highest RPA', 'job-monetizer' ); ?></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label><?php esc_html_e( 'Default Job Type', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Choose which job types to display by default.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <div class="jobmo-radio-group">
                                        <label class="jobmo-radio-option">
                                            <input type="radio" name="default_job_type" value="all" <?php checked( $settings['default_job_type'], 'all' ); ?> />
                                            <span><?php esc_html_e( 'All Jobs (RPC & RPA)', 'job-monetizer' ); ?></span>
                                        </label>
                                        <label class="jobmo-radio-option">
                                            <input type="radio" name="default_job_type" value="cpa" <?php checked( $settings['default_job_type'], 'cpa' ); ?> />
                                            <span><?php esc_html_e( 'Only RPA Jobs', 'job-monetizer' ); ?></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label for="jobs_per_page"><?php esc_html_e( 'Jobs Per Page', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Number of jobs to load per page (1-100).', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <input type="number" id="jobs_per_page" name="jobs_per_page"
                                           value="<?php echo esc_attr( $settings['jobs_per_page'] ); ?>"
                                           min="1" max="100" />
                                </div>
                            </div>

                            <!-- Section: Display -->
                            <div class="jobmo-s-section-header">
                                <div class="jobmo-s-section-icon icon-display">
                                    <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M3 3h7v7H3V3zm0 11h7v7H3v-7zm11-11h7v7h-7V3zm0 11h7v7h-7v-7z"/></svg>
                                </div>
                                <h2><?php esc_html_e( 'Display', 'job-monetizer' ); ?></h2>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label><?php esc_html_e( 'Layout Style', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Choose between list or grid view for job cards.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <div class="jobmo-layout-switcher">
                                        <div class="jobmo-layout-option">
                                            <input type="radio" name="default_layout" id="layout_list" value="list" <?php checked( $settings['default_layout'], 'list' ); ?> />
                                            <label for="layout_list">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                                                <span><?php esc_html_e( 'List', 'job-monetizer' ); ?></span>
                                            </label>
                                        </div>
                                        <div class="jobmo-layout-option">
                                            <input type="radio" name="default_layout" id="layout_grid" value="grid" <?php checked( $settings['default_layout'], 'grid' ); ?> />
                                            <label for="layout_grid">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                                                <span><?php esc_html_e( 'Grid', 'job-monetizer' ); ?></span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label><?php esc_html_e( 'Feed Columns', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Number of columns on desktop (grid view).', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <div class="jobmo-columns-group">
                                        <div class="jobmo-column-slider-wrap">
                                            <input type="range" id="default_columns" name="default_columns"
                                                   min="1" max="4" step="1"
                                                   value="<?php echo esc_attr( $settings['default_columns'] ); ?>" />
                                            <span class="jobmo-col-value" id="col-value"><?php echo esc_html( $settings['default_columns'] ); ?></span>
                                        </div>
                                        <div class="jobmo-column-labels">
                                            <span>1</span><span>2</span><span>3</span><span>4</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Section: Branding -->
                            <div class="jobmo-s-section-header">
                                <div class="jobmo-s-section-icon icon-branding">
                                    <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                                </div>
                                <h2><?php esc_html_e( 'Branding', 'job-monetizer' ); ?></h2>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label><?php esc_html_e( 'Primary Color', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Used for buttons and accent highlights.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <div class="jobmo-color-item">
                                        <div class="jobmo-color-preview" style="background:<?php echo esc_attr( $settings['primary_color'] ); ?>;">
                                            <input type="color" id="primary_color" name="primary_color"
                                                   value="<?php echo esc_attr( $settings['primary_color'] ); ?>" />
                                        </div>
                                        <div class="jobmo-color-info">
                                            <div class="jobmo-color-meta">
                                                <span class="color-hex"><?php echo esc_html( $settings['primary_color'] ); ?></span>
                                                <button type="button" class="color-change"><?php esc_html_e( 'Change', 'job-monetizer' ); ?></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label">
                                    <label><?php esc_html_e( 'Secondary Color', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'Used for hover states and gradients.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <div class="jobmo-color-item">
                                        <div class="jobmo-color-preview" style="background:<?php echo esc_attr( $settings['secondary_color'] ); ?>;">
                                            <input type="color" id="secondary_color" name="secondary_color"
                                                   value="<?php echo esc_attr( $settings['secondary_color'] ); ?>" />
                                        </div>
                                        <div class="jobmo-color-info">
                                            <div class="jobmo-color-meta">
                                                <span class="color-hex"><?php echo esc_html( $settings['secondary_color'] ); ?></span>
                                                <button type="button" class="color-change"><?php esc_html_e( 'Change', 'job-monetizer' ); ?></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Section: Revenue Attribution -->
                            <div class="jobmo-s-section-header">
                                <div class="jobmo-s-section-icon icon-revenue">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                </div>
                                <h2><?php esc_html_e( 'Revenue Attribution', 'job-monetizer' ); ?></h2>
                            </div>

                            <div class="jobmo-s-row">
                                <div class="jobmo-s-label" style="flex:1;">
                                    <label><?php esc_html_e( 'Apply-Click Tracking', 'job-monetizer' ); ?></label>
                                    <p><?php esc_html_e( 'When a visitor clicks "Apply" on a job listing, they are redirected to the application page via a tracking URL that includes your site domain. This is how your site gets credited for valid applications and earns revenue. No separate API call is made — the attribution is built into the redirect URL.', 'job-monetizer' ); ?></p>
                                </div>
                                <div class="jobmo-s-control">
                                    <span class="jobmo-status-badge jobmo-status-badge--active"><?php esc_html_e( 'Active', 'job-monetizer' ); ?></span>
                                </div>
                            </div>

                            <!-- Save -->
                            <div class="jobmo-s-footer">
                                <button type="submit" class="jobmo-save-btn">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                    <?php esc_html_e( 'Save Changes', 'job-monetizer' ); ?>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ============ TAB: HOW TO USE ============ -->
            <div class="jobmo-tab-panel" id="jobmo-panel-usage">
                <div class="jobmo-usage-grid">

                    <!-- Gutenberg Blocks — shown first (recommended) -->
                    <div class="jobmo-card jobmo-card--featured">
                        <div class="jobmo-card-header">
                            <div class="jobmo-card-icon icon-block">
                                <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 3c1.93 0 3.5 1.57 3.5 3.5S13.93 13 12 13s-3.5-1.57-3.5-3.5S10.07 6 12 6zm7 13H5v-.23c0-.62.28-1.2.76-1.58C7.47 15.82 9.64 15 12 15s4.53.82 6.24 2.19c.48.38.76.97.76 1.58V19z"/></svg>
                            </div>
                            <h2 class="jobmo-card-title"><?php esc_html_e( 'Gutenberg Blocks', 'job-monetizer' ); ?></h2>
                            <span class="jobmo-sc-block__badge jobmo-sc-block__badge--block"><?php esc_html_e( 'Recommended', 'job-monetizer' ); ?></span>
                        </div>
                        <p class="jobmo-sc-block__desc"><?php esc_html_e( 'The easiest way to add jobs. Open the Block Editor, click the + inserter, and search for "Job". No shortcodes or code required.', 'job-monetizer' ); ?></p>

                        <div class="jobmo-blocks-grid">
                            <div class="jobmo-block-card">
                                <div class="jobmo-block-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg></div>
                                <h4><?php esc_html_e( 'Job Feed', 'job-monetizer' ); ?></h4>
                                <p><?php esc_html_e( 'Full job board with search, filters, and pagination. Best for dedicated job pages.', 'job-monetizer' ); ?></p>
                            </div>
                            <div class="jobmo-block-card">
                                <div class="jobmo-block-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></div>
                                <h4><?php esc_html_e( 'Job Banner', 'job-monetizer' ); ?></h4>
                                <p><?php esc_html_e( 'Featured job strip. Great for headers and between content sections.', 'job-monetizer' ); ?></p>
                            </div>
                            <div class="jobmo-block-card">
                                <div class="jobmo-block-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg></div>
                                <h4><?php esc_html_e( 'Job List Widget', 'job-monetizer' ); ?></h4>
                                <p><?php esc_html_e( 'Compact list for sidebars, footers, and widget areas.', 'job-monetizer' ); ?></p>
                            </div>
                            <div class="jobmo-block-card">
                                <div class="jobmo-block-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg></div>
                                <h4><?php esc_html_e( 'Inline Job Ads', 'job-monetizer' ); ?></h4>
                                <p><?php esc_html_e( 'In-content ads that blend with your article text.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>
                        <p class="jobmo-sc-block__desc" style="margin-top:12px;margin-bottom:0;"><?php esc_html_e( 'Click any block to select it, then use the sidebar settings panel to configure filters, layout, theme, and more.', 'job-monetizer' ); ?></p>
                    </div>

                    <!-- Shortcode Reference -->
                    <div class="jobmo-card">
                        <div class="jobmo-card-header">
                            <div class="jobmo-card-icon icon-shortcode">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
                            </div>
                            <h2 class="jobmo-card-title"><?php esc_html_e( 'Shortcode Reference', 'job-monetizer' ); ?></h2>
                        </div>

                        <div class="jobmo-shortcode-list">

                            <!-- jobmo_feed -->
                            <div class="jobmo-sc-block">
                                <div class="jobmo-sc-block__header">
                                    <span class="jobmo-sc-block__name">[jobmo_feed]</span>
                                    <span class="jobmo-sc-block__badge jobmo-sc-block__badge--main"><?php esc_html_e( 'Main Feed', 'job-monetizer' ); ?></span>
                                </div>
                                <p class="jobmo-sc-block__desc"><?php esc_html_e( 'Full job board with search, filters, pagination, and detail modal. Use this on your main job listing page.', 'job-monetizer' ); ?></p>

                                <div class="jobmo-shortcode-item">
                                    <span class="sc-label"><?php esc_html_e( 'Basic usage:', 'job-monetizer' ); ?></span>
                                    <div class="jobmo-code-wrap">
                                        <code>[jobmo_feed]</code>
                                        <button type="button" class="jobmo-copy-btn" title="Copy">
                                            <svg class="copy-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <svg class="check-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="jobmo-shortcode-item">
                                    <span class="sc-label"><?php esc_html_e( 'Full example:', 'job-monetizer' ); ?></span>
                                    <div class="jobmo-code-wrap">
                                        <code>[jobmo_feed niche_keywords="caregiver,nursing" location="US" layout="grid" columns="3" limit="12"]</code>
                                        <button type="button" class="jobmo-copy-btn" title="Copy">
                                            <svg class="copy-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <svg class="check-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="jobmo-shortcode-attrs">
                                    <strong><?php esc_html_e( 'Attributes:', 'job-monetizer' ); ?></strong>
                                    keyword, niche_keywords, location, job_type, layout, columns, limit
                                </div>
                            </div>

                            <hr class="jobmo-sc-divider" />

                            <!-- jobmo_widget -->
                            <div class="jobmo-sc-block">
                                <div class="jobmo-sc-block__header">
                                    <span class="jobmo-sc-block__name">[jobmo_widget]</span>
                                    <span class="jobmo-sc-block__badge jobmo-sc-block__badge--widget"><?php esc_html_e( 'Sidebar / Footer', 'job-monetizer' ); ?></span>
                                </div>
                                <p class="jobmo-sc-block__desc"><?php esc_html_e( 'Compact vertical job list for sidebars, footers, or any narrow area.', 'job-monetizer' ); ?></p>

                                <div class="jobmo-shortcode-item">
                                    <span class="sc-label"><?php esc_html_e( 'Example:', 'job-monetizer' ); ?></span>
                                    <div class="jobmo-code-wrap">
                                        <code>[jobmo_widget title="Tech Jobs" count="3" niche_keywords="technology" theme="dark"]</code>
                                        <button type="button" class="jobmo-copy-btn" title="Copy">
                                            <svg class="copy-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <svg class="check-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="jobmo-shortcode-attrs">
                                    <strong><?php esc_html_e( 'Attributes:', 'job-monetizer' ); ?></strong>
                                    title, count, niche_keywords, location, keyword, job_type, theme (light | dark)
                                </div>
                            </div>

                            <hr class="jobmo-sc-divider" />

                            <!-- jobmo_banner -->
                            <div class="jobmo-sc-block">
                                <div class="jobmo-sc-block__header">
                                    <span class="jobmo-sc-block__name">[jobmo_banner]</span>
                                    <span class="jobmo-sc-block__badge jobmo-sc-block__badge--banner"><?php esc_html_e( 'Banner / Header', 'job-monetizer' ); ?></span>
                                </div>
                                <p class="jobmo-sc-block__desc"><?php esc_html_e( 'Horizontal single-job banner strip for headers or between content.', 'job-monetizer' ); ?></p>

                                <div class="jobmo-shortcode-item">
                                    <span class="sc-label"><?php esc_html_e( 'Example:', 'job-monetizer' ); ?></span>
                                    <div class="jobmo-code-wrap">
                                        <code>[jobmo_banner label="Hot Job" niche_keywords="software" theme="light"]</code>
                                        <button type="button" class="jobmo-copy-btn" title="Copy">
                                            <svg class="copy-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <svg class="check-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="jobmo-shortcode-attrs">
                                    <strong><?php esc_html_e( 'Attributes:', 'job-monetizer' ); ?></strong>
                                    label, niche_keywords, location, keyword, job_type, theme (light | dark | accent)
                                </div>
                            </div>

                            <hr class="jobmo-sc-divider" />

                            <!-- jobmo_inline -->
                            <div class="jobmo-sc-block">
                                <div class="jobmo-sc-block__header">
                                    <span class="jobmo-sc-block__name">[jobmo_inline]</span>
                                    <span class="jobmo-sc-block__badge jobmo-sc-block__badge--inline"><?php esc_html_e( 'In-Content Ad', 'job-monetizer' ); ?></span>
                                </div>
                                <p class="jobmo-sc-block__desc"><?php esc_html_e( 'Sponsored jobs block that blends with article content.', 'job-monetizer' ); ?></p>

                                <div class="jobmo-shortcode-item">
                                    <span class="sc-label"><?php esc_html_e( 'Example:', 'job-monetizer' ); ?></span>
                                    <div class="jobmo-code-wrap">
                                        <code>[jobmo_inline count="3" niche_keywords="healthcare" keyword="nurse" theme="dark"]</code>
                                        <button type="button" class="jobmo-copy-btn" title="Copy">
                                            <svg class="copy-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <svg class="check-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="jobmo-shortcode-attrs">
                                    <strong><?php esc_html_e( 'Attributes:', 'job-monetizer' ); ?></strong>
                                    count, niche_keywords, location, keyword, job_type, theme (light | dark)
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Classic Widget -->
                    <div class="jobmo-card">
                        <div class="jobmo-card-header">
                            <div class="jobmo-card-icon icon-widget">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
                            </div>
                            <h2 class="jobmo-card-title"><?php esc_html_e( 'Classic Widget', 'job-monetizer' ); ?></h2>
                        </div>
                        <p class="jobmo-sc-block__desc"><?php esc_html_e( 'Go to Appearance > Widgets and drag "Job Monetizer: Jobs" into any widget area (sidebar, footer, header). No shortcode needed. You can configure title, count, style, niche keywords, and location directly in the widget settings.', 'job-monetizer' ); ?></p>
                    </div>

                </div>
            </div>

            <!-- ============ TAB: FAQ ============ -->
            <div class="jobmo-tab-panel" id="jobmo-panel-faq">
                <div class="jobmo-card">
                    <div class="jobmo-faq-list">
                        <div class="jobmo-faq-item active">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'What is Job Monetizer and how can I earn using it?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Job Monetizer is a free WordPress plugin that lets you display job ads on your website using a simple shortcode. Jobs are fetched from the Artha.Link network and shown to your visitors automatically. You earn revenue through Valid RPC (Revenue Per Click) or Valid RPA (Revenue Per Application). Only genuine, qualifying interactions count toward your earnings.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'What are the criteria for a Valid Click and a Valid Application?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'A Valid Click is a click made by a unique, real, non-automated person on a job listing URL approved by Artha.Link, directing the visitor to an active job posting.', 'job-monetizer' ); ?></p>
                                <p><strong><?php esc_html_e( 'The following are treated as Invalid Clicks and are not eligible for earnings:', 'job-monetizer' ); ?></strong></p>
                                <ul class="jobmo-faq-list-items">
                                    <li><strong><?php esc_html_e( 'Duplicate Clicks:', 'job-monetizer' ); ?></strong> <?php esc_html_e( 'If the same user clicks the same job listing more than once within 30 minutes, only the first click is counted.', 'job-monetizer' ); ?></li>
                                    <li><strong><?php esc_html_e( 'Fraudulent Clicks:', 'job-monetizer' ); ?></strong> <?php esc_html_e( 'Clicks produced by click farms, paid-to-click programs, or any method that does not involve a person genuinely looking for a job.', 'job-monetizer' ); ?></li>
                                    <li><strong><?php esc_html_e( 'Bot Clicks:', 'job-monetizer' ); ?></strong> <?php esc_html_e( 'Clicks from scripts, crawlers, or IP addresses that Artha.Link\'s systems identify as non-human.', 'job-monetizer' ); ?></li>
                                    <li><strong><?php esc_html_e( 'Expired Clicks:', 'job-monetizer' ); ?></strong> <?php esc_html_e( 'Clicks on a job posting that has already been paused or removed for more than 4 hours.', 'job-monetizer' ); ?></li>
                                    <li><strong><?php esc_html_e( 'Foreign Clicks:', 'job-monetizer' ); ?></strong> <?php esc_html_e( 'Clicks or applications must come from the same country as the job location. Traffic from a different country, as detected by IP or geo-location, is not eligible.', 'job-monetizer' ); ?></li>
                                </ul>
                                <p><strong><?php esc_html_e( 'Valid Applications:', 'job-monetizer' ); ?></strong> <?php esc_html_e( 'To qualify for RPA earnings, an application must come from a valid click and be accepted by the advertiser. Applications submitted by the site owner or any staff member do not qualify.', 'job-monetizer' ); ?></p>
                                <p><?php esc_html_e( 'Artha.Link determines click and application validity, and their reporting is final. The definitions above may be updated from time to time with notice through the platform.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Which countries does Job Monetizer support?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Job Monetizer currently supports job listings in the United States, India, the United Kingdom, and Germany. Set the country code in your settings or shortcode attributes (US, IN, GB, DE) to fetch location-specific jobs. Support for additional countries is being expanded through the Artha.Link network.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'How does Job Monetizer work?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Once installed, the plugin pulls job listings from the Artha.Link network based on your chosen filters (niche keywords, location, job type, etc.) and shows them on your site via a shortcode or Gutenberg block. When a real visitor clicks a job or submits an application that passes validation, revenue gets added to your account.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Why did some clicks not show up in my earnings?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Only valid clicks and applications count toward earnings. A click gets filtered out if it came from a bot, was a repeat click from the same visitor within 30 minutes, originated from a different country than the job location, hit a job that was already paused or expired, or was flagged by the fraud detection system. The Earnings page in your dashboard shows recorded activity, but the final credited amount is based on valid interactions only as reported by Artha.Link.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'What does each job listing show?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Each listing shows the job title, company name and logo, location, posted date, job category, job type, work mode (remote/onsite/hybrid), salary range, experience level, required skills, a short description, and an Apply Now button.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Do I need a job board website to use this?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Not at all. The plugin works on any WordPress site. Blogs, niche content sites, career resource pages, and industry portals all work well. You just add the shortcode to a page and the jobs appear.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Do job listings update on their own?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Yes, jobs are pulled from the API automatically and always reflect the latest data. You never need to manually add or remove listings.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Is Job Monetizer free to use?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Yes, completely free. No setup costs, no monthly fees. Install it, add the shortcode, and start earning from valid clicks and applications.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Can I show different jobs on different pages?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'Yes. Each shortcode placement supports its own filters, so one page can show remote tech jobs and another can show healthcare jobs. They work completely independently.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Will this plugin slow down my site?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'It should not. The plugin fetches job data efficiently from the API and the requests are lightweight. The impact on page load speed is minimal.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>

                        <div class="jobmo-faq-item">
                            <button type="button" class="jobmo-faq-question" >
                                <span><?php esc_html_e( 'Do I need coding skills to use Job Monetizer?', 'job-monetizer' ); ?></span>
                                <svg class="faq-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="jobmo-faq-answer">
                                <p><?php esc_html_e( 'No coding skills required. Install the plugin, configure the settings, and insert the shortcode. The plugin handles job fetching, display, click tracking, and valid RPC/RPA attribution automatically.', 'job-monetizer' ); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Help Footer -->
            <div class="jobmo-help-footer">
                <div class="jobmo-help-footer-main">
                    <div class="help-icon">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/></svg>
                    </div>
                    <div class="help-text">
                        <h3><?php esc_html_e( 'Still need help?', 'job-monetizer' ); ?></h3>
                        <p><a href="mailto:support@artha.link"><?php esc_html_e( 'Contact us', 'job-monetizer' ); ?></a> <?php esc_html_e( 'or', 'job-monetizer' ); ?> <a href="https://help.artha.link/" target="_blank"><?php esc_html_e( 'read more', 'job-monetizer' ); ?></a> <?php esc_html_e( 'in our comprehensive documentation.', 'job-monetizer' ); ?></p>
                        <p>
                            <a href="<?php echo esc_url( JOBMO_BUG_REPORT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Report a bug', 'job-monetizer' ); ?></a>
                            &nbsp;|&nbsp;
                            <a href="<?php echo esc_url( JOBMO_FEATURE_REQUEST_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request a feature', 'job-monetizer' ); ?></a>
                        </p>
                    </div>
                </div>
                <div class="jobmo-made-with">
                    <?php esc_html_e( 'Made with', 'job-monetizer' ); ?>
                    <span class="heart">&#9829;</span>
                    <?php esc_html_e( 'by', 'job-monetizer' ); ?>
                    <a href="https://artha.link/" target="_blank" rel="noopener">Artha.Link</a>
                </div>
            </div>

        </div>
        <?php
    }
}
