<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Admin {
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_filter( 'plugin_action_links_' . PYCOREWEB_AI_META_BASENAME, [ $this, 'action_links' ] );
    }

    public function register_menu() {
        add_menu_page( 'PyCoreWeb AI Meta Generator', 'PyCoreWeb AI Meta', 'manage_options',
            'pycoreweb-ai-meta-generator', [ $this, 'render_dashboard' ], 'dashicons-superhero-alt', 81 );
        add_submenu_page( 'pycoreweb-ai-meta-generator', 'Dashboard', 'Dashboard', 'manage_options',
            'pycoreweb-ai-meta-generator', [ $this, 'render_dashboard' ] );
        add_submenu_page( 'pycoreweb-ai-meta-generator', 'Settings', 'Settings', 'manage_options',
            'pycoreweb-ai-meta-settings', [ $this, 'render_settings' ] );
        add_submenu_page( 'pycoreweb-ai-meta-generator', 'Bulk Generator', 'Bulk Generator', 'edit_posts',
            'pycoreweb-ai-meta-bulk', [ $this, 'render_bulk' ] );
    }

    public function render_dashboard() {
        $client   = new PyCoreWeb_AI_Meta_API_Client();
        $account  = $client->has_key() ? $client->get_account_info() : null;
        $total    = (int) wp_count_posts('post')->publish + (int) wp_count_posts('page')->publish;
        $has_meta = $this->count_with_meta();
        ?>
        <div class="wrap aiseometa-wrap">
            <div class="aism-header">
                <h1>✨ PyCoreWeb AI Meta Generator</h1>
                <p><?php esc_html_e( 'AI-powered SEO meta, schema & alt text for WordPress', 'pycoreweb-ai-meta-generator' ); ?></p>
            </div>

            <?php if ( ! $client->has_key() ) : ?>
            <div class="notice notice-warning">
                <p><?php esc_html_e( 'No API key. ', 'pycoreweb-ai-meta-generator' ); ?>
                <a href="<?php echo esc_url( get_option('aiseometa_api_base','') . '/register.php' ); ?>" target="_blank">
                    <?php esc_html_e( 'Get your free key →', 'pycoreweb-ai-meta-generator' ); ?></a> &nbsp;|&nbsp;
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=pycoreweb-ai-meta-settings' ) ); ?>">
                    <?php esc_html_e( 'Enter it here →', 'pycoreweb-ai-meta-generator' ); ?></a></p>
            </div>
            <?php endif; ?>

            <div class="aism-stats">
                <div class="aism-stat"><div class="sv"><?php echo esc_html( $total ); ?></div><div class="sl">Posts & Pages</div></div>
                <div class="aism-stat"><div class="sv"><?php echo esc_html( $has_meta ); ?></div><div class="sl">Have AI Meta</div></div>
                <div class="aism-stat"><div class="sv"><?php echo esc_html( max(0,$total-$has_meta) ); ?></div><div class="sl">Need Meta</div></div>
                <?php if ( $account && ! is_wp_error($account) ) : ?>
                <div class="aism-stat" style="border-color:#2271b1">
                    <div class="sv" style="color:#2271b1"><?php echo esc_html( $account['credits'] ?? '—' ); ?></div>
                    <div class="sl">Credits Left</div>
                </div>
                <?php endif; ?>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;margin:16px 0">
                <a href="<?php echo esc_url( admin_url('admin.php?page=pycoreweb-ai-meta-bulk') ); ?>" class="button button-primary button-hero">⚡ Run Bulk Generator</a>
                <a href="<?php echo esc_url( admin_url('admin.php?page=pycoreweb-ai-meta-settings') ); ?>" class="button button-secondary">Settings</a>
                <?php if ( $account && ! is_wp_error($account) ) : ?>
                <a href="<?php echo esc_url( get_option('aiseometa_api_base','') . '/dashboard.php' ); ?>" target="_blank" class="button button-secondary">Manage Plan →</a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    public function render_settings() { ( new PyCoreWeb_AI_Meta_Settings() )->render_page(); }
    public function render_bulk()     { ( new PyCoreWeb_AI_Meta_Bulk() )->render_page(); }

    public function action_links( array $links ): array {
        return array_merge([
            '<a href="' . esc_url( admin_url('admin.php?page=pycoreweb-ai-meta-settings') ) . '">Settings</a>',
        ], $links);
    }

    public function enqueue_assets( string $hook ) {
        if ( strpos( $hook, 'pycoreweb-ai-meta-generator' ) === false && ! in_array( $hook, ['post.php','post-new.php'], true ) ) return;
        wp_enqueue_style( 'aiseometa', PYCOREWEB_AI_META_URL . 'admin/assets/css/admin.css', [], PYCOREWEB_AI_META_VERSION );

        if ( false !== strpos( $hook, 'pycoreweb-ai-meta-bulk' ) ) {
            wp_enqueue_script( 'aiseometa-bulk', PYCOREWEB_AI_META_URL . 'admin/assets/js/bulk.js', [ 'jquery' ], PYCOREWEB_AI_META_VERSION, true );
            wp_localize_script( 'aiseometa-bulk', 'aiSeoMetaBulk', [
                'nonce' => wp_create_nonce( 'aiseometa_nonce_action' ),
            ] );
        }
    }

    private function count_with_meta(): int {
        $query = new WP_Query( [
            'post_type'              => 'any',
            'post_status'            => 'any',
            'posts_per_page'         => 1,
            'fields'                 => 'ids',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                [
                    'key'     => '_aiseometa_title',
                    'value'   => '',
                    'compare' => '!=',
                ],
            ],
        ] );
        return (int) $query->found_posts;
    }
}
