<?php
/**
 * Plugin Name:       3rkadir Cookie Consent Manager for Google Consent Mode
 * Description:       A lightweight cookie consent manager compatible with Google Consent Mode v2. Manages all consent signals for Google Analytics 4, Google Ads and Google Tag Manager.
 * Version:           1.3.5
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            3rkadir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       3rkadir-cookie-consent-for-google-consent-mode
 * Domain Path:       /languages
 *
 * @package R3_ConsentMode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'R3CM_VERSION', '1.3.2' );
define( 'R3CM_SUPPORT_EMAIL', '3rkadir@gmail.com' );
define( 'R3CM_FILE', __FILE__ );
define( 'R3CM_DIR', plugin_dir_path( __FILE__ ) );
define( 'R3CM_URL', plugin_dir_url( __FILE__ ) );
define( 'R3CM_OPTION', 'r3cm_options' );


/**
 * Varsayılan ayarlar.
 *
 * Metin alanları boş kaydedilirse buradaki (çevrilebilir) varsayılan kullanılır.
 * Renk alanları boşsa seçili temanın rengi kullanılır.
 *
 * @return array
 */
function r3cm_defaults() {
	return array(
		'enabled'       => '1',
		'footer_link'   => '1',
		'theme'         => 'dark',
		'expiry_days'   => '180',
		'banner_text'   => __( 'We use cookies to improve your experience and analyze site traffic.', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_accept' => __( 'Accept', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_reject' => __( 'Reject', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_prefs'  => __( 'Preferences', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_save'   => __( 'Save Selection', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'policy_text'   => __( 'Cookie Policy', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'policy_url'    => '',
		'bg_color'      => '',
		'text_color'    => '',
		'accent_color'  => '',
		'reject_color'  => '',
	);
}

/**
 * Boş bırakıldığında çevrilebilir varsayılana dönen metin alanları.
 *
 * @return array
 */
function r3cm_text_keys() {
	return array( 'banner_text', 'button_accept', 'button_reject', 'button_prefs', 'button_save', 'policy_text' );
}

/**
 * Hazır tema renkleri.
 *
 * @return array
 */
function r3cm_theme_presets() {
	return array(
		'dark'  => array(
			'bg_color'     => '#111111',
			'text_color'   => '#FFFFFF',
			'accent_color' => '#F26A1B',
			'reject_color' => '#4A4A4A',
		),
		'light' => array(
			'bg_color'     => '#FFFFFF',
			'text_color'   => '#1A1A1A',
			'accent_color' => '#F26A1B',
			'reject_color' => '#E4E4E4',
		),
	);
}

/**
 * Seçilebilir geçerlilik süreleri (gün).
 *
 * @return int[]
 */
function r3cm_expiry_choices() {
	return array( 30, 90, 180, 365 );
}

/**
 * Kaydedilmiş ayarları varsayılanlarla birleştirerek döndürür.
 *
 * @return array
 */
function r3cm_get_options() {
	$saved = get_option( R3CM_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$defaults = r3cm_defaults();
	$options  = wp_parse_args( $saved, $defaults );

	foreach ( r3cm_text_keys() as $key ) {
		if ( ! is_string( $options[ $key ] ) || '' === trim( $options[ $key ] ) ) {
			$options[ $key ] = $defaults[ $key ];
		}
	}

	$presets = r3cm_theme_presets();
	if ( ! is_string( $options['theme'] ) || ! isset( $presets[ $options['theme'] ] ) ) {
		$options['theme'] = $defaults['theme'];
	}

	$days                   = absint( $options['expiry_days'] );
	$options['expiry_days'] = in_array( $days, r3cm_expiry_choices(), true ) ? (string) $days : $defaults['expiry_days'];

	return $options;
}

/**
 * Geçerli bir hex renk döndürür; geçersiz ya da boşsa boş string (tema rengi kullanılır).
 *
 * @param array  $options Ayarlar.
 * @param string $key     Renk anahtarı.
 * @return string
 */
function r3cm_color( $options, $key ) {
	$color = ( isset( $options[ $key ] ) && is_string( $options[ $key ] ) ) ? sanitize_hex_color( $options[ $key ] ) : '';
	return $color ? $color : '';
}

/**
 * Eklenti bu istekte frontend'de çalışmalı mı?
 *
 * @return bool
 */
function r3cm_is_active() {
	if ( is_admin() || is_feed() || is_embed() || is_customize_preview() ) {
		return false;
	}
	$options = r3cm_get_options();
	$active  = ( '1' === (string) $options['enabled'] );

	/**
	 * Belirli sayfalarda eklentiyi kapatmak için filtre.
	 *
	 * @param bool $active Aktif mi.
	 */
	return (bool) apply_filters( 'r3cm_is_active', $active );
}

/**
 * <head> içine Consent Mode v2 varsayılanlarını yazar.
 * GA4 / Ads / GTM kodlarından ÖNCE çalışması için öncelik 1'dir.
 *
 * Kayıtlı tercih (r3cm_consent_prefs) geçerlilik süresi dolmadıysa
 * kategori bazında "update" olarak uygulanır:
 * - Analitik  => analytics_storage
 * - Pazarlama => ad_storage, ad_user_data, ad_personalization
 */
function r3cm_print_consent_default() {
	if ( ! r3cm_is_active() ) {
		return;
	}

	$options = r3cm_get_options();

	$script = <<<'JS'
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', {
	ad_storage: 'denied',
	analytics_storage: 'denied',
	ad_user_data: 'denied',
	ad_personalization: 'denied',
	wait_for_update: 500
});
try {
	var r3cmPrefs = JSON.parse( window.localStorage.getItem('r3cm_consent_prefs') || 'null' );
	if ( r3cmPrefs && 'number' === typeof r3cmPrefs.t && ( Date.now() - r3cmPrefs.t ) < __R3CM_DAYS__ * 86400000 ) {
		var r3cmAnalytics = r3cmPrefs.a ? 'granted' : 'denied';
		var r3cmMarketing = r3cmPrefs.m ? 'granted' : 'denied';
		gtag('consent', 'update', {
			ad_storage: r3cmMarketing,
			analytics_storage: r3cmAnalytics,
			ad_user_data: r3cmMarketing,
			ad_personalization: r3cmMarketing
		});
	}
} catch ( e ) {}
JS;

	$script = str_replace( '__R3CM_DAYS__', (string) absint( $options['expiry_days'] ), $script );

	wp_print_inline_script_tag( $script, array( 'id' => 'r3cm-consent-default' ) );
}
add_action( 'wp_head', 'r3cm_print_consent_default', 1 );

/**
 * CSS ve JS dosyalarını yalnızca frontend'de yükler.
 */
function r3cm_enqueue_assets() {
	if ( ! r3cm_is_active() ) {
		return;
	}

	$options = r3cm_get_options();

	wp_enqueue_style(
		'r3cm',
		R3CM_URL . 'assets/css/style.css',
		array(),
		R3CM_VERSION
	);

	// Yalnızca yöneticinin özel olarak seçtiği renkler temanın üzerine yazılır.
	$vars = array(
		'bg_color'     => '--r3cm-bg',
		'text_color'   => '--r3cm-text',
		'accent_color' => '--r3cm-accent',
		'reject_color' => '--r3cm-reject',
	);
	$css  = '';
	foreach ( $vars as $key => $var ) {
		$color = r3cm_color( $options, $key );
		if ( '' !== $color ) {
			$css .= $var . ':' . $color . ';';
		}
	}
	if ( '' !== $css ) {
		wp_add_inline_style( 'r3cm', '.r3cm-root{' . $css . '}' );
	}

	wp_enqueue_script(
		'r3cm',
		R3CM_URL . 'assets/js/consent.js',
		array(),
		R3CM_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'r3cm_enqueue_assets' );

/**
 * Tercih penceresi (kategoriler) HTML çıktısı.
 *
 * @param array  $options Ayarlar.
 * @param string $policy  Çerez politikası URL'si.
 */
function r3cm_render_modal( $options, $policy ) {
	$categories = array(
		'necessary' => array(
			'title'  => __( 'Necessary Cookies', '3rkadir-cookie-consent-for-google-consent-mode' ),
			'desc'   => __( 'Required for the site to work. Always active and cannot be disabled.', '3rkadir-cookie-consent-for-google-consent-mode' ),
			'locked' => true,
		),
		'analytics' => array(
			'title'  => __( 'Analytics Cookies', '3rkadir-cookie-consent-for-google-consent-mode' ),
			'desc'   => __( 'Help us measure and improve how you use the site.', '3rkadir-cookie-consent-for-google-consent-mode' ),
			'locked' => false,
		),
		'marketing' => array(
			'title'  => __( 'Marketing Cookies', '3rkadir-cookie-consent-for-google-consent-mode' ),
			'desc'   => __( 'Used to show you relevant ads and to measure ad performance.', '3rkadir-cookie-consent-for-google-consent-mode' ),
			'locked' => false,
		),
	);
	?>
	<div id="r3cm-modal" class="r3cm-modal" role="dialog" aria-modal="true" aria-labelledby="r3cm-modal-title" hidden>
		<div class="r3cm-modal__overlay" data-r3cm-close></div>
		<div class="r3cm-modal__box" tabindex="-1">
			<button type="button" class="r3cm-modal__close" data-r3cm-close aria-label="<?php echo esc_attr__( 'Close', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>">&times;</button>
			<h2 id="r3cm-modal-title" class="r3cm-modal__title"><?php esc_html_e( 'Cookie Preferences', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h2>
			<p class="r3cm-modal__intro">
				<?php esc_html_e( 'You can choose your cookie preferences by category.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>
				<?php if ( '' !== $policy ) : ?>
					<a class="r3cm__link" href="<?php echo esc_url( $policy ); ?>"><?php echo esc_html( $options['policy_text'] ); ?></a>
				<?php endif; ?>
			</p>
			<ul class="r3cm-cats">
				<?php foreach ( $categories as $slug => $category ) : ?>
					<li class="r3cm-cat">
						<div class="r3cm-cat__head">
							<label class="r3cm-cat__label" for="r3cm-cat-<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $category['title'] ); ?></label>
							<?php if ( $category['locked'] ) : ?>
								<span class="r3cm-cat__always"><?php esc_html_e( 'Always active', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></span>
							<?php endif; ?>
							<span class="r3cm-switch">
								<input type="checkbox" id="r3cm-cat-<?php echo esc_attr( $slug ); ?>" <?php checked( $category['locked'] ); ?> <?php disabled( $category['locked'] ); ?> />
								<span class="r3cm-switch__track" aria-hidden="true"></span>
							</span>
						</div>
						<p class="r3cm-cat__desc"><?php echo esc_html( $category['desc'] ); ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="r3cm-modal__actions">
				<button type="button" class="r3cm__btn r3cm__btn--reject" data-r3cm-action="denied"><?php echo esc_html( $options['button_reject'] ); ?></button>
				<button type="button" class="r3cm__btn r3cm__btn--prefs" data-r3cm-action="save"><?php echo esc_html( $options['button_save'] ); ?></button>
				<button type="button" class="r3cm__btn r3cm__btn--accept" data-r3cm-action="accepted"><?php echo esc_html( $options['button_accept'] ); ?></button>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Banner HTML çıktısı (başlangıçta gizli, JS gösterir).
 * Aynı kök elemanın içinde tercih penceresi ve footer bağlantısı da yer alır.
 */
function r3cm_render_banner() {
	if ( ! r3cm_is_active() ) {
		return;
	}

	$options = r3cm_get_options();
	$policy  = $options['policy_url'];

	if ( '' === $policy && function_exists( 'get_privacy_policy_url' ) ) {
		$policy = get_privacy_policy_url();
	}
	?>
	<div id="r3cm-root" class="r3cm-root r3cm-theme-<?php echo esc_attr( $options['theme'] ); ?>" data-days="<?php echo esc_attr( $options['expiry_days'] ); ?>">
		<div id="r3cm-banner" class="r3cm" role="dialog" aria-live="polite" aria-label="<?php echo esc_attr__( 'Cookie preferences', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>" hidden>
			<button type="button" class="r3cm__dismiss" data-r3cm-action="dismiss" aria-label="<?php echo esc_attr__( 'Close', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>">&times;</button>
			<div class="r3cm__inner">
				<p class="r3cm__text">
					<?php echo esc_html( $options['banner_text'] ); ?>
					<?php if ( '' !== $policy ) : ?>
						<a class="r3cm__link" href="<?php echo esc_url( $policy ); ?>"><?php echo esc_html( $options['policy_text'] ); ?></a>
					<?php endif; ?>
				</p>
				<div class="r3cm__actions">
					<button type="button" class="r3cm__btn r3cm__btn--prefs" data-r3cm-action="prefs"><?php echo esc_html( $options['button_prefs'] ); ?></button>
					<button type="button" class="r3cm__btn r3cm__btn--reject" data-r3cm-action="denied"><?php echo esc_html( $options['button_reject'] ); ?></button>
					<button type="button" class="r3cm__btn r3cm__btn--accept" data-r3cm-action="accepted"><?php echo esc_html( $options['button_accept'] ); ?></button>
				</div>
			</div>
		</div>

		<?php r3cm_render_modal( $options, $policy ); ?>

		<?php if ( '1' === (string) $options['footer_link'] ) : ?>
			<div class="r3cm-footer">
				<a href="#" data-r3cm-open><?php esc_html_e( 'Cookie Preferences', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
add_action( 'wp_footer', 'r3cm_render_banner' );

/**
 * Aktivasyonda varsayılan ayarları kaydeder.
 */
function r3cm_activate() {
	if ( false === get_option( R3CM_OPTION, false ) ) {
		$options = r3cm_defaults();
		foreach ( r3cm_text_keys() as $key ) {
			$options[ $key ] = '';
		}
		add_option( R3CM_OPTION, $options );
	}
}
register_activation_hook( __FILE__, 'r3cm_activate' );

/* Eklenti silindiğinde ayarlar uninstall.php ile temizlenir. */

if ( is_admin() ) {
	require_once R3CM_DIR . 'admin/settings-page.php';
}
