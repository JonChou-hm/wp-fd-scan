<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class PyCoreWeb_AI_Meta_Settings {
    public function __construct() {
        add_action( 'admin_init', [ $this, 'register' ] );
    }

    public function register() {
        $opts = [
            'aiseometa_api_key'       => 'sanitize_text_field',
            'aiseometa_api_base'      => 'esc_url_raw',
            'aiseometa_auto_generate' => 'absint',
            'aiseometa_compat_yoast'  => 'absint',
            'aiseometa_compat_aioseo' => 'absint',
            'aiseometa_compat_rank'   => 'absint',
            'aiseometa_compat_pirajki' => 'absint',
            'aiseometa_post_types'    => [ $this, 'sanitize_post_types' ],
        ];
        foreach ( $opts as $key => $cb ) {
            register_setting( 'aiseometa_group', $key, [ 'sanitize_callback' => $cb ] );
        }
    }

    public function sanitize_post_types( $v ): array {
        $allowed = array_keys( $this->public_post_types() );
        return array_values( array_intersect( (array) $v, $allowed ) );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $updated  = isset( $_GET['settings-updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by options.php
        $api_key  = get_option( 'aiseometa_api_key', '' );
        $api_base = get_option( 'aiseometa_api_base', '' );
        $account  = null;
        if ( $api_key ) {
            $client  = new PyCoreWeb_AI_Meta_API_Client();
            $account = $client->get_account_info();
        }
        ?>
        <div class="wrap aiseometa-wrap">
            <h1><?php esc_html_e( 'PyCoreWeb AI Meta Generator Settings', 'pycoreweb-ai-meta-generator' ); ?></h1>

            <?php if ( $updated ) : ?>
            <div class="notice notice-success is-dismissible"><p>✓ Settings saved.</p></div>
            <?php endif; ?>

            <?php if ( $account && ! is_wp_error( $account ) ) : ?>
            <div class="notice notice-success">
                <p>✓ Connected — Plan: <strong><?php echo esc_html( ucfirst( $account['plan'] ) ); ?></strong>,
                Credits: <strong><?php echo esc_html( $account['credits'] ); ?></strong></p>
            </div>
            <?php elseif ( is_wp_error( $account ) ) : ?>
            <div class="notice notice-error"><p><?php echo esc_html( $account->get_error_message() ); ?></p></div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields( 'aiseometa_group' ); ?>
                <table class="form-table">

                    <tr>
                        <th><label for="smsetting_base">API Server URL</label></th>
                        <td>
                            <input type="url" name="aiseometa_api_base" id="smsetting_base"
                                   value="<?php echo esc_attr( $api_base ); ?>" class="regular-text"
                                   placeholder="https://api.example.com/smartmeta-api">
                            <p class="description">The URL where you uploaded the <code>aiseometa-api</code> folder. No trailing slash.</p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="smsetting_key">API Key</label></th>
                        <td>
                            <input type="password" name="aiseometa_api_key" id="smsetting_key"
                                   value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" autocomplete="off">
                            <p class="description">
                                Get a free key at <a href="<?php echo esc_url( $api_base . '/register.php' ); ?>" target="_blank">
                                your API server → register.php</a>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th>Auto-Generate on Publish</th>
                        <td>
                            <label>
                                <input type="checkbox" name="aiseometa_auto_generate" value="1"
                                    <?php checked( get_option('aiseometa_auto_generate'), '1' ); ?>>
                                Automatically generate SEO meta when a post is published (uses 1 credit per post)
                            </label>
                        </td>
                    </tr>

                    <tr>
                        <th>Supported Post Types</th>
                        <td>
                            <?php
                            $selected = (array) get_option( 'aiseometa_post_types', [ 'post', 'page' ] );
                            foreach ( $this->public_post_types() as $slug => $label ) : ?>
                            <label style="display:block;margin-bottom:5px">
                                <input type="checkbox" name="aiseometa_post_types[]"
                                       value="<?php echo esc_attr( $slug ); ?>"
                                    <?php checked( in_array( $slug, $selected, true ) ); ?>>
                                <?php echo esc_html( $label ); ?> <code><?php echo esc_html( $slug ); ?></code>
                            </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>

                    <tr>
                        <th>SEO Plugin Compatibility</th>
                        <td>
                            <p class="description" style="margin-bottom:8px">
                                <?php esc_html_e( 'Generated meta is written straight into the fields of any active SEO plugin, which then outputs it. Tick a plugin below to also fill its fields while it is inactive (e.g. before switching plugins).', 'pycoreweb-ai-meta-generator' ); ?>
                            </p>
                            <?php foreach ( PyCoreWeb_AI_Meta_Integrations::all() as $int_key => $int ) :
                                $int_active = PyCoreWeb_AI_Meta_Integrations::is_active( $int_key ); ?>
                            <label style="display:block;margin-bottom:5px">
                                <?php if ( $int_active ) : ?>
                                    <input type="checkbox" checked disabled>
                                    <input type="hidden" name="<?php echo esc_attr( $int['option'] ); ?>" value="1">
                                <?php else : ?>
                                    <input type="checkbox" name="<?php echo esc_attr( $int['option'] ); ?>" value="1"
                                        <?php checked( (string) get_option( $int['option'] ), '1' ); ?>>
                                <?php endif; ?>
                                <?php echo esc_html( $int['label'] ); ?>
                                <?php if ( $int_active ) : ?>
                                    <span style="color:green"><?php esc_html_e( '(active — synced automatically)', 'pycoreweb-ai-meta-generator' ); ?></span>
                                <?php endif; ?>
                            </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>

                </table>
                <?php submit_button( 'Save Settings' ); ?>
            </form>
        </div>
        <?php
    }

    private function public_post_types(): array {
        $result = [];
        foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $slug => $obj ) {
            if ( in_array( $slug, [ 'attachment' ], true ) ) continue;
            $result[ $slug ] = $obj->labels->singular_name ?? $slug;
        }
        return $result;
    }
}
