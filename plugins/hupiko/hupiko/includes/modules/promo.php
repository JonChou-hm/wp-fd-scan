<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Promo {

	const SITE_URL = 'https://hupiko.com';
	const APP_URL  = 'https://app.hupiko.com';

	public static function init() {

		add_action( 'woocommerce_admin_field_hupiko_promo_sms', array( __CLASS__, 'render_sms_banner' ) );
	}

	public static function settings_fields() {
		if ( 'sms' !== Hupiko_Settings::current_tab() ) {
			return array();
		}
		return array( array( 'type' => 'hupiko_promo_sms' ) );
	}

	private static function link( $base, $path, $campaign, $fragment = '' ) {
		$url = add_query_arg(
			array(
				'utm_source'   => 'hupiko-woo',
				'utm_medium'   => 'plugin',
				'utm_campaign' => $campaign,
			),
			$base . $path
		);
		return $url . ( '' !== $fragment ? '#' . $fragment : '' );
	}

	private static function icon( $inner ) {
		return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
	}

	public static function render_sms_banner() {
		$points = array(
			__( 'Order received, shipped and delivered SMS go out automatically.', 'hupiko' ),
			__( 'The shipped SMS includes the carrier, tracking number and tracking link.', 'hupiko' ),
			__( 'Return step SMS can be turned on if you want them.', 'hupiko' ),
			__( 'Your store name is written at the start of every message.', 'hupiko' ),
			__( 'Each SMS uses 1 credit regardless of length; credits are available in every plan, including Free.', 'hupiko' ),
		);
		$check = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg>';
		?>
		<div class="hk-promo hk-promo--card">
			<span class="hk-promo-icon"><?php echo wp_kses( self::icon( '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M13 8H7"/><path d="M17 12H7"/>' ), Hupiko_Settings::svg_allowed_html() ); ?></span>
			<div class="hk-promo-body">
				<span class="hk-promo-eyebrow"><?php esc_html_e( 'Hupiko SMS', 'hupiko' ); ?></span>
				<h2 class="hk-promo-title"><?php esc_html_e( 'Your customers get an SMS at every step of their order', 'hupiko' ); ?></h2>
				<p class="hk-promo-text"><?php esc_html_e( 'Hupiko sends automatic update SMS to the customers of your website orders; you turn it on in the panel under Settings › SMS.', 'hupiko' ); ?></p>
				<ul class="hk-promo-list">
					<?php foreach ( $points as $point ) : ?>
						<li><?php echo wp_kses( $check, Hupiko_Settings::svg_allowed_html() ); ?><span><?php echo esc_html( $point ); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<div class="hk-promo-actions">
					<a class="hk-btn hk-btn--primary" href="<?php echo esc_url( self::link( self::SITE_URL, '/woocommerce-entegrasyonu/', 'sms-tab', 'musteri-sms' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Explore Hupiko SMS', 'hupiko' ); ?></a>
					<a class="hk-promo-link" href="<?php echo esc_url( self::link( self::APP_URL, '/', 'sms-tab' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Create a free account', 'hupiko' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

	public static function render_profit_strip() {
		?>
		<div class="hk-promo hk-promo--strip">
			<span class="hk-promo-icon"><?php echo wp_kses( self::icon( '<path d="M16 7h6v6"/><path d="m22 7-8.5 8.5-5-5L2 17"/>' ), Hupiko_Settings::svg_allowed_html() ); ?></span>
			<div class="hk-promo-body">
				<strong class="hk-promo-title"><?php esc_html_e( 'Order operations and profit tracking are free on Hupiko', 'hupiko' ); ?></strong>
				<span class="hk-promo-text"><?php esc_html_e( 'Pack your website, Trendyol and Hepsiburada orders from one panel, print labels in bulk and hand them to the carrier; see your net profit after commission, shipping and product cost.', 'hupiko' ); ?></span>
			</div>
			<div class="hk-promo-actions">
				<a class="hk-promo-link" href="<?php echo esc_url( self::link( self::SITE_URL, '/ozellikler/kar-takibi/', 'profit-strip' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'How it works', 'hupiko' ); ?></a>
				<a class="hk-btn hk-btn--primary" href="<?php echo esc_url( self::link( self::APP_URL, '/', 'profit-strip' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Start free', 'hupiko' ); ?></a>
			</div>
		</div>
		<?php
	}
}
