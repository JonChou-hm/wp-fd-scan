<?php
/**
 * Plugin Name: Nibbly Cookie Consent
 * Description: Lightweight cookie consent bar with Google Consent Mode v2, Meta Pixel consent and WP Consent API support. No external requests, works with page caching.
 * Version: 1.2.0
 * Author: Jakub Kašpárek
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nibbly-cookie-consent
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LEANCC_VERSION', '1.2.0' );
define( 'LEANCC_COOKIE', 'leancc' );

// Tells the WP Consent API (and plugins relying on it, e.g. Site Kit) that a consent tool is present.
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

function leancc_defaults() {
	$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
	return array(
		'title'          => __( 'We use cookies', 'nibbly-cookie-consent' ),
		'text'           => __( 'We always use the cookies necessary for the site to work. With your consent we also use analytics and marketing cookies (Google, Meta) to improve the site and show relevant ads.', 'nibbly-cookie-consent' ),
		'policy_page'    => $privacy && 'publish' === get_post_status( $privacy ) ? $privacy : 0,
		'policy_label'   => __( 'Privacy policy', 'nibbly-cookie-consent' ),
		'accept'         => __( 'Accept all', 'nibbly-cookie-consent' ),
		'reject'         => __( 'Reject', 'nibbly-cookie-consent' ),
		'settings'       => __( 'Settings', 'nibbly-cookie-consent' ),
		'save'           => __( 'Save my choice', 'nibbly-cookie-consent' ),
		'necessary_desc' => __( 'Cart, login and security. Always on.', 'nibbly-cookie-consent' ),
		'analytics_desc' => __( 'Google Analytics – anonymous statistics on how the site is used.', 'nibbly-cookie-consent' ),
		'marketing_desc' => __( 'Meta Pixel, Google Ads – measuring campaigns and relevant ads.', 'nibbly-cookie-consent' ),
		'color'          => '#8a5a2b',
		'color_text'     => '#ffffff',
		'days'           => 180,
		'reopen'         => 1,
	);
}

function leancc_settings() {
	$saved = get_option( 'leancc_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), leancc_defaults() );
}

function leancc_sanitize( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$out = array();
	foreach ( array( 'title', 'policy_label', 'accept', 'reject', 'settings', 'save', 'necessary_desc', 'analytics_desc', 'marketing_desc' ) as $k ) {
		$out[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
	}
	$out['text']        = isset( $in['text'] ) ? wp_kses( $in['text'], array( 'a' => array( 'href' => array() ), 'strong' => array(), 'em' => array(), 'br' => array() ) ) : '';
	$out['policy_page'] = isset( $in['policy_page'] ) ? absint( $in['policy_page'] ) : 0;
	$out['color']       = sanitize_hex_color( $in['color'] ?? '' ) ?: '#8a5a2b';
	$out['color_text']  = sanitize_hex_color( $in['color_text'] ?? '' ) ?: '#ffffff';
	$out['days']        = min( 365, max( 1, absint( $in['days'] ?? 180 ) ) );
	$out['reopen']      = empty( $in['reopen'] ) ? 0 : 1;
	return $out;
}

/**
 * HEAD, as early as possible: Consent Mode v2 default. The stored choice is read
 * in the browser (never in PHP) so that cached pages stay identical for everyone.
 */
add_action( 'wp_head', 'leancc_head', -1000 );
function leancc_head() {
	$js = <<<'JS'
(function(w,d){var c=null,m=d.cookie.match(/(?:^|; )__NAME__=([^;]+)/);
try{c=m?JSON.parse(decodeURIComponent(m[1])):null}catch(e){}
w.leanccConsent=c;w.dataLayer=w.dataLayer||[];w.gtag=w.gtag||function(){w.dataLayer.push(arguments)};
var g=function(k){return c&&c[k]?'granted':'denied'};
w.gtag('consent','default',{ad_storage:g('marketing'),ad_user_data:g('marketing'),ad_personalization:g('marketing'),analytics_storage:g('analytics'),personalization_storage:g('marketing'),functionality_storage:'granted',security_storage:'granted',wait_for_update:500});
w.wp_consent_type='optin';try{d.dispatchEvent(new CustomEvent('wp_consent_type_defined'))}catch(e){}
})(window,document);
JS;
	wp_print_inline_script_tag( str_replace( '__NAME__', LEANCC_COOKIE, $js ), array( 'id' => 'leancc-default' ) );
}

