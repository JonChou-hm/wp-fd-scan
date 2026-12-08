<?php
/**
 * Class StoreCanvas_Store_Setup
 *
 * Adds a "Create Store" admin page to the WordPress sidebar.
 * When the merchant submits the form:
 *   1. A WooCommerce REST API key (consumer_key + consumer_secret) is auto-generated.
 *   2. The key pair is POSTed to Odoo's /wordpress/auth/callback endpoint so that
 *      Odoo creates / updates the wordpress.store.instance record automatically.
 *   3. The page then shows the Odoo wordpress_store module inside an <iframe>.
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Store_Setup {

    private static ?self $instance = null;

    public static function get_instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Menu is registered in storecanvas-sync.php. External servers are
        // contacted only after the administrator submits the setup form.
        add_action( 'admin_post_storecanvas_create_store', [ $this, 'handle_create_store' ] );
        add_action( 'admin_post_storecanvas_set_portal_credentials', [ $this, 'handle_set_portal_credentials' ] );
        add_action( 'admin_post_storecanvas_delete_store', [ $this, 'handle_delete_store' ] );
        add_action( 'admin_enqueue_scripts',        [ $this, 'enqueue_assets' ] );
    }

    // ── Admin menu ────────────────────────────────────────────────────── //

    public function register_menu(): void {
        // Menu is registered in storecanvas-sync.php under WooCommerce or Settings.
    }

    // ── Assets ────────────────────────────────────────────────────────── //

    public function enqueue_assets( string $hook ): void {
        if ( strpos( $hook, 'storecanvas-store-setup' ) === false ) {
            return;
        }
        $version = defined( 'STORECANVAS_VERSION' ) ? STORECANVAS_VERSION : '1.6.0';
        wp_enqueue_style(
            'storecanvas-store-setup',
            STORECANVAS_PLUGIN_URL . 'assets/css/storecanvas-store-setup.css',
            [],
            $version
        );
        wp_enqueue_script(
            'storecanvas-store-setup',
            STORECANVAS_PLUGIN_URL . 'assets/js/store-setup.js',
            [],
            $version,
            true
        );
    }

    // ── Page render ───────────────────────────────────────────────────── //

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Only site administrators can access PrintIntegrator.', 'printintegrator-sync' ) );
        }
        global $wpdb;
        $opts        = get_option( 'storecanvas_settings', array() );
        if ( ! is_array( $opts ) ) {
            $opts = array();
        }
        $odoo_url    = rtrim( $opts['odoo_url'] ?? '', '/' );
        $uid         = get_current_user_id();
        
        $success_msg = get_transient( 'storecanvas_store_setup_success_' . $uid );
        $error_msg   = get_transient( 'storecanvas_store_setup_error_'   . $uid );

        delete_transient( 'storecanvas_store_setup_success_' . $uid );
        delete_transient( 'storecanvas_store_setup_error_'   . $uid );

        $keys = array();
        if ( class_exists( 'WooCommerce' ) ) {
            $like_pattern = $wpdb->esc_like( 'Odoo WordPress Editor' ) . '%';
            $keys = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}woocommerce_api_keys WHERE user_id = %d AND description NOT LIKE %s",
                    $uid,
                    $like_pattern
                )
            );
        }

        $has_custom_store = false;
        foreach ( $keys as $k ) {
            if ( strpos( strtolower( $k->description ), 'print integrator' ) === false ) {
                $has_custom_store = true;
                break;
            }
        }

        if ( $has_custom_store ) {
            $keys = array_values( array_filter( $keys, function( $k ) {
                return strpos( strtolower( $k->description ), 'print integrator' ) === false;
            } ) );
        }

        $current_user = wp_get_current_user();

        ?>
        <div class="wrap odoo-store-wrap">
            <?php if ( $success_msg ) : ?>
                <div class="odoo-notice odoo-notice--success">
                    <span class="odoo-notice-icon">✅</span>
                    <?php echo esc_html( $success_msg ); ?>
                </div>
            <?php endif; ?>

            <?php if ( $error_msg ) : ?>
                <div class="odoo-notice odoo-notice--error">
                    <span class="odoo-notice-icon">❌</span>
                    <?php echo esc_html( $error_msg ); ?>
                </div>
            <?php endif; ?>

            <?php if ( $odoo_url ) : ?>
                <div class="odoo-notice odoo-notice--success" style="margin-bottom: 20px;">
                    <span class="odoo-notice-icon">✅</span>
                    <?php
                    printf(
                        /* translators: 1: Design Studio URL, 2: database name */
                        esc_html__( 'Using Design Studio at %1$s (database: %2$s).', 'printintegrator-sync' ),
                        esc_html( $odoo_url ),
                        esc_html( $opts['odoo_db'] ?? '' )
                    );
                    ?>
                </div>
            <?php endif; ?>

            <div class="pi-setup-hero odoo-header-section">
                <div>
                    <span class="pi-setup-eyebrow"><?php esc_html_e( 'PrintIntegrator', 'printintegrator-sync' ); ?></span>
                    <h1 class="odoo-store-title"><?php esc_html_e( 'Which store do you want to manage?', 'printintegrator-sync' ); ?></h1>
                    <p class="odoo-store-subtitle"><?php esc_html_e( 'Select a store below to open its Design Studio workspace.', 'printintegrator-sync' ); ?></p>
                </div>
                <a href="#odoo-create-store-wrap" class="odoo-btn odoo-btn-add storecanvas-add-store">
                    + <?php esc_html_e( 'Add Store', 'printintegrator-sync' ); ?>
                </a>
            </div>

            <?php if ( ! empty( $keys ) ) : ?>
                <div class="odoo-store-grid">
                    <?php foreach ( $keys as $key ) : 
                        // Extract store name from description or default to generic name
                        $store_name = str_replace( ['Odoo Integration — ', 'Design Studio Integration — '], '', $key->description );
                        if ( empty( trim( $store_name ) ) ) {
                            $store_name = 'My Store';
                        }
                    ?>
                        <div class="odoo-store-card">
                            <div class="odoo-card-header">
                                <div class="odoo-card-avatar" aria-hidden="true">
                                    <?php echo esc_html( strtoupper( substr( trim( $store_name ), 0, 2 ) ) ); ?>
                                </div>
                                <div class="odoo-card-badge odoo-badge--success">
                                    <?php esc_html_e( 'Connected', 'printintegrator-sync' ); ?>
                                </div>
                            </div>
                            <div class="odoo-card-body">
                                <h2 class="odoo-card-title"><?php echo esc_html( $store_name ); ?></h2>
                                <p class="odoo-card-url"><?php echo esc_url( get_site_url() ); ?></p>
                            <?php
                                $odoo_store_id = get_user_meta( $uid, 'odoo_store_id_key_' . $key->key_id, true );
                                if ( ! $odoo_store_id && $odoo_url ) {
                                    $resolved = $this->resolve_store_id_for_key( $odoo_url, $store_name, $current_user );
                                    if ( $resolved ) {
                                        $odoo_store_id = $resolved;
                                        update_user_meta( $uid, 'odoo_store_id_key_' . $key->key_id, (int) $odoo_store_id );
                                    }
                                }
                                $portal_creds  = self::get_store_portal_credentials( $uid, (int) $key->key_id );
                                $login_url     = $portal_creds['login_url'];
                                // Always prefer the currently configured Odoo base URL (avoids stale :8070 links).
                                if ( $odoo_store_id && $odoo_url ) {
                                    $login_url = trailingslashit( $odoo_url ) . 'design-studio/login/' . intval( $odoo_store_id );
                                } elseif ( $login_url && $odoo_url ) {
                                    $login_url = preg_replace( '#^https?://[^/]+#', rtrim( $odoo_url, '/' ), $login_url, 1 );
                                }
                                $manage_url = $login_url ?: ( $odoo_url ? ( trailingslashit( $odoo_url ) . 'design-studio/login/' . intval( $odoo_store_id ) ) : '' );
                                $collection_url = self::get_collection_page_url( $odoo_url, (int) $odoo_store_id );
                                $owns_store_login = self::user_owns_store_login( $current_user, $portal_creds['portal_login'] ?? '' );
                            ?>
                            <?php if ( ! empty( $portal_creds['portal_login'] ) ) : ?>
                                <div class="odoo-card-credentials">
                                    <p><strong><?php esc_html_e( 'Store login:', 'printintegrator-sync' ); ?></strong>
                                        <?php echo esc_html( $portal_creds['portal_login'] ); ?></p>
                                    <p><strong><?php esc_html_e( 'Store password:', 'printintegrator-sync' ); ?></strong>
                                        <?php esc_html_e( 'Saved (hidden). Use Set / Update Login to change it.', 'printintegrator-sync' ); ?></p>
                                    <p class="description"><?php esc_html_e( 'These credentials work only for this store.', 'printintegrator-sync' ); ?></p>
                                </div>
                            <?php endif; ?>
                            </div>
                            <div class="odoo-card-actions">
                                <a href="<?php echo esc_url( $manage_url ); ?>" target="_blank" class="odoo-btn odoo-btn-primary">
                                    <span class="odoo-btn-icon" aria-hidden="true">🎨</span>
                                    <?php esc_html_e( 'Open Design Studio', 'printintegrator-sync' ); ?>
                                </a>
                                <div class="odoo-card-actions-row">
                                <?php if ( $owns_store_login ) : ?>
                                <a href="#odoo-creds-<?php echo esc_attr( (string) $key->key_id ); ?>" class="odoo-btn odoo-btn-secondary storecanvas-toggle-creds" data-target="odoo-creds-<?php echo esc_attr( (string) $key->key_id ); ?>">
                                    <span class="odoo-btn-icon" aria-hidden="true">⚙️</span>
                                    <?php esc_html_e( 'Update Login', 'printintegrator-sync' ); ?>
                                </a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( $collection_url ?: get_site_url() ); ?>" target="_blank" class="odoo-btn odoo-btn-tertiary" <?php echo $collection_url ? '' : 'title="' . esc_attr__( 'Link this store to Odoo to open the collection page.', 'printintegrator-sync' ) . '"'; ?>>
                                    <?php esc_html_e( 'View Live Store', 'printintegrator-sync' ); ?> ↗
                                </a>
                                </div>
                                <?php if ( ! $owns_store_login ) : ?>
                                <p class="description"><?php esc_html_e( 'Only the store login owner can change this password.', 'printintegrator-sync' ); ?></p>
                                <?php endif; ?>
                            </div>
                            <?php if ( $owns_store_login ) : ?>
                            <div id="odoo-creds-<?php echo esc_attr( (string) $key->key_id ); ?>" class="odoo-card-credentials-form" style="display:none;">
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                    <?php wp_nonce_field( 'storecanvas_set_portal_credentials_nonce', 'storecanvas_nonce' ); ?>
                                    <input type="hidden" name="action" value="storecanvas_set_portal_credentials">
                                    <input type="hidden" name="key_id" value="<?php echo esc_attr( (string) $key->key_id ); ?>">
                                    <input type="hidden" name="store_id" value="<?php echo esc_attr( (string) $odoo_store_id ); ?>">
                                    <input type="hidden" name="store_name" value="<?php echo esc_attr( $store_name ); ?>">
                                    <?php if ( ! $odoo_store_id ) : ?>
                                        <p class="description" style="color:#b32d2e;">
                                            <?php esc_html_e( 'This store is not linked yet. Saving will link it automatically.', 'printintegrator-sync' ); ?>
                                        </p>
                                    <?php endif; ?>
                                    <p>
                                        <label><?php esc_html_e( 'Design Studio login email', 'printintegrator-sync' ); ?></label><br>
                                        <input type="email" name="portal_login" class="regular-text" required readonly
                                               value="<?php echo esc_attr( $current_user->user_email ); ?>">
                                    </p>
                                    <?php if ( ! empty( $portal_creds['password_is_set'] ) ) : ?>
                                    <p>
                                        <label><?php esc_html_e( 'Current password', 'printintegrator-sync' ); ?></label><br>
                                        <input type="password" name="current_password" class="regular-text" required autocomplete="current-password">
                                    </p>
                                    <?php else : ?>
                                    <p class="description"><?php esc_html_e( 'First time setting your login here — enter your new password below.', 'printintegrator-sync' ); ?></p>
                                    <?php endif; ?>
                                    <p>
                                        <label><?php esc_html_e( 'New password', 'printintegrator-sync' ); ?></label><br>
                                        <input type="password" name="portal_password" class="regular-text" required minlength="8" autocomplete="new-password">
                                    </p>
                                    <p>
                                        <label><?php esc_html_e( 'Confirm password', 'printintegrator-sync' ); ?></label><br>
                                        <input type="password" name="portal_password_confirm" class="regular-text" required minlength="8" autocomplete="new-password">
                                    </p>
                                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Save Store Login', 'printintegrator-sync' ); ?></button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- ── Create store form (Hidden by default if stores exist) ───────────────────────────── -->
            <div id="odoo-create-store-wrap" style="<?php echo empty( $keys ) ? 'display:block;' : 'display:none; margin-top: 40px;'; ?>">
                <div class="odoo-card-form">
                    <h2 class="odoo-card-form-title">
                        🏪 <?php esc_html_e( 'Create a New Store Connection', 'printintegrator-sync' ); ?>
                    </h2>

                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="odoo-create-store-form">
                        <?php wp_nonce_field( 'storecanvas_create_store_nonce', 'storecanvas_nonce' ); ?>
                        <input type="hidden" name="action" value="storecanvas_create_store">

                        <table class="form-table odoo-form-table">
                            <tr>
                                <th scope="row">
                                    <label for="store_name">
                                        <?php esc_html_e( 'Store Name', 'printintegrator-sync' ); ?>
                                        <span class="odoo-required">*</span>
                                    </label>
                                </th>
                                <td>
                                    <input type="text" id="store_name" name="store_name" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. My WooCommerce Store', 'printintegrator-sync' ); ?>" required />
                                    <p class="description"><?php esc_html_e( 'A friendly name for this store in Odoo.', 'printintegrator-sync' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="studio_login_email">
                                        <?php esc_html_e( 'Design Studio Login Email', 'printintegrator-sync' ); ?>
                                        <span class="odoo-required">*</span>
                                    </label>
                                </th>
                                <td>
                                    <input type="email" id="studio_login_email" name="studio_login_email" class="regular-text"
                                           value="<?php echo esc_attr( $current_user->user_email ); ?>" required readonly />
                                    <p class="description"><?php esc_html_e( 'Must match your WordPress account email.', 'printintegrator-sync' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="studio_password">
                                        <?php esc_html_e( 'Design Studio Password', 'printintegrator-sync' ); ?>
                                        <span class="odoo-required">*</span>
                                    </label>
                                </th>
                                <td>
                                    <input type="password" id="studio_password" name="studio_password" class="regular-text" required minlength="8" autocomplete="new-password" />
                                    <p class="description"><?php esc_html_e( 'Choose a password for this store only (min 8 characters).', 'printintegrator-sync' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="studio_password_confirm">
                                        <?php esc_html_e( 'Confirm Password', 'printintegrator-sync' ); ?>
                                        <span class="odoo-required">*</span>
                                    </label>
                                </th>
                                <td>
                                    <input type="password" id="studio_password_confirm" name="studio_password_confirm" class="regular-text" required minlength="8" autocomplete="new-password" />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="store_url">
                                        <?php esc_html_e( 'Store URL', 'printintegrator-sync' ); ?>
                                        <span class="odoo-required">*</span>
                                    </label>
                                </th>
                                <td>
                                    <input type="url" id="store_url" name="store_url" class="regular-text" value="<?php echo esc_url( get_site_url() ); ?>" required />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="studio_url">
                                        <?php esc_html_e( 'Design Studio URL', 'printintegrator-sync' ); ?>
                                        <span class="odoo-required">*</span>
                                    </label>
                                </th>
                                <td>
                                    <input type="url" id="studio_url" name="studio_url" class="regular-text"
                                           value="<?php echo esc_url( $odoo_url ); ?>"
                                           placeholder="https://studio.example.com" required />
                                    <p class="description"><?php esc_html_e( 'Your Odoo / Design Studio base URL. Nothing is sent until you submit this form.', 'printintegrator-sync' ); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="studio_db"><?php esc_html_e( 'Design Studio database', 'printintegrator-sync' ); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="studio_db" name="studio_db" class="regular-text"
                                           value="<?php echo esc_attr( $opts['odoo_db'] ?? '' ); ?>" />
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Authorization', 'printintegrator-sync' ); ?></th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="storecanvas_external_consent" value="1" required />
                                        <?php esc_html_e( 'I authorize this plugin to send this site URL, my admin email, generated WooCommerce API keys, and the store login I enter to the Design Studio URL above. This does not happen until I click the button.', 'printintegrator-sync' ); ?>
                                    </label>
                                </td>
                            </tr>
                        </table>

                        <p class="submit" style="text-align: center; margin-top: 20px;">
                            <button type="submit" id="odoo-submit-btn" class="button button-primary odoo-submit-btn">
                                🚀 <?php esc_html_e( 'Create Store & Launch Design Studio', 'printintegrator-sync' ); ?>
                            </button>
                        </p>
                    </form>
                </div>
            </div>
        </div>

        <?php
    }

    // ── Form handler ──────────────────────────────────────────────────── //

    private static function user_owns_store_login( WP_User $user, string $portal_login ) : bool {
        if ( ! $portal_login ) {
            return true;
        }
        return strtolower( $user->user_email ) === strtolower( $portal_login );
    }

    private static function save_store_portal_credentials( int $uid, int $key_id, array $body ) : void {
        if ( ! empty( $body['login_url'] ) ) {
            update_user_meta( $uid, 'odoo_login_url_key_' . $key_id, esc_url_raw( $body['login_url'] ) );
        }
        if ( ! empty( $body['portal_login'] ) ) {
            update_user_meta( $uid, 'odoo_portal_login_key_' . $key_id, sanitize_email( $body['portal_login'] ) );
        }
        update_user_meta( $uid, 'odoo_portal_password_set_key_' . $key_id, '1' );
        delete_user_meta( $uid, 'odoo_portal_password_key_' . $key_id );
    }

    private static function get_store_portal_credentials( int $uid, int $key_id ) : array {
        return [
            'portal_login'    => (string) get_user_meta( $uid, 'odoo_portal_login_key_' . $key_id, true ),
            'password_is_set' => (bool) get_user_meta( $uid, 'odoo_portal_password_set_key_' . $key_id, true ),
            'login_url'       => (string) get_user_meta( $uid, 'odoo_login_url_key_' . $key_id, true ),
        ];
    }

    /**
     * Public Odoo collection page for shoppers (not the WP blog homepage).
     */
    private static function get_collection_page_url( string $odoo_base_url, int $store_id ) : string {
        $odoo_base_url = rtrim( $odoo_base_url, '/' );
        if ( $odoo_base_url && $store_id ) {
            return sprintf( '%s/wordpress/shop?store_id=%d', $odoo_base_url, $store_id );
        }
        return '';
    }

    private function resolve_store_id_for_key( string $odoo_base_url, string $store_name, WP_User $user ) {
        $body = $this->create_odoo_store_draft(
            $odoo_base_url,
            $store_name,
            get_site_url(),
            $user->user_email,
            $user->display_name,
            [
                'portal_login' => $user->user_email,
            ]
        );
        if ( is_wp_error( $body ) ) {
            return 0;
        }
        return (int) ( $body['store_id'] ?? 0 );
    }

    private static function get_odoo_db(): string {
        $opts = get_option( 'storecanvas_settings', array() );
        return trim( (string) ( $opts['odoo_db'] ?? '' ) );
    }

    private static function odoo_endpoint( $base, $path ) {
        $url = rtrim( $base, '/' ) . $path;
        $db  = self::get_odoo_db();
        if ( '' === $db ) {
            return $url;
        }
        $sep = ( strpos( $url, '?' ) !== false ) ? '&' : '?';
        return $url . $sep . 'db=' . rawurlencode( $db );
    }

    private static function get_user_store_ids( int $uid ) : array {
        $json = get_user_meta( $uid, 'odoo_store_ids', true );
        $ids = [];
        if ( $json ) {
            $decoded = json_decode( $json, true );
            if ( is_array( $decoded ) ) {
                $ids = $decoded;
            }
        }
        return $ids;
    }

    // Helper: add a store ID to a user's store list (unique)
    private static function add_store_id_to_user( int $uid, int $store_id ) : void {
        $ids = self::get_user_store_ids( $uid );
        if ( ! in_array( $store_id, $ids, true ) ) {
            $ids[] = $store_id;
            update_user_meta( $uid, 'odoo_store_ids', wp_json_encode( $ids ) );
        }
    }

    // Helper: set the active store for a user
    private static function set_active_store( int $uid, int $store_id ) : void {
        // Ensure the store belongs to the user
        $ids = self::get_user_store_ids( $uid );
        if ( in_array( $store_id, $ids, true ) ) {
            update_user_meta( $uid, 'odoo_active_store_id', $store_id );
        }
    }

    public function handle_create_store(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Only site administrators can access PrintIntegrator.', 'printintegrator-sync' ) );
        }
        check_admin_referer( 'storecanvas_create_store_nonce', 'storecanvas_nonce' );

        $store_name      = sanitize_text_field( wp_unslash( $_POST['store_name'] ?? '' ) );
        $store_url       = esc_url_raw( wp_unslash( $_POST['store_url'] ?? get_site_url() ) );
        $portal_login    = sanitize_email( wp_unslash( $_POST['studio_login_email'] ?? '' ) );
        $portal_password = isset( $_POST['studio_password'] ) ? (string) wp_unslash( $_POST['studio_password'] ) : '';
        $portal_confirm  = isset( $_POST['studio_password_confirm'] ) ? (string) wp_unslash( $_POST['studio_password_confirm'] ) : '';
        $key_description = 'Odoo Integration — ' . $store_name;
        $current_user    = wp_get_current_user();

        if ( ! $store_name || ! $store_url || ! $portal_login || ! $portal_password ) {
            $this->redirect_with_error( __( 'All fields (Name, URL, Login Email, Password) are required.', 'printintegrator-sync' ) );
            return;
        }
        if ( $portal_password !== $portal_confirm ) {
            $this->redirect_with_error( __( 'Passwords do not match.', 'printintegrator-sync' ) );
            return;
        }
        if ( strlen( $portal_password ) < 8 ) {
            $this->redirect_with_error( __( 'Password must be at least 8 characters.', 'printintegrator-sync' ) );
            return;
        }
        if ( strtolower( $portal_login ) !== strtolower( $current_user->user_email ) ) {
            $this->redirect_with_error( __( 'Login email must match your WordPress account email.', 'printintegrator-sync' ) );
            return;
        }
        if ( empty( $_POST['storecanvas_external_consent'] ) ) {
            $this->redirect_with_error( __( 'You must authorize sending store data to your Design Studio before connecting.', 'printintegrator-sync' ) );
            return;
        }

        $studio_url = esc_url_raw( wp_unslash( $_POST['studio_url'] ?? '' ) );
        $studio_db  = sanitize_text_field( wp_unslash( $_POST['studio_db'] ?? '' ) );
        $opts       = get_option( 'storecanvas_settings', array() );
        if ( ! is_array( $opts ) ) {
            $opts = array();
        }
        if ( $studio_url ) {
            $opts['odoo_url'] = untrailingslashit( $studio_url );
        }
        if ( $studio_db ) {
            $opts['odoo_db'] = $studio_db;
        }
        update_option( 'storecanvas_settings', $opts );

        // Step 1 ── Generate WooCommerce API keys
        $key_data = $this->generate_woocommerce_api_key(
            get_current_user_id(),
            $key_description ?: 'Odoo Integration — ' . $store_name
        );

        if ( is_wp_error( $key_data ) ) {
            $this->redirect_with_error( $key_data->get_error_message() );
            return;
        }

        // Step 2 ── Register store in Odoo (creates a wordpress.store.instance and res.users)
        $opts          = get_option( 'storecanvas_settings', [] );
        $odoo_base_url = rtrim( $opts['odoo_url'] ?? '', '/' );
        if ( ! $odoo_base_url ) {
            $this->redirect_with_error(
                __( 'Odoo URL is not configured. Go to Odoo Sync → Settings and set the Odoo URL first.', 'printintegrator-sync' )
            );
            return;
        }

        $register_body = $this->create_odoo_store_draft(
            $odoo_base_url,
            $store_name,
            $store_url,
            $portal_login,
            $current_user->display_name,
            [
                'portal_login'    => $portal_login,
                'portal_password' => $portal_password,
                'sso_password'    => wp_generate_password( 24, true, true ),
            ]
        );
        if ( is_wp_error( $register_body ) ) {
            $this->redirect_with_error(
                sprintf(
                    /* translators: %s: error message from Odoo */
                    __( 'Failed to register store in Odoo: %s', 'printintegrator-sync' ),
                    $register_body->get_error_message()
                )
            );
            return;
        }
        $store_id = (int) ( $register_body['store_id'] ?? 0 );
        if ( ! $store_id ) {
            $this->redirect_with_error( __( 'Odoo did not return a store ID.', 'printintegrator-sync' ) );
            return;
        }

        // Step 3 ── POST consumer key/secret to Odoo callback
        $callback_url = self::odoo_endpoint( $odoo_base_url, '/wordpress/auth/callback' );
        $response = wp_remote_post( $callback_url, [
            'method'    => 'POST',
            'timeout'   => 30,
            'headers'   => [ 'Content-Type' => 'application/json' ],
            'body'      => wp_json_encode( [
                'user_id'         => $store_id,
                'consumer_key'    => $key_data['consumer_key'],
                'consumer_secret' => $key_data['consumer_secret'],
                'key_permissions' => 'read_write',
            ] ),
            'sslverify' => apply_filters( 'storecanvas_ssl_verify', true ),
        ] );

        if ( is_wp_error( $response ) ) {
            $this->redirect_with_error(
                sprintf(
                    /* translators: 1: Odoo callback URL, 2: transport error message */
                    __( 'Could not reach Odoo (%1$s): %2$s', 'printintegrator-sync' ),
                    $callback_url,
                    $response->get_error_message()
                )
            );
            return;
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code !== 200 ) {
            $body = wp_remote_retrieve_body( $response );
            $this->redirect_with_error(
                sprintf(
                    /* translators: 1: HTTP status code, 2: response body */
                    __( 'Odoo returned HTTP %1$d: %2$s', 'printintegrator-sync' ),
                    $status_code,
                    $body
                )
            );
            return;
        }

        // Step 4 ── Save portal credentials in WordPress for this store card
        $register_body['portal_login'] = $portal_login;

        // Save per-key store ID + portal credentials
        if ( ! empty( $key_data['key_id'] ) ) {
            update_user_meta( $current_user->ID, 'odoo_store_id_key_' . $key_data['key_id'], $store_id );
            self::save_store_portal_credentials( $current_user->ID, (int) $key_data['key_id'], $register_body );
        }

        // Add the new store to the user's store list and set it as active
        self::add_store_id_to_user( $current_user->ID, intval( $store_id ) );
        self::set_active_store( $current_user->ID, intval( $store_id ) );

        set_transient(
            'storecanvas_store_setup_success_' . get_current_user_id(),
            sprintf(
                /* translators: %s: store name */
                __( 'Store "%s" connected. Use the store login email and password shown on this page (unique to this store).', 'printintegrator-sync' ),
                $store_name
            ),
            60
        );

        // Update the active store ID for legacy shortcodes and buttons
        update_option( 'storecanvas_store_id', $store_id );

        $login_url = trailingslashit( $odoo_base_url ) . 'design-studio/login/' . $store_id;
        wp_safe_redirect( esc_url_raw( $login_url ) );
        exit;
    }

    public function handle_set_portal_credentials(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Only site administrators can access PrintIntegrator.', 'printintegrator-sync' ) );
        }
        check_admin_referer( 'storecanvas_set_portal_credentials_nonce', 'storecanvas_nonce' );

        $key_id           = absint( wp_unslash( $_POST['key_id'] ?? 0 ) );
        $store_id         = absint( wp_unslash( $_POST['store_id'] ?? 0 ) );
        $store_name       = sanitize_text_field( wp_unslash( $_POST['store_name'] ?? '' ) );
        $portal_login     = sanitize_email( wp_unslash( $_POST['portal_login'] ?? '' ) );
        $current_password = isset( $_POST['current_password'] ) ? (string) wp_unslash( $_POST['current_password'] ) : '';
        $portal_password  = isset( $_POST['portal_password'] ) ? (string) wp_unslash( $_POST['portal_password'] ) : '';
        $portal_confirm   = isset( $_POST['portal_password_confirm'] ) ? (string) wp_unslash( $_POST['portal_password_confirm'] ) : '';
        $current_user     = wp_get_current_user();
        $portal_creds     = self::get_store_portal_credentials( $current_user->ID, $key_id );

        $opts          = get_option( 'storecanvas_settings', [] );
        $odoo_base_url = rtrim( $opts['odoo_url'] ?? '', '/' );

        if ( ! $key_id || ! $portal_login ) {
            $this->redirect_with_error( __( 'Store key and login email are required.', 'printintegrator-sync' ) );
            return;
        }
        if ( ! self::user_owns_store_login( $current_user, $portal_creds['portal_login'] ?: $portal_login ) ) {
            $this->redirect_with_error( __( 'Only the store login owner can change this password.', 'printintegrator-sync' ) );
            return;
        }
        if ( strtolower( $portal_login ) !== strtolower( $current_user->user_email ) ) {
            $this->redirect_with_error( __( 'Login email must match your WordPress account email.', 'printintegrator-sync' ) );
            return;
        }
        if ( ! empty( $portal_creds['password_is_set'] ) && ! $current_password ) {
            $this->redirect_with_error( __( 'Current password is required.', 'printintegrator-sync' ) );
            return;
        }
        if ( ! $portal_password || ! $portal_confirm ) {
            $this->redirect_with_error( __( 'Please enter and confirm a new password (min 8 characters).', 'printintegrator-sync' ) );
            return;
        }
        if ( ! $store_id && $store_name && $odoo_base_url ) {
            $resolved = $this->resolve_store_id_for_key( $odoo_base_url, $store_name, $current_user );
            if ( $resolved ) {
                $store_id = (int) $resolved;
                update_user_meta( $current_user->ID, 'odoo_store_id_key_' . $key_id, $store_id );
            }
        }
        if ( ! $store_id ) {
            $this->redirect_with_error( __( 'Could not find this store in Design Studio. Use Add Store to connect it first.', 'printintegrator-sync' ) );
            return;
        }
        if ( $portal_password !== $portal_confirm ) {
            $this->redirect_with_error( __( 'Passwords do not match.', 'printintegrator-sync' ) );
            return;
        }
        if ( strlen( $portal_password ) < 8 ) {
            $this->redirect_with_error( __( 'Password must be at least 8 characters.', 'printintegrator-sync' ) );
            return;
        }

        if ( ! $odoo_base_url ) {
            $this->redirect_with_error( __( 'Design Studio URL is not configured in plugin settings.', 'printintegrator-sync' ) );
            return;
        }

        $result = $this->set_odoo_portal_credentials(
            $odoo_base_url,
            $store_id,
            $portal_login,
            $portal_password,
            $current_user->user_email,
            $current_password,
            empty( $portal_creds['password_is_set'] )
        );
        if ( is_wp_error( $result ) ) {
            $this->redirect_with_error( $result->get_error_message() );
            return;
        }

        $result['portal_login'] = $portal_login;
        self::save_store_portal_credentials( $current_user->ID, $key_id, $result );

        set_transient(
            'storecanvas_store_setup_success_' . $current_user->ID,
            __( 'Design Studio login updated for this store.', 'printintegrator-sync' ),
            60
        );
        wp_safe_redirect( storecanvas_get_setup_url() );
        exit;
    }

    public function handle_delete_store(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Only site administrators can access PrintIntegrator.', 'printintegrator-sync' ) );
        }
        check_admin_referer( 'storecanvas_delete_store_nonce', 'storecanvas_nonce' );

        $key_id = absint( wp_unslash( $_POST['key_id'] ?? 0 ) );
        if ( $key_id ) {
            global $wpdb;
            $wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', [ 'key_id' => $key_id ], [ '%d' ] );
            set_transient( 'storecanvas_store_setup_success_' . get_current_user_id(), __( 'Store removed successfully.', 'printintegrator-sync' ), 60 );
        }
        wp_safe_redirect( storecanvas_get_setup_url() );
        exit;
    }

    // ── WooCommerce key generation ────────────────────────────────────── //

    /**
     * Insert a read_write WooCommerce REST API key directly into the DB.
     *
     * @return array{ consumer_key: string, consumer_secret: string, key_id: int }|WP_Error
     */
    private function generate_woocommerce_api_key( $user_id, $description ) {
        global $wpdb;

        if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_rand_hash' ) || ! function_exists( 'wc_api_hash' ) ) {
            return new WP_Error(
                'woocommerce_required',
                __( 'WooCommerce must be installed and active to create API keys.', 'printintegrator-sync' )
            );
        }

        $consumer_key    = 'ck_' . wc_rand_hash();
        $consumer_secret = 'cs_' . wc_rand_hash();

        $inserted = $wpdb->insert(
            $wpdb->prefix . 'woocommerce_api_keys',
            [
                'user_id'         => $user_id,
                'description'     => $description,
                'permissions'     => 'read_write',
                'consumer_key'    => wc_api_hash( $consumer_key ),
                'consumer_secret' => $consumer_secret,
                'truncated_key'   => substr( $consumer_key, -7 ),
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%s' ]
        );

        if ( ! $inserted ) {
            return new WP_Error(
                'wc_key_insert_failed',
                __( 'Could not create WooCommerce API key. Check database permissions.', 'printintegrator-sync' )
            );
        }

        return [
            'consumer_key'    => $consumer_key,
            'consumer_secret' => $consumer_secret,
            'key_id'          => (int) $wpdb->insert_id,
        ];
    }

    // ── Odoo draft store creation ─────────────────────────────────────── //

    /**
     * Ask Odoo to create (or find) a wordpress.store.instance for this URL.
     * Calls the new /wordpress/store/register JSON endpoint.
     *
     * @return array{store_id:int,portal_login?:string,portal_password?:string,login_url?:string}|WP_Error
     */
    private function create_odoo_store_draft( string $odoo_base_url, string $store_name, string $store_url, string $user_email, string $user_name, array $extras = [] ) {
        $endpoint = self::odoo_endpoint( $odoo_base_url, '/wordpress/store/register' );

        $payload = array_merge(
            [
                'store_name' => $store_name,
                'store_url'  => $store_url,
                'user_email' => $user_email,
                'user_name'  => $user_name,
            ],
            $extras
        );

        $response = wp_remote_post( $endpoint, [
            'method'    => 'POST',
            'timeout'   => 30,
            'headers'   => [ 'Content-Type' => 'application/json' ],
            'body'      => wp_json_encode( $payload ),
            'sslverify' => apply_filters( 'storecanvas_ssl_verify', true ),
        ] );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );

        if ( $code !== 200 || empty( $body['store_id'] ) ) {
            $msg = $body['error'] ?? ( 'HTTP ' . $code );
            return new WP_Error( 'odoo_register_failed', $msg );
        }

        return $body;
    }

    /**
     * @return array<string,mixed>|WP_Error
     */
    private function set_odoo_portal_credentials( string $odoo_base_url, int $store_id, string $portal_login, string $portal_password, string $user_email, string $current_password = '', bool $wp_claim_login = false ) {
        $endpoint = self::odoo_endpoint( $odoo_base_url, '/wordpress/store/set-portal-credentials' );
        $payload  = [
            'store_id'         => $store_id,
            'store_url'        => get_site_url(),
            'user_email'       => $user_email,
            'portal_login'     => $portal_login,
            'portal_password'  => $portal_password,
            'current_password' => $current_password,
        ];
        if ( $wp_claim_login ) {
            $payload['wp_claim_login'] = true;
        }
        $response = wp_remote_post( $endpoint, [
            'method'    => 'POST',
            'timeout'   => 30,
            'headers'   => [ 'Content-Type' => 'application/json' ],
            'body'      => wp_json_encode( $payload ),
            'sslverify' => apply_filters( 'storecanvas_ssl_verify', true ),
        ] );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );
        if ( $code !== 200 || empty( $body['success'] ) ) {
            $msg = $body['error'] ?? ( 'HTTP ' . $code );
            return new WP_Error( 'odoo_portal_credentials_failed', $msg );
        }

        return $body;
    }

    private function redirect_with_error( $message ) {
        set_transient( 'storecanvas_store_setup_error_' . get_current_user_id(), $message, 60 );
        wp_safe_redirect( storecanvas_get_setup_url() );
        exit;
    }
}
