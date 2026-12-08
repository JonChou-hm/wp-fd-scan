<?php
/**
 * Plugin language: Automatic (follows the user's WordPress language), English or Turkish.
 * The screens are written in Turkish; in English mode a small script swaps the visible
 * texts using the dictionary in dil-en.php. Nothing is sent anywhere.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'pkcut_ui_dil_kod' ) ) {
	function pkcut_ui_dil_kod() {
		$d = (string) get_option( 'pkcut_ui_dil', '' );
		if ( 'tr' === $d || 'en' === $d ) {
			return $d;
		}
		$l = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		return 0 === strpos( (string) $l, 'tr' ) ? 'tr' : 'en';
	}

	add_filter( 'pkcut_ui_yardim_dil', 'pkcut_ui_dil_kod' );

	/* Settings: saved together with the production stage settings form. */
	add_action( 'admin_post_pkcut_cut_steps', function () {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['pkcut_ui_dil'] ) ) {
			return;
		}
		check_admin_referer( 'pkcut_cut_steps' );
		$v = sanitize_key( wp_unslash( $_POST['pkcut_ui_dil'] ) );
		update_option( 'pkcut_ui_dil', in_array( $v, array( 'en', 'tr' ), true ) ? $v : '', false );
	}, 1 );

	function pkcut_ui_dil_alani() {
		$d = (string) get_option( 'pkcut_ui_dil', '' );
		return '<p><label>Eklenti dili <select name="pkcut_ui_dil">'
			. '<option value=""' . selected( $d, '', false ) . '>Otomatik (site dili)</option>'
			. '<option value="en"' . selected( $d, 'en', false ) . '>English</option>'
			. '<option value="tr"' . selected( $d, 'tr', false ) . '>Türkçe</option>'
			. '</select></label></p>';
	}

	function pkcut_ui_dil_betik( $front ) {
		if ( 'en' !== pkcut_ui_dil_kod() ) {
			return;
		}
		$d = include __DIR__ . '/dil-en.php';
		if ( ! is_array( $d ) || ! $d ) {
			return;
		}
        wp_enqueue_script( 'plugkind-cut-language', plugins_url( 'assets/language.js', PKCUT_PLUGIN_FILE ), array(), PKCUT_VERSION, true );
        wp_add_inline_script( 'plugkind-cut-language', 'window.PlugkindCutBoardLanguage=' . wp_json_encode( array( 'dictionary' => $d, 'front' => $front ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

	add_action( 'admin_enqueue_scripts', function () {
		$p = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $p, array( 'pkcut-kesim-panosu', 'pkcut-akis', 'pkcut-bildirim' ), true ) ) {
			pkcut_ui_dil_betik( false );
		}
	}, 99 );

	add_action( 'wp_enqueue_scripts', function () {
		if ( function_exists( 'is_account_page' ) && is_account_page() && pkcut_kesim_yetkili() ) {
			pkcut_ui_dil_betik( true );
		}
	}, 99 );
}
