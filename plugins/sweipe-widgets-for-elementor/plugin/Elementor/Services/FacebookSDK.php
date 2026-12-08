<?php
/**
 * Facebook SDK Service
 *
 * Manages Facebook SDK loading for widgets.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Services;

/**
 * Class FacebookSDK
 *
 * Singleton service to manage Facebook SDK enqueueing.
 */
class FacebookSDK {

	/**
	 * Whether the SDK has been enqueued.
	 *
	 * @var bool
	 */
	private static bool $sdk_enqueued = false;

	/**
	 * Enqueue the Facebook SDK.
	 *
	 * Should be called from widget render() methods.
	 * The SDK will only be loaded once, even if multiple widgets call this.
	 *
	 * @return void
	 */
	public static function enqueue_sdk(): void {
		if ( self::$sdk_enqueued ) {
			return;
		}

		$app_id = self::get_app_id();
		if ( empty( $app_id ) ) {
			return; // SDK won't work without App ID.
		}

		add_action( 'wp_footer', array( __CLASS__, 'render_sdk_script' ), 99 );
		self::$sdk_enqueued = true;
	}

	/**
	 * Render the Facebook SDK script in the footer.
	 *
	 * @return void
	 */
	public static function render_sdk_script(): void {
		$app_id = self::get_app_id();
		$locale = self::get_locale();
		?>
		<div id="fb-root"></div>
		<script async defer crossorigin="anonymous"
				src="https://connect.facebook.net/<?php echo esc_attr( $locale ); ?>/sdk.js#xfbml=1&version=v18.0&appId=<?php echo esc_attr( $app_id ); ?>">
		</script>
		<?php
	}

	/**
	 * Get the Facebook App ID from settings.
	 *
	 * @return string
	 */
	public static function get_app_id(): string {
		$options = get_option( 'sweipe_social_integrations', array() );
		return $options['facebook_app_id'] ?? '';
	}

	/**
	 * Get the default Facebook Page URL from settings.
	 *
	 * @return string
	 */
	public static function get_default_page_url(): string {
		$options = get_option( 'sweipe_social_integrations', array() );
		return $options['facebook_page_url'] ?? '';
	}

	/**
	 * Get the locale for Facebook SDK.
	 *
	 * Maps WordPress locale to Facebook SDK locale format.
	 *
	 * @return string
	 */
	private static function get_locale(): string {
		$locale = get_locale();

		// Facebook SDK uses underscore format (en_US).
		$locale = str_replace( '-', '_', $locale );

		// Default to en_US if locale is not valid.
		if ( strlen( $locale ) < 2 ) {
			return 'en_US';
		}

		// If it's a two-letter locale, convert to full format.
		if ( strlen( $locale ) === 2 ) {
			$locale_map = array(
				'en' => 'en_US',
				'es' => 'es_ES',
				'fr' => 'fr_FR',
				'de' => 'de_DE',
				'it' => 'it_IT',
				'pt' => 'pt_BR',
				'nl' => 'nl_NL',
				'ru' => 'ru_RU',
				'ja' => 'ja_JP',
				'zh' => 'zh_CN',
				'ko' => 'ko_KR',
				'ar' => 'ar_AR',
				'tr' => 'tr_TR',
			);

			return $locale_map[ $locale ] ?? 'en_US';
		}

		return $locale;
	}

	/**
	 * Check if the Facebook SDK is properly configured.
	 *
	 * @return bool
	 */
	public static function is_configured(): bool {
		return ! empty( self::get_app_id() );
	}

	/**
	 * Reset the SDK enqueue state (useful for testing).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$sdk_enqueued = false;
	}
}
