<?php
/**
 * SEO plugin integration (Rank Math, Yoast SEO).
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Writes focus keyword, meta description and (optionally) canonical URL into the active SEO plugin.
 *
 * Only ONE provider is written (SPEC §13). Missing plugins are not an error (SPEC §11, §12, §95).
 *
 * Post meta keys, taken from the plugins' public documentation and sources:
 *  - Yoast SEO: _yoast_wpseo_focuskw, _yoast_wpseo_metadesc, _yoast_wpseo_canonical
 *  - Rank Math: rank_math_focus_keyword, rank_math_description, rank_math_canonical_url
 */
final class Seo {

	public const PROVIDERS = array(
		'rank_math' => array(
			'label'     => 'Rank Math',
			'focus'     => 'rank_math_focus_keyword',
			'desc'      => 'rank_math_description',
			'canonical' => 'rank_math_canonical_url',
		),
		'yoast'     => array(
			'label'     => 'Yoast SEO',
			'focus'     => '_yoast_wpseo_focuskw',
			'desc'      => '_yoast_wpseo_metadesc',
			'canonical' => '_yoast_wpseo_canonical',
		),
	);

	/**
	 * Whether a provider's plugin is active on this site.
	 *
	 * @param string $provider rank_math|yoast.
	 * @return bool
	 */
	public static function is_active( string $provider ): bool {
		switch ( $provider ) {
			case 'rank_math':
				$active = defined( 'RANK_MATH_VERSION' ) || class_exists( '\RankMath\Helper' );
				break;
			case 'yoast':
				$active = defined( 'WPSEO_VERSION' ) || class_exists( '\WPSEO_Options' );
				break;
			default:
				$active = false;
		}

		/**
		 * Filters whether an SEO provider is considered active. Lets tests and unusual setups override detection.
		 *
		 * @param bool   $active   Detected state.
		 * @param string $provider Provider key.
		 */
		return (bool) apply_filters( 'knsrcv_seo_provider_active', $active, $provider );
	}

	/**
	 * Providers that are active, in priority order.
	 *
	 * @return string[]
	 */
	public static function active_providers(): array {
		$active = array();

		foreach ( (array) Settings::get( 'seo_priority' ) as $provider ) {
			if ( isset( self::PROVIDERS[ $provider ] ) && self::is_active( $provider ) ) {
				$active[] = $provider;
			}
		}

		return $active;
	}

	/**
	 * Whether the configuration is ambiguous: both plugins active while the provider setting is "auto".
	 * The admin screen shows a warning in that case (SPEC §13).
	 *
	 * @return bool
	 */
	public static function is_ambiguous(): bool {
		return 'auto' === Settings::get( 'seo_provider' ) && count( self::active_providers() ) > 1;
	}

	/**
	 * Picks the provider to write to.
	 *
	 * @return string|null Provider key, or null when SEO fields should be skipped.
	 */
	public static function select_provider(): ?string {
		$setting = (string) Settings::get( 'seo_provider' );

		if ( 'none' === $setting ) {
			return null;
		}

		if ( 'auto' === $setting ) {
			$active = self::active_providers();

			return $active ? $active[0] : null;
		}

		return isset( self::PROVIDERS[ $setting ] ) && self::is_active( $setting ) ? $setting : null;
	}

	/**
	 * Applies SEO fields to a post.
	 *
	 * @param int                                                      $post_id    Local post ID.
	 * @param array{focus_keyword: ?string, meta_description: ?string} $seo        Normalised payload SEO block.
	 * @param string|null                                              $source_url Central permalink, used for the "central" canonical behaviour.
	 * @return array{applied: bool, provider: ?string, warnings: string[]}
	 */
	public static function apply( int $post_id, array $seo, ?string $source_url = null ): array {
		$sent = null !== $seo['focus_keyword'] || null !== $seo['meta_description'];

		if ( ! $sent && 'central' !== Settings::get( 'canonical_behavior' ) ) {
			return array(
				'applied'  => false,
				'provider' => null,
				'warnings' => array(),
			);
		}

		$provider = self::select_provider();

		if ( null === $provider ) {
			$reason = 'none' === Settings::get( 'seo_provider' )
				? __( 'SEO fields skipped: SEO integration is disabled in the settings.', 'kloos-newsroom-sync-receiver' )
				: __( 'SEO plugin not detected. SEO fields skipped.', 'kloos-newsroom-sync-receiver' );

			return array(
				'applied'  => false,
				'provider' => null,
				'warnings' => array( $reason ),
			);
		}

		$keys = self::PROVIDERS[ $provider ];

		self::write( $post_id, $keys['focus'], $seo['focus_keyword'] );
		self::write( $post_id, $keys['desc'], $seo['meta_description'] );

		if ( 'central' === Settings::get( 'canonical_behavior' ) && null !== $source_url && '' !== $source_url ) {
			self::write( $post_id, $keys['canonical'], $source_url );
		}

		return array(
			'applied'  => true,
			'provider' => $provider,
			'warnings' => array(),
		);
	}

	/**
	 * Writes one meta value, honouring "clear local SEO fields when central fields are empty" (SPEC §71).
	 *
	 * @param int         $post_id  Post ID.
	 * @param string      $meta_key Meta key.
	 * @param string|null $value    Null = not sent, '' = sent empty.
	 * @return void
	 */
	private static function write( int $post_id, string $meta_key, ?string $value ): void {
		if ( null === $value ) {
			return;
		}

		if ( '' === $value ) {
			// Default: an empty central value never erases what the local site has.
			if ( Settings::get( 'clear_empty_seo' ) ) {
				delete_post_meta( $post_id, $meta_key );
			}
			return;
		}

		update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
	}
}
