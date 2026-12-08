<?php // phpcs:ignore WordPress.Files.FileName -- The existing AIST autoloader maps the class name directly to this filename.
/**
 * Read-only metadata for the shared Help screen.
 *
 * @package AIST
 */
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™

namespace AIST\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read-only Help metadata. Installation, loading and entitlement are independent. */
final class HelpRuntimeMetadata {

	/**
	 * Read a declared metadata constant without inventing a fallback version.
	 *
	 * @param string $name Constant name.
	 * @return string|null Declared non-empty scalar value, or unknown.
	 */
	private static function value( string $name ): ?string {
		if ( ! defined( $name ) || ! is_scalar( constant( $name ) ) ) {
			return null;
		}
		$value = trim( (string) constant( $name ) );
		return '' !== $value ? $value : null;
	}

	/**
	 * Read installed, activated and loaded states independently.
	 *
	 * @return array{
	 *   free_version:?string,
	 *   free_build:?string,
	 *   free_release_status:?string,
	 *   free_release_date:?string,
	 *   pro_installed:?bool,
	 *   pro_installed_version:?string,
	 *   pro_activation:string,
	 *   pro_runtime_version:?string,
	 *   pro_release_status:?string,
	 *   pro_ready:?bool
	 * } Observed state only.
	 */
	public static function snapshot(): array {
		// WordPress does not load its plugin inventory API on every admin screen.
		if ( ! function_exists( 'get_plugins' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data      = array(
			'free_version'          => self::value( 'AIST_VERSION' ),
			'free_build'            => self::value( 'AIST_BUILD' ),
			'free_release_status'   => self::value( 'AIST_RELEASE_STATUS' ),
			'free_release_date'     => self::value( 'AIST_RELEASE_DATE' ),
			'pro_installed'         => null,
			'pro_installed_version' => null,
			'pro_activation'        => 'unknown',
			'pro_runtime_version'   => self::value( 'AIST_PRO_VERSION' ),
			'pro_release_status'    => self::value( 'AIST_PRO_RELEASE_STATUS' ),
			'pro_ready'             => null,
		);
		$bootstrap = 'AISTPro\\Bootstrap\\Bootstrap';
		// Do not autoload or bootstrap an inactive/incompatible PRO just to display Help.
		if ( class_exists( $bootstrap, false ) && is_callable( array( $bootstrap, 'ready' ) ) ) {
			$data['pro_ready'] = (bool) $bootstrap::ready();
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			return $data;
		}
		$plugins = get_plugins();
		$file    = self::value( 'AIST_PRO_PLUGIN_FILE' );
		$matches = array();
		if ( null !== $file && function_exists( 'plugin_basename' ) ) {
			$key = plugin_basename( $file );
			if ( isset( $plugins[ $key ] ) ) {
				$matches[ $key ] = $plugins[ $key ];
			} else {
				// A filtered/stale inventory cannot disprove the loaded plugin identity.
				return $data;
			}
		} else {
			foreach ( $plugins as $key => $plugin ) {
				if ( 'ai-seo-toolkit-pro/ai-seo-toolkit-pro.php' === $key
					|| ( 'ai-seo-toolkit-pro.php' === basename( $key )
						&& 'ai-seo-toolkit-pro' === ( $plugin['TextDomain'] ?? '' ) ) ) {
					$matches[ $key ] = $plugin;
				}
			}
		}
		// Multiple copies without a loaded identity are ambiguous; never pick one at random.
		if ( count( $matches ) > 1 ) {
			return $data;
		}
		$data['pro_installed'] = array() !== $matches;
		if ( array() === $matches ) {
			$data['pro_activation'] = 'absent';
			return $data;
		}
		$key                           = array_key_first( $matches );
		$version                       = trim( (string) ( $matches[ $key ]['Version'] ?? '' ) );
		$data['pro_installed_version'] = '' !== $version ? $version : null;
		if ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $key ) ) {
			$data['pro_activation'] = 'network';
		} elseif ( function_exists( 'is_plugin_active' ) ) {
			$data['pro_activation'] = is_plugin_active( $key ) ? 'site' : 'inactive';
		}
		return $data;
	}

