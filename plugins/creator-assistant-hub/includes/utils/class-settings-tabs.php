<?php
/**
 * Settings Tabs.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use CreatorAssistantHub\Assets\Backend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a tabbed WordPress Settings API page.
 *
 * Shared by every plugin in the family that needs one, so the markup, the CSS
 * classes, the tab-switching script and the validation of add-on-supplied tabs
 * exist once. Each caller keeps its own filter name for collecting tabs, since
 * hook names must stay literal strings per the project standards.
 *
 * A tab definition is array( 'label' => string, 'sections' => string[],
 * 'hide_submit' => bool ). 'hide_submit' marks a tab with no saveable fields,
 * so the script hides the submit button while that tab is active instead of
 * the script hard-coding which slugs those are. render_nav() also marks the
 * nav itself (data-hide-submit-initial) when the first/active tab hides the
 * submit button, so a CSS rule (settings-tabs.scss) can hide it before the
 * script even runs and avoid a page-load flash - see that file's comment.
 */
class Settings_Tabs {

	/**
	 * Handle of the shared stylesheet and script.
	 *
	 * Registering both under one handle lets Assets::enqueue() pull the script
	 * and the style together from a single entry.
	 *
	 * @var string
	 */
	const ASSET_HANDLE = 'creator-assistant-hub__settings-tabs';

	/**
	 * Registers the shared stylesheet and script.
	 *
	 * Registered for the whole admin, not bound to a screen: any plugin that
	 * renders a tabbed page enqueues this handle on its own screen through
	 * Backend::enqueue_on_screen().
	 *
	 * @param string $plugin_file Absolute path to the hub main file.
	 *
	 * @return void
	 */
	public static function register_assets( string $plugin_file ): void {
		add_action(
			'admin_init',
			function () use ( $plugin_file ): void {
				Backend::register_script(
					$plugin_file,
					self::ASSET_HANDLE,
					'settings-tabs.js',
					array(),
					array( 'strategy' => 'defer' )
				);
				Backend::register_style( $plugin_file, self::ASSET_HANDLE, 'settings-tabs.css' );
			}
		);
	}

	/**
	 * Validates tab definitions coming from a filter.
	 *
	 * A filter can return anything, so every entry is checked before use: a
	 * malformed one is dropped rather than allowed to break the page, and an
	 * entirely unusable result falls back to the caller's own defaults.
	 *
	 * @param mixed $tabs     Raw filter result.
	 * @param array $defaults Caller's own tab definitions, used as fallback.
	 *
	 * @return array<string, array{label: string, sections: string[], hide_submit: bool}>
	 */
	public static function normalize( $tabs, array $defaults ): array {
		if ( ! is_array( $tabs ) ) {
			return self::normalize( $defaults, array() );
		}

		$valid = array();
		foreach ( $tabs as $slug => $tab ) {
			if ( ! is_string( $slug ) || '' === $slug || ! is_array( $tab ) ) {
				continue;
			}
			if ( empty( $tab['label'] ) || ! is_string( $tab['label'] ) ) {
				continue;
			}

			$sections = isset( $tab['sections'] ) && is_array( $tab['sections'] )
				? array_values( array_filter( $tab['sections'], 'is_string' ) )
				: array();

			$valid[ $slug ] = array(
				'label'       => $tab['label'],
				'sections'    => $sections,
				'hide_submit' => ! empty( $tab['hide_submit'] ),
			);
		}

		if ( empty( $valid ) && ! empty( $defaults ) ) {
			return self::normalize( $defaults, array() );
		}

		return $valid;
	}

	/**
	 * Renders the tab navigation.
	 *
	 * @param array  $tabs Normalized tab definitions.
	 * @param string $key  Identifier used to remember the active tab per page.
	 *                     Pass the settings page slug so two pages do not share
	 *                     one stored value.
	 *
	 * @return void
	 */
	public static function render_nav( array $tabs, string $key ): void {
		if ( count( $tabs ) < 2 ) {
			// One tab is nothing to switch between: rendering the nav would add a
			// control that does nothing.
			return;
		}

		// The submit button is rendered unconditionally by core's
		// submit_button(), outside this class's control - without this marker,
		// it would be visible for one frame before settings-tabs.js hides it
		// (see the matching CSS rule in settings-tabs.scss), a flash on any page
		// whose first tab has hide_submit.
		$first_tab_hides_submit = ! empty( reset( $tabs )['hide_submit'] );
		?>
		<nav
			class="nav-tab-wrapper creator-assistant-hub-tab-nav"
			data-tabs-key="<?php echo esc_attr( $key ); ?>"
			<?php echo $first_tab_hides_submit ? 'data-hide-submit-initial="1"' : ''; ?>
		>
			<?php
			$first = true;
			foreach ( $tabs as $slug => $tab ) :
				$active = $first ? ' nav-tab-active' : '';
				$first  = false;
				?>
				<a
					class="nav-tab<?php echo esc_attr( $active ); ?>"
					href="#<?php echo esc_attr( $slug ); ?>"
					data-tab="<?php echo esc_attr( $slug ); ?>"
					<?php echo empty( $tab['hide_submit'] ) ? '' : 'data-hide-submit="1"'; ?>
				>
					<?php echo esc_html( $tab['label'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Renders every registered section of a page, grouped into tab panels.
	 *
	 * Reads the Settings API globals directly because do_settings_sections()
	 * renders a whole page in one pass, with no way to wrap each section.
	 *
	 * With a single tab there is no nav, so the sections are rendered plainly
	 * and the panel wrappers are skipped: their CSS would hide everything.
	 *
	 * A section no tab claims is rendered in the first tab rather than dropped.
	 * Dropping it removes its fields from the form entirely, so the value could
	 * never be saved and the add-on author would get no hint why.
	 *
	 * @param string $page Settings page slug.
	 * @param array  $tabs Normalized tab definitions.
	 *
	 * @return void
	 */
	public static function render_sections( string $page, array $tabs ): void {
		global $wp_settings_sections, $wp_settings_fields;

		if ( count( $tabs ) < 2 ) {
			do_settings_sections( $page );

			return;
		}

		if ( ! isset( $wp_settings_sections[ $page ] ) ) {
			return;
		}

		$section_tab = array();
		foreach ( $tabs as $slug => $tab ) {
			foreach ( $tab['sections'] as $section_id ) {
				$section_tab[ $section_id ] = $slug;
			}
		}

		$first_tab = (string) array_key_first( $tabs );

		$grouped = array();
		foreach ( $wp_settings_sections[ $page ] as $section_id => $section ) {
			$slug               = $section_tab[ $section_id ] ?? $first_tab;
			$grouped[ $slug ][] = $section;
		}

		$first = true;
		foreach ( $tabs as $slug => $tab ) {
			if ( empty( $grouped[ $slug ] ) ) {
				continue;
			}

			$active_class = $first ? ' active' : '';
			$first        = false;
			?>
			<div class="creator-assistant-hub-tab-content<?php echo esc_attr( $active_class ); ?>" data-tab="<?php echo esc_attr( $slug ); ?>">
			<?php
			foreach ( $grouped[ $slug ] as $section ) {
				if ( $section['title'] ) {
					echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
				}
				if ( $section['callback'] ) {
					call_user_func( $section['callback'], $section );
				}
				if ( ! isset( $wp_settings_fields[ $page ][ $section['id'] ] ) ) {
					continue;
				}
				echo '<table class="form-table" role="presentation">';
				do_settings_fields( $page, $section['id'] );
				echo '</table>';
			}
			?>
			</div>
			<?php
		}
	}
}
