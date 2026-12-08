<?php
/**
 * Family screens: labels and their translations.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Holds the labels of the library's own family screens.
 *
 * The library ships no translation catalogue. The consuming plugins supply
 * the translated labels, and the English defaults apply where none did.
 *
 * @since 2.17.0
 */
final class Strings {

	/**
	 * Labels supplied by plugins, keyed by label key.
	 *
	 * @since 2.17.0
	 * @var array<string,string>
	 */
	private static $strings = array();

	/**
	 * Adds a plugin's translated labels for the family screens.
	 *
	 * Per key the first supplier wins. A later supplier only fills keys that
	 * nobody supplied yet, so an older plugin that loads first cannot hide a
	 * label it does not know. The base plugin supplies with precedence: it
	 * owns the screens, and a plugin that loads first must not replace its
	 * current wording with the wording that plugin shipped with.
	 *
	 * @since 2.17.0
	 * @since 1.1.0 The `$precedence` parameter was added.
	 *
	 * @param array<string,string> $strings    Translated labels keyed by label key.
	 * @param bool                 $precedence Optional. Whether these labels replace labels supplied before. Default false.
	 */
	public static function supply( array $strings, $precedence = false ) {

		self::$strings = $precedence ? $strings + self::$strings : self::$strings + $strings;
	}

	/**
	 * Returns every label, supplied translations over the English defaults.
	 *
	 * @since 2.17.0
	 *
	 * @return array<string,string> Labels keyed by label key.
	 */
	public static function all() {

		return array_merge(
			array(
				'overview'       => 'Overview',
				'diagnostics'    => 'Diagnostics',
				'import_export'  => 'Import & Export',
				'sections'       => 'Sections',
				'theme_toggle'   => 'Toggle dark mode',
				'plugin'         => 'Plugin',
				'version'        => 'Version',
				'settings'       => 'Settings',
				'changed'        => 'Changed settings',
				'installed'      => 'Installed Lazybee plugins',
				'about'          => 'About Lazybee',
				'author'         => 'Author',
				'core'           => 'Lazybee Core',
				'core_intro'     => 'The shared library ships with the Lazybee base plugin and serves every Lazybee plugin on this site.',
				'loaded'         => 'Loaded',
				'plugins'        => 'Lazybee plugins',
				/* translators: %s: plugin folder the loaded copy came from */
				'loaded_from'    => 'Loaded from %s',
				'design_system'  => 'Design System',
				'design_system_hint' => 'The interface of every Lazybee screen.',
				/* translators: 1: number of changed settings, 2: number of settings in total */
				'changed_of'     => '%1$s of %2$s settings changed',
				/* translators: %s: number of changed settings */
				'changed_count'  => '%s settings changed',
				'no_settings_here' => 'No settings you may open.',
				'bundled_copies' => 'Where the library lives',
				'bundled_intro'  => 'Both libraries ship with the Lazybee base plugin and serve every Lazybee plugin on this site. An older plugin may still carry a copy of its own; where two are installed, the newer one wins.',
				'core_outdated'  => 'Shared core too old',
				/* translators: 1: core version the plugin expects, 2: core version loaded */
				'core_required'  => 'This plugin expects the shared core %1$s, but %2$s is loaded. Update the Lazybee base plugin.',
				'export'         => 'Export',
				'export_intro'   => 'Downloads the settings of the plugins you may access as one JSON file.',
				'export_button'  => 'Download settings (.json)',
				'import'         => 'Import',
				'import_intro'   => 'Replaces the settings of the plugins contained in a previously exported file. Plugins you may not access are skipped.',
				'import_button'  => 'Import settings',
				'import_file'    => 'Settings file',
				'import_hint'    => 'A JSON file from a previous export.',
				'scope'             => 'Scope',
				'scope_all'         => 'All plugins',
				'export_scope_hint' => 'Only the selected plugins are written to the file.',
				'import_scope_hint' => 'Only the selected plugins are overwritten; anything else in the file is ignored.',
				'scope_empty'       => 'Select at least one plugin.',
				'imported_none'     => 'Nothing was imported - the file contained none of the selected plugins.',
				/* translators: 1: number imported, 2: number selected */
				'imported_some'     => '%1$s of %2$s selected plugins imported.',
				'no_permission'  => 'You are not allowed to do this.',
				'open_settings'  => 'Open settings',
				'family'         => 'Lazybee',
				'open_nav'       => 'Open settings navigation',
				'collapse_nav'   => 'Collapse settings navigation',
			),
			self::$strings
		);
	}
}