	/**
	 * Return plain text; the Help table escapes labels and values at output.
	 *
	 * @param string $language Help language, with an English fallback.
	 * @return array<string, string> Labels mapped to display values.
	 */
	public static function rows( string $language ): array {
		$labels = array(
			'cs' => array(
				'free_version'          => 'FREE – běžící verze',
				'free_build'            => 'FREE – build',
				'free_release_status'   => 'FREE – označení vydání',
				'free_release_date'     => 'FREE – datum vydání',
				'pro_installed'         => 'PRO – instalace',
				'pro_installed_version' => 'PRO – nainstalovaná verze',
				'pro_activation'        => 'PRO – aktivace ve WordPressu',
				'pro_runtime_version'   => 'PRO – načtená verze',
				'pro_ready'             => 'PRO – spuštění modulů',
				'license'               => 'PRO – licence / nákup',
				'pro_release_status'    => 'PRO – označení vydání',
				'unknown'               => 'Nezjištěno',
				'yes'                   => 'Nainstalováno',
				'no'                    => 'Nenainstalováno',
				'network'               => 'Aktivní v síti',
				'site'                  => 'Aktivní na tomto webu',
				'inactive'              => 'Neaktivní',
				'absent'                => 'Nenainstalováno',
				'not_loaded'            => 'Nenačteno',
				'ready'                 => 'Moduly spuštěny',
				'not_ready'             => 'Spuštění modulů nepotvrzeno',
				'license_unknown'       => 'Neověřeno – instalace ani aktivace nepotvrzuje licenci nebo nákup.',
			),
			'sk' => array(
				'free_version'          => 'FREE – bežiaca verzia',
				'free_build'            => 'FREE – build',
				'free_release_status'   => 'FREE – označenie vydania',
				'free_release_date'     => 'FREE – dátum vydania',
				'pro_installed'         => 'PRO – inštalácia',
				'pro_installed_version' => 'PRO – nainštalovaná verzia',
				'pro_activation'        => 'PRO – aktivácia vo WordPresse',
				'pro_runtime_version'   => 'PRO – načítaná verzia',
				'pro_ready'             => 'PRO – spustenie modulov',
				'license'               => 'PRO – licencia / nákup',
				'pro_release_status'    => 'PRO – označenie vydania',
				'unknown'               => 'Nezistené',
				'yes'                   => 'Nainštalované',
				'no'                    => 'Nenainštalované',
				'network'               => 'Aktívny v sieti',
				'site'                  => 'Aktívny na tomto webe',
				'inactive'              => 'Neaktívny',
				'absent'                => 'Nenainštalované',
				'not_loaded'            => 'Nenačítané',
				'ready'                 => 'Moduly spustené',
				'not_ready'             => 'Spustenie modulov nepotvrdené',
				'license_unknown'       => 'Neoverené – inštalácia ani aktivácia nepotvrdzuje licenciu alebo nákup.',
			),
			'de' => array(
				'free_version'          => 'FREE – laufende Version',
				'free_build'            => 'FREE – Build',
				'free_release_status'   => 'FREE – Release-Bezeichnung',
				'free_release_date'     => 'FREE – Veröffentlichungsdatum',
				'pro_installed'         => 'PRO – Installation',
				'pro_installed_version' => 'PRO – installierte Version',
				'pro_activation'        => 'PRO – WordPress-Aktivierung',
				'pro_runtime_version'   => 'PRO – geladene Version',
				'pro_ready'             => 'PRO – Modulstart',
				'license'               => 'PRO – Lizenz / Kauf',
				'pro_release_status'    => 'PRO – Release-Bezeichnung',
				'unknown'               => 'Nicht ermittelt',
				'yes'                   => 'Installiert',
				'no'                    => 'Nicht installiert',
				'network'               => 'Netzwerkweit aktiv',
				'site'                  => 'Auf dieser Website aktiv',
				'inactive'              => 'Inaktiv',
				'absent'                => 'Nicht installiert',
				'not_loaded'            => 'Nicht geladen',
				'ready'                 => 'Module gestartet',
				'not_ready'             => 'Modulstart nicht bestätigt',
				'license_unknown'       => 'Nicht verifiziert – Installation und Aktivierung bestätigen weder Lizenz noch Kauf.',
			),
			'en' => array(
				'free_version'          => 'FREE – running version',
				'free_build'            => 'FREE – build',
				'free_release_status'   => 'FREE – release label',
				'free_release_date'     => 'FREE – release date',
				'pro_installed'         => 'PRO – installation',
				'pro_installed_version' => 'PRO – installed version',
				'pro_activation'        => 'PRO – WordPress activation',
				'pro_runtime_version'   => 'PRO – loaded version',
				'pro_ready'             => 'PRO – module startup',
				'license'               => 'PRO – license / purchase',
				'pro_release_status'    => 'PRO – release label',
				'unknown'               => 'Unknown',
				'yes'                   => 'Installed',
				'no'                    => 'Not installed',
				'network'               => 'Network active',
				'site'                  => 'Active on this site',
				'inactive'              => 'Inactive',
				'absent'                => 'Not installed',
				'not_loaded'            => 'Not loaded',
				'ready'                 => 'Modules started',
				'not_ready'             => 'Module startup not confirmed',
				'license_unknown'       => 'Unverified – installation and activation do not confirm a license or purchase.',
			),
		);
		$text   = $labels[ $language ] ?? $labels['en'];
		$data   = self::snapshot();
		$rows   = array();
		foreach ( array( 'free_version', 'free_build', 'free_release_status', 'free_release_date' ) as $key ) {
			$value = $data[ $key ];
			$rows[ $text[ $key ] ] = is_string( $value ) && '' !== $value ? $value : $text['unknown'];
		}
		$installed_key = null === $data['pro_installed'] ? 'unknown' : ( $data['pro_installed'] ? 'yes' : 'no' );
		$rows[ $text['pro_installed'] ] = $text[ $installed_key ];
		if ( false !== $data['pro_installed'] ) {
			$rows[ $text['pro_installed_version'] ] = $data['pro_installed_version'] ?? $text['unknown'];
		}
		$activation = $data['pro_activation'];
		$rows[ $text['pro_activation'] ] = array_key_exists( $activation, $text )
			? $text[ $activation ]
			: $text['unknown'];
		$rows[ $text['pro_runtime_version'] ] = $data['pro_runtime_version'] ?? $text['not_loaded'];
		if ( null !== $data['pro_release_status'] ) {
			$rows[ $text['pro_release_status'] ] = $data['pro_release_status'];
		}
		$rows[ $text['pro_ready'] ] = $text[ true === $data['pro_ready'] ? 'ready' : 'not_ready' ];
		// There is no authoritative entitlement API. Do not inspect options or infer payment.
		$rows[ $text['license'] ] = $text['license_unknown'];
		return $rows;
	}
}
