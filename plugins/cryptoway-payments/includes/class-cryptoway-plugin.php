<?php
/**
 * Registers the plugin's hooks.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Plugin {

    private static ?Plugin $instance = null;

    public static function get_instance(): Plugin {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->register_hooks();
    }

    private function register_hooks(): void {

        add_filter( 'woocommerce_payment_gateways', [ $this, 'add_gateway' ] );
        add_action( 'woocommerce_blocks_loaded', [ $this, 'register_blocks_support' ] );
        add_action( 'rest_api_init', [ $this, 'register_webhook_endpoint' ] );

        add_action( 'woocommerce_order_actions', [ $this, 'add_check_status_action' ] );
        add_action( 'woocommerce_order_action_cryptoway_check_status', [ $this, 'handle_check_status_action' ] );

        // Flush the statistics cache whenever the data may have changed.
        add_action( 'woocommerce_order_status_changed', [ Stats::class, 'flush_cache' ] );

        ( new Cron() )->register();

        if ( is_admin() ) {
            ( new Admin() )->register();
            ( new Feedback() )->register();
        }

        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_styles' ] );

        add_filter( 'plugin_action_links_' . CRYPTOWAY_PLUGIN_BASENAME, [ $this, 'add_action_links' ] );
        add_filter( 'plugin_row_meta', [ $this, 'add_row_links' ], 10, 2 );

        add_shortcode( 'cryptoway_coins', [ $this, 'render_coins_shortcode' ] );
    }

    /** Payment-method block styles — only where the block can appear. */
    public function enqueue_checkout_styles(): void {

        if ( ! function_exists( 'is_checkout' ) ) {
            return;
        }

        if ( ! is_checkout() && ! is_cart() && ! has_block( 'woocommerce/checkout' ) ) {
            return;
        }

        wp_enqueue_style(
            'cryptoway-checkout',
            CRYPTOWAY_PLUGIN_URL . 'assets/css/checkout.css',
            [],
            CRYPTOWAY_VERSION
        );

        wp_enqueue_script(
            'cryptoway-checkout',
            CRYPTOWAY_PLUGIN_URL . 'assets/js/checkout.js',
            [],
            CRYPTOWAY_VERSION,
            true
        );
    }

    public function add_gateway( array $gateways ): array {
        $gateways[] = Gateway::class;
        return $gateways;
    }

    public function register_blocks_support(): void {
        if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
            return;
        }

        add_action(
            'woocommerce_blocks_payment_method_type_registration',
            static function ( $registry ): void {
                $registry->register( new Blocks_Support() );
            }
        );
    }

    public function register_webhook_endpoint(): void {
        register_rest_route(
            'cryptoway/v1',
            '/webhook',
            [
                'methods'             => 'POST',
                // Authentication is the HMAC signature, checked inside the handler.
                'permission_callback' => '__return_true',
                'callback'            => static function ( \WP_REST_Request $request ): \WP_REST_Response {
                    return ( new WebhookHandler() )->handle( $request );
                },
            ]
        );
    }

    public function add_check_status_action( array $actions ): array {
        $actions['cryptoway_check_status'] = __( 'Cryptoway: check this payment', 'cryptoway-payments' );
        return $actions;
    }

    public function handle_check_status_action( \WC_Order $order ): void {
        ( new OrderManager( $order ) )->sync_status_from_api( 'manual' );
        Stats::flush_cache();
    }

    public function add_action_links( array $links ): array {
        array_unshift(
            $links,
            sprintf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cryptoway' ) ),
                esc_html__( 'Settings', 'cryptoway-payments' )
            ),
            sprintf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_SLUG ) ),
                esc_html__( 'Statistics', 'cryptoway-payments' )
            )
        );
        return $links;
    }

    /**
     * Links on the second row of the plugin card.
     *
     * @param string[] $links
     */
    public function add_row_links( array $links, string $file ): array {

        if ( CRYPTOWAY_PLUGIN_BASENAME !== $file ) {
            return $links;
        }

        $links[] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( 'https://account.cryptoway.com' ),
            esc_html__( 'Go to the plugin page', 'cryptoway-payments' )
        );

        $links[] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( 'https://docs.cryptoway.com' ),
            esc_html__( 'Documentation', 'cryptoway-payments' )
        );

        return $links;
    }

    /**
     * The [cryptoway_coins] shortcode — a row of the coins the store accepts.
     *
     * Goes on any page: the footer, a product page, the cart.
     * Attributes: count — how many coins to show, title — a caption above.
     *
     * @param array|string $atts
     */
    public function render_coins_shortcode( $atts ): string {

        $atts = shortcode_atts(
            [
                'count' => (string) count( Gateway::COINS ),
                'title' => '',
            ],
            is_array( $atts ) ? $atts : [],
            'cryptoway_coins'
        );

        $count = max( 1, min( count( Gateway::COINS ), (int) $atts['count'] ) );
        $coins = array_slice( Coins::for_checkout( Gateway::supported_coins() ), 0, $count );

        if ( ! $coins ) {
            return '';
        }

        wp_enqueue_style(
            'cryptoway-checkout',
            CRYPTOWAY_PLUGIN_URL . 'assets/css/checkout.css',
            [],
            CRYPTOWAY_VERSION
        );

        ob_start();
        ?>
        <div class="cryptoway-strip">
            <?php if ( '' !== $atts['title'] ) : ?>
                <span class="cryptoway-strip__title"><?php echo esc_html( $atts['title'] ); ?></span>
            <?php endif; ?>

            <ul class="cryptoway-method__coins">
                <?php foreach ( $coins as $coin ) : ?>
                    <li class="cryptoway-coin">
                        <img class="cryptoway-coin__mark" src="<?php echo esc_attr( $coin['icon'] ); ?>"
                             width="22" height="22" alt="" aria-hidden="true">
                        <span class="cryptoway-coin__name"><?php echo esc_html( $coin['name'] ); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