add_action( 'wp_footer', 'leancc_render', 5 );
function leancc_render() {
	$s      = leancc_settings();
	$policy = $s['policy_page'] ? get_permalink( $s['policy_page'] ) : '';
	$css = <<<'CSS'
.leancc,.leancc *{box-sizing:border-box}
.leancc,.leancc-fab{--lc:__COLOR__;--lct:__TEXT__;--lcbg:#fff;--lcfg:#1a1a1a;--lcline:#ddd}
.leancc{position:fixed;left:16px;right:16px;bottom:16px;z-index:999999;max-width:880px;max-height:calc(100vh - 32px);overflow:auto;margin:0 auto;padding:22px 24px;background:var(--lcbg);color:var(--lcfg);border:1px solid var(--lcline);border-radius:14px;box-shadow:0 8px 40px rgba(0,0,0,.2);font-size:14px;line-height:1.55;text-align:left}
.leancc[hidden],.leancc-fab[hidden],.leancc [hidden]{display:none!important}
.leancc__title{margin:0 0 6px;font-size:17px;font-weight:700;color:var(--lcfg)}
.leancc__text{margin:0 0 16px;color:var(--lcfg)}
.leancc__text a{color:inherit;text-decoration:underline}
.leancc__cats{margin:0 0 16px;padding-top:12px;border-top:1px solid var(--lcline)}
.leancc__cat{display:flex;gap:10px;align-items:flex-start;margin:0;padding:7px 0;font-weight:400;cursor:pointer}
.leancc__cat input{flex:none;width:18px;height:18px;margin:2px 0 0;accent-color:var(--lc)}
.leancc__cat b{display:block;font-weight:700}
.leancc__actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.leancc__btn{min-height:44px;margin:0;padding:10px 22px;border:2px solid var(--lc);border-radius:8px;background:var(--lc);color:var(--lct);font:inherit;font-weight:700;line-height:1.2;letter-spacing:0;text-transform:none;cursor:pointer;box-shadow:none}
.leancc__btn:hover,.leancc__btn:focus-visible{opacity:.85}
.leancc__btn:focus-visible,.leancc-fab:focus-visible{outline:2px solid var(--lc);outline-offset:2px}
.leancc__btn--ghost{background:var(--lcbg);color:var(--lcfg)}
.leancc__btn--link{min-height:44px;padding:10px 6px;border-color:transparent;background:none;color:var(--lcfg);font-weight:400;text-decoration:underline}
.leancc-fab{position:fixed;left:12px;bottom:12px;z-index:999998;display:flex;align-items:center;justify-content:center;width:44px;height:44px;margin:0;padding:0;border:1px solid var(--lcline);border-radius:50%;background:var(--lcbg);color:var(--lcfg);box-shadow:0 4px 16px rgba(0,0,0,.15);cursor:pointer}
.leancc-fab svg{width:22px;height:22px}
@media(max-width:600px){.leancc{left:8px;right:8px;bottom:8px;max-height:calc(100vh - 16px);padding:18px 16px}.leancc__actions{flex-direction:column;align-items:stretch}.leancc__btn{width:100%}}
@media print{.leancc,.leancc-fab{display:none!important}}
CSS;
	wp_register_style( 'leancc', false, array(), LEANCC_VERSION );
	wp_add_inline_style( 'leancc', strtr( $css, array( '__COLOR__' => sanitize_hex_color( $s['color'] ), '__TEXT__' => sanitize_hex_color( $s['color_text'] ) ) ) );
	wp_print_styles( 'leancc' );
	?>
<div id="leancc" class="leancc" role="dialog" aria-labelledby="leancc-title" hidden>
	<?php if ( '' !== $s['title'] ) : ?>
	<p id="leancc-title" class="leancc__title"><?php echo esc_html( $s['title'] ); ?></p>
	<?php endif; ?>
	<p class="leancc__text"><?php echo wp_kses_post( $s['text'] ); ?>
		<?php if ( $policy && '' !== $s['policy_label'] ) : ?>
		<a href="<?php echo esc_url( $policy ); ?>"><?php echo esc_html( $s['policy_label'] ); ?></a>
		<?php endif; ?>
	</p>
	<div class="leancc__cats" id="leancc-cats" hidden>
		<label class="leancc__cat"><input type="checkbox" checked disabled><span><b><?php esc_html_e( 'Necessary', 'nibbly-cookie-consent' ); ?></b><?php echo esc_html( $s['necessary_desc'] ); ?></span></label>
		<label class="leancc__cat"><input type="checkbox" id="leancc-analytics"><span><b><?php esc_html_e( 'Analytics', 'nibbly-cookie-consent' ); ?></b><?php echo esc_html( $s['analytics_desc'] ); ?></span></label>
		<label class="leancc__cat"><input type="checkbox" id="leancc-marketing"><span><b><?php esc_html_e( 'Marketing', 'nibbly-cookie-consent' ); ?></b><?php echo esc_html( $s['marketing_desc'] ); ?></span></label>
	</div>
	<div class="leancc__actions">
		<button type="button" class="leancc__btn" id="leancc-accept"><?php echo esc_html( $s['accept'] ); ?></button>
		<button type="button" class="leancc__btn leancc__btn--ghost" id="leancc-reject"><?php echo esc_html( $s['reject'] ); ?></button>
		<button type="button" class="leancc__btn leancc__btn--ghost" id="leancc-save" hidden><?php echo esc_html( $s['save'] ); ?></button>
		<button type="button" class="leancc__btn leancc__btn--link" id="leancc-settings" aria-expanded="false" aria-controls="leancc-cats"><?php echo esc_html( $s['settings'] ); ?></button>
	</div>
</div>
	<?php if ( $s['reopen'] ) : ?>
<?php // Icon: Lucide "cookie" (ISC License). ?>
<button type="button" id="leancc-fab" class="leancc-fab" data-leancc-open aria-label="<?php esc_attr_e( 'Cookie settings', 'nibbly-cookie-consent' ); ?>" hidden><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17h.01m.486-15c.324-.016.558.292.529.615a4 4 0 0 0 4.235 4.368a.713.713 0 0 1 .758.757a4 4 0 0 0 4.366 4.237c.323-.03.63.204.614.527a10 10 0 0 1-2.915 6.566A1 1 0 1 1 4.93 4.918A10 10 0 0 1 11.496 2M12 12h.01M16 16h.01M16 3h.01M21 4h.01M21 8h.01M7 14h.01M9 8h.01"/></svg></button>
	<?php endif; ?>
	<?php
	$js = <<<'JS'
(function(w,d){
	var NAME='__NAME__',DAYS=__DAYS__,
		$=function(id){return d.getElementById(id)},
		bar=$('leancc'),fab=$('leancc-fab'),cats=$('leancc-cats'),
		A=$('leancc-analytics'),M=$('leancc-marketing'),saveBtn=$('leancc-save'),setBtn=$('leancc-settings');
	function read(){var m=d.cookie.match(new RegExp('(?:^|; )'+NAME+'=([^;]+)'));try{return m?JSON.parse(decodeURIComponent(m[1])):null}catch(e){return null}}
	function write(v){d.cookie=NAME+'='+encodeURIComponent(JSON.stringify(v))+';max-age='+DAYS*86400+';path=/;SameSite=Lax'+(location.protocol==='https:'?';Secure':'')}
	// Withdrawn consent: remove the cookies the trackers have already stored.
	function wipe(re){
		var parts=location.hostname.split('.'),domains=[''];
		for(var i=0;i<parts.length-1;i++){domains.push(';domain=.'+parts.slice(i).join('.'))}
		d.cookie.split('; ').forEach(function(p){var n=p.split('=')[0];if(re.test(n)){domains.forEach(function(x){d.cookie=n+'=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/'+x})}});
	}
	function unblock(v){
		[].slice.call(d.querySelectorAll('script[type="text/plain"][data-consent]')).forEach(function(o){
			if(!v[o.getAttribute('data-consent')]){return}
			var n=d.createElement('script');
			[].slice.call(o.attributes).forEach(function(a){if(a.name!=='type'&&a.name!=='data-consent'){n.setAttribute(a.name,a.value)}});
			n.text=o.text;o.parentNode.replaceChild(n,o);
		});
	}
	function apply(v){
		var s=function(b){return b?'granted':'denied'},wp=function(b){return b?'allow':'deny'};
		w.leanccConsent=v;
		w.gtag('consent','update',{ad_storage:s(v.marketing),ad_user_data:s(v.marketing),ad_personalization:s(v.marketing),analytics_storage:s(v.analytics),personalization_storage:s(v.marketing)});
		if(typeof w.fbq==='function'){w.fbq('consent',v.marketing?'grant':'revoke')}
		if(typeof w.wp_set_consent==='function'){
			w.wp_set_consent('functional','allow');w.wp_set_consent('preferences','allow');
			w.wp_set_consent('statistics-anonymous',wp(v.analytics));w.wp_set_consent('statistics',wp(v.analytics));w.wp_set_consent('marketing',wp(v.marketing));
		}
		w.dataLayer.push({event:'leancc_consent_update',leancc_analytics:!!v.analytics,leancc_marketing:!!v.marketing});
		try{d.dispatchEvent(new CustomEvent('leancc:consent',{detail:v}))}catch(e){}
		unblock(v);
	}
	function panel(on){cats.hidden=!on;saveBtn.hidden=!on;setBtn.setAttribute('aria-expanded',on?'true':'false')}
	function open(withPanel){var c=read()||{};A.checked=!!c.analytics;M.checked=!!c.marketing;panel(withPanel);bar.hidden=false;if(fab){fab.hidden=true}}
	function save(a,m){
		var old=read()||{},v={analytics:!!a,marketing:!!m,ts:Date.now()};
		write(v);
		if(old.analytics&&!v.analytics){wipe(/^(_ga|_gid|_gat)/)}
		if(old.marketing&&!v.marketing){wipe(/^(_fbp|_fbc|_gcl_)/)}
		apply(v);bar.hidden=true;if(fab){fab.hidden=false}
	}
	$('leancc-accept').onclick=function(){save(1,1)};
	$('leancc-reject').onclick=function(){save(0,0)};
	saveBtn.onclick=function(){save(A.checked,M.checked)};
	setBtn.onclick=function(){panel(cats.hidden)};
	d.addEventListener('click',function(e){
		var t=e.target.closest?e.target.closest('[data-leancc-open],.leancc-open,a[href$="#cookie-settings"]'):null;
		if(t){e.preventDefault();open(true)}
	});
	var cur=read();
	// Sent again on every page load: other plugins (e.g. Site Kit) print their own "denied" default later in the page.
	if(cur){apply(cur);if(fab){fab.hidden=false}}
	if(!cur||/[?&]leancc_preview/.test(location.search)){open(false)}
})(window,document);
JS;
	wp_print_inline_script_tag( strtr( $js, array( '__NAME__' => LEANCC_COOKIE, '__DAYS__' => (int) $s['days'] ) ), array( 'id' => 'leancc-js' ) );
}

add_action( 'admin_menu', function () {
	add_options_page( __( 'Cookie consent', 'nibbly-cookie-consent' ), __( 'Cookie consent', 'nibbly-cookie-consent' ), 'manage_options', 'nibbly-cookie-consent', 'leancc_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'leancc', 'leancc_settings', array( 'sanitize_callback' => 'leancc_sanitize' ) );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=nibbly-cookie-consent' ) ) . '">' . esc_html__( 'Settings', 'nibbly-cookie-consent' ) . '</a>' );
	return $links;
} );

