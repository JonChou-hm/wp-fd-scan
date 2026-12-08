<?php
/**
 * Plugin Name:       Brasa Cotação de Frete para Melhor Envio
 * Description:       Cotação do Melhor Envio no carrinho, no checkout e na página do produto.
 * Version:           0.1.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.9
 * WC tested up to:     11.3
 * Author:            Design Master Agência Digital
 * Author URI:        https://www.designmaster.com.br
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       brasa-cotacao-de-frete-para-melhor-envio
 *
 * @package Brasa\CotacaoMelhorEnvio
 */

defined( 'ABSPATH' ) || exit;
define( 'BRASA_ME_FILE', __FILE__ );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

require_once __DIR__ . '/includes/class-cotacao.php';
require_once __DIR__ . '/includes/class-produto.php';
add_action( 'woocommerce_shipping_init', static function () { require_once __DIR__ . '/includes/class-metodo.php'; } );
add_filter(
	'woocommerce_shipping_methods',
	static function ( array $methods ): array {
		$methods['brasa_cotacao_me'] = Brasa\CotacaoMelhorEnvio\Metodo::class;
		return $methods;
	}
);
add_action( 'admin_notices', [ Brasa\CotacaoMelhorEnvio\Cotacao::class, 'aviso' ] );
add_action(
	'admin_enqueue_scripts',
	static function (): void {
		// WooCommerce does not turn multiselects inside the shipping-method modal into searchable selects by itself.
		wp_add_inline_script( 'wc-enhanced-select', "jQuery( function ( $ ) { $( document.body ).on( 'wc_backbone_modal_loaded', function () { $( document.body ).trigger( 'wc-enhanced-select-init' ); } ); } );" );
	},
	20
);
add_action( 'init', [ Brasa\CotacaoMelhorEnvio\Produto::class, 'init' ] );
// Plugins screen: the method is configured per shipping zone, so "Configurar" opens WooCommerce > Settings > Shipping.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=shipping' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Configurar', 'brasa-cotacao-de-frete-para-melhor-envio' ) . '</a>' );
		return $links;
	}
);
