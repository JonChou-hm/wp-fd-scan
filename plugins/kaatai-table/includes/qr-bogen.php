<?php
/**
 * QR-BOGEN ZUM DRUCKEN: WooCommerce -> Tische -> „QR-Codes drucken" (1.0.0).
 *
 * Bis 0.10.1 gab es den Bogen nur ueber tools/qr-bogen.py - fuer Shops ausserhalb
 * unseres Servers unerreichbar. Die Codes entstehen im Browser des Betreibers
 * (qrcode-generator, MIT, assets/js/qrcode.js): keine Tisch-Adresse samt Token
 * geht an einen fremden Dienst.
 *
 * @package kaatai-table
 */

if (!defined('ABSPATH')) {
	exit;
}

/** Ist die aktuelle Admin-Seite der QR-Bogen? Die Seite kennt WordPress ($plugin_page), `qr` kommt mit Nonce. */
function kaatai_tisch_qr_bogen_aktiv() {
	global $plugin_page;
	return is_admin() && 'kaatai-tische' === $plugin_page && !empty(kaatai_tisch_admin_get()['qr']);
}

/** Link auf den Bogen, fuer die Einstellungsseite. */
function kaatai_tisch_qr_bogen_link() {
	return kaatai_tisch_get_adresse('kaatai_tische_reiter', array('qr' => '1'), admin_url('admin.php?page=kaatai-tische'));
}

add_action('admin_enqueue_scripts', function () {
	if (!kaatai_tisch_qr_bogen_aktiv() || !current_user_can('manage_woocommerce')) {
		return;
	}
	wp_register_style('kaatai-table-qr-bogen', false, array(), KAATAI_TISCH_VERSION);
	wp_enqueue_style('kaatai-table-qr-bogen');
	wp_add_inline_style('kaatai-table-qr-bogen', '.kaatai-qr-bogen { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; max-width: 960px; }.kaatai-qr-karte { background: #fff; border: 1px solid #ccd0d4; border-radius: 12px; padding: 20px; text-align: center; break-inside: avoid; }.kaatai-qr-karte h3 { margin: 4px 0 12px; font-size: 26px; }.kaatai-qr-karte [data-kaatai-qr] { width: 200px; height: 200px; margin: 0 auto; }.kaatai-qr-karte [data-kaatai-qr] svg { width: 100%; height: 100%; }.kaatai-qr-karte .ort { color: #50575e; margin: 0; }.kaatai-qr-karte .tipp { font-weight: 600; margin: 12px 0 4px; }.kaatai-qr-karte code { font-size: 10px; word-break: break-all; }@media print {#adminmenumain, #wpadminbar, #wpfooter, .notice, .kaatai-qr-kopf { display: none !important; }#wpcontent, #wpbody-content { margin: 0 !important; padding: 0 !important; }.kaatai-qr-bogen { grid-template-columns: 1fr 1fr; max-width: none; }.kaatai-qr-karte { border-color: #000; }}');
	wp_enqueue_script('kaatai-table-qrcode', plugins_url('assets/js/qrcode.js', KAATAI_TISCH_DIR . '/kaatai-table.php'), array(), '1.4.4', true);
	wp_add_inline_script('kaatai-table-qrcode', "document.querySelectorAll('[data-kaatai-qr]').forEach(function (el) { var q = qrcode(0, 'M'); q.addData(el.getAttribute('data-kaatai-qr')); q.make(); el.innerHTML = q.createSvgTag({ cellSize: 6, margin: 0, scalable: true }); });");
});

/** Der Bogen: je Tisch eine Karte mit Nummer, QR-Code und Adresse. */
function kaatai_tisch_qr_bogen_html() {
	$d    = kaatai_tisch_daten();
	$name = get_bloginfo('name');
	?>
	<div class="wrap">
		<div class="kaatai-qr-kopf">
			<h1><?php esc_html_e('QR codes for your tables', 'kaatai-table'); ?></h1>
			<p><?php esc_html_e('Print this page and put each card on its table. A code stays valid as long as the table stays in the list.', 'kaatai-table'); ?></p>
			<p>
				<button type="button" class="button button-primary" onclick="window.print()"><?php esc_html_e('Print', 'kaatai-table'); ?></button>
				<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=kaatai-tische')); ?>"><?php esc_html_e('Back to settings', 'kaatai-table'); ?></a>
			</p>
		</div>
		<?php if (!$d['tische']) : ?>
			<p><?php esc_html_e('No tables yet. Enter your tables in the settings first.', 'kaatai-table'); ?></p>
		<?php else : ?>
		<div class="kaatai-qr-bogen">
			<?php foreach ($d['tische'] as $nr => $t) : ?>
				<div class="kaatai-qr-karte">
					<p class="ort"><?php echo esc_html($name); ?></p>
					<?php /* translators: %s: table number. */ ?>
					<h3><?php echo esc_html(sprintf(__('Table %s', 'kaatai-table'), $nr)); ?></h3>
					<div data-kaatai-qr="<?php echo esc_attr(kaatai_tisch_qr_adresse($nr)); ?>"></div>
					<p class="tipp"><?php esc_html_e('Scan to order', 'kaatai-table'); ?></p>
					<code><?php echo esc_html(kaatai_tisch_qr_adresse($nr)); ?></code>
				</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>
	<?php
}
