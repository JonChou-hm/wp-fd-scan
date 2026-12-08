<?php
/**
 * Notifications: a new job on the board / a job marked "cut" → e-mail, Telegram, webhook
 * (Discord, Slack, ntfy…) and, when the site has its own app push, the phone. Settings: Cut Board → Bildirimler.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

final class Plugkind_Cut_Board_Notifications {
	static function boot() {
		add_filter( 'cron_schedules', function ( $s ) { $s['pkcut_five_minutes'] = array( 'interval' => 300, 'display' => 'Her 5 dakika' ); return $s; } );
		add_action( 'init', function () { if ( ! wp_next_scheduled( 'pkcut_notify_tick' ) ) wp_schedule_event( time() + 60, 'pkcut_five_minutes', 'pkcut_notify_tick' ); } );
		add_action( 'pkcut_notify_tick', array( __CLASS__, 'check_new' ) );
		/* a new or changed order: check soon instead of waiting for the 5-minute round */
		add_action( 'woocommerce_order_status_changed', function () { if ( ! wp_next_scheduled( 'pkcut_notify_soon' ) ) wp_schedule_single_event( time() + 30, 'pkcut_notify_soon' ); } );
		add_action( 'pkcut_notify_soon', array( __CLASS__, 'check_new' ) );
		add_action( 'update_option_pkcut_kesim_kesildi', array( __CLASS__, 'cut' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 80 );
		add_action( 'admin_post_pkcut_notify_save', array( __CLASS__, 'save' ) );
	}

	static function o() {
		$d = array( 'new_on' => 1, 'cut_on' => 1, 'new_admin' => 1, 'cut_admin' => 1, 'app_new' => 0, 'app_cut' => 0, 'mail_new' => 0, 'mail_cut' => 0, 'mail_to' => '',
			'tg_new' => 0, 'tg_cut' => 0, 'tg_token' => '', 'tg_chat' => '', 'wh_new' => 0, 'wh_cut' => 0, 'wh_url' => '' );
		$s = get_option( 'pkcut_notify_opts', array() );
		return array_merge( $d, is_array( $s ) ? $s : array() );
	}

	/* ---------- data from the board ---------- */
	static function as_admin( $fn ) {
		$prev = get_current_user_id();
		if ( ! $prev || ! current_user_can( 'manage_options' ) ) { $a = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) ); if ( $a ) wp_set_current_user( (int) $a[0] ); }
		try { return $fn(); } finally { wp_set_current_user( $prev ); }
	}
	static function rows() {
		if ( ! function_exists( 'pkcut_kesim_satirlar' ) ) return array();
		$r = self::as_admin( function () { return pkcut_kesim_satirlar(); } );
		$out = array();
		foreach ( (array) $r as $k => $row ) { if ( ! is_array( $row ) ) continue; $key = (string) ( $row['key'] ?? $k ); $out[ $key ] = $row; }
		return $out;
	}
	static function line( $r ) {
		$name = ! empty( $r['ad'] ) ? $r['ad'] : ( ! empty( $r['pid'] ) ? get_the_title( (int) $r['pid'] ) : ( $r['urun'] ?? 'Ürün' ) );
		$name = html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES, 'UTF-8' );
		$adet = (int) ( $r['adet'] ?? 0 );
		$src = '';
		if ( ! empty( $r['kaynak'][0] ) ) $src = is_array( $r['kaynak'][0] ) ? (string) $r['kaynak'][0][0] : (string) $r['kaynak'][0];
		return trim( $name . ( $adet ? ' × ' . $adet : '' ) . ( $src ? ' · ' . wp_strip_all_tags( $src ) : '' ) );
	}

	/* ---------- new work on the board ---------- */
	static function check_new() {
		if ( get_transient( 'pkcut_notify_lock' ) ) return; set_transient( 'pkcut_notify_lock', 1, 60 );
		$rows = self::rows(); if ( ! $rows && ! function_exists( 'pkcut_kesim_satirlar' ) ) return;
		$done = get_option( 'pkcut_kesim_kesildi', array() ); $done = is_array( $done ) ? $done : array();
		$seen = get_option( 'pkcut_notify_seen', null );
		$keep = is_array( $seen ) ? $seen : array(); $new = array(); $t = time();
		foreach ( $rows as $key => $r ) {
			if ( is_array( $seen ) && ! isset( $seen[ $key ] ) && ! isset( $done[ $key ] ) ) $new[ $key ] = $r;
			$keep[ $key ] = $t; /* remembered 30 days, so un-ticking "kesildi" does not look like a new job */
		}
		foreach ( $keep as $k => $v ) if ( (int) $v < $t - 30 * DAY_IN_SECONDS ) unset( $keep[ $k ] );
		update_option( 'pkcut_notify_seen', $keep, false );
		if ( ! is_array( $seen ) || ! $new ) return; /* first run only learns what is already there */
		$o = self::o(); if ( ! $o['new_on'] ) return;
		$lines = array(); $tot = 0;
		foreach ( $new as $r ) { $lines[] = self::line( $r ); $tot += (int) ( $r['adet'] ?? 0 ); }
		$title = '✂️ Kesime yeni iş' . ( count( $new ) > 1 ? ' (' . count( $new ) . ')' : '' ) . ( $tot ? ' · ' . $tot . ' adet' : '' );
		$body = implode( "\n", array_slice( $lines, 0, 4 ) ) . ( count( $lines ) > 4 ? "\n+" . ( count( $lines ) - 4 ) . ' iş daha' : '' );
		self::send( 'new', $title, $body );
	}

	/* ---------- a job marked "kesildi" ---------- */
	static function cut( $old, $new ) {
		$o = self::o(); if ( ! $o['cut_on'] ) return;
		$old = is_array( $old ) ? $old : array(); $new = is_array( $new ) ? $new : array();
		$just = array_diff_key( $new, $old ); if ( ! $just ) return;
		$rows = self::rows(); $lines = array(); $who = '';
		foreach ( $just as $key => $info ) { $lines[] = isset( $rows[ $key ] ) ? self::line( $rows[ $key ] ) : $key; if ( ! empty( $info['u'] ) ) $who = $info['u']; }
		$title = '✅ Kesildi' . ( $who ? ' · ' . $who : '' );
		self::send( 'cut', $title, implode( "\n", $lines ) );
	}

	/* ---------- delivery: app push (sound) + optional e-mail ---------- */
	static function users( $kind ) {
		$o = self::o(); $ids = array();
		if ( $o[ $kind . '_admin' ] ) $ids = array_merge( $ids, get_users( array( 'role__in' => array( 'administrator' ), 'fields' => 'ID', 'number' => 20 ) ) );
		return array_unique( array_map( 'intval', $ids ) );
	}
	static function mails( $o, $kind ) {
		$to = array();
		foreach ( self::users( $kind ) as $uid ) { $u = get_userdata( $uid ); if ( $u && is_email( $u->user_email ) ) $to[] = $u->user_email; }
		$to = array_merge( $to, array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $o['mail_to'] ) ) ) );
		$to = array_values( array_unique( array_map( 'strtolower', $to ) ) );
		return $to ?: array( get_option( 'admin_email' ) );
	}
	static function send( $kind, $title, $body ) {
		$o = self::o(); $url = admin_url( 'admin.php?page=pkcut-kesim-panosu' );
		if ( $o[ 'app_' . $kind ] && function_exists( 'gdpush_queue' ) ) foreach ( self::users( $kind ) as $uid ) gdpush_queue( array( 'user_id' => $uid ), 'siparis', mb_substr( $title, 0, 110 ), mb_substr( $body, 0, 400 ), $url );
		if ( $o[ 'mail_' . $kind ] ) foreach ( self::mails( $o, $kind ) as $to ) wp_mail( $to, wp_strip_all_tags( $title ), '<p>' . nl2br( esc_html( $body ) ) . '</p><p><a href="' . esc_url( $url ) . '">Kesim Panosu\'nu aç</a></p>', array( 'Content-Type: text/html; charset=UTF-8' ) );
		if ( $o[ 'tg_' . $kind ] ) self::tg( $o, $title . "\n" . $body . "\n" . $url );
		if ( $o[ 'wh_' . $kind ] ) self::wh( $o, $title, $body, $url );
		$log = get_option( 'pkcut_notify_log', array() ); $log = is_array( $log ) ? $log : array();
		array_unshift( $log, array( 't' => time(), 'x' => $title . ' — ' . str_replace( "\n", ' | ', $body ) ) );
		update_option( 'pkcut_notify_log', array_slice( $log, 0, 15 ), false );
	}

	/* Telegram: a bot posts into the workshop group (sound on the phone, free) */
	static function tg( $o, $text ) {
		if ( ! $o['tg_token'] || $o['tg_chat'] === '' ) return new WP_Error( 'pkcut_notify', 'Telegram bot anahtarı veya grup kodu eksik.' );
		$r = wp_remote_post( 'https://api.telegram.org/bot' . rawurlencode( $o['tg_token'] ) . '/sendMessage', array( 'timeout' => 15, 'body' => array( 'chat_id' => $o['tg_chat'], 'text' => mb_substr( $text, 0, 3500 ), 'disable_web_page_preview' => 'true' ) ) );
		if ( is_wp_error( $r ) ) return $r;
		$j = json_decode( wp_remote_retrieve_body( $r ), true );
		return empty( $j['ok'] ) ? new WP_Error( 'pkcut_notify', 'Telegram: ' . ( $j['description'] ?? 'gönderilemedi' ) ) : true;
	}
	/* groups/chats the bot has seen, to fill the group code without typing it */
	static function tg_chats( $token ) {
		$r = wp_remote_get( 'https://api.telegram.org/bot' . rawurlencode( $token ) . '/getUpdates', array( 'timeout' => 15 ) );
		if ( is_wp_error( $r ) ) return $r;
		$j = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['ok'] ) ) return new WP_Error( 'pkcut_notify', 'Telegram: ' . ( $j['description'] ?? 'bağlanamadı' ) );
		$out = array();
		foreach ( (array) $j['result'] as $u ) foreach ( array( 'message', 'channel_post', 'my_chat_member', 'edited_message' ) as $k ) if ( ! empty( $u[ $k ]['chat']['id'] ) ) { $c = $u[ $k ]['chat']; $out[ (string) $c['id'] ] = $c['title'] ?? trim( ( $c['first_name'] ?? '' ) . ' ' . ( $c['last_name'] ?? '' ) ); }
		return $out;
	}
	/* Webhook: Discord, Slack, ntfy, Google Chat, Teams… (text in the common keys) */
	static function wh( $o, $title, $body, $url ) {
		$u = esc_url_raw( $o['wh_url'] ); if ( ! $u ) return new WP_Error( 'pkcut_notify', 'Webhook adresi eksik.' );
		$text = $title . "\n" . $body . "\n" . $url;
		if ( strpos( $u, 'ntfy' ) !== false ) $r = wp_safe_remote_post( $u, array( 'timeout' => 15, 'headers' => array( 'Title' => self::ascii( $title ), 'Click' => $url, 'Priority' => 'high' ), 'body' => $body ) );
		else $r = wp_safe_remote_post( $u, array( 'timeout' => 15, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'text' => $text, 'content' => mb_substr( $text, 0, 1900 ), 'title' => $title, 'message' => $body, 'url' => $url ) ) ) );
		if ( is_wp_error( $r ) ) return $r;
		$c = (int) wp_remote_retrieve_response_code( $r );
		return ( $c >= 200 && $c < 300 ) ? true : new WP_Error( 'pkcut_notify', 'Webhook cevabı: HTTP ' . $c );
	}
	static function ascii( $s ) { return trim( preg_replace( '/[^\x20-\x7E]/', '', strtr( $s, array( 'ı' => 'i', 'İ' => 'I', 'ş' => 's', 'Ş' => 'S', 'ğ' => 'g', 'Ğ' => 'G', 'ü' => 'u', 'Ü' => 'U', 'ö' => 'o', 'Ö' => 'O', 'ç' => 'c', 'Ç' => 'C' ) ) ) ); }

	/* ---------- settings ---------- */
	static function menu() {
		$parent = 'pkcut-kesim-panosu';
		global $admin_page_hooks;
		if ( empty( $admin_page_hooks[ $parent ] ) ) $parent = 'options-general.php';
		add_submenu_page( $parent, 'Kesim Bildirimleri', 'Bildirimler', 'manage_options', 'pkcut-bildirim', array( __CLASS__, 'page' ) );
	}
	static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'pkcut_notify' ) ) wp_die( esc_html__( 'Administrator permission required.', 'plugkind-cut-board' ) );
		$in = isset( $_POST['k'] ) && is_array( $_POST['k'] ) ? wp_unslash( $_POST['k'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		$n = array();
		foreach ( array( 'new_on', 'cut_on', 'new_admin', 'cut_admin', 'app_new', 'app_cut', 'mail_new', 'mail_cut', 'tg_new', 'tg_cut', 'wh_new', 'wh_cut' ) as $k ) $n[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		$old = self::o();
		$tok = trim( sanitize_text_field( $in['tg_token'] ?? '' ) );
		$n['tg_token'] = ( $tok === '' || strpos( $tok, '•' ) !== false ) ? $old['tg_token'] : $tok;
		if ( ! empty( $in['tg_del'] ) ) $n['tg_token'] = '';
		$n['tg_chat'] = preg_replace( '/[^0-9\-@A-Za-z_]/', '', (string) ( $in['tg_chat'] ?? '' ) );
		$n['wh_url'] = esc_url_raw( trim( (string) ( $in['wh_url'] ?? '' ) ) );
		$n['mail_to'] = implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) ( $in['mail_to'] ?? '' ) ) ) ) );
		update_option( 'pkcut_notify_opts', $n, false );
		$res = array();
		if ( ! empty( $_POST['tgfind'] ) && $n['tg_token'] ) {
			$c = self::tg_chats( $n['tg_token'] );
			if ( is_wp_error( $c ) ) $res[] = '✗ ' . $c->get_error_message();
			elseif ( ! $c ) $res[] = '✗ Bot henüz bir mesaj görmedi: botu gruba ekleyin, grupta bir mesaj yazın, sonra tekrar "Grubu bul"a basın.';
			else { if ( count( $c ) === 1 || ! $n['tg_chat'] ) { $keys = array_keys( $c ); $n['tg_chat'] = (string) end( $keys ); update_option( 'pkcut_notify_opts', $n, false ); } foreach ( $c as $id => $nm ) $res[] = 'Telegram: ' . $nm . ' → ' . $id; }
		}
		if ( ! empty( $_POST['test'] ) ) {
			$url = admin_url( 'admin.php?page=pkcut-kesim-panosu' ); $t = '✂️ Deneme bildirimi'; $b = 'Kesim bildirimleri çalışıyor.';
			if ( $n['app_new'] || $n['app_cut'] ) { if ( function_exists( 'gdpush_queue' ) ) { gdpush_queue( array( 'user_id' => get_current_user_id() ), 'siparis', $t, $b, $url ); $res[] = '✓ Uygulama: size gönderildi (1 dk içinde gelir)'; } else $res[] = '✗ Uygulama bildirim sistemi yok'; }
			if ( $n['mail_new'] || $n['mail_cut'] ) { $u = wp_get_current_user(); $res[] = wp_mail( $u->user_email, $t, $b ) ? '✓ E-posta: size (' . $u->user_email . ') gönderildi' : '✗ E-posta gönderilemedi'; }
			if ( $n['tg_new'] || $n['tg_cut'] ) { $r = self::tg( $n, $t . "\n" . $b ); $res[] = is_wp_error( $r ) ? '✗ ' . $r->get_error_message() : '✓ Telegram grubuna gönderildi'; }
			if ( $n['wh_new'] || $n['wh_cut'] ) { $r = self::wh( $n, $t, $b, $url ); $res[] = is_wp_error( $r ) ? '✗ ' . $r->get_error_message() : '✓ Webhook'; }
			if ( ! $res ) $res[] = 'Açık kanal yok.';
		}
		set_transient( 'pkcut_notify_res_' . get_current_user_id(), $res, 120 ); $m = 'saved';
		wp_safe_redirect( admin_url( 'admin.php?page=pkcut-bildirim&m=' . $m ) ); exit;
	}
	static function page() {
		if ( get_option( 'pkcut_notify_seen', false ) === false ) { delete_transient( 'pkcut_notify_lock' ); self::check_new(); }
		$seen = get_option( 'pkcut_notify_seen', array() );
		$o = self::o(); $m = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$h = '<div class="wrap"><p style="text-align:center;margin:18px 0 16px;"><a style="display:inline-block;background:#1f3d3a;color:#fff;font-size:16px;font-weight:700;padding:12px 28px;border-radius:26px;text-decoration:none;box-shadow:0 3px 10px rgba(0,0,0,.2)" href="' . esc_url( admin_url( 'admin.php?page=pkcut-kesim-panosu' ) ) . '">← Kesim Panosu</a></p><h1>Kesim Bildirimleri</h1><p class="description">Takip edilen kesim işi: ' . ( is_array( $seen ) ? count( $seen ) : 0 ) . '</p>';
		if ( ! function_exists( 'pkcut_kesim_satirlar' ) ) $h .= '<div class="notice notice-warning"><p>Kesim Panosu bulunamadı.</p></div>';
		if ( 'saved' === $m ) $h .= '<div class="notice notice-success"><p>Kaydedildi.</p></div>';
		$res = get_transient( 'pkcut_notify_res_' . get_current_user_id() ); delete_transient( 'pkcut_notify_res_' . get_current_user_id() );
		if ( $res ) $h .= '<div class="notice notice-info"><p>' . implode( '<br>', array_map( 'esc_html', $res ) ) . '</p></div>';
		$x = function ( $k, $l = '' ) use ( $o ) { return '<label style="margin-right:12px"><input type="checkbox" name="k[' . esc_attr( $k ) . ']" value="1"' . checked( ! empty( $o[ $k ] ), true, false ) . '>' . ( $l ? ' ' . esc_html( $l ) : '' ) . '</label>'; };
		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'pkcut_notify', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="pkcut_notify_save">';
		$h .= '<h2>Ne zaman, kime?</h2><table class="widefat striped" style="max-width:900px"><tbody>';
		$h .= '<tr><td style="width:300px">' . $x( 'new_on', '✂️ Kesime yeni iş düşünce' ) . '<br><small>Ürün ve adet yazar</small></td><td>' . $x( 'new_admin', 'Yöneticiler' ) . '</td></tr>';
		$h .= '<tr><td>' . $x( 'cut_on', '✅ Bir iş "kesildi" işaretlenince' ) . '<br><small>Kim kesti, hangi ürün</small></td><td>' . $x( 'cut_admin', 'Yöneticiler' ) . '</td></tr>';
		$h .= '</tbody></table>';
		$h .= '<h2>Hangi kanaldan?</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>Kanal</th><th style="width:80px">Yeni iş</th><th style="width:80px">Kesildi</th><th>Ayar</th></tr></thead><tbody>';
		if ( function_exists( 'gdpush_queue' ) ) $h .= '<tr><td><b>📱 Uygulama / telefon</b></td><td>' . $x( 'app_new' ) . '</td><td>' . $x( 'app_cut' ) . '</td><td><small>Sesli bildirim. Kişi uygulamada kendi hesabıyla giriş yapıp bildirim izni vermiş olmalı.</small></td></tr>';
		$h .= '<tr><td><b>✉️ E-posta</b></td><td>' . $x( 'mail_new' ) . '</td><td>' . $x( 'mail_cut' ) . '</td><td><small>Seçili kişilerin hesaplarındaki e-postaya gider. Ek adresler (virgülle):</small><br><input name="k[mail_to]" style="width:100%" value="' . esc_attr( $o['mail_to'] ) . '" placeholder="ornek@firma.com, atolye@firma.com"></td></tr>';
		$h .= '<tr><td><b>✈️ Telegram</b><br><small>Ücretsiz; atölye grubuna düşer</small></td><td>' . $x( 'tg_new' ) . '</td><td>' . $x( 'tg_cut' ) . '</td><td>';
		$h .= '<input type="password" name="k[tg_token]" style="width:100%" autocomplete="off" placeholder="Bot anahtarı (BotFather’dan)" value="' . ( $o['tg_token'] ? '••••••••' . esc_attr( substr( $o['tg_token'], -4 ) ) : '' ) . '">' . ( $o['tg_token'] ? ' <label><input type="checkbox" name="k[tg_del]" value="1"> anahtarı sil</label>' : '' );
		$h .= '<br><input name="k[tg_chat]" style="width:60%;margin-top:4px" placeholder="Grup kodu (örn. -1001234567890)" value="' . esc_attr( $o['tg_chat'] ) . '"> <button class="button" name="tgfind" value="1">Grubu bul</button>';
		$h .= '<details style="margin-top:6px"><summary>Nasıl kurulur? (2 dakika)</summary><ol style="margin:6px 0 0 18px"><li>Telegram’da @BotFather’a yazın, /newbot komutuyla bir bot açın ve verdiği bot anahtarını yukarı yapıştırın.</li><li>Atölye için bir Telegram grubu açın (ya da mevcut grubu kullanın) ve botu gruba ekleyin.</li><li>Grupta herhangi bir mesaj yazın, sonra burada “Grubu bul”a basın; grup kodu kendiliğinden dolar.</li><li>“Kaydet ve açık kanallara deneme gönder” ile kontrol edin.</li></ol></details></td></tr>';
		$h .= '<tr><td><b>🔗 Webhook</b><br><small>Discord, Slack, ntfy, Google Chat, Teams…</small></td><td>' . $x( 'wh_new' ) . '</td><td>' . $x( 'wh_cut' ) . '</td><td><input name="k[wh_url]" style="width:100%" value="' . esc_attr( $o['wh_url'] ) . '" placeholder="https://discord.com/api/webhooks/…  ·  https://ntfy.sh/atolye-kesim"><br><small>Uygulamanın verdiği “gelen webhook” adresini yapıştırın. ntfy: telefona ntfy uygulamasını kurup aynı konu adına abone olun.</small></td></tr>';
		$h .= '</tbody></table><p class="description">Yeni işler en geç 5 dakikada, sipariş durumu değişince ~30 saniyede kontrol edilir.</p><p>';
		$h .= get_submit_button( 'Kaydet', 'primary', 'submit', false ) . ' ' . get_submit_button( 'Kaydet ve açık kanallara deneme gönder', 'secondary', 'test', false );
		$h .= '</p></form>';
		$log = get_option( 'pkcut_notify_log', array() );
		$h .= '<h2 style="margin-top:28px">Son gönderilenler</h2>';
		if ( ! $log ) $h .= '<p class="description">Henüz bildirim gönderilmedi.</p>';
		else { $h .= '<ul>'; foreach ( $log as $l ) $h .= '<li><b>' . esc_html( wp_date( 'd.m H:i', $l['t'] ) ) . '</b> ' . esc_html( $l['x'] ) . '</li>'; $h .= '</ul>'; }
		$h .= '</div>';
		echo wp_kses( $h, pkcut_ui_allowed_html() );
	}
}
Plugkind_Cut_Board_Notifications::boot();