function leancc_field( $key, $label, $s, $type = 'text', $help = '' ) {
	$id = 'leancc_' . $key;
	echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( 'textarea' === $type ) {
		echo '<textarea class="large-text" rows="4" id="' . esc_attr( $id ) . '" name="leancc_settings[' . esc_attr( $key ) . ']">' . esc_textarea( $s[ $key ] ) . '</textarea>';
	} else {
		echo '<input type="' . esc_attr( $type ) . '"' . ( 'text' === $type ? ' class="regular-text"' : '' ) . ( 'number' === $type ? ' class="small-text" min="1" max="365"' : '' ) . ' id="' . esc_attr( $id ) . '" name="leancc_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[ $key ] ) . '">';
	}
	if ( $help ) {
		echo '<p class="description">' . esc_html( $help ) . '</p>';
	}
	echo '</td></tr>';
}

function leancc_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = leancc_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Cookie consent', 'nibbly-cookie-consent' ); ?></h1>
		<p>
			<?php esc_html_e( 'The bar is shown to every visitor who has not chosen yet. Analytics and marketing tools stay off until the visitor agrees.', 'nibbly-cookie-consent' ); ?>
			<a href="<?php echo esc_url( home_url( '/?leancc_preview=1' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Show the bar on the site', 'nibbly-cookie-consent' ); ?></a>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'leancc' ); ?>
			<h2><?php esc_html_e( 'Texts', 'nibbly-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				leancc_field( 'title', __( 'Heading', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'text', __( 'Text', 'nibbly-cookie-consent' ), $s, 'textarea' );
				?>
				<tr><th scope="row"><label for="leancc_policy_page"><?php esc_html_e( 'Privacy policy page', 'nibbly-cookie-consent' ); ?></label></th><td>
					<?php
					wp_dropdown_pages( array(
						'name'              => 'leancc_settings[policy_page]',
						'id'                => 'leancc_policy_page',
						'selected'          => (int) $s['policy_page'],
						'show_option_none'  => esc_html__( '— no link —', 'nibbly-cookie-consent' ),
						'option_none_value' => 0,
					) );
					?>
					<p class="description"><?php esc_html_e( 'A link to this page is added after the text.', 'nibbly-cookie-consent' ); ?></p>
				</td></tr>
				<?php
				leancc_field( 'policy_label', __( 'Link text', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'accept', __( 'Button: accept', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'reject', __( 'Button: reject', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'settings', __( 'Button: settings', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'save', __( 'Button: save choice', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'necessary_desc', __( 'Necessary cookies', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'analytics_desc', __( 'Analytics cookies', 'nibbly-cookie-consent' ), $s );
				leancc_field( 'marketing_desc', __( 'Marketing cookies', 'nibbly-cookie-consent' ), $s );
				?>
			</table>
			<h2><?php esc_html_e( 'Appearance and behaviour', 'nibbly-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				leancc_field( 'color', __( 'Button colour', 'nibbly-cookie-consent' ), $s, 'color' );
				leancc_field( 'color_text', __( 'Button text colour', 'nibbly-cookie-consent' ), $s, 'color' );
				leancc_field( 'days', __( 'Ask again after (days)', 'nibbly-cookie-consent' ), $s, 'number', __( 'How long the visitor’s choice is remembered.', 'nibbly-cookie-consent' ) );
				?>
				<tr><th scope="row"><?php esc_html_e( 'Cookie button', 'nibbly-cookie-consent' ); ?></th><td>
					<input type="hidden" name="leancc_settings[reopen]" value="0">
					<label><input type="checkbox" name="leancc_settings[reopen]" value="1" <?php checked( $s['reopen'] ); ?>> <?php esc_html_e( 'Show a small round button in the bottom left corner so visitors can change their choice', 'nibbly-cookie-consent' ); ?></label>
					<p class="description"><?php esc_html_e( 'Any link pointing to #cookie-settings (e.g. in the footer menu) opens the settings as well.', 'nibbly-cookie-consent' ); ?></p>
				</td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<details>
			<summary><?php esc_html_e( 'For developers', 'nibbly-cookie-consent' ); ?></summary>
			<p><?php esc_html_e( 'Google Consent Mode v2 (gtag and Google Tag Manager), Meta Pixel and the WP Consent API are handled automatically. The current choice is in window.leanccConsent, every change fires the “leancc:consent” DOM event and the “leancc_consent_update” dataLayer event. Other scripts can be held back like this:', 'nibbly-cookie-consent' ); ?></p>
			<p><code>&lt;script type="text/plain" data-consent="marketing"&gt;…&lt;/script&gt;</code></p>
		</details>
	</div>
	<?php
}
