<?php
/**
 * Production flow: the stages after cutting can be renamed, added, ordered and linked
 * ("must finish first"). A stage marked "required" blinks red on the board when its turn
 * has come and it is not done. The board keeps its scroll place after every click.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

final class Plugkind_Cut_Board_Flow {
	const PAGE = 'pkcut-akis';

	static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 85 );
		add_action( 'admin_post_pkcut_ui_akis_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	static function defaults() { return array( 'collect', 'grind', 'paint', 'pack' ); }

	static function menu() {
		add_submenu_page( 'pkcut-kesim-panosu', 'Üretim Akışı', 'Üretim Akışı', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/* board: lock/required styles, keep the scroll place, bold section titles; settings page: row tools */
	static function assets( $hook ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'pkcut-kesim-panosu' === $page ) {
   wp_enqueue_script( 'pkcut-flow', plugins_url( 'assets/flow.js', PKCUT_PLUGIN_FILE ), array(), PKCUT_VERSION, true );
   wp_add_inline_script( 'pkcut-flow', 'window.PlugkindCutBoardFlow = ' . wp_json_encode( array( 'canManage' => current_user_can( 'manage_options' ) ) ) . ';', 'before' );
		}
		if ( self::PAGE === $page ) {
   wp_enqueue_script( 'pkcut-flow-settings', plugins_url( 'assets/flow-settings.js', PKCUT_PLUGIN_FILE ), array(), PKCUT_VERSION, true );
		}
	}

	static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'pkcut_ui_akis' ) ) wp_die( esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ) );
		$in = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below
		$steps = array(); $keys = array(); $pack = null;
		foreach ( $in as $s ) {
			if ( ! is_array( $s ) ) continue;
			$l = trim( sanitize_text_field( $s['label'] ?? '' ) ); $k = sanitize_key( $s['key'] ?? '' );
			$default = in_array( $k, self::defaults(), true );
			if ( ( ! empty( $s['del'] ) && ! $default ) || ( '' === $l && ! $default ) ) continue;
			if ( ! $k ) $k = 's' . substr( md5( $l . microtime() ), 0, 6 );
			$row = array( 'key' => $k, 'label' => '' !== $l ? $l : ucfirst( $k ), 'on' => ! empty( $s['on'] ), 'needs' => array_values( array_map( 'sanitize_key', (array) ( $s['needs'] ?? array() ) ) ), 'req' => empty( $s['req'] ) ? 0 : 1 );
			if ( 'pack' === $k ) { $pack = $row; continue; }
			$steps[] = $row; $keys[] = $k;
		}
		if ( $pack ) { $steps[] = $pack; $keys[] = 'pack'; }
		foreach ( $steps as $i => $x ) $steps[ $i ]['needs'] = array_values( array_intersect( $x['needs'], array_diff( $keys, array( $x['key'] ) ) ) );
		if ( $steps ) {
			update_option( 'pkcut_cut_flow', $steps, false );
			$on = array(); foreach ( $steps as $x ) if ( $x['on'] ) $on[] = $x['key'];
			update_option( 'pkcut_cut_workflow_steps', $on, false );
		}
		do_action( 'pkcut_ui_akis_save' );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&ok=1' ) );
		exit;
	}

	static function row( $i, $x, $flow, $tpl = false ) {
		$k = $x['key']; $default = in_array( $k, self::defaults(), true );
		$h = '<tr data-k="' . esc_attr( $k ) . '"' . ( $tpl ? ' class="kup-tpl" hidden' : '' ) . '><td>' . ( 'pack' === $k ? '<small>son</small>' : '<button type="button" class="button-link kup-up">▲</button> <button type="button" class="button-link kup-dn">▼</button>' ) . '<input type="hidden" name="s[' . (int) $i . '][key]" value="' . esc_attr( $k ) . '"></td>';
		$h .= '<td><input type="checkbox" name="s[' . (int) $i . '][on]" value="1"' . checked( ! empty( $x['on'] ), true, false ) . '></td>';
		$h .= '<td><input name="s[' . (int) $i . '][label]" value="' . esc_attr( $x['label'] ) . '" placeholder="ör. Kaynak, Montaj, Kalite kontrol" style="width:100%"></td><td>';
		if ( $tpl ) $h .= '<small>Kaydedince seçilir</small>';
		else foreach ( $flow as $y ) if ( $y['key'] !== $k ) $h .= '<label style="display:inline-block;margin-right:8px"><input type="checkbox" name="s[' . (int) $i . '][needs][]" value="' . esc_attr( $y['key'] ) . '"' . checked( in_array( $y['key'], (array) ( $x['needs'] ?? array() ), true ), true, false ) . '> ' . esc_html( $y['label'] ) . '</label>';
		$h .= '</td><td><input type="checkbox" name="s[' . (int) $i . '][req]" value="1"' . checked( ! empty( $x['req'] ), true, false ) . '></td>';
		$h .= '<td>' . ( $default ? '' : '<label><input type="checkbox" name="s[' . (int) $i . '][del]" value="1"> sil</label>' ) . '</td></tr>';
		return $h;
	}

	static function page() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$flow = function_exists( 'pkcut_cut_flow' ) ? pkcut_cut_flow() : array();
		echo '<div class="wrap"><p style="text-align:center;margin:18px 0 16px"><a style="display:inline-block;background:#1f3d3a;color:#fff;font-size:16px;font-weight:700;padding:12px 28px;border-radius:26px;text-decoration:none" href="' . esc_url( admin_url( 'admin.php?page=pkcut-kesim-panosu' ) ) . '">← Kesim Panosu</a></p><h1>Üretim Akışı</h1>';
		if ( ! empty( $_GET['ok'] ) ) echo '<div class="notice notice-success"><p>Kaydedildi.</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<p class="description">Kesimden sonra işin geçeceği aşamalar. Aşamayı kapatırsanız kullanılmaz; sırayı oklarla değiştirin.</p><p class="description">“Önce bitmeli” seçerseniz o aşamalar bitmeden bu aşama işaretlenemez (yönetici sırayı atlayabilir). Tüm açık aşamalar bitmeden “Üretim tamamlandı” olmaz.</p><p class="description">Zorunlu aşamanın sırası gelip bitmediyse panoda kırmızı yanıp söner. Paket her zaman en sondadır.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pkcut_ui_akis' );
		echo '<input type="hidden" name="action" value="pkcut_ui_akis_save"><h2>Aşamalar</h2><table class="widefat kup-steps"><thead><tr><th style="width:60px">Sıra</th><th style="width:50px">Açık</th><th>Aşama adı</th><th>Önce bitmeli</th><th>Zorunlu</th>' . '<th></th></tr></thead><tbody>';
		$html = '';
		foreach ( $flow as $i => $x ) $html .= self::row( $i, $x, $flow );
		$html .= self::row( count( $flow ), array( 'key' => '', 'label' => '', 'on' => true ), $flow, true );
		echo wp_kses( $html, pkcut_ui_allowed_html() );
		echo '</tbody></table><p><button type="button" class="button kup-add-step">+ Yeni aşama</button> <small>Kaydettikten sonra “Önce bitmeli” bağlantısını kurabilirsiniz.</small></p>';
		submit_button( 'Kaydet' );
		echo '</form></div>';
	}
}
Plugkind_Cut_Board_Flow::boot();
