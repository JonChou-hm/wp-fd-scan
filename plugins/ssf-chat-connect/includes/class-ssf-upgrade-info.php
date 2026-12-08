<?php
/**
 * Optional, locally rendered Pro information for administrators.
 * No remote requests, tracking, timers or paid-feature code are included.
 *
 * @package ssf_chat_connect
 */

defined( 'ABSPATH' ) || exit;

final class SSFCCUP_Upgrade_Info {
    private static $file;
    private static $details_hook = '';

    public static function boot( $file ) {
        self::$file = $file;
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
        add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'admin_footer', array( __CLASS__, 'settings_link' ) );
        add_action( 'admin_post_ssfccup_dismiss', array( __CLASS__, 'dismiss' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( $file ), array( __CLASS__, 'action_links' ) );
    }

    /** This fixed configuration is shipped with this release, never fetched. */
    public static function config() {
        return array(
            'name' => __('SSF Chat Connect', 'ssf-chat-connect'),
            'screens' => array( 'settings_page_ssf-chat-connect' ),
            'settings_path' => 'options-general.php?page=ssf-chat-connect',
            'features' => array( __('Department contacts, schedules and priority routing', 'ssf-chat-connect'), __('Reviewed multi-product enquiries', 'ssf-chat-connect'), __('Optional local records, follow-up status and CSV exports', 'ssf-chat-connect') ),
            'pro_plugins' => array( 'ssf-chat-connect-pro/ssf-chat-connect-pro.php' ),
            'plans' => array( array(
            'label' => __('Pro / 1 site', 'ssf-chat-connect'),
            'price' => '39',
            'url' => 'https://store.ssfllc.com/checkout/buy/fde69514-0a28-4f1f-8ee7-0a44460fcd7b?enabled=2266049',
            'description' => __('One year of updates and support; manual renewal.', 'ssf-chat-connect')
        ), array(
            'label' => __('Pro / 5 sites', 'ssf-chat-connect'),
            'price' => '99',
            'url' => 'https://store.ssfllc.com/checkout/buy/41b1cc6a-191d-4040-a29d-08d3df53b173?enabled=2266057',
            'description' => __('One year of updates and support; manual renewal.', 'ssf-chat-connect')
        ), array(
            'label' => __('Pro / 20 sites', 'ssf-chat-connect'),
            'price' => '199',
            'url' => 'https://store.ssfllc.com/checkout/buy/1ee601cf-2a7c-45ec-a362-be1bf02ae8f9?enabled=2266058',
            'description' => __('One year of updates and support; manual renewal.', 'ssf-chat-connect')
        ) ),
            'product_url' => 'https://ssfllc.com/ssf-chat-connect/',
            'note' => __('The Pro add-on requires Free. WhatsApp communication remains a visitor-initiated handoff; this is not a hosted WhatsApp sending service.', 'ssf-chat-connect'),
            'checkout_note' => ''
        );
    }

    private static function allowed() {
        return current_user_can( 'manage_options' ) && ! is_network_admin() && ! is_user_admin();
    }

