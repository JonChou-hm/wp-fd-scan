<?php
/**
 * Storzen Module — Announcement Bar
 * Sitewide promotional bar with countdown, dismiss cookie, schedule, page targeting.
 * @package storzen
 * @since 1.1.5
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! class_exists( 'Storzen_Module_Announcement_Bar' ) ) {
class Storzen_Module_Announcement_Bar {
	const COOKIE = 'storzen_ann_dismissed';
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_body_open',       array( $this, 'render' ), 1 );
	}
	private function s( $key ) { return storzen_module_setting( 'announcement_bar', $key ); }
	private function should_show() {
		if ( isset( $_COOKIE[ self::COOKIE ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only boolean cookie presence check; value not used
			return false;
		}
		$now   = current_time( 'timestamp' );
		$start = (string) $this->s( 'start_date' );
		$end   = (string) $this->s( 'end_date' );
		if ( $start !== '' && false !== ( $ts = strtotime( $start ) ) && $now < $ts ) { return false; }
		if ( $end   !== '' && false !== ( $ts = strtotime( $end   ) ) && $now > $ts ) { return false; }
		$target = (string) ( $this->s( 'show_on' ) ?: 'all' );
		if ( 'all' === $target || ! function_exists( 'is_woocommerce' ) ) { return true; }
		switch ( $target ) {
			case 'shop':          return is_shop() || is_product_category() || is_product_tag();
			case 'product':       return is_product();
			case 'cart_checkout': return is_cart() || is_checkout();
		}
		return true;
	}
	public function enqueue() {
		if ( ! $this->should_show() ) { return; }
		wp_enqueue_style(  'storzen-ann-bar', STORZEN_ROOT_URL . 'assets/css/modules/announcement-bar.css', array(), STORZEN_VERSION );
		wp_enqueue_script( 'storzen-ann-bar', STORZEN_ROOT_URL . 'assets/js/modules/announcement-bar.js',  array(), STORZEN_VERSION, true );
		wp_localize_script( 'storzen-ann-bar', 'szAnnBar', array(
			'cookieName'    => self::COOKIE,
			'cookieDays'    => (int) ( $this->s( 'cookie_days' ) ?: 3 ),
			'endDate'       => (string) $this->s( 'countdown_end' ),
			'showCountdown' => (bool) $this->s( 'show_countdown' ),
		) );
	}
	public function render() {
		if ( ! $this->should_show() ) { return; }
		$msg  = wp_kses_post( (string) $this->s( 'message' ) );
		if ( '' === $msg ) { return; }
		$bg     = sanitize_hex_color( (string) ( $this->s( 'bg_color' )   ?: '#111827' ) );
		$tc     = sanitize_hex_color( (string) ( $this->s( 'text_color' ) ?: '#ffffff' ) );
		$sticky = (bool) $this->s( 'sticky' );
		$close  = (bool) $this->s( 'closeable' );
		$icon   = wp_strip_all_tags( (string) $this->s( 'icon' ) );
		$show_cd = (bool) $this->s( 'show_countdown' );
		$cd_end  = (string) $this->s( 'countdown_end' );
		printf(
			'<div class="sz-ann-bar sz-ann-bar--%s" id="sz-announcement-bar" role="banner" style="background-color:%s;color:%s;">',
			esc_attr( $sticky ? 'sticky' : 'static' ),
			esc_attr( $bg ), esc_attr( $tc )
		);
		echo '<div class="sz-ann-bar__inner">';
		if ( $close ) { echo '<span class="sz-ann-bar__spacer" aria-hidden="true"></span>'; }
		echo '<div class="sz-ann-bar__content">';
		if ( $icon !== '' ) { printf( '<span class="sz-ann-bar__icon" aria-hidden="true">%s</span>', esc_html( $icon ) ); }
		printf( '<span class="sz-ann-bar__message">%s</span>', wp_kses_post( $msg ) );
		if ( $show_cd && $cd_end !== '' ) {
			echo '<span class="sz-ann-bar__countdown" data-end="' . esc_attr( $cd_end ) . '" aria-live="polite">'
				. '<span class="sz-cd-days">0</span><span class="sz-cd-sep">d </span>'
				. '<span class="sz-cd-hours">00</span><span class="sz-cd-sep">:</span>'
				. '<span class="sz-cd-mins">00</span><span class="sz-cd-sep">:</span>'
				. '<span class="sz-cd-secs">00</span></span>';
		}
		echo '</div>';
		if ( $close ) {
			echo '<button type="button" class="sz-ann-bar__close" aria-label="'
				. esc_attr__( 'Close announcement bar', 'storzen' ) . '">&#x2715;</button>';
		}
		echo '</div></div>';
	}
}
}
