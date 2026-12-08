<?php
/**
 * Bulgarian Cyrillic to Latin, following the streamlined system of the
 * Bulgarian Transliteration Act (Закон за транслитерацията), so buyers can
 * type locality names in Latin letters when a courier gives no Latin name.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Transliteration {

	private const MAP = array(
		'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ж' => 'zh', 'з' => 'z',
		'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p',
		'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch',
		'ш' => 'sh', 'щ' => 'sht', 'ъ' => 'a', 'ь' => 'y', 'ю' => 'yu', 'я' => 'ya', 'ѝ' => 'i',
	); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

	public static function latin( string $text ): string {
		// "ия" at the end of a word is "ia" (София → Sofia).
		$text = (string) preg_replace_callback( '/ия\b/u', static fn() => 'ia', $text );
		$text = (string) preg_replace_callback( '/ИЯ\b/u', static fn() => 'IA', $text );
		$text = (string) preg_replace_callback( '/Ия\b/u', static fn() => 'Ia', $text );

		$out = '';
		foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $char ) {
			$lower = mb_strtolower( $char, 'UTF-8' );
			if ( ! isset( self::MAP[ $lower ] ) ) {
				$out .= $char;
				continue;
			}
			$latin = self::MAP[ $lower ];
			$out  .= $lower === $char ? $latin : ucfirst( $latin );
		}
		return $out;
	}
}