    public static function pro_active() {
        $active = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }
        return (bool) array_intersect( self::config()['pro_plugins'], $active );
    }

    public static function dismissed() {
        return (bool) get_user_option( 'ssfccup_dismissed' );
    }

    private static function own_screen() {
        $screen = get_current_screen();
        return $screen && in_array( $screen->id, self::config()['screens'], true );
    }

    public static function details_url() {
        return admin_url( 'admin.php?page=ssf-chat-connect-pro-info' );
    }

    public static function menu() {
        self::$details_hook = add_submenu_page(
            'options.php',
            self::config()['name'],
            __( 'Pro features and pricing', 'ssf-chat-connect' ),
            'manage_options',
            'ssf-chat-connect-pro-info',
            array( __CLASS__, 'details' )
        );
    }

    public static function assets( $hook ) {
        if ( self::allowed() && ( self::own_screen() || self::$details_hook === $hook ) ) {
            wp_enqueue_style( 'ssfccup', plugins_url( 'assets/ssf-upgrade-info.css', self::$file ), array(), '0.2.1' );
        }
    }

    public static function action_links( $links ) {
        if ( self::allowed() && ! self::pro_active() ) {
            $links[] = '<a href="' . esc_url( self::details_url() ) . '">' . esc_html__( 'Pro features and pricing', 'ssf-chat-connect' ) . '</a>';
        }
        return $links;
    }

    public static function notice() {
        if ( ! self::allowed() || ! self::own_screen() || self::dismissed() || self::pro_active() ) {
            return;
        }
        $config = self::config();
        ?>
        <div class="notice notice-info ssf-upgrade-info" data-ssf-upgrade="ssf-chat-connect">
            <div class="ssf-upgrade-heading">
                <p><strong><?php echo esc_html( $config['name'] ); ?></strong> — <?php esc_html_e( 'Optional Pro add-on', 'ssf-chat-connect' ); ?></p>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <input type="hidden" name="action" value="ssfccup_dismiss">
                    <?php wp_nonce_field( 'ssfccup_dismiss', 'ssfccup_nonce' ); ?>
                    <button type="submit" class="button-link ssf-upgrade-dismiss"><span aria-hidden="true">×</span> <?php esc_html_e( 'Dismiss', 'ssf-chat-connect' ); ?></button>
                </form>
            </div>
            <p><?php echo esc_html( implode( ' · ', $config['features'] ) ); ?></p>
            <?php self::plans( false ); ?>
            <?php if ( $config['checkout_note'] ) : ?><p><?php echo esc_html( $config['checkout_note'] ); ?></p><?php endif; ?>
            <p class="ssf-upgrade-terms"><?php esc_html_e( 'One payment includes one year of updates and support. Manual renewal and Pro ZIP updates; no automatic renewal. Product-specific activation terms and taxes may apply.', 'ssf-chat-connect' ); ?></p>
            <p><a href="<?php echo esc_url( self::details_url() ); ?>"><?php esc_html_e( 'Compare features and plans', 'ssf-chat-connect' ); ?></a> <span class="ssf-upgrade-muted">· <?php esc_html_e( 'Free keeps working. Dismiss hides this message for your account on this site, including after updates.', 'ssf-chat-connect' ); ?></span></p>
        </div>
        <?php
    }

    public static function settings_link() {
        if ( self::allowed() && self::own_screen() && ! self::pro_active() ) {
            echo '<p class="ssf-upgrade-settings-link"><a href="' . esc_url( self::details_url() ) . '">' . esc_html__( 'Optional Pro features and pricing', 'ssf-chat-connect' ) . '</a></p>';
        }
    }

    private static function plans( $expanded ) {
        echo '<div class="ssf-upgrade-plans' . ( $expanded ? ' ssf-upgrade-expanded' : '' ) . '">';
        foreach ( self::config()['plans'] as $plan ) {
            echo '<div class="ssf-upgrade-plan">';
            if ( $expanded ) {
                echo '<h2>' . esc_html( $plan['label'] ) . '</h2><p>' . esc_html( $plan['description'] ) . '</p>';
            }
            echo '<a class="button button-secondary" href="' . esc_url( $plan['url'] ) . '" target="_blank" rel="noopener noreferrer">';
            /* translators: 1: plan name and site allowance, 2: price in US dollars. */
            $label = self::config()['checkout_note'] ? __( 'Choose %1$s — US$%2$s', 'ssf-chat-connect' ) : __( 'Buy %1$s — US$%2$s', 'ssf-chat-connect' );
            echo esc_html( sprintf( $label, $plan['label'], $plan['price'] ) );
            echo '<span class="screen-reader-text"> ' . esc_html__( '(purchase on Lemon Squeezy; opens in a new tab)', 'ssf-chat-connect' ) . '</span></a></div>';
        }
        echo '</div>';
    }

    public static function details() {
        if ( ! self::allowed() ) {
            wp_die( esc_html__( 'Administrator access is required.', 'ssf-chat-connect' ), '', array( 'response' => 403 ) );
        }
        $config = self::config();
        ?>
        <div class="wrap ssf-upgrade-details">
            <h1><?php echo esc_html( $config['name'] ); ?> — <?php esc_html_e( 'Pro features and regular pricing', 'ssf-chat-connect' ); ?></h1>
            <p><?php esc_html_e( 'The Free plugin remains fully usable. Pro is a separate optional add-on; install it alongside Free after purchase.', 'ssf-chat-connect' ); ?></p>
            <?php if ( self::pro_active() ) : ?>
                <p><strong><?php esc_html_e( 'A Pro add-on is already active on this site.', 'ssf-chat-connect' ); ?></strong></p>
            <?php endif; ?>
            <ul class="ul-disc"><?php foreach ( $config['features'] as $feature ) { echo '<li>' . esc_html( $feature ) . '</li>'; } ?></ul>
            <?php self::plans( true ); ?>
            <p><?php esc_html_e( 'One payment includes one year of updates and support. Renewal and Pro ZIP updates are manual, with no automatic renewal. Review the product-specific activation and continuation terms. Applicable taxes and final terms are shown before payment.', 'ssf-chat-connect' ); ?></p>
            <p><?php echo esc_html( $config['note'] ); ?></p>
            <p><?php esc_html_e( 'Regular prices shown with this release, checked 22 November 2026. For current pricing, visit the product page or checkout. Opening a purchase link does not place an order.', 'ssf-chat-connect' ); ?></p>
            <p><a class="button" href="<?php echo esc_url( $config['product_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full product guide and current terms (opens in a new tab)', 'ssf-chat-connect' ); ?></a></p>
            <p><a href="<?php echo esc_url( admin_url( $config['settings_path'] ) ); ?>"><?php esc_html_e( 'Return to the Free plugin', 'ssf-chat-connect' ); ?></a></p>
        </div>
        <?php
    }

    /** Save a per-user, per-site preference, independently of plugin version. */
    public static function dismiss() {
        if ( ! self::allowed() ) {
            wp_die( esc_html__( 'Administrator access is required.', 'ssf-chat-connect' ), '', array( 'response' => 403 ) );
        }
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            wp_die( esc_html__( 'Use the Dismiss button to hide this message.', 'ssf-chat-connect' ), '', array( 'response' => 405 ) );
        }
        $nonce = isset( $_POST['ssfccup_nonce'] ) && is_string( $_POST['ssfccup_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ssfccup_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'ssfccup_dismiss' ) ) {
            wp_die( esc_html__( 'The request expired. Reload the plugin page and try again.', 'ssf-chat-connect' ), '', array( 'response' => 403 ) );
        }
        update_user_option( get_current_user_id(), 'ssfccup_dismissed', true, false );
        wp_safe_redirect( admin_url( self::config()['settings_path'] ) );
        exit;
    }
}
