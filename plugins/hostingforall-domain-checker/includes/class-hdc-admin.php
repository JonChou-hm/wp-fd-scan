<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class HFADC_Admin {
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );
        add_action( 'update_option_hfadc_settings', [ $this, 'sync_legacy_settings_option' ], 10, 2 );
        add_action( 'update_option_hfadc_translations', [ $this, 'sync_legacy_translations_option' ], 10, 2 );
    }

    public function add_admin_menu() {
        add_menu_page(
            __('Domain Checker', 'hostingforall-domain-checker'),
            __('Domain Checker', 'hostingforall-domain-checker'),
            'manage_options',
            'hfadc_settings',
            [ $this, 'create_admin_page' ],
            'dashicons-search',
            30
        );
    }

    public function enqueue_admin_scripts( $hook ) {
        if ( strpos($hook, 'hfadc_settings') === false ) return;
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_style( 'hfadc-admin-styles', HFADC_PLUGIN_URL . 'assets/css/hdc-admin-styles.css', [], HFADC_VERSION );
        wp_enqueue_script( 'hfadc-admin-script', HFADC_PLUGIN_URL . 'assets/js/hdc-admin-script.js', [ 'jquery', 'wp-color-picker' ], HFADC_VERSION, true );
    }

    public function register_settings() {
        register_setting( 'hfadc_options_group', 'hfadc_settings', [ $this, 'sanitize_settings' ] );
        register_setting( 'hfadc_options_group', 'hfadc_translations', [ $this, 'sanitize_translations' ] );
    }

