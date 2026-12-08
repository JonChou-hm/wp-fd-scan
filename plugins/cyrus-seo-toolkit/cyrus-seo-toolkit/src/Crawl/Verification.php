<?php
/**
 * Site verification meta tags.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Crawl;

/**
 * Renders the site verification meta tags of the webmaster tools (Google,
 * Bing, Baidu, Pinterest, Yandex, Facebook/Meta, Naver, Seznam, Ahrefs)
 * from settings, plus any further tags pasted into the free field.
 */
final class Verification {

	/**
	 * Option key holding the plugin's settings array.
	 */
	private const OPTION_KEY = 'seo_wp_settings';

	/**
	 * Settings key => verification meta tag name.
	 *
	 * @var array<string,string>
	 */
	private const PROVIDERS = array(
		'verification_google'    => 'google-site-verification',
		'verification_bing'      => 'msvalidate.01',
		'verification_baidu'     => 'baidu-site-verification',
		'verification_pinterest' => 'p:domain_verify',
		'verification_yandex'    => 'yandex-verification',
		'verification_facebook'  => 'facebook-domain-verification',
		'verification_naver'     => 'naver-site-verification',
		'verification_seznam'    => 'seznam-wmt',
		'verification_ahrefs'    => 'ahrefs-site-verification',
	);

	/**
	 * Settings key of the free field for any other verification tags.
	 */
	public const OTHER_KEY = 'verification_other';

	/**
	 * The verification code from whatever was pasted: the console hands
	 * out a whole `<meta name="..." content="CODE" />` tag, which would
	 * otherwise be stripped to nothing when the field is sanitised.
	 *
	 * @param string $raw Pasted value: a bare code or a whole meta tag.
	 */
	public static function extract_code( string $raw ): string {
		if ( 1 === preg_match( '/content\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $raw, $m ) ) {
			$raw = '' !== $m[1] ? $m[1] : ( $m[2] ?? '' );
		}

		return trim( $raw );
	}

	/**
	 * The verification meta tags found in pasted text. Only <meta> tags
	 * with a name or property and a content are taken; everything else
	 * (http-equiv, charset, scripts, other markup) is dropped, so this
	 * field can never inject anything but a plain verification tag.
	 *
	 * @param string $raw Pasted text with one or more <meta> tags.
	 * @return array<int,array{attr:string,name:string,content:string}>
	 */
	public static function parse_meta_tags( string $raw ): array {
		$found = array();

		if ( false === preg_match_all( '/<meta\b[^>]*>/i', $raw, $tags ) ) {
			return $found;
		}

		foreach ( $tags[0] as $tag ) {
			if ( 1 === preg_match( '/\b(?:http-equiv|charset|itemprop)\s*=/i', $tag ) ) {
				continue;
			}
			if ( 1 !== preg_match( '/\b(name|property)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $name ) ) {
				continue;
			}
			if ( 1 !== preg_match( '/\bcontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $content ) ) {
				continue;
			}

			$value = html_entity_decode( '' !== $content[1] ? $content[1] : ( $content[2] ?? '' ), ENT_QUOTES );
			$value = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', strip_tags( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- this class is plain PHP (unit-tested without WordPress); the value is escaped again on output.
			$label = html_entity_decode( '' !== $name[2] ? $name[2] : ( $name[3] ?? '' ), ENT_QUOTES );

			if ( 1 !== preg_match( '/^[A-Za-z0-9:._-]{1,80}$/', $label ) || '' === $value || strlen( $value ) > 500 ) {
				continue;
			}

			$key           = strtolower( $name[1] ) . ':' . strtolower( $label );
			$found[ $key ] = array(
				'attr'    => strtolower( $name[1] ),
				'name'    => $label,
				'content' => $value,
			);
		}

		return array_values( $found );
	}

	/**
	 * The pasted text reduced to clean verification tags, one per line —
	 * what is stored and shown again in the field.
	 *
	 * @param string $raw Pasted text.
	 */
	public static function clean_meta_tags( string $raw ): string {
		$lines = array();

		foreach ( self::parse_meta_tags( $raw ) as $tag ) {
			$lines[] = sprintf(
				'<meta %s="%s" content="%s" />',
				$tag['attr'],
				htmlspecialchars( $tag['name'], ENT_QUOTES ),
				htmlspecialchars( $tag['content'], ENT_QUOTES )
			);
		}

		return implode( "\n", $lines );
	}

	/**
	 * Settings key => meta tag name of every service with a field of its own.
	 *
	 * @return array<string,string>
	 */
	public static function meta_names(): array {
		return self::PROVIDERS;
	}

	/**
	 * Settings keys of the verification fields.
	 *
	 * @return string[]
	 */
	public static function settings_keys(): array {
		return array_keys( self::PROVIDERS );
	}

	/**
	 * Registers the wp_head output.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'output' ), 1 );
	}

	/**
	 * Echoes a verification meta tag for each configured provider.
	 */
	public function output(): void {
		if ( is_admin() ) {
			return;
		}

		$settings = get_option( self::OPTION_KEY, array() );

		$printed = array();
		foreach ( self::PROVIDERS as $key => $meta_name ) {
			$value = isset( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';
			if ( '' === $value ) {
				continue;
			}

			$printed[ strtolower( $meta_name ) ] = true;
			printf( '<meta name="%s" content="%s" />' . "\n", esc_attr( $meta_name ), esc_attr( $value ) );
		}

		// Further tags from the free field; a provider above wins over a repeated name.
		foreach ( self::parse_meta_tags( (string) ( $settings[ self::OTHER_KEY ] ?? '' ) ) as $tag ) {
			if ( isset( $printed[ strtolower( $tag['name'] ) ] ) ) {
				continue;
			}
			printf( '<meta %s="%s" content="%s" />' . "\n", esc_attr( $tag['attr'] ), esc_attr( $tag['name'] ), esc_attr( $tag['content'] ) );
		}
	}
}
