<?php
/**
 * Composition root.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Integration;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Admin\SettingsPage;
use WholesaleOrderRules\Application\CartValidationService;
use WholesaleOrderRules\Application\MessageFormatter;
use WholesaleOrderRules\Application\PricingService;
use WholesaleOrderRules\Application\RuleResolver;
use WholesaleOrderRules\Application\RuleSerializer;
use WholesaleOrderRules\Domain\MinimumsEvaluator;
use WholesaleOrderRules\Domain\Violation;
use WholesaleOrderRules\Infrastructure\CustomerRoles;
use WholesaleOrderRules\Infrastructure\OptionRuleRepository;
use WholesaleOrderRules\Infrastructure\WooCartMapper;

/**
 * Builds the object graph and registers hooks.
 */
final class Plugin {

	/**
	 * Wires the plugin. Runs on init.
	 *
	 * @param string $plugin_file Main plugin file.
	 * @return void
	 */
	public static function boot( string $plugin_file ): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce_notice' ) );
			return;
		}

		$serializer = new RuleSerializer();
		$repository = new OptionRuleRepository( $serializer );
		$resolver   = new RuleResolver( $repository );
		$mapper     = new WooCartMapper();
		$roles      = new CustomerRoles();

		( new PriceHooks( new PricingService( $resolver ), $mapper, $roles ) )->register();
		( new CartValidationHooks( new CartValidationService( $resolver, new MinimumsEvaluator(), self::message_formatter() ), $mapper, $roles ) )->register();

		if ( is_admin() ) {
			( new SettingsPage( $repository, $serializer, $plugin_file ) )->register();
		}
	}

	/**
	 * Customer message formatter.
	 *
	 * @return MessageFormatter
	 */
	private static function message_formatter(): MessageFormatter {
		$templates = apply_filters(
			'wsor_message_templates',
			array(
				/* translators: Placeholders in braces are replaced, keep them as they are. */
				Violation::MIN_QUANTITY => __( 'Wholesale orders need at least {required} items. You have {current}, so please add {missing} more.', 'palletry-wholesale-order-rules' ),
				/* translators: Placeholders in braces are replaced, keep them as they are. */
				Violation::MIN_AMOUNT   => __( 'Wholesale orders need a subtotal of at least {required}. You are {missing} short.', 'palletry-wholesale-order-rules' ),
			)
		);

		return new MessageFormatter(
			(array) $templates,
			static function ( float $amount ): string {
				return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
			}
		);
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 *
	 * @return void
	 */
	public static function missing_woocommerce_notice(): void {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Palletry Wholesale Order Rules needs WooCommerce to be installed and active.', 'palletry-wholesale-order-rules' ) . '</p></div>';
	}
}
