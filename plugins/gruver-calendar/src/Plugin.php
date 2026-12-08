<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar;

use GruVer\Calendar\Admin\SettingsPage;
use GruVer\Calendar\Feeds\Fetcher;
use GruVer\Calendar\Feeds\Settings;
use GruVer\Calendar\Render\View;

/**
 * Hooks for shortcode, widget, block, settings, cron and privacy text.
 */
final class Plugin {

	/**
	 * Register all hooks.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'init' ) );
		add_action( 'widgets_init', array( self::class, 'widgets' ) );
		add_action( 'admin_init', array( self::class, 'privacy_policy' ) );
		add_action( 'admin_init', array( Cron::class, 'ensure_scheduled' ) );
		add_action( Cron::HOOK, array( Fetcher::class, 'refresh_all' ) );
		if ( is_admin() ) {
			SettingsPage::register();
		}
	}

	/**
	 * Style, shortcode and block.
	 */
	public static function init(): void {
		wp_register_style( View::STYLE, plugins_url( 'assets/gruver-calendar.css', GRUVER_CALENDAR_FILE ), array(), GRUVER_CALENDAR_VERSION );
		add_shortcode( Shortcode::TAG, array( Shortcode::class, 'render' ) );

		$block = register_block_type( dirname( GRUVER_CALENDAR_FILE ) . '/blocks/calendar' );
		if ( false !== $block ) {
			foreach ( $block->editor_script_handles as $handle ) {
				wp_set_script_translations( $handle, 'gruver-calendar' );
				wp_add_inline_script( $handle, 'window.gruverCalendar = ' . wp_json_encode( self::editor_data() ) . ';', 'before' );
			}
		}
	}

	/**
	 * Classic widget.
	 */
	public static function widgets(): void {
		register_widget( Widget::class );
	}

	/**
	 * Calendars for the block editor: keys and names, never the secret links.
	 *
	 * @return array{feeds: list<array{key: string, label: string}>, settingsUrl: string}
	 */
	private static function editor_data(): array {
		$feeds = array();
		foreach ( Settings::feeds() as $feed ) {
			$feeds[] = array(
				'key'   => $feed->key,
				'label' => $feed->label,
			);
		}

		return array(
			'feeds'       => $feeds,
			'settingsUrl' => SettingsPage::url(),
		);
	}

	/**
	 * Suggested text for the privacy policy of the site.
	 */
	public static function privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'GruVer Calendar', 'gruver-calendar' ),
			'<p>' . esc_html__( 'Our event calendar is provided by GruVer (app.gruver.de). Our web server fetches the calendar from GruVer at regular intervals and stores a copy. When you view the calendar, your browser only loads it from our website: no data about you is sent to GruVer and no cookies are set.', 'gruver-calendar' ) . '</p>'
		);
	}
}
