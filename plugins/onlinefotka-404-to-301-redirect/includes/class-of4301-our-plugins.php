<?php
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'OF4301_Our_Plugins' ) ) {
	return;
}

class OF4301_Our_Plugins {

	private static array $plugins = [
		[
			'slug'        => 'onlinefotka-404-to-301-redirect',
			'name'        => 'Onlinefotka 404 to 301 Redirect',
			'description' => 'Automaticky presmeruje zmazané alebo zmenené URL produktov a zabráni 404 chybám.',
			'color'       => '#2271b1',
			'initial'     => '4',
		],
		[
			'slug'        => 'onlinefotka-checkout-field-editor-for-woocommerce',
			'name'        => 'Checkout Field Editor',
			'description' => 'Pridajte, upravte alebo zrušte polia na pokladni WooCommerce bez programovania.',
			'color'       => '#00a32a',
			'initial'     => 'C',
		],
		[
			'slug'        => 'onlinefotka-custom-order-status-manager',
			'name'        => 'Order Status Manager',
			'description' => 'Vytvárajte vlastné stavy objednávok s farbami, ikonami a automatickými akciami.',
			'color'       => '#8c5ab8',
			'initial'     => 'O',
		],
		[
			'slug'        => 'onlinefotka-paymentshipping-icons',
			'name'        => 'Payment / Shipping Icons',
			'description' => 'Zobrazte ikony spôsobov platby a dopravy na pokladni a v košíku.',
			'color'       => '#d63638',
			'initial'     => 'P',
		],
		[
			'slug'        => 'onlinefotka-product-order-filters',
			'name'        => 'Product-Based Order Filters',
			'description' => 'Filtrujte objednávky podľa produktu priamo v zozname objednávok WooCommerce.',
			'color'       => '#e07200',
			'initial'     => 'F',
		],
		[
			'slug'        => 'onlinefotka-permalink-manager-for-woocommerce',
			'name'        => 'Permalink Manager for WooCommerce',
			'description' => 'Pokročilá správa permalink a URL adries pre produkty a kategórie WooCommerce.',
			'color'       => '#007cba',
			'initial'     => 'U',
		],
		[
			'slug'        => 'odstupenie-od-zmluvy',
			'name'        => 'Odstúpenie od zmluvy',
			'description' => 'Formulár na odstúpenie od zmluvy v súlade so slovenským a európskym právom.',
			'color'       => '#1d2327',
			'initial'     => 'S',
		],
	];

	public static function render( string $current_slug ): void {
		$plugins = array_filter( self::$plugins, fn( $p ) => $p['slug'] !== $current_slug );
		?>
		<div class="of-our-plugins">
			<h3><?php esc_html_e( 'Our other plugins', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			<?php foreach ( $plugins as $plugin ) : ?>
			<a href="<?php echo esc_url( 'https://wordpress.org/plugins/' . $plugin['slug'] . '/' ); ?>"
			   target="_blank" rel="noopener noreferrer" class="of-plugin-card">
				<span class="of-plugin-icon" style="background:<?php echo esc_attr( $plugin['color'] ); ?>">
					<?php echo esc_html( $plugin['initial'] ); ?>
				</span>
				<span class="of-plugin-info">
					<strong><?php echo esc_html( $plugin['name'] ); ?></strong>
					<span><?php echo esc_html( $plugin['description'] ); ?></span>
				</span>
			</a>
			<?php endforeach; ?>

			<div class="of-coffee">
				<a href="https://www.paypal.com/donate?business=info%40onlinefotka.sk&currency_code=EUR"
				   target="_blank" rel="noopener noreferrer">
					&#9749; <?php esc_html_e( 'Buy me a coffee', 'onlinefotka-404-to-301-redirect' ); ?>
				</a>
				<p><?php esc_html_e( 'If our plugins help your business, consider supporting us!', 'onlinefotka-404-to-301-redirect' ); ?></p>
			</div>
		</div>
		<style>
		.of-our-plugins{background:#fff;border:1px solid #c3c4c7;border-radius:3px;padding:16px 18px;min-width:220px;}
		.of-our-plugins h3{margin:0 0 12px;font-size:13px;text-transform:uppercase;color:#646970;letter-spacing:.5px;}
		.of-plugin-card{display:flex;align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px solid #f0f0f1;text-decoration:none;color:inherit;}
		.of-plugin-card:last-child{border-bottom:none;padding-bottom:0;}
		.of-plugin-card:hover .of-plugin-info strong{text-decoration:underline;}
		.of-plugin-icon{flex-shrink:0;width:32px;height:32px;border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#fff;}
		.of-plugin-info{display:flex;flex-direction:column;gap:2px;}
		.of-plugin-info strong{font-size:12px;color:#1d2327;line-height:1.3;}
		.of-plugin-info span{font-size:11px;color:#646970;line-height:1.4;}
		.of-coffee{margin-top:14px;padding-top:14px;border-top:1px solid #f0f0f1;text-align:center;}
		.of-coffee a{display:inline-block;background:#0070ba;color:#fff;text-decoration:none;padding:7px 14px;border-radius:4px;font-size:12px;font-weight:600;}
		.of-coffee a:hover{background:#005ea6;}
		.of-coffee p{margin:8px 0 0;font-size:11px;color:#646970;}
		</style>
		<?php
	}
}
