<?php
/**
 * Base class of a module's settings.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Adds a module's settings to the plugin's settings page.
 *
 * Every method is optional. The settings page asks each panel in turn for
 * its sections, defaults, sanitizing and cards.
 *
 * @since 1.1.4
 */
abstract class Panel {

	/**
	 * Registers the hooks the panel needs in the admin beyond the page itself.
	 *
	 * @since 1.1.4
	 */
	public function boot() {
	}

	/**
	 * Returns the sections the panel adds to the page.
	 *
	 * A section is defined like the page's own ones, by label, icon and intro.
	 * `nav` names the navigation group the section belongs to and, optionally,
	 * the section it follows: array( 'group' => 'output', 'after' => 'content' ).
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,array> Section definitions keyed by section key.
	 */
	public function sections() {
		return array();
	}

	/**
	 * Returns the navigation groups the panel adds.
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,array{label:string,after:string}> Groups keyed by group id.
	 */
	public function nav_groups() {
		return array();
	}

	/**
	 * Tells whether one of the panel's sections is shown on this site.
	 *
	 * A hidden section keeps its stored settings.
	 *
	 * @since 1.1.4
	 *
	 * @param string $section Section key.
	 * @return bool False to leave the section out of the page.
	 */
	public function section_available( $section ) {
		return true;
	}

	/**
	 * Returns the switches the panel adds to a section of the page.
	 *
	 * The page stores and sanitizes them; the panel renders them itself. An
	 * entry for a switch the section already has replaces the given fields of
	 * its definition.
	 *
	 * @since 1.1.4
	 *
	 * @param string $group Option group of the section.
	 * @return array<string,array> Switch definitions keyed by setting key.
	 */
	public function switches( $group ) {
		return array();
	}

	/**
	 * Adds the defaults of the panel's settings.
	 *
	 * @since 1.1.4
	 *
	 * @param array<string,array<string,mixed>> $groups Defaults so far, by group.
	 * @return array<string,array<string,mixed>> Defaults with the panel's own.
	 */
	public function defaults( array $groups ) {
		return $groups;
	}

	/**
	 * Sanitizes the panel's settings of a save.
	 *
	 * @since 1.1.4
	 *
	 * @param array $clean  The sanitized settings so far.
	 * @param array $input  The submitted values.
	 * @param array $stored The option as stored before this save.
	 * @return array The sanitized settings with the panel's own.
	 */
	public function sanitize( array $clean, array $input, array $stored ) {
		return $clean;
	}

	/**
	 * Returns the panel's settings that hold a list, by option group.
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,string[]> Setting keys by group.
	 */
	public function lists() {
		return array();
	}

	/**
	 * Returns the rows one of the panel's lists offers on this site.
	 *
	 * @since 1.1.4
	 *
	 * @param string $list_key Setting key of the list.
	 * @return string[]|null Row values, or null for a list of another panel.
	 */
	public function list_rows( $list_key ) {
		return null;
	}

	/**
	 * Enqueues what the panel's cards need on the settings page.
	 *
	 * @since 1.1.4
	 */
	public function enqueue() {
	}

	/**
	 * Renders one of the panel's own sections.
	 *
	 * @since 1.1.4
	 *
	 * @param string $section Section key.
	 * @param array  $options All stored settings merged with the defaults, by group.
	 * @return bool Whether the section belongs to this panel.
	 */
	public function render_section( $section, array $options ) {
		return false;
	}

	/**
	 * Renders the panel's cards inside a section of the page.
	 *
	 * The slots are 'performance', 'administration' and 'seo', each below the
	 * section's own cards, and 'sitemap' inside the sitemap card.
	 *
	 * @since 1.1.4
	 *
	 * @param string $slot    Slot name.
	 * @param array  $options All stored settings merged with the defaults, by group.
	 */
	public function render_slot( $slot, array $options ) {
	}
}
