<?php
/**
 * Admin menu and React workspace shell.
 *
 * @package ClientCrafter
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Top-level AIX Agency CRM admin screen.
 */
class ClientCrafter_Admin {

    /**
     * @var string
     */
    private $page_hook = '';

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'admin_body_class', array( $this, 'body_class' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( CLIENTCRAFTER_PLUGIN_FILE ), array( $this, 'plugin_action_links' ) );
    }

    public function register_menu() {
        $brand           = $this->brand();
        $cap = class_exists( 'ClientCrafter_Capabilities' )
            ? ClientCrafter_Capabilities::manage_capability()
            : 'manage_options';
        $this->page_hook = (string) add_menu_page(
            $brand['name'],
            $brand['name'],
            $cap,
            'clientcrafter',
            array( $this, 'render_page' ),
            'dashicons-groups',
            26
        );
    }

    /**
     * @return array{name: string, hide_vendor: bool}
     */
    private function brand() {
        $brand = apply_filters(
            'clientcrafter_admin_brand',
            array(
                'name'        => __( 'AIX Agency CRM', 'aix-agency-crm' ),
                'hide_vendor' => '0',
            )
        );
        if ( ! is_array( $brand ) ) {
            $brand = array();
        }
        $name = ( isset( $brand['name'] ) && is_string( $brand['name'] ) && '' !== trim( $brand['name'] ) )
            ? $brand['name']
            : __( 'AIX Agency CRM', 'aix-agency-crm' );
        $hide = isset( $brand['hide_vendor'] ) && '0' !== (string) $brand['hide_vendor'] && '' !== (string) $brand['hide_vendor'];
        return array(
            'name'        => $name,
            'hide_vendor' => $hide,
        );
    }

    /**
     * @param string $classes Space-separated body classes.
     * @return string
     */
    public function body_class( $classes ) {
        if ( ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::FOCUS_MODE ) ) {
            $classes .= ' clientcrafter-focus-mode';
        }
        return $classes;
    }

    public function render_page() {
        if ( ! ClientCrafter_Capabilities::current_user_can_manage() ) {
            return;
        }
        $brand = $this->brand();
        echo '<div class="wrap aix-admin clientcrafter-app clientcrafter-workspace aix-product--clientcrafter">';
        /*
         * Screen-reader page title + wp-header-end anchor so WordPress
         * (wp-admin/js/common.js) relocates core/Freemius/third-party
         * admin notices here — above the overflow-clipped React shell —
         * instead of leaving them to collide with the Companies toolbar.
         */
        echo '<h1 class="screen-reader-text">' . esc_html( $brand['name'] ) . '</h1>';
        echo '<hr class="wp-header-end" />';
        echo '<div id="clientcrafter-root" class="clientcrafter-root"></div>';
        echo '</div>';
    }

    /**
     * @param string $hook Current admin page.
     */
    public function enqueue_assets( $hook ) {
        if ( $hook !== $this->page_hook ) {
            return;
        }

        wp_enqueue_style(
            'aix-tokens',
            CLIENTCRAFTER_PLUGIN_URL . 'assets/css/aix-tokens.css',
            array(),
            CLIENTCRAFTER_VERSION
        );
        wp_enqueue_style(
            'aix-components',
            CLIENTCRAFTER_PLUGIN_URL . 'assets/css/aix-components.css',
            array( 'aix-tokens' ),
            CLIENTCRAFTER_VERSION
        );
        wp_enqueue_style(
            'clientcrafter-admin',
            CLIENTCRAFTER_PLUGIN_URL . 'assets/css/clientcrafter-admin.css',
            array( 'aix-tokens', 'aix-components' ),
            CLIENTCRAFTER_VERSION
        );

        wp_enqueue_style(
            'clientcrafter-workspace',
            CLIENTCRAFTER_PLUGIN_URL . 'assets/build/workspace.css',
            array( 'clientcrafter-admin' ),
            CLIENTCRAFTER_VERSION
        );

        wp_enqueue_script(
            'clientcrafter-workspace',
            CLIENTCRAFTER_PLUGIN_URL . 'assets/build/workspace.js',
            // React comes from WordPress core (WP 6.6+), not from the bundle.
            array( 'react', 'react-dom', 'react-jsx-runtime', 'wp-element' ),
            CLIENTCRAFTER_VERSION,
            true
        );

        $brand = $this->brand();
        $label = ClientCrafter_Settings::get_local( ClientCrafter_Settings::WHITE_LABEL_NAME, '' );
        $hooks = get_option( ClientCrafter_Settings::WEBHOOKS, array() );

        wp_localize_script(
            'clientcrafter-workspace',
            'clientCrafterConfig',
            array(
                'apiRoot'   => esc_url_raw( rest_url( 'clientcrafter/v1' ) ),
                'nonce'     => wp_create_nonce( 'wp_rest' ),
                'pluginUrl' => CLIENTCRAFTER_PLUGIN_URL,
                'version'   => CLIENTCRAFTER_VERSION,
                'brandName' => $brand['name'],
                'hideVendor' => $brand['hide_vendor'],
                'whiteLabelName' => is_string( $label ) ? $label : '',
                'webhooks' => is_array( $hooks ) ? array_values( $hooks ) : array(),
                'features'  => ClientCrafter_Features::all(),
                'connected' => ClientCrafter_Cloud::is_connected(),
                'apiBaseUrl'          => ClientCrafter_Settings::api_base_url(),
                'focusMode'           => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::FOCUS_MODE ),
                'whiteLabelEnabled'   => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WHITE_LABEL ),
                'weeklyDigestEnabled' => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WEEKLY_DIGEST ),
                'deleteOnUninstall'   => ClientCrafter_Settings::should_delete_on_uninstall(),
                'docsUrl'             => ClientCrafter_Settings::DOCS_URL,
                'changelogUrl'        => ClientCrafter_Settings::CHANGELOG_URL,
                'supportEmail'        => ClientCrafter_Settings::SUPPORT_EMAIL,
                'feedbackEmail'       => ClientCrafter_Settings::FEEDBACK_EMAIL,
                'onboardingDone'      => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::ONBOARDING_DONE, '0' ),
                'submissionRetention' => ClientCrafter_Settings::submission_retention_days(),
                'wooCapture'          => ClientCrafter_Settings::is_enabled( ClientCrafter_Settings::WOO_CAPTURE, '0' ),
                'caps'                => array(
                    'view'     => ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::VIEW_RECORDS ),
                    'edit'     => ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::EDIT_RECORDS ),
                    'delete'   => ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::DELETE_RECORDS ),
                    'settings' => ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::MANAGE_SETTINGS ),
                    'import'   => ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::IMPORT_EXPORT ),
                    'copilot'  => ClientCrafter_Capabilities::current_user_can( ClientCrafter_Capabilities::USE_COPILOT ),
                ),
                'i18n'      => array(
                    'title'       => __( 'AIX Agency CRM', 'aix-agency-crm' ),
                    'placeholder' => __( 'CRM workspace loading…', 'aix-agency-crm' ),
                ),
            )
        );
    }

    /**
     * @param array<int, string> $links Plugin row links.
     * @return array<int, string>
     */
    public function plugin_action_links( $links ) {
        if ( ! is_array( $links ) ) {
            $links = array();
        }
        array_unshift(
            $links,
            '<a href="' . esc_url( admin_url( 'admin.php?page=clientcrafter' ) ) . '">' . esc_html__( 'Open CRM', 'aix-agency-crm' ) . '</a>',
            '<a href="' . esc_url( ClientCrafter_Settings::DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Docs', 'aix-agency-crm' ) . '</a>'
        );
        return $links;
    }
}