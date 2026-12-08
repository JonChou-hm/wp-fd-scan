<?php
/**
 * Admin Settings Page
 *
 * Registers the "Odoo Sync" admin menu with:
 *   - Settings tab  (Odoo credentials, sync options)
 *   - Sync Log tab  (recent sync history table)
 *   - Tools tab     (Test Connection, Sync All Now)
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Admin_Settings {

    /** @var self */
    private static $instance = null;

    const OPTION_KEY = 'storecanvas_settings';
    const MENU_SLUG  = 'printintegrator-sync';

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu',    [ $this, 'add_menu' ], 20 );
        add_action( 'admin_init',    [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );

        // Save settings → reset cached API
        add_action( 'update_option_' . self::OPTION_KEY, function () {
            if ( class_exists( 'StoreCanvas_Product_Sync' ) ) {
                StoreCanvas_Product_Sync::get_instance()->reset_api();
            }
        } );
    }

    // ------------------------------------------------------------------ //
    //  Menu                                                                //
    // ------------------------------------------------------------------ //

    public function add_menu() {
        add_submenu_page(
            storecanvas_admin_parent_slug(),
            __( 'PrintIntegrator Sync', 'printintegrator-sync' ),
            __( 'Sync', 'printintegrator-sync' ),
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'render_page' ]
        );
    }

    // ------------------------------------------------------------------ //
    //  Settings registration                                               //
    // ------------------------------------------------------------------ //

    public function register_settings() {
        register_setting( 'storecanvas_group', self::OPTION_KEY, [
            'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );
    }

    public function sanitize_settings( $input ) {
        $clean = [];
        $clean['odoo_url']         = esc_url_raw( trim( $input['odoo_url'] ?? '' ) );
        $clean['odoo_db']          = sanitize_text_field( $input['odoo_db'] ?? '' );
        $clean['odoo_username']    = sanitize_email( $input['odoo_username'] ?? '' ) ?: sanitize_text_field( $input['odoo_username'] ?? '' );
        $clean['odoo_password']    = sanitize_text_field( $input['odoo_password'] ?? '' );
        $clean['odoo_api_key']     = sanitize_text_field( $input['odoo_api_key'] ?? '' );
        $clean['odoo_location_id'] = absint( $input['odoo_location_id'] ?? 0 );
        $clean['sync_enabled']     = isset( $input['sync_enabled'] ) ? '1' : '0';
        $clean['require_sku']      = isset( $input['require_sku'] ) ? '1' : '0';
        $clean['log_retention']    = absint( $input['log_retention'] ?? 30 );
        return $clean;
    }

    // ------------------------------------------------------------------ //
    //  Assets                                                              //
    // ------------------------------------------------------------------ //

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, self::MENU_SLUG ) === false ) {
            return;
        }
        wp_enqueue_style(
            'storecanvas-sync-admin',
            STORECANVAS_PLUGIN_URL . 'assets/css/admin.css',
            [],
            STORECANVAS_VERSION
        );
        wp_enqueue_script(
            'storecanvas-sync-admin',
            STORECANVAS_PLUGIN_URL . 'assets/js/admin.js',
            [ 'jquery' ],
            STORECANVAS_VERSION,
            true
        );
        wp_localize_script( 'storecanvas-sync-admin', 'StoreCanvasSync', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'storecanvas_nonce' ),
            'strings'  => [
                'testing'     => __( 'Testing connection…', 'printintegrator-sync' ),
                'syncing'     => __( 'Syncing all products…', 'printintegrator-sync' ),
                'success'     => __( 'Success!', 'printintegrator-sync' ),
                'error'       => __( 'Error:', 'printintegrator-sync' ),
                'confirm_all' => __( 'This will sync ALL WooCommerce products to Odoo. Continue?', 'printintegrator-sync' ),
            ],
        ] );
    }

    // ------------------------------------------------------------------ //
    //  Page render                                                         //
    // ------------------------------------------------------------------ //

    public function render_page() {
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switcher.
        if ( ! in_array( $active_tab, array( 'settings', 'tools', 'log' ), true ) ) {
            $active_tab = 'settings';
        }
        $opts       = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $opts ) ) {
            $opts = array();
        }
        $stats = StoreCanvas_Logger::get_stats();
        ?>
        <div class="wrap odoo-sync-wrap">
            <h1 class="odoo-sync-title">
                <span class="odoo-sync-logo">🔄</span>
                <?php esc_html_e( 'PrintIntegrator Sync', 'printintegrator-sync' ); ?>
                <span class="odoo-sync-version">v<?php echo esc_html( STORECANVAS_VERSION ); ?></span>
            </h1>

            <!-- Stats bar -->
            <div class="odoo-stats-bar">
                <div class="odoo-stat">
                    <span class="odoo-stat-number"><?php echo esc_html( $stats['total'] ); ?></span>
                    <span class="odoo-stat-label"><?php esc_html_e( 'Total Syncs', 'printintegrator-sync' ); ?></span>
                </div>
                <div class="odoo-stat odoo-stat--success">
                    <span class="odoo-stat-number"><?php echo esc_html( $stats['success'] ); ?></span>
                    <span class="odoo-stat-label"><?php esc_html_e( 'Successful', 'printintegrator-sync' ); ?></span>
                </div>
                <div class="odoo-stat odoo-stat--error">
                    <span class="odoo-stat-number"><?php echo esc_html( $stats['failed'] ); ?></span>
                    <span class="odoo-stat-label"><?php esc_html_e( 'Failed', 'printintegrator-sync' ); ?></span>
                </div>
                <div class="odoo-stat">
                    <span class="odoo-stat-number odoo-stat-date">
                        <?php echo $stats['last'] ? esc_html( human_time_diff( strtotime( $stats['last'] ), current_time( 'timestamp' ) ) . ' ago' ) : '—'; ?>
                    </span>
                    <span class="odoo-stat-label"><?php esc_html_e( 'Last Sync', 'printintegrator-sync' ); ?></span>
                </div>
            </div>

            <!-- Tabs -->
            <nav class="nav-tab-wrapper odoo-tabs">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ) ); ?>"
                   class="nav-tab <?php echo $active_tab === 'settings' ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Settings', 'printintegrator-sync' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=tools' ) ); ?>"
                   class="nav-tab <?php echo $active_tab === 'tools' ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Tools', 'printintegrator-sync' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=log' ) ); ?>"
                   class="nav-tab <?php echo $active_tab === 'log' ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( 'Sync Log', 'printintegrator-sync' ); ?>
                </a>
            </nav>

            <div class="odoo-tab-content">
                <?php
                if ( $active_tab === 'settings' ) {
                    $this->render_settings_tab( $opts );
                } elseif ( $active_tab === 'tools' ) {
                    $this->render_tools_tab();
                } elseif ( $active_tab === 'log' ) {
                    $this->render_log_tab();
                }
                ?>
            </div>
        </div>
        <?php
    }

    // ── Settings Tab ─────────────────────────────────────────────────── //

    private function render_settings_tab( $opts ) {
        ?>
        <form method="post" action="options.php">
            <?php settings_fields( 'storecanvas_group' ); ?>

            <!-- Odoo Connection -->
            <div class="odoo-card">
                <h2 class="odoo-card-title"><?php esc_html_e( 'Design Studio Core Connection', 'printintegrator-sync' ); ?></h2>
                <p class="odoo-card-desc">
                    <?php esc_html_e( 'Enter your Design Studio URL and credentials. This plugin does not contact that server until you save settings, test the connection, or connect a store.', 'printintegrator-sync' ); ?>
                </p>
                <table class="form-table odoo-form-table">
                    <tr>
                        <th><?php esc_html_e( 'Platform URL', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[odoo_url]"
                                   value="<?php echo esc_attr( $opts['odoo_url'] ?? '' ); ?>"
                                   placeholder="https://platform.example.com"
                                   class="regular-text" id="odoo_url" />
                            <p class="description"><?php esc_html_e( 'Your Core Platform URL (no trailing slash).', 'printintegrator-sync' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Database', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[odoo_db]"
                                   value="<?php echo esc_attr( $opts['odoo_db'] ?? '' ); ?>"
                                   placeholder="mycompany"
                                   class="regular-text" id="odoo_db" />
                            <p class="description"><?php esc_html_e( 'Database name. For cloud hosted instances it is usually your subdomain.', 'printintegrator-sync' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Username / Email', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[odoo_username]"
                                   value="<?php echo esc_attr( $opts['odoo_username'] ?? '' ); ?>"
                                   placeholder="admin@mycompany.com"
                                   class="regular-text" id="odoo_username"/>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'API Key (recommended)', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[odoo_api_key]"
                                   value="<?php echo esc_attr( $opts['odoo_api_key'] ?? '' ); ?>"
                                   placeholder="Platform API key"
                                   class="regular-text" id="odoo_api_key" autocomplete="new-password"/>
                            <p class="description">
                                <?php esc_html_e( 'Settings → Technical → API Keys → New. Recommended over password.', 'printintegrator-sync' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Password (fallback)', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[odoo_password]"
                                   value="<?php echo esc_attr( $opts['odoo_password'] ?? '' ); ?>"
                                   class="regular-text" id="odoo_password" autocomplete="new-password"/>
                            <p class="description"><?php esc_html_e( 'Used only if API Key is empty.', 'printintegrator-sync' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Stock Location ID', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[odoo_location_id]"
                                   value="<?php echo esc_attr( $opts['odoo_location_id'] ?? '' ); ?>"
                                   placeholder="8"
                                   class="small-text" id="odoo_location_id"/>
                            <p class="description">
                                <?php esc_html_e( 'Stock location ID to use for stock updates (e.g. WH/Stock = 8). Leave 0 to skip stock sync.', 'printintegrator-sync' ); ?>
                                <br/><em><?php esc_html_e( 'Find it: Inventory → Configuration → Warehouses → click WH/Stock → check the URL for the id.', 'printintegrator-sync' ); ?></em>
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Sync Options -->
            <div class="odoo-card">
                <h2 class="odoo-card-title">⚡ <?php esc_html_e( 'Sync Options', 'printintegrator-sync' ); ?></h2>
                <table class="form-table odoo-form-table">
                    <tr>
                        <th><?php esc_html_e( 'Auto-Sync', 'printintegrator-sync' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sync_enabled]"
                                       value="1" <?php checked( $opts['sync_enabled'] ?? '0', '1' ); ?> id="sync_enabled"/>
                                <?php esc_html_e( 'Automatically push products to the Design Studio when created or updated in WooCommerce.', 'printintegrator-sync' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Require SKU', 'printintegrator-sync' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[require_sku]"
                                       value="1" <?php checked( $opts['require_sku'] ?? '0', '1' ); ?> id="require_sku"/>
                                <?php esc_html_e( 'Skip products with no SKU (do not create them in Odoo).', 'printintegrator-sync' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Log Retention (days)', 'printintegrator-sync' ); ?></th>
                        <td>
                            <input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[log_retention]"
                                   value="<?php echo esc_attr( $opts['log_retention'] ?? 30 ); ?>"
                                   class="small-text" min="1" max="365" id="log_retention"/>
                            <p class="description"><?php esc_html_e( 'Sync log rows older than this many days are automatically deleted.', 'printintegrator-sync' ); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <?php submit_button( __( 'Save Settings', 'printintegrator-sync' ), 'primary odoo-save-btn' ); ?>
        </form>
        <?php
    }

    // ── Tools Tab ────────────────────────────────────────────────────── //

    private function render_tools_tab() {
        ?>
        <div class="odoo-card">
            <h2 class="odoo-card-title">🔌 <?php esc_html_e( 'Test Connection', 'printintegrator-sync' ); ?></h2>
            <p><?php esc_html_e( 'Verify that WordPress can reach your Odoo instance with the saved credentials.', 'printintegrator-sync' ); ?></p>
            <button id="odoo-test-connection" class="button button-secondary odoo-btn">
                <?php esc_html_e( 'Test Connection', 'printintegrator-sync' ); ?>
            </button>
            <div id="odoo-test-result" class="odoo-result" style="display:none;"></div>
        </div>

        <div class="odoo-card">
            <h2 class="odoo-card-title">🔄 <?php esc_html_e( 'Sync All Products Now', 'printintegrator-sync' ); ?></h2>
            <p>
                <?php esc_html_e( 'Push all published WooCommerce products to Odoo immediately. Products are matched by SKU — existing Odoo products are updated, unmatched ones are created.', 'printintegrator-sync' ); ?>
            </p>
            <button id="odoo-sync-all" class="button button-primary odoo-btn">
                <?php esc_html_e( 'Sync All Products', 'printintegrator-sync' ); ?>
            </button>
            <div id="odoo-sync-result" class="odoo-result" style="display:none;"></div>
        </div>

        <div class="odoo-card">
            <h2 class="odoo-card-title">ℹ️ <?php esc_html_e( 'How It Works', 'printintegrator-sync' ); ?></h2>
            <ol class="odoo-how-it-works">
                <li><strong><?php esc_html_e( 'Auto-Sync (real-time)', 'printintegrator-sync' ); ?></strong> — <?php esc_html_e( 'Every time you save a product in WooCommerce, it is immediately pushed to Odoo.', 'printintegrator-sync' ); ?></li>
                <li><strong><?php esc_html_e( 'SKU Matching', 'printintegrator-sync' ); ?></strong> — <?php esc_html_e( 'Odoo products are matched by SKU (Internal Reference). If no match is found, a new product is created in Odoo.', 'printintegrator-sync' ); ?></li>
                <li><strong><?php esc_html_e( 'Stock Sync', 'printintegrator-sync' ); ?></strong> — <?php esc_html_e( 'Stock quantities are pushed via Odoo\'s stock.quant inventory mechanism (same as Odoo\'s own inventory adjustment).', 'printintegrator-sync' ); ?></li>
                <li><strong><?php esc_html_e( 'Scheduled Sync', 'printintegrator-sync' ); ?></strong> — <?php esc_html_e( 'WP-Cron runs a full product sync every hour as a safety net.', 'printintegrator-sync' ); ?></li>
            </ol>
        </div>
        <?php
    }

    // ── Sync Log Tab ──────────────────────────────────────────────────── //

    private function render_log_tab() {
        $rows = StoreCanvas_Logger::get_recent( 100 );
        ?>
        <div class="odoo-card">
            <h2 class="odoo-card-title">📋 <?php esc_html_e( 'Recent Sync History', 'printintegrator-sync' ); ?></h2>
            <?php if ( empty( $rows ) ) : ?>
                <p class="odoo-empty-state">
                    <?php esc_html_e( 'No sync records yet. Save a product or click "Sync All Products" to get started.', 'printintegrator-sync' ); ?>
                </p>
            <?php else : ?>
                <div class="odoo-table-wrap">
                    <table class="widefat odoo-log-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Date', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'Trigger', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'WC Product', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'SKU', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'Odoo ID', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'Action', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'Stock', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'State', 'printintegrator-sync' ); ?></th>
                                <th><?php esc_html_e( 'Error', 'printintegrator-sync' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $rows as $row ) :
                                $state_class = $row['state'] === 'success' ? 'odoo-badge--success' : 'odoo-badge--error';
                                $action_map = array(
                                    'created' => 'odoo-badge--info',
                                    'updated' => 'odoo-badge--warning',
                                    'skipped' => 'odoo-badge--muted',
                                );
                                $action_key   = $row['action'] ?? '';
                                $action_class = $action_map[ $action_key ] ?? '';
                            ?>
                                <tr>
                                    <td><?php echo esc_html( $row['sync_date'] ); ?></td>
                                    <td><span class="odoo-badge odoo-badge--muted"><?php echo esc_html( $row['trigger_type'] ); ?></span></td>
                                    <td>
                                        <?php if ( $row['wc_product_id'] ) : ?>
                                            <a href="<?php echo esc_url( get_edit_post_link( $row['wc_product_id'] ) ); ?>">
                                                <?php echo esc_html( $row['wc_name'] ?: '#' . $row['wc_product_id'] ); ?>
                                            </a>
                                        <?php else : ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?php echo esc_html( $row['wc_sku'] ?: '—' ); ?></code></td>
                                    <td><?php echo $row['odoo_id'] ? esc_html( $row['odoo_id'] ) : '—'; ?></td>
                                    <td>
                                        <?php if ( $row['action'] ) : ?>
                                            <span class="odoo-badge <?php echo esc_attr( $action_class ); ?>">
                                                <?php echo esc_html( $row['action'] ); ?>
                                            </span>
                                        <?php else : ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $row['stock_sent'] !== null ? esc_html( number_format( $row['stock_sent'], 0 ) ) : '—'; ?></td>
                                    <td><span class="odoo-badge <?php echo esc_attr( $state_class ); ?>"><?php echo esc_html( $row['state'] ); ?></span></td>
                                    <td class="odoo-error-cell">
                                        <?php echo $row['error_message'] ? '<span title="' . esc_attr( $row['error_message'] ) . '">⚠️</span>' : '—'; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