public function create_admin_page() {
    $active_tab = filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
    $active_tab = is_string( $active_tab ) ? sanitize_key( $active_tab ) : 'general';
    if ( 'texts' === $active_tab ) { $active_tab = 'translations'; }

    $pro_active = function_exists( 'hfadc_is_pro_plugin_active' ) ? hfadc_is_pro_plugin_active() : false;
    $demo_url = $this->get_pro_demo_url();
    $pro_url  = hfadc_get_pro_product_url();
    ?>
    <div class="wrap hdc-admin-wrap">
        <h1>
            <?php esc_html_e( 'Hostingforall Domain Checker Settings', 'hostingforall-domain-checker' ); ?>

            <?php if ( $pro_active ) : ?>
                <span class="hdc-status-badge hdc-status-badge--active"><?php esc_html_e( 'PRO plugin active', 'hostingforall-domain-checker' ); ?></span>
            <?php endif; ?>
        </h1>

        <h2 class="nav-tab-wrapper hdc-tabs">
            <a href="?page=hfadc_settings&tab=general" class="nav-tab <?php echo esc_attr( $active_tab === 'general' ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'General', 'hostingforall-domain-checker' ); ?></a>
            <a href="?page=hfadc_settings&tab=styling" class="nav-tab <?php echo esc_attr( $active_tab === 'styling' ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Styling', 'hostingforall-domain-checker' ); ?></a>
            <a href="?page=hfadc_settings&tab=translations" class="nav-tab <?php echo esc_attr( $active_tab === 'translations' ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Translations', 'hostingforall-domain-checker' ); ?></a>
            <a href="?page=hfadc_settings&tab=compare" class="nav-tab <?php echo esc_attr( $active_tab === 'compare' ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Compare', 'hostingforall-domain-checker' ); ?></a>
            <a href="?page=hfadc_settings&tab=howto" class="nav-tab <?php echo esc_attr( $active_tab === 'howto' ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Manual', 'hostingforall-domain-checker' ); ?></a>
        </h2>

<?php
// Elementor-style banners:
// - Free only: show upgrade CTA.
// - Pro installed: no upgrade banner.
if ( ! $pro_active ) :
    ?>
    <div class="hdc-pro-upsell-card" style="margin-top: 20px; max-width: none; display: flex; align-items: center; justify-content: space-between; gap: 20px;">
        <div class="hdc-banner-content" style="flex: 1;">
            <h3 style="margin-top: 0; margin-bottom: 5px; font-size: 16px; font-weight: 600;">
                <?php esc_html_e('Unlock PRO features with the separate PRO plugin.', 'hostingforall-domain-checker'); ?>
            </h3>
            <p style="margin: 0; font-size: 14px;">
                <?php esc_html_e('Get 100% accurate, real-time domain checks and guide customers directly to your hosting plans for higher conversion.', 'hostingforall-domain-checker'); ?>
            </p>
        </div>
        <div class="hdc-banner-action">
            <a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary hdc-pro-button hdc-banner-cta">
                <?php esc_html_e('Upgrade to PRO', 'hostingforall-domain-checker'); ?>
            </a>
            <?php if ( ! empty( $demo_url ) ) : ?>
                <a href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener noreferrer" class="button hdc-demo-button hdc-banner-cta" style="background:#f56e28; border-color:#d35400; color:#fff;">
                    <?php esc_html_e( 'View PRO demo', 'hostingforall-domain-checker' ); ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php
endif;
?>

        <form method="post" action="<?php echo esc_url( 'options.php' ); ?>">
            <?php
            settings_fields( 'hfadc_options_group' );

            $tab_class = 'hdc-' . $active_tab . '-tab';
            echo '<div class="hdc-admin-box ' . esc_attr($tab_class) . '">';
            $this->render_tab_content($active_tab);
            echo '</div>';

            if (!in_array($active_tab, ['howto', 'compare'], true)) {
                submit_button();
            }
            ?>
        </form>
    </div>
    <?php
}

    private function render_tab_content($active_tab) {
        switch ($active_tab) {
            case 'styling': $this->render_styling_tab(); break;
            case 'translations': $this->render_translations_tab(); break;
            case 'compare': $this->render_compare_tab(); break;
            case 'howto': $this->render_howto_tab(); break;
            default: $this->render_general_tab(); break;
        }
    }

    private function render_compare_tab() {
        $demo_url = $this->get_pro_demo_url();
        $pro_url  = hfadc_get_pro_product_url();

        echo '<div class="hdc-settings-card">';
        echo '<h3>' . esc_html__( 'Compare FREE and PRO', 'hostingforall-domain-checker' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Use FREE for basic domain checks. Choose PRO when you want a complete sales flow with higher check accuracy and hosting upsell options.', 'hostingforall-domain-checker' ) . '</p>';
        echo '<p class="description" style="margin-top:-6px;">' . esc_html__( 'Important PRO upsell feature: after an available domain is found, you can guide visitors to a hosting choice page and use your own hosting buttons that automatically include the selected domain in cart or checkout.', 'hostingforall-domain-checker' ) . '</p>';
        echo '<table class="widefat striped" style="max-width:900px; margin-top:12px;">';
        echo '<thead><tr><th>' . esc_html__( 'Feature', 'hostingforall-domain-checker' ) . '</th><th>' . esc_html__( 'FREE', 'hostingforall-domain-checker' ) . '</th><th>' . esc_html__( 'PRO', 'hostingforall-domain-checker' ) . '</th></tr></thead>';
        echo '<tbody>';
        echo '<tr><td>' . esc_html__( 'How domains are checked', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Basic DNS check', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Live API check for higher accuracy', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '<tr><td>' . esc_html__( 'What happens after an available domain is found', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Domain product to cart', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Redirect to hosting choice page with upsell flow', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '<tr><td>' . esc_html__( 'High-conversion domain + hosting upsell flow', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Not included in FREE', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Yes: send users to your hosting choice page and let custom buttons auto-add hosting + domain to cart/checkout', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '<tr><td>' . esc_html__( 'Use your own hosting buttons (Elementor/Gutenberg)', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'No', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Yes, with automatic cart/checkout links', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '<tr><td>' . esc_html__( 'Design and styling options', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Basic', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Advanced styling for form, results and hover states', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '<tr><td>' . esc_html__( 'Multilingual text handling (WPML/Polylang)', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Basic', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Advanced', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '<tr><td>' . esc_html__( 'Updates and support level', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'Standard', 'hostingforall-domain-checker' ) . '</td><td>' . esc_html__( 'PRO update channel + priority support', 'hostingforall-domain-checker' ) . '</td></tr>';
        echo '</tbody>';
        echo '</table>';
        echo '<p class="description" style="margin-top:10px;">' . esc_html__( 'PRO is built for shops that want to sell both domains and hosting in one conversion flow.', 'hostingforall-domain-checker' ) . '</p>';
        echo '<p style="margin-top:16px;">';
        echo '<a href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener noreferrer" class="button button-primary">' . esc_html__( 'Upgrade to PRO', 'hostingforall-domain-checker' ) . '</a>';
        if ( ! empty( $demo_url ) ) {
            echo ' <a href="' . esc_url( $demo_url ) . '" target="_blank" rel="noopener noreferrer" class="button hdc-demo-button" style="margin-left:8px; background:#f56e28; border-color:#d35400; color:#fff;">' . esc_html__( 'View PRO demo', 'hostingforall-domain-checker' ) . '</a>';
        }
        echo '</p>';
        echo '</div>';
    }

    private function render_general_tab() {
        $tld_list = hfadc_get_option('tld_list', []);
        $demo_url = $this->get_pro_demo_url();
        $pro_url  = hfadc_get_pro_product_url();

        ?>
        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'TLD Management', 'hostingforall-domain-checker' ); ?></h4>
            <p class="description"><?php esc_html_e( 'Add the domain extensions (.com, .net, etc.) you want to offer, including the price and the corresponding WooCommerce product ID.', 'hostingforall-domain-checker' ); ?></p>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row"><?php esc_html_e( 'Available TLDs', 'hostingforall-domain-checker' ); ?></th>
                    <td>
                        <div id="hdc-tld-repeater">
                            <?php if ( ! empty( $tld_list ) && is_array($tld_list) ) : foreach ( $tld_list as $index => $tld ) : ?>
                                <div class="hdc-tld-item">
                                    <input type="text" name="hfadc_settings[tld_list][<?php echo intval($index); ?>][extension]" value="<?php echo esc_attr( $tld['extension'] ?? '' ); ?>" placeholder=".com" />
                                    <input type="text" name="hfadc_settings[tld_list][<?php echo intval($index); ?>][price]" value="<?php echo esc_attr( $tld['price'] ?? '' ); ?>" placeholder="9.99" />
                                    <input type="number" name="hfadc_settings[tld_list][<?php echo intval($index); ?>][product_id]" value="<?php echo esc_attr( $tld['product_id'] ?? '' ); ?>" placeholder="Product ID" />
                                    <button type="button" class="button hdc-remove-tld"><?php esc_html_e( 'Remove', 'hostingforall-domain-checker' ); ?></button>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                        <button type="button" class="button" id="hdc-add-tld-btn"><?php esc_html_e( '+ Add TLD', 'hostingforall-domain-checker' ); ?></button>
                    </td>
                </tr>
            </table>
        </div>

        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'More sales flow options in PRO', 'hostingforall-domain-checker' ); ?></h4>
            <p class="description"><?php esc_html_e( 'The separate PRO plugin adds advanced hosting checkout flows, custom hosting buttons and real-time API checks.', 'hostingforall-domain-checker' ); ?></p>
            <p>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=hfadc_settings&tab=compare' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Compare FREE vs PRO', 'hostingforall-domain-checker' ); ?></a>
                <a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="margin-left:8px;"><?php esc_html_e( 'Upgrade to PRO', 'hostingforall-domain-checker' ); ?></a>
                <?php if ( ! empty( $demo_url ) ) : ?>
                    <a href="<?php echo esc_url( $demo_url ); ?>" target="_blank" rel="noopener noreferrer" class="button hdc-demo-button" style="margin-left:8px; background:#f56e28; border-color:#d35400; color:#fff;"><?php esc_html_e( 'View PRO demo', 'hostingforall-domain-checker' ); ?></a>
                <?php endif; ?>
            </p>
        </div>
        
        <div class="hdc-settings-card">
             <h4><?php esc_html_e( 'Language Settings', 'hostingforall-domain-checker' ); ?></h4>
             <p class="description"><?php esc_html_e( 'Here you can force a specific language for this plugin only, independent of the general WordPress language.', 'hostingforall-domain-checker' ); ?></p>
            <table class="form-table">
                <?php
                $languages = [
                    '' => __('Default (Follow WordPress language)', 'hostingforall-domain-checker'),
                    'nl_NL' => __('Dutch', 'hostingforall-domain-checker'),
                    'en_US' => __('English', 'hostingforall-domain-checker'),
                ];
                $this->render_select('force_plugin_language', __('Force Plugin Language', 'hostingforall-domain-checker'), $languages);
                ?>
            </table>
        </div>

<?php
    }

private function render_styling_tab() {
    ?>
    <div class="hdc-settings-card">
        <h4><?php esc_html_e( 'Styling for Shortcode (Basic)', 'hostingforall-domain-checker' ); ?></h4>
        <p class="description"><?php echo wp_kses_post( sprintf( __( 'These settings apply when using the shortcode %s. For the Elementor widget, configure styling directly in the widget itself.', 'hostingforall-domain-checker' ), '<code>[hfadc_domain_checker]</code>' ) ); ?></p>
        <table class="form-table">
            <?php $this->render_color_picker('button_bg', _x('Search Button Background Color', 'Shortcode settings', 'hostingforall-domain-checker')); ?>
            <?php $this->render_color_picker('button_color', _x('Search Button Text Color', 'Shortcode settings', 'hostingforall-domain-checker')); ?>
        </table>
    </div>

    <div class="hdc-settings-card">
        <h4><?php esc_html_e( 'More Styling in PRO', 'hostingforall-domain-checker' ); ?></h4>
        <p class="description"><?php esc_html_e( 'The separate PRO plugin adds advanced typography, spacing, borders, hover styles and result styling controls.', 'hostingforall-domain-checker' ); ?></p>
        <p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=hfadc_settings&tab=compare' ) ); ?>" class="button button-primary"><?php esc_html_e( 'View PRO features', 'hostingforall-domain-checker' ); ?></a>
            <?php if ( ! empty( $this->get_pro_demo_url() ) ) : ?>
                <a href="<?php echo esc_url( $this->get_pro_demo_url() ); ?>" target="_blank" rel="noopener noreferrer" class="button hdc-demo-button" style="margin-left:8px; background:#f56e28; border-color:#d35400; color:#fff;"><?php esc_html_e( 'View PRO demo', 'hostingforall-domain-checker' ); ?></a>
            <?php endif; ?>
        </p>
    </div>
    <?php
}
    private function render_texts_tab() {
        ?>
        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'Texts for Results (Global)', 'hostingforall-domain-checker' ); ?></h4>
            <p class="description"><?php esc_html_e( 'Customize the texts that appear in the results. These apply to both the shortcode and the Elementor widget.', 'hostingforall-domain-checker' ); ?></p>
            <table class="form-table">
                <?php $this->render_text_input('text_available', __('Text for "Available"', 'hostingforall-domain-checker'), __('e.g., Available', 'hostingforall-domain-checker')); ?>
                <?php $this->render_text_input('text_unavailable', __('Text for "Taken"', 'hostingforall-domain-checker'), __('e.g., Unfortunately, taken', 'hostingforall-domain-checker')); ?>
                <?php $this->render_text_input('text_order_button', __('Text for Order Button', 'hostingforall-domain-checker'), __('e.g., Order for ${price}', 'hostingforall-domain-checker')); ?>
                <?php $this->render_text_input('text_tld_not_supported', __('Text for unsupported TLD', 'hostingforall-domain-checker'), __('The TLD {tld} is not supported.', 'hostingforall-domain-checker')); ?>
                <tr><th colspan="2"><h4 style="margin:18px 0 6px;"><?php esc_html_e('English overrides (optional)', 'hostingforall-domain-checker'); ?></h4></th></tr>            </table>
        </div>
        <?php
    }


    private function render_translations_tab() {
        $current_lang = filter_input( INPUT_GET, 'lang', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        $current_lang = is_string( $current_lang ) ? sanitize_key( $current_lang ) : '';
        if ( $current_lang === '' ) {
            $current_lang = function_exists( 'hfadc_get_current_language_code' ) ? hfadc_get_current_language_code() : 'en';
        }

        $available_langs = [
            'nl' => __( 'Dutch (nl)', 'hostingforall-domain-checker' ),
            'en' => __( 'English (en)', 'hostingforall-domain-checker' ),
        ];

        if ( ! isset( $available_langs[ $current_lang ] ) ) {
            $current_lang = 'en';
        }

        $translations = get_option( 'hfadc_translations', [] );
        if ( ! is_array( $translations ) ) {
            $translations = [];
        }
        if ( ! isset( $translations[ $current_lang ] ) || ! is_array( $translations[ $current_lang ] ) ) {
            $translations[ $current_lang ] = [];
        }

        echo '<div class="hdc-settings-card">';
        echo '<h3>' . esc_html__( 'Translations', 'hostingforall-domain-checker' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Optional per-language text overrides. Leave empty to use Global defaults. If you use WPML/Polylang with Elementor, translate the Elementor widget fields instead.', 'hostingforall-domain-checker' ) . '</p>';

        echo '<hr style="margin:18px 0;">';
        echo '<h4 style="margin:0 0 6px;">' . esc_html__( 'Global defaults', 'hostingforall-domain-checker' ) . '</h4>';
        echo '<p class="description">' . esc_html__( 'Used when no per-language override is set (and also for sites without a multilingual plugin).', 'hostingforall-domain-checker' ) . '</p>';

        echo '<table class="form-table"><tbody>';
        $this->render_global_default_input( 'placeholder_text', __( 'Placeholder Text (Default)', 'hostingforall-domain-checker' ), __( 'e.g., Enter your desired domain name', 'hostingforall-domain-checker' ) );
        $this->render_global_default_input( 'button_text', __( 'Button Text (Default)', 'hostingforall-domain-checker' ), __( 'e.g., Check!', 'hostingforall-domain-checker' ) );
        $this->render_global_default_input( 'text_available', __( 'Text for "Available" (Default)', 'hostingforall-domain-checker' ), __( 'e.g., Available', 'hostingforall-domain-checker' ) );
        $this->render_global_default_input( 'text_unavailable', __( 'Text for "Taken" (Default)', 'hostingforall-domain-checker' ), __( 'e.g., Unfortunately, taken', 'hostingforall-domain-checker' ) );
        $this->render_global_default_input( 'text_order_button', __( 'Text for Order Button (Default)', 'hostingforall-domain-checker' ), __( 'e.g., Order for {price}', 'hostingforall-domain-checker' ) );
        $this->render_global_default_input( 'text_tld_not_supported', __( 'Text for unsupported TLD (Default)', 'hostingforall-domain-checker' ), __( 'e.g., The TLD {tld} is not supported.', 'hostingforall-domain-checker' ) );
        echo '</tbody></table>';

        echo '<hr style="margin:20px 0;">';

        // Language selector
        echo '<div style="margin: 12px 0 18px;">';
        echo '<label for="hfadc_translation_lang"><strong>' . esc_html__( 'Language', 'hostingforall-domain-checker' ) . ':</strong></label> ';
        echo '<select id="hfadc_translation_lang" onchange="if(this.value){window.location.href=this.value;}">';
        foreach ( $available_langs as $code => $label ) {
            $url = admin_url( 'admin.php?page=hfadc_settings&tab=translations&lang=' . $code );
            echo '<option value="' . esc_url( $url ) . '" ' . selected( $current_lang, $code, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select>';
        echo '</div>';

        echo '<table class="form-table">';

        $this->render_translation_input( $current_lang, 'placeholder_text', __( 'Placeholder Text', 'hostingforall-domain-checker' ), __( 'e.g., Enter your desired domain name...', 'hostingforall-domain-checker' ), $translations );
        $this->render_translation_input( $current_lang, 'button_text', __( 'Button Text', 'hostingforall-domain-checker' ), __( 'e.g., Check!', 'hostingforall-domain-checker' ), $translations );

        echo '<tr><th colspan="2"><h4 style="margin:18px 0 6px;">' . esc_html__( 'Texts for Results', 'hostingforall-domain-checker' ) . '</h4></th></tr>';

        $this->render_translation_input( $current_lang, 'text_available', __( 'Text for "Available"', 'hostingforall-domain-checker' ), __( 'e.g., Available', 'hostingforall-domain-checker' ), $translations );
        $this->render_translation_input( $current_lang, 'text_unavailable', __( 'Text for "Taken"', 'hostingforall-domain-checker' ), __( 'e.g., Unfortunately, taken', 'hostingforall-domain-checker' ), $translations );
        $this->render_translation_input( $current_lang, 'text_order_button', __( 'Text for Order Button', 'hostingforall-domain-checker' ), __( 'e.g., Order for ${price}', 'hostingforall-domain-checker' ), $translations );
        $this->render_translation_input( $current_lang, 'text_tld_not_supported', __( 'Text for unsupported TLD', 'hostingforall-domain-checker' ), __( 'The TLD {tld} is not supported.', 'hostingforall-domain-checker' ), $translations );

        echo '</table>';
        echo '</div>';
    }

    private function render_translation_input( $lang, $key, $label, $placeholder, $translations ) {
        $value = '';
        if ( isset( $translations[ $lang ][ $key ] ) ) {
            $value = (string) $translations[ $lang ][ $key ];
        }

        echo '<tr>';
        echo '<th scope="row"><label for="hfadc_tr_' . esc_attr( $lang . '_' . $key ) . '">' . esc_html( $label ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" class="regular-text" id="hfadc_tr_' . esc_attr( $lang . '_' . $key ) . '" name="hfadc_translations[' . esc_attr( $lang ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '"/>';
        echo '</td>';
        echo '</tr>';
    }

    private function render_global_default_input( $key, $label, $placeholder ) {
        $options = get_option( 'hfadc_settings', [] );
        $value   = '';
        if ( is_array( $options ) && isset( $options[ $key ] ) ) {
            $value = (string) $options[ $key ];
        }

        echo '<tr>';
        echo '<th scope="row"><label for="hfadc_global_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th>';
        echo '<td>';
        echo '<input type="text" class="regular-text" id="hfadc_global_' . esc_attr( $key ) . '" name="hfadc_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '"/>';
        echo '</td>';
        echo '</tr>';
    }

    private function get_pro_demo_url() {
        $demo_url = apply_filters( 'hfadc_pro_demo_url', 'https://demo.hostingforall.nl/?demo_login=true' );
        return is_string( $demo_url ) ? trim( $demo_url ) : '';
    }


    
    private function render_howto_tab() {
        $pro_url = hfadc_get_pro_product_url();
        ?>
        <h2><?php esc_html_e( 'How to Use the Domain Checker', 'hostingforall-domain-checker' ); ?></h2>
        <p><?php esc_html_e( 'This plugin can be used in two ways, depending on whether you use the Elementor page builder or not.', 'hostingforall-domain-checker' ); ?></p>
        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'Method 1: With Elementor (Recommended)', 'hostingforall-domain-checker' ); ?></h4>
            <p class="description"><?php esc_html_e( 'The easiest and most flexible way is to use the dedicated Elementor widget.', 'hostingforall-domain-checker' ); ?></p>
            <ul>
                <li><strong><?php esc_html_e( 'Step 1:', 'hostingforall-domain-checker' ); ?></strong> <?php esc_html_e( 'Edit a page with the Elementor editor.', 'hostingforall-domain-checker' ); ?></li>
                <li><strong><?php esc_html_e( 'Step 2:', 'hostingforall-domain-checker' ); ?></strong> <?php echo wp_kses_post(__( 'In the widget panel, search for <strong>"HFA Domain Checker"</strong>.', 'hostingforall-domain-checker' )); ?></li>
                <li><strong><?php esc_html_e( 'Step 3:', 'hostingforall-domain-checker' ); ?></strong> <?php esc_html_e( 'Drag the widget to the desired location on your page.', 'hostingforall-domain-checker' ); ?></li>
                <li><strong><?php esc_html_e( 'Step 4:', 'hostingforall-domain-checker' ); ?></strong> <?php esc_html_e( 'Customize the texts and colors directly in the widget settings in the Elementor panel.', 'hostingforall-domain-checker' ); ?></li>
                <li><strong><?php esc_html_e( 'Step 5:', 'hostingforall-domain-checker' ); ?></strong> <?php esc_html_e( 'Save the page. The domain checker is now ready to use!', 'hostingforall-domain-checker' ); ?></li>
            </ul>
        </div>
        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'Method 2: Without Elementor (via Shortcode)', 'hostingforall-domain-checker' ); ?></h4>
            <p class="description"><?php esc_html_e( 'If you do not use Elementor, you can use the WordPress shortcode.', 'hostingforall-domain-checker' ); ?></p>
            <ul>
                <li><strong><?php esc_html_e('Step 1:', 'hostingforall-domain-checker'); ?></strong> <?php echo wp_kses_post(__( 'Configure the global styling and texts. In your WordPress dashboard, go to <strong>Domain Checker -> Styling</strong> and <strong>Texts</strong> to set the default look and feel.', 'hostingforall-domain-checker' )); ?></li>
                <li><strong><?php esc_html_e('Step 2:', 'hostingforall-domain-checker'); ?></strong> <?php esc_html_e( 'Go to the page or post where you want to place the checker.', 'hostingforall-domain-checker' ); ?></li>
                <li><strong><?php esc_html_e('Step 3:', 'hostingforall-domain-checker'); ?></strong> <?php esc_html_e( 'Add a "Shortcode" block (in the Gutenberg editor) or open the "Text" view of the classic editor.', 'hostingforall-domain-checker' ); ?></li>
                <li><strong><?php esc_html_e('Step 4:', 'hostingforall-domain-checker'); ?></strong> <?php echo wp_kses_post(__( 'Paste the following shortcode into the block: <code>[hfadc_domain_checker]</code>', 'hostingforall-domain-checker' )); ?></li>
                <li><strong><?php esc_html_e('Step 5:', 'hostingforall-domain-checker'); ?></strong> <?php esc_html_e( 'Save the page. The domain checker will now appear with the settings you have configured.', 'hostingforall-domain-checker' ); ?></li>
            </ul>
        </div>
        <hr>
        <h2><?php esc_html_e('Detailed Features', 'hostingforall-domain-checker'); ?></h2>
        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'WooCommerce Integration', 'hostingforall-domain-checker' ); ?></h4>
            <p><?php esc_html_e( 'The "Order" button only works if you enter a valid WooCommerce Product ID for the TLD on the "General" tab. This links the domain extension to a product in your webshop.', 'hostingforall-domain-checker' ); ?></p>
        </div>
        <div class="hdc-settings-card">
            <h4><?php esc_html_e( 'Choosing the Check Method', 'hostingforall-domain-checker' ); ?></h4>
            <p><?php esc_html_e( 'In FREE, domain checks run via DNS. This is fast and suitable for basic domain search flows.', 'hostingforall-domain-checker' ); ?></p>
            <p class="description"><?php esc_html_e( 'For real-time API checks and advanced hosting checkout flows, see Compare and use the separate PRO plugin.', 'hostingforall-domain-checker' ); ?></p>
        </div>
        
<div class="hdc-settings-card">
    <h4><?php esc_html_e( 'More options in PRO', 'hostingforall-domain-checker' ); ?></h4>
    <p class="description"><?php esc_html_e( 'The free manual only covers free features. For advanced hosting checkout flows, custom hosting buttons and API checks, see the compare tab and install the separate PRO plugin.', 'hostingforall-domain-checker' ); ?></p>
    <p>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=hfadc_settings&tab=compare' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Compare FREE vs PRO', 'hostingforall-domain-checker' ); ?></a>
        <a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="margin-left:8px;"><?php esc_html_e( 'Upgrade to PRO', 'hostingforall-domain-checker' ); ?></a>
        <?php if ( ! empty( $this->get_pro_demo_url() ) ) : ?>
            <a href="<?php echo esc_url( $this->get_pro_demo_url() ); ?>" target="_blank" rel="noopener noreferrer" class="button hdc-demo-button" style="margin-left:8px; background:#f56e28; border-color:#d35400; color:#fff;"><?php esc_html_e( 'View PRO demo', 'hostingforall-domain-checker' ); ?></a>
        <?php endif; ?>
    </p>
</div>

        <?php
    }

    private function render_page_dropdown($id, $label, $disabled = false) {
        $selected_page = hfadc_get_option($id);
        $pages = get_pages();
        echo '<tr valign="top"><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label></th><td>';
        echo '<select id="' . esc_attr($id) . '" name="hfadc_settings[' . esc_attr($id) . ']"' . ($disabled ? ' disabled' : '') . '>';
        echo '<option value="">-- ' . esc_html__('Select a page', 'hostingforall-domain-checker') . ' --</option>';
        foreach ($pages as $page) {
            echo '<option value="' . esc_attr($page->ID) . '"' . selected($selected_page, $page->ID, false) . '>' . esc_html($page->post_title) . '</option>';
        }
        echo '</select></td></tr>';
    }
    
    private function render_select($id, $label, $options) {
        $current_value = hfadc_get_option($id);
        printf('<tr valign="top"><th scope="row"><label for="%s">%s</label></th><td>', esc_attr($id), esc_html($label));
        printf('<select id="%s" name="hfadc_settings[%s]">', esc_attr($id), esc_attr($id));
        foreach ($options as $value => $option_label) {
            printf('<option value="%s" %s>%s</option>', esc_attr($value), selected($current_value, $value, false), esc_html($option_label));
        }
        echo '</select></td></tr>';
    }

private function render_text_input($id, $label, $placeholder = '', $is_pro_feature = false) {
    $is_disabled = (bool) $is_pro_feature;
    $pro_label_html = $is_pro_feature ? ' <span class="hdc-pro-label">' . esc_html__( '(PRO)', 'hostingforall-domain-checker' ) . '</span>' : '';
    $tr_class = $is_pro_feature ? 'hdc-pro-feature' : '';

    printf(
        '<tr valign="top" class="%s"><th scope="row"><label for="%s">%s%s</label></th><td><input type="text" id="%s" name="hfadc_settings[%s]" value="%s" class="regular-text" placeholder="%s" %s /></td></tr>',
        esc_attr($tr_class),
        esc_attr($id),
        esc_html($label),
        wp_kses_post( $pro_label_html ),
        esc_attr($id),
        esc_attr($id),
        esc_attr(hfadc_get_option($id)),
        esc_attr($placeholder),
        disabled( $is_disabled, true, false )
    );
}
	
private function render_color_picker($id, $label, $is_pro_feature = false) {
    $is_disabled = (bool) $is_pro_feature;
    $pro_label_html = $is_pro_feature ? ' <span class="hdc-pro-label">' . esc_html__( '(PRO)', 'hostingforall-domain-checker' ) . '</span>' : '';
    $tr_class = $is_pro_feature ? 'hdc-pro-feature' : '';

    printf(
        '<tr valign="top" class="%s"><th scope="row"><label for="%s">%s%s</label></th><td><input type="text" id="%s" name="hfadc_settings[%s]" value="%s" class="hdc-color-picker" %s /></td></tr>',
        esc_attr($tr_class),
        esc_attr($id),
        esc_html($label),
        wp_kses_post( $pro_label_html ),
        esc_attr($id),
        esc_attr($id),
        esc_attr(hfadc_get_option($id)),
        disabled( $is_disabled, true, false )
    );
}
	
private function render_checkbox($id, $label, $description, $is_pro_feature = false) {
    $is_disabled = (bool) $is_pro_feature;
    $pro_label_html = $is_pro_feature ? ' <span class="hdc-pro-label">' . esc_html__( '(PRO)', 'hostingforall-domain-checker' ) . '</span>' : '';
    $tr_class = $is_pro_feature ? 'hdc-pro-feature' : '';

    printf(
        '<tr valign="top" class="%s"><th scope="row">%s%s</th><td><label for="%s"><input type="checkbox" id="%s" name="hfadc_settings[%s]" value="1" %s %s /> <span class="description">%s</span></label></td></tr>',
        esc_attr($tr_class),
        esc_html($label),
        wp_kses_post( $pro_label_html ),
        esc_attr($id),
        esc_attr($id),
        esc_attr($id),
        checked(hfadc_get_option($id), '1', false),
        disabled( $is_disabled, true, false ),
        esc_html($description)
    );
}

public function sanitize_settings( $input ) {
    $current_options = get_option('hfadc_settings', []);
    $current_options = is_array( $current_options ) ? $current_options : [];

    if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
        return $current_options;
    }

    if ( 'POST' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
        return $current_options;
    }

    if ( ! filter_has_var( INPUT_POST, '_wpnonce' ) ) {
        return $current_options;
    }

    check_admin_referer( 'hfadc_options_group-options' );

    $option_page_raw = filter_input( INPUT_POST, 'option_page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
    $option_page = is_string( $option_page_raw ) ? sanitize_key( wp_unslash( $option_page_raw ) ) : '';
    if ( 'hfadc_options_group' !== $option_page ) {
        return $current_options;
    }

    $action_raw = filter_input( INPUT_POST, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
    $action = is_string( $action_raw ) ? sanitize_key( wp_unslash( $action_raw ) ) : '';
    if ( 'update' !== $action ) {
        return $current_options;
    }

    if ( ! is_array( $input ) ) {
        $input = [];
    }


    $sanitized_input = [];
    $is_pro_active = function_exists( 'hfadc_is_pro_plugin_active' ) && hfadc_is_pro_plugin_active();
    
    if ( isset( $input['tld_list'] ) && is_array($input['tld_list']) ) {
        $sanitized_input['tld_list'] = array_values(array_map( function( $item ) {
            if ( !is_array($item) ) { return null; }
            return [
                'extension' => isset($item['extension']) ? sanitize_text_field( $item['extension'] ) : '',
                'price' => isset($item['price']) ? sanitize_text_field( $item['price'] ) : '',
                'product_id' => isset($item['product_id']) ? absint( $item['product_id'] ) : 0,
            ];
        }, $input['tld_list'] ));
        $sanitized_input['tld_list'] = array_filter($sanitized_input['tld_list']);
    }
    
    if ( $is_pro_active ) {
        $sanitized_input['check_method'] = ( isset( $input['check_method'] ) && in_array( $input['check_method'], [ 'dns', 'whoisfreaks' ], true ) )
            ? sanitize_key( $input['check_method'] )
            : 'dns';
        $sanitized_input['custom_pricing_mode_enabled'] = ( isset( $input['custom_pricing_mode_enabled'] ) && '1' === (string) $input['custom_pricing_mode_enabled'] ) ? '1' : '0';
        $sanitized_input['hosting_choice_page_id'] = isset( $input['hosting_choice_page_id'] ) ? absint( $input['hosting_choice_page_id'] ) : 0;
        if ( isset( $input['custom_pricing_target'] ) && in_array( $input['custom_pricing_target'], [ 'cart', 'checkout' ], true ) ) {
            $sanitized_input['custom_pricing_target'] = sanitize_key( $input['custom_pricing_target'] );
        }
        if ( isset( $input['whoisfreaks_api_key'] ) ) {
            $sanitized_input['whoisfreaks_api_key'] = sanitize_text_field( $input['whoisfreaks_api_key'] );
        }
    } else {
        $sanitized_input['check_method'] = 'dns';
        $sanitized_input['custom_pricing_mode_enabled'] = '0';
        $sanitized_input['hosting_choice_page_id'] = 0;
    }

    $fields_to_sanitize = [
        'button_bg', 'button_color', 'result_button_bg', 'result_button_color', 
        'placeholder_text', 'button_text', 'text_available', 'text_unavailable',
        'placeholder_text_en', 'button_text_en', 'text_available_en', 'text_unavailable_en', 
        'text_order_button', 'text_tld_not_supported',
        'text_order_button_en', 'text_tld_not_supported_en',
        'button_bg_hover', 'border_radius', 'input_border_color', 'text_color_available', 'text_color_unavailable',
        'input_bg_color', 'input_font_size'
    ];

    foreach ($fields_to_sanitize as $field) {
        if (isset($input[$field])) {
            $sanitized_input[$field] = sanitize_text_field($input[$field]);
        }
    }
    
    // Sanitize checkboxes
    $sanitized_input['enable_box_shadow'] = ( isset( $input['enable_box_shadow'] ) && $input['enable_box_shadow'] == '1' ) ? '1' : '0';

    if (isset($input['force_plugin_language'])) {
        $sanitized_input['force_plugin_language'] = sanitize_text_field($input['force_plugin_language']);
    }

    return array_merge($current_options, $sanitized_input);
}

    public function sync_legacy_settings_option( $old_value, $value ) {
        if ( ! is_array( $value ) ) {
            return;
        }
        update_option( 'hfadc_legacy_settings', $value );
    }

    public function sync_legacy_translations_option( $old_value, $value ) {
        if ( ! is_array( $value ) ) {
            return;
        }
        update_option( 'hfadc_legacy_translations', $value );
    }


    public function sanitize_translations( $input ) {
        $clean = [];

        if ( ! is_array( $input ) ) {
            return $clean;
        }

        foreach ( $input as $lang => $fields ) {
            $lang = strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $lang ) );
            if ( $lang === '' || ! is_array( $fields ) ) {
                continue;
            }

            $clean[ $lang ] = [];
            foreach ( $fields as $key => $value ) {
                $key = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $key );
                if ( $key === '' ) continue;
                $clean[ $lang ][ $key ] = is_string( $value ) ? wp_kses_post( $value ) : '';
            }
        }

        return $clean;
    }


}
