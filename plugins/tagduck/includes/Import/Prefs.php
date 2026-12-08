<?php
/**
 * Settings last used on the Import screen, per user (and per site on multisite).
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Options;
use TagDuck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A user option holding only what the person chose: context, keywords, language, file-name template,
 * location, licensing. Per-photo notes are never stored. The last location is the one place that tells where the
 * person works; it is only ever sent to TagDuck as part of an import the person starts.
 */
class Prefs {

	/**
	 * Settings to pre-fill the screen: the plugin's generation defaults and site default location, overlaid with the person's last values.
	 *
	 * @param int $user_id User.
	 * @return array<string,mixed>
	 */
	public function get( int $user_id ): array {
		$base             = SettingsMapper::defaults();
		$defaults         = Settings::get();
		$base['language'] = $defaults['language'];
		$base['context']  = $defaults['context'];
		$base['keywords'] = $defaults['keywords'];
		// Location: the person's last used one, else the site default (Settings → Default location), else none.
		$base['location'] = $defaults['default_location'];
		// File names: the site default (Settings → Default file name) until the person's last used template replaces it.
		$base['rename']   = $defaults['default_filename']['rename'];
		$base['template'] = self::template_of( $defaults['default_filename'] );
		$stored           = get_user_option( Options::IMPORT_PREFS, $user_id );
		$stored           = is_array( $stored ) ? $stored : array();
		foreach ( array( 'language', 'context', 'keywords', 'rename', 'template', 'location', 'licensing' ) as $key ) {
			if ( array_key_exists( $key, $stored ) ) {
				$base[ $key ] = $stored[ $key ];
			}
		}

		return $base;
	}

	/**
	 * The API tokens of a file-name builder: the text parts, then the generated part.
	 *
	 * @param array{rename:bool,fields:list<string>,lastType:string} $filename Builder as stored in Settings.
	 * @return list<array<string,string>>
	 */
	public static function template_of( array $filename ): array {
		$tokens = array();
		foreach ( $filename['fields'] as $field ) {
			$tokens[] = array(
				'type'  => 'text',
				'value' => $field,
			);
		}
		$tokens[] = array(
			'type' => 'generated',
			'mode' => 'seq' === $filename['lastType'] ? 'sequential' : 'ai',
		);

		return $tokens;
	}

	/**
	 * The person's settings with the location replaced by the site default ("Reset to site default" on the Upload
	 * tab). Nothing is stored: it is remembered like any other choice when an import is started.
	 *
	 * @param int $user_id User.
	 * @return array<string,mixed>
	 */
	public function reset_to_site_default( int $user_id ): array {
		$prefs             = $this->get( $user_id );
		$prefs['location'] = Settings::default_location();

		return $prefs;
	}

	/**
	 * Remembers the settings of an import that was started.
	 *
	 * @param int                 $user_id  User.
	 * @param array<string,mixed> $settings Normalised settings.
	 * @return void
	 */
	public function save( int $user_id, array $settings ): void {
		$keep = array();
		foreach ( array( 'language', 'context', 'keywords', 'rename', 'template', 'location', 'licensing' ) as $key ) {
			if ( array_key_exists( $key, $settings ) ) {
				$keep[ $key ] = $settings[ $key ];
			}
		}
		update_user_option( $user_id, Options::IMPORT_PREFS, $keep );
	}
}
