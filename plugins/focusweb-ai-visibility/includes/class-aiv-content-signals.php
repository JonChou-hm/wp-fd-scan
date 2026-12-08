<?php
/**
 * Content Signals: appends a Content-Signal directive to robots.txt
 * declaring this site's preferences for search indexing, live AI-answer
 * use, and AI model training — see https://contentsignals.org/.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Content_Signals {

	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots_txt' ), 15, 2 );
	}

	/**
	 * Content Signals settings, with defaults: search=yes, ai-input=yes,
	 * ai-train=no (be indexed and cited, opt out of training).
	 *
	 * @return array{enabled:bool,search:string,ai_input:string,ai_train:string}
	 */
	public static function settings() {
		$settings = get_option( FOCUAIVI_Schema::OPTION, array() );
		return array(
			'enabled'  => ! isset( $settings['content_signal_enabled'] ) || ! empty( $settings['content_signal_enabled'] ),
			'search'   => isset( $settings['content_signal_search'] ) && 'no' === $settings['content_signal_search'] ? 'no' : 'yes',
			'ai_input' => isset( $settings['content_signal_ai_input'] ) && 'no' === $settings['content_signal_ai_input'] ? 'no' : 'yes',
			'ai_train' => isset( $settings['content_signal_ai_train'] ) && 'yes' === $settings['content_signal_ai_train'] ? 'yes' : 'no',
		);
	}

	/**
	 * The directive line as it would be written to robots.txt, for the
	 * settings-page preview and the actual filter output.
	 *
	 * @param array $settings From self::settings().
	 * @return string
	 */
	public static function directive_line( $settings ) {
		return sprintf(
			'Content-Signal: search=%s, ai-input=%s, ai-train=%s',
			$settings['search'],
			$settings['ai_input'],
			$settings['ai_train']
		);
	}

	/**
	 * Append the Content-Signal directive to the site's virtual robots.txt.
	 * Skipped when the site itself is marked non-public (Settings → Reading
	 * → discourage search engines) — that already blocks everyone via a
	 * blanket "Disallow: /", so a "search=yes" signal alongside it would be
	 * contradictory.
	 *
	 * @param string $output Current robots.txt content.
	 * @param bool   $public Whether the site is marked public.
	 * @return string
	 */
	public static function filter_robots_txt( $output, $public ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! $public || FOCUAIVI_Mode::is_monitor() ) {
			return $output;
		}

		return rtrim( $output ) . "\n\n" . self::directive_line( $settings ) . "\n";
	}
}
