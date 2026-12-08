<?php
/**
 * Settings page renderer: shared page shell and switch controls.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Renders the shared shell of a Lazybee settings screen.
 *
 * The shell consists of the scope element with the colour mode restored
 * before first paint, a visually hidden heading followed by the marker
 * WordPress places its notices after, the top bar, the section navigation
 * and the content column. What a panel contains is up to the plugin that
 * owns the settings.
 *
 * @since 2.17.0
 */
final class PageRenderer {

	/**
	 * Page slug.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	private $slug;

	/**
	 * Plugin name shown in the top bar.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	private $title;

	/**
	 * Plugin version shown as a badge, or an empty string.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	private $version;

	/**
	 * Scope under which the colour mode choice is stored.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	private $theme_scope;

	/**
	 * Option name used to build the names and ids of the switch controls.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	private $option;

	/**
	 * Translated labels of the shell.
	 *
	 * @since 2.17.0
	 * @var array<string,string>
	 */
	private $strings;

	/**
	 * Sets up the renderer.
	 *
	 * @since 2.17.0
	 *
	 * @param array $args {
	 *     Arguments of the page.
	 *
	 *     @type string $slug        Page slug.
	 *     @type string $title       Plugin name shown in the top bar.
	 *     @type string $version     Plugin version for the badge, without "v".
	 *                               Default empty, which renders no badge.
	 *     @type string $theme_scope Scope of the colour mode choice. Defaults to
	 *                               the scope shared by the whole family.
	 *     @type string $option      Option name of the plugin, used to build the
	 *                               names and ids of the switch controls.
	 *     @type array  $strings     Labels of the shell, already translated by
	 *                               the caller: 'heading', 'tabs_label',
	 *                               'theme_toggle', 'col_option',
	 *                               'col_description', 'open_nav', 'collapse_nav',
	 *                               'search', 'search_empty', 'search_clear' and
	 *                               'search_label'.
	 * }
	 */
	public function __construct( array $args ) {

		$args = array_merge(
			array(
				'slug'        => '',
				'title'       => '',
				'version'     => '',
				'theme_scope' => '',
				'option'      => '',
				'strings'     => array(),
			),
			$args
		);

		$this->slug        = (string) $args['slug'];
		$this->title       = (string) $args['title'];
		$this->version     = (string) $args['version'];
		// The colour mode choice is stored per scope. The family shares one
		// scope unless the caller passes its own.
		$this->theme_scope = '' !== (string) $args['theme_scope']
			? (string) $args['theme_scope']
			: \Lazybee\Core\Admin\Screens::THEME_SCOPE;
		$this->option      = (string) $args['option'];
		$this->strings     = array_merge(
			array(
				'heading'         => $this->title,
				'tabs_label'      => '',
				'theme_toggle'    => '',
				'col_option'      => '',
				'col_description' => '',
				'open_nav'        => '',
				'collapse_nav'    => '',
				'search'          => '',
				'search_empty'    => '',
				'search_clear'    => '',
				'search_label'    => '',
			),
			(array) $args['strings']
		);
	}

	/**
	 * Returns the plugin part of the page slug, e.g. 'acf' for 'lazybee-acf'.
	 *
	 * Used for the per-plugin class names of the page.
	 *
	 * @since 2.17.0
	 *
	 * @return string Slug without the family prefix.
	 */
	private function slug_suffix() {

		$suffix = preg_replace( '/^lazybee-/', '', $this->slug );

		return '' !== $suffix ? $suffix : $this->slug;
	}

	/**
	 * Navigation passed to open(), from which open_panel() reads a section.
	 *
	 * @since 2.17.0
	 * @var array
	 */
	private $nav = array();

	/**
	 * Whether the section navigation is the sidebar instead of tabs.
	 *
	 * Set by open() and read by close(), which closes one more element in
	 * sidebar mode.
	 *
	 * @since 2.17.0
	 * @var bool
	 */
	private $has_sidebar = false;

	/**
	 * Opens the scope, the top bar and the section navigation.
	 *
	 * The content column is left open. The navigation is chosen by the shape
	 * of the argument:
	 *
	 * - Flat, `key => array{ label, icon? }`, renders tabs.
	 * - Grouped, `group => array{ label, sections: array<key, array{ label,
	 *   icon?, intro?, count?, total? }> }`, renders the sidebar with one
	 *   labelled section per group.
	 *
	 * The first section is rendered as the active one. Every entry carries a
	 * `data-lazybee-tab` attribute in both shapes, so the same section switcher
	 * script works with either navigation.
	 *
	 * @since 2.17.0
	 *
	 * @param array $nav Optional. Sections in one of the shapes above. Default empty.
	 */
	public function open( array $nav = array() ) {

		$this->has_sidebar = self::is_grouped( $nav );
		$this->nav         = $nav;

		// The colour mode is stored under "lbee-mode:<scope>". Choices made with
		// an older Design System are stored under "lbee-theme:<scope>".
		$mode_key   = esc_js( 'lbee-mode:' . $this->theme_scope );
		$legacy_key = esc_js( 'lbee-theme:' . $this->theme_scope );
		?>
		<?php
		// The generic scope class and the per-plugin class, which plugin
		// stylesheets target.
		$scope_classes = sprintf(
			'lbee-scope lazybee-settings lazybee-settings--%1$s lazybee-%1$s-settings',
			$this->slug_suffix()
		);
		?>
		<?php
		// data-lbee-mode carries light or dark, data-lbee-theme the theme.
		?>
		<div class="<?php echo esc_attr( $scope_classes ); ?>" data-lbee-mode-scope="<?php echo esc_attr( $this->theme_scope ); ?>" data-lbee-mode="light" data-lbee-theme="hive">
			<?php
			// Restore the stored colour mode before first paint. The Design
			// System script loads in the footer and would be too late.
			?>
			<?php wp_print_inline_script_tag( 'try{var t=localStorage.getItem("' . $mode_key . '")||localStorage.getItem("' . $legacy_key . '");if(t==="light"||t==="dark")document.currentScript.parentElement.setAttribute("data-lbee-mode",t);}catch(e){}' ); ?>
			<?php $this->sidebar_mode_snippet(); ?>

			<h1 class="lbee-visually-hidden"><?php echo esc_html( $this->strings['heading'] ); ?></h1>
			<?php
			// WordPress moves its admin notices after this marker.
			?>
			<hr class="wp-header-end" />

			<header class="lbee-topbar lbee-topbar--wp">
				<div class="lbee-topbar__inner">
					<span class="lbee-topbar__brand">
						<?php $this->brand_mark(); ?>
						<?php if ( '' !== $this->brand_label() ) : ?>
							<span class="lbee-text-secondary"><?php echo esc_html( $this->brand_label() ); ?></span>
						<?php endif; ?>
					</span>
					<?php
					// Without a version no badge is rendered.
					?>
					<?php if ( '' !== $this->version ) : ?>
						<span class="lbee-badge"><?php echo esc_html( 'v' . $this->version ); ?></span>
					<?php endif; ?>
					<div class="lbee-topbar__actions">
						<?php
						// The search filters the whole screen and sits with the other
						// screen-wide controls.
						?>
						<?php $this->search_field( $nav ); ?>
						<?php $this->theme_toggle(); ?>
						<?php if ( $this->has_sidebar ) : ?>
							<?php
							/*
							 * The drawer toggle sits in the actions cluster, because a button
							 * ahead of the brand would push the actions out of a narrow
							 * viewport. It is outside the shell element, which finds the
							 * sidebar through aria-controls.
							 */
							?>
							<button type="button" class="lbee-button lbee-button--ghost lbee-button--icon lbee-topbar__nav-toggle"
								data-lbee-nav-toggle aria-expanded="false"
								aria-controls="<?php echo esc_attr( $this->nav_id() ); ?>"
								aria-label="<?php echo esc_attr( $this->strings['open_nav'] ); ?>">
								<?php self::icon( 'heroicons:outline:bars-3', 'lbee-button__icon' ); ?>
							</button>
						<?php endif; ?>
					</div>
				</div>
			</header>

			<div class="wrap lbee-plugin-page lbee-plugin-page--<?php echo esc_attr( $this->slug_suffix() ); ?>">
				<?php if ( $this->has_sidebar ) : ?>
					<?php
					// The markup the Design System app shell script expects. The
					// script handles opening, focus and the Escape key.
					?>
					<div class="lbee-wp-shell" data-lbee-app-shell>
						<div class="lbee-wp-shell__scrim" data-lbee-scrim hidden></div>
						<?php $this->render_sidebar( $nav ); ?>
						<div class="lbee-wp-shell__main lbee-plugin-page__content lbee-stack">
						<?php $this->search_status( $nav ); ?>
				<?php else : ?>
					<?php $this->render_tabs( $nav ); ?>
					<div class="lbee-plugin-page__content lbee-stack">
						<?php $this->search_status( $nav ); ?>
				<?php endif; ?>
		<?php
	}

	/**
	 * Closes what open() opened.
	 *
	 * Sidebar mode closes one more element, the row wrapping the sidebar and
	 * the content column.
	 *
	 * @since 2.17.0
	 */
	public function close() {
		?>
				</div>
		<?php if ( $this->has_sidebar ) : ?>
				</div>
		<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Tells whether the screen gets a search field.
	 *
	 * A screen gets one from six sections, provided the caller supplied the
	 * labels for it.
	 *
	 * @since 2.21.0
	 *
	 * @param array $nav Grouped navigation.
	 * @return bool True when the search is rendered.
	 */
	private function has_search( array $nav ) {

		$count = 0;

		foreach ( $nav as $group ) {
			$count += isset( $group['sections'] ) ? count( (array) $group['sections'] ) : 0;
		}

		return $count >= 6 && '' !== $this->strings['search'];
	}

	/**
	 * Returns the DOM id of the search field.
	 *
	 * @since 2.21.0
	 *
	 * @return string Element id.
	 */
	private function search_id() {
		return 'lazybee-search-' . $this->slug_suffix();
	}

	/**
	 * Renders the search field in the top bar.
	 *
	 * Uses the collapsible search component of the Design System. Items are
	 * the elements marked with `data-lazybee-item`, groups are the section
	 * panels: a panel without a match is hidden, so one field searches across
	 * all sections. Items are selected by a single attribute, because the
	 * component appends `:not([hidden])` to the item selector, which would
	 * apply to the last part of a selector list only. The component's option
	 * to hide navigation rows is not used; the section switcher script dims
	 * them instead.
	 *
	 * @since 2.17.0
	 *
	 * @param array $nav Grouped navigation.
	 */
	private function search_field( array $nav ) {

		if ( ! $this->has_search( $nav ) ) {
			return;
		}

		$id    = $this->search_id();
		$empty = $id . '-empty';
		?>
		<label class="lbee-visually-hidden" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $this->strings['search'] ); ?></label>
		<div class="lbee-search lbee-search--collapsible lazybee-search"
			data-lbee-search
			data-lbee-search-collapsible
			data-lbee-search-target=".lbee-plugin-page__content"
			data-lbee-search-item="[data-lazybee-item]"
			data-lbee-search-group="[data-lazybee-panel]"
			data-lbee-search-empty="#<?php echo esc_attr( $empty ); ?>"
			data-lbee-search-label="<?php echo esc_attr( $this->strings['search_label'] ); ?>">
			<button type="button" class="lbee-search__toggle" data-lbee-search-toggle
				aria-expanded="false"
				aria-controls="<?php echo esc_attr( $id ); ?>"
				aria-label="<?php echo esc_attr( $this->strings['search'] ); ?>">
				<?php self::icon( 'search' ); ?>
			</button>
			<input type="search" id="<?php echo esc_attr( $id ); ?>" class="lbee-input"
				placeholder="<?php echo esc_attr( $this->strings['search'] ); ?>"
				autocomplete="off" spellcheck="false"
				aria-describedby="<?php echo esc_attr( $id ); ?>-status" />
			<button type="button" class="lbee-search__clear" data-lbee-search-clear hidden
				aria-label="<?php echo esc_attr( $this->strings['search_clear'] ); ?>">
				<?php self::icon( 'close' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Renders the live region and the empty state of the search.
	 *
	 * Both sit at the top of the filtered content. The live region must stay
	 * outside the search element, where its text would be read as part of the
	 * field.
	 *
	 * @since 2.21.0
	 *
	 * @param array $nav Grouped navigation.
	 */
	private function search_status( array $nav ) {

		if ( ! $this->has_search( $nav ) ) {
			return;
		}

		$id    = $this->search_id();
		$empty = $id . '-empty';
		?>
		<p class="lbee-search__status lbee-visually-hidden" id="<?php echo esc_attr( $id ); ?>-status" role="status" aria-live="polite"></p>
		<p class="lbee-field__hint" id="<?php echo esc_attr( $empty ); ?>" hidden><?php echo esc_html( $this->strings['search_empty'] ); ?></p>
		<?php
	}

	/**
	 * Returns the definition of one section.
	 *
	 * @since 2.17.0
	 *
	 * @param string $key Section key.
	 * @return array Section definition, or an empty array for an unknown key.
	 */
	private function section( $key ) {

		foreach ( $this->nav as $group ) {

			if ( ! isset( $group['sections'] ) ) {
				continue;
			}

			if ( isset( $group['sections'][ $key ] ) ) {
				return (array) $group['sections'][ $key ];
			}
		}

		return array();
	}

	/**
	 * Tells whether a navigation array has the grouped shape.
	 *
	 * Recognised by the `sections` key of the first entry.
	 *
	 * @since 2.17.0
	 *
	 * @param array $nav Navigation in either shape.
	 * @return bool True for the grouped shape.
	 */
	private static function is_grouped( array $nav ) {

		if ( ! $nav ) {
			return false;
		}

		$first = reset( $nav );

		return is_array( $first ) && isset( $first['sections'] );
	}

	/**
	 * Returns the DOM id of the section navigation.
	 *
	 * @since 2.17.0
	 *
	 * @return string Element id.
	 */
	private function nav_id() {
		return 'lazybee-nav-' . $this->slug_suffix();
	}

	/**
	 * Renders the tab row.
	 *
	 * @since 2.17.0
	 *
	 * @param array $tabs Sections in the flat shape.
	 */
	private function render_tabs( array $tabs ) {

		if ( ! $tabs ) {
			return;
		}
		?>
		<nav class="lbee-tabs lbee-plugin-page__tabs" data-lbee-simplebar aria-label="<?php echo esc_attr( $this->strings['tabs_label'] ); ?>">
			<?php $first = true; ?>
			<?php foreach ( $tabs as $key => $tab ) : ?>
				<a href="#<?php echo esc_attr( $key ); ?>" class="lbee-tab"<?php echo $first ? ' aria-current="page"' : ''; ?> data-lazybee-tab="<?php echo esc_attr( $key ); ?>">
					<?php
					if ( ! empty( $tab['icon'] ) ) {
						self::icon( $tab['icon'], 'lbee-tab__icon' );
					}
					echo esc_html( isset( $tab['label'] ) ? $tab['label'] : $key );
					?>
				</a>
				<?php $first = false; ?>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Renders the sidebar with one labelled section per group.
	 *
	 * Every item has a leading icon and a tooltip repeating its label, which
	 * the collapsed sidebar shows on hover and focus.
	 *
	 * @since 2.17.0
	 *
	 * @param array $groups Sections in the grouped shape.
	 */
	private function render_sidebar( array $groups ) {
		?>
		<nav class="lbee-sidebar lbee-app-shell__sidebar" id="<?php echo esc_attr( $this->nav_id() ); ?>" aria-label="<?php echo esc_attr( $this->strings['tabs_label'] ); ?>">
			<button type="button" class="lbee-sidebar__collapse-toggle" data-lbee-sidebar-toggle
				aria-pressed="false" aria-label="<?php echo esc_attr( $this->strings['collapse_nav'] ); ?>">
				<?php self::icon( 'heroicons:outline:chevron-left', 'lbee-nav-item__chevron' ); ?>
			</button>

			<?php $first = true; ?>
			<?php foreach ( $groups as $group ) : ?>
				<?php $sections = isset( $group['sections'] ) ? (array) $group['sections'] : array(); ?>
				<?php if ( ! $sections ) { continue; } ?>
				<div class="lbee-sidebar__section">
					<?php if ( ! empty( $group['label'] ) ) : ?>
						<h2 class="lbee-sidebar__heading"><?php echo esc_html( $group['label'] ); ?></h2>
					<?php endif; ?>
					<ul class="lbee-sidebar__list">
						<?php foreach ( $sections as $key => $section ) : ?>
							<?php $label = isset( $section['label'] ) ? $section['label'] : $key; ?>
							<li class="lbee-sidebar__item">
								<a href="#<?php echo esc_attr( $key ); ?>" class="lbee-nav-item"<?php echo $first ? ' aria-current="page"' : ''; ?> data-lazybee-tab="<?php echo esc_attr( $key ); ?>">
									<?php
									if ( ! empty( $section['icon'] ) ) {
										self::icon( $section['icon'], 'lbee-nav-item__icon' );
									}
									?>
									<span class="lbee-nav-item__label"><?php echo esc_html( $label ); ?></span>
									<?php
									// The counts are supplied by the plugin and omitted where it supplies none.
									?>
									<?php if ( ! empty( $section['total'] ) ) : ?>
										<span class="lbee-nav-item__count"><?php
										// No spaces around the slash, so the count cannot wrap.
										printf(
											'%s/%s',
											esc_html( number_format_i18n( (int) ( isset( $section['count'] ) ? $section['count'] : 0 ) ) ),
											esc_html( number_format_i18n( (int) $section['total'] ) )
										);
										?></span>
									<?php elseif ( ! empty( $section['count'] ) ) : ?>
										<span class="lbee-nav-item__count"><?php echo esc_html( number_format_i18n( (int) $section['count'] ) ); ?></span>
									<?php endif; ?>
								</a>
								<span class="lbee-nav-item__tooltip" aria-hidden="true"><?php echo esc_html( $label ); ?></span>
							</li>
							<?php $first = false; ?>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Prints the inline script that sets the sidebar mode before first paint.
	 *
	 * The script sets the breakpoints the Design System script reads when it
	 * is parsed, and computes the mode itself, because that script loads in
	 * the footer. The breakpoints are those of the WordPress admin menu,
	 * 960 and 782 pixels.
	 *
	 * @since 2.17.0
	 */
	private function sidebar_mode_snippet() {

		if ( ! $this->has_sidebar ) {
			return;
		}

		wp_print_inline_script_tag( 'window.lazybeeNavThresholds={drawer:"(max-width: 782px)",rail:"(max-width: 960px)"};try{var r=document.documentElement,q=window.lazybeeNavThresholds,c=localStorage.getItem("lbee-sidebar-collapsed")==="true",m=matchMedia(q.drawer).matches?"drawer":(matchMedia(q.rail).matches?"rail":(c?"rail":"expanded"));r.setAttribute("data-lbee-sidebar-mode",m);if(m==="rail")r.setAttribute("data-lbee-sidebar-collapsed","true");}catch(e){}' );
	}

	/**
	 * Opens one section panel and renders its heading.
	 *
	 * The heading and the optional intro come from the section definition
	 * passed to open().
	 *
	 * @since 2.17.0
	 *
	 * @param string $key    Panel key, matching a section key.
	 * @param bool   $hidden Optional. Whether the panel starts hidden. Default true.
	 * @param string $class  Optional. Additional class of the panel. Default empty.
	 */
	public function open_panel( $key, $hidden = true, $class = '' ) {
		printf(
			'<div class="lbee-stack lazybee-tab-panel%s" id="%s" data-lazybee-panel="%s"%s>',
			'' !== $class ? ' ' . esc_attr( $class ) : '',
			esc_attr( $key ),
			esc_attr( $key ),
			$hidden ? ' hidden' : ''
		);

		// The heading names the section, also while the sidebar is collapsed.
		$section = $this->section( $key );

		if ( ! empty( $section['label'] ) ) {
			printf(
				'<header class="lazybee-section"><h2 class="lbee-h3">%s</h2>%s</header>',
				esc_html( $section['label'] ),
				empty( $section['intro'] )
					? ''
					: '<p class="lazybee-section__intro">' . esc_html( $section['intro'] ) . '</p>'
			);
		}
	}

	/**
	 * Closes a section panel.
	 *
	 * @since 2.17.0
	 */
	public function close_panel() {
		echo '</div>';
	}

	/**
	 * Renders the save button of the screen.
	 *
	 * The label uses the WordPress core text domain on purpose.
	 *
	 * @since 2.17.0
	 */
	public function submit() {
		?>
		<?php
		// The row has its own class, which the sticky positioning targets.
		?>
		<div class="lbee-cluster lazybee-submit">
			<button type="submit" class="lbee-button"><?php echo esc_html( __( 'Save Changes' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain ?></button>
		</div>
		<?php
	}

	/**
	 * Renders one card per switch: title, description and the switch.
	 *
	 * Suited to a few settings that each need an explanation; switch_matrix()
	 * serves longer lists. The label of the switch repeats the title of the
	 * card.
	 *
	 * @since 2.17.0
	 *
	 * @param string $group    Option group, e.g. 'frontend'.
	 * @param array  $switches Switch definitions keyed by option key, each an array
	 *                         with `label`, `description` and optionally `icon`,
	 *                         `warning` and `notice` (an array with `message` and
	 *                         `variant`).
	 * @param array  $values   Full settings array, read as $values[ $group ][ $key ].
	 */
	public function switch_group( $group, array $switches, array $values ) {

		foreach ( $switches as $key => $meta ) {

			$field_id = $this->field_id( $group, $key );
			?>
			<section class="lbee-card" data-lazybee-item>
				<div class="lbee-card__header">
					<?php
					if ( ! empty( $meta['icon'] ) ) {
						self::icon( $meta['icon'], 'lbee-card__icon' );
					}
					?>
					<h2 class="lbee-card__title"><?php echo esc_html( $meta['label'] ); ?></h2>
				</div>
				<div class="lbee-card__body">
					<div class="lbee-stack">
						<?php if ( ! empty( $meta['description'] ) ) : ?>
							<p><?php echo wp_kses( $meta['description'], array( 'code' => array() ) ); ?></p>
						<?php endif; ?>
						<?php
						// A warning states what the setting costs.
						?>
						<?php if ( ! empty( $meta['warning'] ) ) : ?>
							<p class="lbee-inline-message lbee-inline-message--warning"><?php self::icon( 'heroicons:outline:exclamation-triangle', 'lbee-inline-message__icon' ); ?> <?php echo esc_html( $meta['warning'] ); ?></p>
						<?php endif; ?>
						<?php
						// A notice reports the current state of the switch. An unknown
						// variant renders the neutral style.
						?>
						<?php if ( ! empty( $meta['notice']['message'] ) ) : ?>
							<?php
							$notice_variant = (string) ( $meta['notice']['variant'] ?? '' );
							$notice_class   = in_array( $notice_variant, array( 'success', 'warning', 'danger', 'info' ), true )
								? ' lbee-inline-message--' . $notice_variant
								: '';
							?>
							<p class="lbee-inline-message<?php echo esc_attr( $notice_class ); ?>">
								<?php self::icon( 'warning' === $notice_variant ? 'warning' : 'info', 'lbee-inline-message__icon' ); ?>
								<?php echo esc_html( $meta['notice']['message'] ); ?>
							</p>
						<?php endif; ?>
						<div class="lbee-field">
							<?php
							self::switch_control(
								$this->field_name( $group, $key ),
								$field_id,
								! empty( $values[ $group ][ $key ] ),
								$meta['label']
							);
							?>
						</div>
					</div>
				</div>
			</section>
			<?php
		}
	}

	/**
	 * Renders many switches as one table inside one card.
	 *
	 * The setting name is the row header, and each switch repeats it as a
	 * visually hidden label.
	 *
	 * @since 2.17.0
	 *
	 * @param string $group    Option group.
	 * @param array  $switches Switch definitions keyed by option key, each an array
	 *                         with `label`, `description` and optionally `warning`.
	 * @param array  $values   Full settings array.
	 * @param array  $args {
	 *     Optional. Arguments of the card.
	 *
	 *     @type string $icon       Icon reference of the card.
	 *     @type string $title      Title of the card.
	 *     @type string $intro      Paragraph above the table.
	 *     @type string $switch_all Accessible name of the master switch in the
	 *                              table header. Default empty, which renders no
	 *                              master switch.
	 * }
	 */
	public function switch_matrix( $group, array $switches, array $values, array $args = array() ) {

		$args = array_merge(
			array(
				'icon'       => '',
				'title'      => '',
				'intro'      => '',
				'switch_all' => '',
			),
			$args
		);
		?>
		<section class="lbee-card" data-lazybee-item>
			<div class="lbee-card__header">
				<?php
				if ( '' !== $args['icon'] ) {
					self::icon( $args['icon'], 'lbee-card__icon' );
				}
				?>
				<h2 class="lbee-card__title"><?php echo esc_html( $args['title'] ); ?></h2>
			</div>
			<?php if ( '' !== $args['intro'] ) : ?>
				<div class="lbee-card__body">
					<p><?php echo esc_html( $args['intro'] ); ?></p>
				</div>
			<?php endif; ?>
			<div class="lbee-table-wrapper">
				<table class="lbee-table">
					<thead>
						<tr data-lazybee-item>
							<th scope="col" class="lbee-table__cell--switch"><?php self::switch_all( $args['switch_all'] ); ?></th>
							<th scope="col"><?php echo esc_html( $this->strings['col_option'] ); ?></th>
							<th scope="col"><?php echo esc_html( $this->strings['col_description'] ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $switches as $key => $meta ) : ?>
							<tr data-lazybee-item>
								<td class="lbee-table__cell--switch">
									<?php
									// A switch that another switch makes moot is disabled while that
									// one is on, server-side and live in the browser.
									$master = isset( $meta['disabled_by'] ) ? (string) $meta['disabled_by'] : '';
									self::switch_control(
										$this->field_name( $group, $key ),
										$this->field_id( $group, $key ),
										! empty( $values[ $group ][ $key ] ),
										$meta['label'],
										array(
											'hide_label' => true,
											'attrs'      => '' === $master ? array() : array(
												'data-lbee-disabled-by' => $this->field_id( $group, $master ),
												'disabled'              => ! empty( $values[ $group ][ $master ] ),
											),
										)
									);
									?>
								</td>
								<th scope="row"><?php echo esc_html( $meta['label'] ); ?></th>
								<td>
									<div class="lbee-stack" style="--lbee-stack-gap: var(--lbee-space-8);">
										<div><?php echo wp_kses( isset( $meta['description'] ) ? $meta['description'] : '', array( 'code' => array() ) ); ?></div>
										<?php
										// The same warning and notice switch_group() renders.
										?>
										<?php if ( ! empty( $meta['warning'] ) ) : ?>
											<p class="lbee-inline-message lbee-inline-message--warning"><?php self::icon( 'heroicons:outline:exclamation-triangle', 'lbee-inline-message__icon' ); ?> <?php echo esc_html( $meta['warning'] ); ?></p>
										<?php endif; ?>
										<?php if ( ! empty( $meta['notice']['message'] ) ) : ?>
											<?php
											$notice_variant = (string) ( $meta['notice']['variant'] ?? '' );
											$notice_class   = in_array( $notice_variant, array( 'success', 'warning', 'danger', 'info' ), true )
												? ' lbee-inline-message--' . $notice_variant
												: '';
											?>
											<p class="lbee-inline-message<?php echo esc_attr( $notice_class ); ?>">
												<?php self::icon( 'warning' === $notice_variant ? 'warning' : 'info', 'lbee-inline-message__icon' ); ?>
												<?php echo esc_html( $meta['notice']['message'] ); ?>
											</p>
										<?php endif; ?>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Returns the name attribute of a setting's input.
	 *
	 * @since 2.17.0
	 *
	 * @param string $group Option group.
	 * @param string $key   Option key.
	 * @return string Input name.
	 */
	private function field_name( $group, $key ) {
		return sprintf( '%s[%s][%s]', $this->option, $group, $key );
	}

	/**
	 * Returns the id attribute of a setting's input.
	 *
	 * @since 2.17.0
	 *
	 * @param string $group Option group.
	 * @param string $key   Option key.
	 * @return string Input id.
	 */
	private function field_id( $group, $key ) {
		return sprintf( '%s_%s_%s', $this->option, $group, $key );
	}

	/**
	 * Renders an on/off control: a switch inside a choice row.
	 *
	 * The control is a native checkbox with role="switch", which keeps
	 * keyboard and form behaviour intact.
	 *
	 * @since 2.17.0
	 *
	 * @param string $name    Name attribute of the input.
	 * @param string $id      Id attribute of the input.
	 * @param bool   $checked Whether the switch is on.
	 * @param string $label   Accessible name, also the visible label unless hidden.
	 * @param array  $args {
	 *     Optional. Further arguments.
	 *
	 *     @type string $described_by Id of a hint element for aria-describedby.
	 *     @type array  $attrs        Additional attributes. True renders a bare
	 *                                attribute, false omits it.
	 *     @type bool   $hide_label   Whether to hide the label visually. Default false.
	 *     @type string $value        Submitted value. Default '1'.
	 * }
	 */
	public static function switch_control( $name, $id, $checked, $label, array $args = array() ) {

		$args = array_merge(
			array(
				'described_by' => '',
				'attrs'        => array(),
				'hide_label'   => false,
				'value'        => '1',
			),
			$args
		);

		$attrs = $args['attrs'];

		// A value passed inside $attrs is still accepted.
		if ( isset( $attrs['value'] ) ) {
			$args['value'] = $attrs['value'];
			unset( $attrs['value'] );
		}

		$attr_html = '';

		foreach ( $attrs as $attr_name => $attr_value ) {
			if ( false === $attr_value ) {
				continue;
			}
			$attr_html .= true === $attr_value
				? ' ' . esc_attr( $attr_name )
				: ' ' . esc_attr( $attr_name ) . '="' . esc_attr( $attr_value ) . '"';
		}
		?>
		<label class="lbee-choice" for="<?php echo esc_attr( $id ); ?>">
			<input
				type="checkbox"
				role="switch"
				class="lbee-switch"
				name="<?php echo esc_attr( $name ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				value="<?php echo esc_attr( $args['value'] ); ?>"
				<?php checked( $checked ); ?>
				<?php echo '' !== $args['described_by'] ? 'aria-describedby="' . esc_attr( $args['described_by'] ) . '"' : ''; ?>
				<?php echo $attr_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above ?>
			/>
			<span <?php echo $args['hide_label'] ? 'class="lbee-visually-hidden"' : ''; ?>><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * Renders the master switch of a switch matrix, for the header cell of its column.
	 *
	 * The Design System script switches every row of the column with it. The
	 * input has no name: it is a control over the column, is never submitted
	 * and never counted as a setting. An empty label renders nothing.
	 *
	 * @since 2.17.0
	 *
	 * @param string $label Accessible name, visually hidden and already translated.
	 * @param string $id    Optional. Id attribute of the input. Default empty.
	 */
	public static function switch_all( $label, $id = '' ) {

		if ( '' === (string) $label ) {
			return;
		}
		?>
		<label class="lbee-choice">
			<input
				type="checkbox"
				role="switch"
				class="lbee-switch"
				<?php echo '' !== (string) $id ? 'id="' . esc_attr( $id ) . '"' : ''; ?>
				data-lbee-switch-all
			/>
			<span class="lbee-visually-hidden"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * Renders a Design System icon by reference.
	 *
	 * The icon helper is loaded on first use from the Design System bundle of
	 * the loaded library copy.
	 *
	 * @since 2.17.0
	 *
	 * @param string $ref   Icon alias or full id.
	 * @param string $class Optional. Additional classes. Default empty.
	 * @param array  $attrs Optional. Additional attributes. Default empty.
	 */
	public static function icon( $ref, $class = '', array $attrs = array() ) {

		// The helper sits in the plugin directory of the loaded library copy.
		$helper = dirname( \Lazybee\Core\Core::dir(), 2 ) . '/assets/lazybee/php/lazybee-icons.php';

		if ( ! function_exists( 'lazybee_icon' ) && is_readable( $helper ) ) {
			require_once $helper;
		}

		// The icon directories of every registered plugin are added once per
		// request, so a plugin can ship only the icons it uses.
		static $paths_added = false;

		if ( ! $paths_added && function_exists( 'lazybee_icons_add_path' ) ) {

			$paths_added = true;

			// The bundle of the loaded copy comes first. It holds the complete set.
			$core_icons = \Lazybee\Core\Core::assets_path( 'icons' );

			if ( '' !== $core_icons && is_dir( $core_icons ) ) {
				lazybee_icons_add_path( $core_icons );
			}

			foreach ( \Lazybee\Core\Registry::all() as $plugin ) {

				$dir = ! empty( $plugin['icons'] )
					? $plugin['icons']
					// A plugin that registers no icon directory may still ship
					// one at the conventional path.
					: \Lazybee\Core\Registry::dir( $plugin ) . '/assets/lazybee/icons';

				if ( is_dir( $dir ) ) {
					lazybee_icons_add_path( $dir );
				}
			}
		}

		if ( function_exists( 'lazybee_icon' ) ) {
			echo lazybee_icon( $ref, array( 'class' => $class, 'attrs' => $attrs ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper returns escaped SVG markup
		}
	}

	/**
	 * Returns the name shown next to the word mark.
	 *
	 * The word mark already says lazybee, so the family name in front of the
	 * title is left out: "Lazybee ACF" becomes "ACF", "Lazybee / Overview"
	 * becomes "Overview". A title that is only the family name gives an empty
	 * label.
	 *
	 * @since 0.1.0
	 * @since 0.1.2 Returns an empty string for a title that is only the family name.
	 *
	 * @return string Label.
	 */
	private function brand_label() {

		$label = preg_replace( '/^Lazybee(?:\s*\/\s*|\s+|$)/u', '', $this->title );

		return trim( (string) $label );
	}

	/**
	 * Renders the Lazybee logo of the top bar as inline SVG.
	 *
	 * The logo carries the word mark, so it is the accessible name of the
	 * brand. The word mark and the speed lines follow the text colour, which
	 * keeps them readable in dark mode; the bee keeps its own colours.
	 *
	 * @since 2.17.0
	 * @since 0.1.2 Shows the Lazybee logo with the word mark.
	 */
	private function brand_mark() {
		?>
		<span class="lbee-topbar__brand-mark lbee-topbar__brand-mark--logo">
			<svg class="lbee-logo lbee-logo--pos" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 197.329" role="img" aria-label="lazybee" focusable="false"><g><path d="M463.119,115.592H463.119c0-1.794,1.454-3.248,3.247-3.248h21.271c1.793,0,3.247,1.454,3.247,3.248h0c0,1.793-1.454,3.247-3.247,3.247h-21.271C464.573,118.839,463.119,117.385,463.119,115.592Z" fill="#181818"/><path d="M449.66,130.98H449.66c0-1.794,1.533-3.247,3.424-3.247h28.278c1.89,0,3.423,1.453,3.423,3.247h0c0,1.793-1.533,3.247-3.423,3.247h-28.278C451.193,134.227,449.66,132.773,449.66,130.98Z" fill="#181818"/><path d="M459.637,146.027H459.637c0-1.793,1.454-3.247,3.247-3.247h16.303c1.793,0,3.247,1.454,3.247,3.247h0c0,1.794-1.454,3.247-3.247,3.247h-16.303C461.091,149.274,459.637,147.821,459.637,146.027Z" fill="#181818"/><path d="M607.922,93.909c-3.95-8.647-11.503-13.458-16.77-14.95-1.174-.333-2.411-.635-3.69-.904,2.13-9.637,9.204-12.338,10.783-12.827,3.678.773,6.375.558,8.237-.655,1.263-.823,2.065-2.055,2.384-3.663.314-1.581.011-3.134-.853-4.372-.692-.992-2.095-2.265-4.843-2.696-8.182-1.286-15.222,5.409-17.87,8.345-3.13,3.471-5.693,9.846-6.758,14.676-2.377-.134-4.806-.127-7.251.019-.149-2.168-.133-5.87.978-10.366,1.487-6.013,5.739-8.872,7.046-9.624,5.353.734,7.281-2.04,7.957-3.797.467-1.215.63-3.266-.451-5.047-.682-1.122-2.101-2.528-4.993-2.854-6.342-.711-13.201,5.027-17.059,14.29-2.503,6.009-3.33,12.812-2.298,18.536-1.559.314-3.106.686-4.628,1.113,2.235-12.299-.691-24.348-8.906-36.748-9.294-14.03-21.164-16.612-27.412-16.903-8.046-.367-15.518,2.479-19.517,7.444-4.926,6.117-4.047,12.728-3.405,17.556l.055.422c-13.366-3.676-24.27-1.119-33.318,7.81-4.019,3.965-5.837,10.093-4.99,16.814,1.193,9.466,7.31,18.063,16.782,23.587,11.579,6.752,21.522,8.47,29.923,8.876-7.739,8.781-14.024,22.019-8.833,33.89.042.097.617,1.333.617,1.333-.331,1.26-2.726,5.782-8.591,14.857-.682,1.055-.598,2.413.208,3.377.808.965,2.133,1.286,3.292.799,4.055-1.699,13.254-5.555,15.786-5.808,8.603,6.896,20.109,10.594,32.788,10.594q2.004,0,4.045-.124c22.808-1.386,48.662-20.914,60.136-45.421C612.366,108.964,610.511,99.578,607.922,93.909Z" fill="#181818"/><path d="M509.358,39.013c6.985-6.692,18.031-6.079,27.367,3.044,7.475,7.305,14.783,19.978,12.771,38.711-.459,4.271-3.67,5.541-3.67,5.541-1.122.472-1.893-.266-2.507-1.317-5.172-8.865-13.204-16.692-25.552-23.753C506.224,54.638,502.374,45.704,509.358,39.013Z" fill="#fff"/><path d="M478.117,88.655c-15.294-13.174-6.192-25.023-.174-28.594,6.776-4.022,21.159-4.325,39.153,9.06,15.435,11.482,22.143,20.688,20.634,22.428-2.146,2.476-9.606,6.695-21.446,7.524C504.433,99.903,488.199,97.339,478.117,88.655Z" fill="#fff"/><path d="M553.445,155.687c-1.552,1.016-6.008,2.868-17.17,1.878-1.621-.144-3.135-.863-4.289-2.011-3.22-3.201-9.813-10.359-12.816-17.982-3.947-10.023-6.604-19.851-4.568-24.287.763-2.015,5.918-8.73,14.398-9.682.64-.072,1.205.418,1.202,1.062-.027,5.293-.03,15.91,5.16,26.315,5.399,10.823,12.064,18.124,18.156,23.529C553.884,154.834,553.855,155.418,553.445,155.687Z" fill="#fff203"/><path d="M583.794,137.63c-1.296,1.729-5.225,6.485-11.398,9.745-.924.488-2.031.475-2.93-.058-3.598-2.133-13.168-8.517-18.859-18.995-7.111-13.095-9.879-25.87-8.697-29.249,1.416-4.045,8.842-8.536,14.469-10.377.654-.214,1.285.44,1.194,1.122-.485,3.662-1.115,14.342,5.655,25.546,8.024,13.28,14.795,18.112,20.344,21.223C583.948,136.798,584.052,137.285,583.794,137.63Z" fill="#fff203"/><path d="M584.921,107.315c-2.17.691-4.845-1.627-5.976-5.178-1.131-3.55-.289-6.988,1.881-7.679s4.845,1.627,5.976,5.177C587.933,103.185,587.09,106.624,584.921,107.315Z" fill="#fff"/><path d="M598.081,103.683c-1.979.524-4.279-1.676-5.136-4.915-.858-3.239.052-6.289,2.031-6.813s4.278,1.677,5.136,4.915C600.969,100.109,600.06,103.159,598.081,103.683Z" fill="#fff"/></g><g><path d="M51.202,138.864c-.931-.657-2.125-.818-3.195-.435-.839.301-1.612.511-2.303.625-.691.117-1.359.175-1.987.175-1.25,0-1.594-.419-1.763-.625-.18-.217-.763-1.139-.763-3.91v-66.066c0-1.933-1.567-3.5-3.5-3.5h-4.575c-1.933,0-3.5,1.567-3.5,3.5v66.847c0,4.932,1.061,8.562,3.244,11.098,2.254,2.622,5.507,4.008,9.406,4.008,1.333,0,2.702-.133,4.07-.398,1.337-.259,2.709-.65,4.078-1.163,1.367-.512,2.272-1.818,2.272-3.278v-4.017C52.686,140.586,52.132,139.519,51.202,138.864Z" fill="#181818"/><path d="M84.629,87.224c-4.962,0-9.464.939-13.381,2.792-3.956,1.871-7.563,4.927-10.72,9.08-1.133,1.491-.893,3.609.545,4.807l3.347,2.79c.732.61,1.684.898,2.623.791.945-.104,1.807-.587,2.388-1.34,2.2-2.848,4.51-4.904,6.864-6.112,2.315-1.187,5.043-1.79,8.111-1.79,4.61,0,7.883,1.099,10.002,3.357,2.041,2.179,3.126,5.525,3.23,9.954h-14.571c-3.407,0-6.582.285-9.439.847-3.11.614-5.906,1.782-8.295,3.463-2.163,1.504-3.936,3.529-5.269,6.014-1.351,2.513-2.036,5.511-2.036,8.911,0,3.921.947,7.434,2.814,10.439,1.882,3.031,4.6,5.391,8.076,7.016,3.317,1.552,7.289,2.338,11.805,2.338s8.731-1.042,12.543-3.098q2.463-1.328,4.57-3.144l.033,2.128c.03,1.912,1.589,3.445,3.5,3.445h4.464c1.932,0,3.5-1.567,3.5-3.5v-34.149c0-7.915-2.18-14.131-6.481-18.477C98.541,89.432,92.41,87.224,84.629,87.224ZM81.17,139.787c-3.815,0-6.771-.865-8.787-2.574-1.896-1.606-2.779-3.612-2.779-6.313,0-1.5.26-2.755.771-3.73.543-1.033,1.221-1.891,2.074-2.618,1.209-.795,2.714-1.37,4.475-1.711,2.077-.402,4.369-.605,6.813-.605h13.909v.294c0,3.342-.738,6.233-2.257,8.837-1.54,2.638-3.516,4.663-6.044,6.192C86.868,139.058,84.194,139.787,81.17,139.787Z" fill="#181818"/><path d="M164.755,87.894h-41.514c-1.933,0-3.5,1.567-3.5,3.5v3.906c0,1.933,1.567,3.5,3.5,3.5h29.129l-33.742,41.498c-.507.624-.785,1.404-.785,2.208v3.906c0,1.933,1.568,3.5,3.5,3.5h42.966c1.933,0,3.5-1.567,3.5-3.5v-3.906c0-1.933-1.567-3.5-3.5-3.5h-30.056l33.226-41.173c.502-.623.776-1.399.776-2.198v-4.241C168.255,89.461,166.688,87.894,164.755,87.894Z" fill="#181818"/><path d="M227.484,87.894h-5.245c-1.438,0-2.729.878-3.256,2.215l-16.162,40.964-16.162-40.964c-.528-1.337-1.819-2.215-3.256-2.215h-5.246c-1.167,0-2.258.582-2.907,1.552-.651.969-.774,2.199-.33,3.279l21.662,52.684-9.163,22.329c-.443,1.079-.319,2.308.331,3.277.65.97,1.74,1.551,2.907,1.551h5.021c1.421,0,2.7-.859,3.24-2.174l31.805-77.672c.442-1.079.318-2.308-.333-3.276C229.74,88.475,228.65,87.894,227.484,87.894Z" fill="#181818"/><path d="M283.188,91.331c-4.344-2.725-9.25-4.107-14.582-4.107-4.249,0-8.191.894-11.721,2.658-2.204,1.102-4.206,2.48-5.982,4.115v-25.369c0-1.933-1.567-3.5-3.5-3.5h-4.576c-1.933,0-3.5,1.567-3.5,3.5v77.784c0,1.933,1.567,3.5,3.5,3.5h4.576c1.933,0,3.5-1.567,3.5-3.5v-2.614c1.765,1.606,3.742,2.965,5.911,4.063,3.566,1.805,7.534,2.72,11.792,2.72,5.5,0,10.495-1.427,14.847-4.244,4.307-2.786,7.724-6.665,10.157-11.528,2.393-4.785,3.605-10.155,3.605-15.962,0-6.055-1.261-11.522-3.751-16.25C290.953,97.825,287.496,94.034,283.188,91.331ZM285.529,118.847c0,3.969-.796,7.573-2.364,10.71-1.552,3.1-3.609,5.44-6.29,7.155-2.647,1.694-5.571,2.517-8.939,2.517s-6.262-.82-8.868-2.508c-2.642-1.708-4.663-4.043-6.179-7.138-1.54-3.144-2.321-6.756-2.321-10.736,0-4.043.776-7.647,2.308-10.71,1.52-3.04,3.554-5.37,6.216-7.124,2.604-1.714,5.496-2.548,8.844-2.548s6.271.837,8.915,2.558c2.701,1.76,4.772,4.095,6.326,7.139C284.738,111.22,285.529,114.815,285.529,118.847Z" fill="#181818"/><path d="M353.464,96.631c-2.136-2.788-4.942-5.075-8.339-6.798-3.423-1.731-7.578-2.609-12.35-2.609-4.171,0-8.016.854-11.425,2.538-3.406,1.681-6.314,4.063-8.644,7.083-2.257,2.927-4.007,6.356-5.201,10.19-1.179,3.779-1.778,7.904-1.778,12.259s.623,8.476,1.851,12.199c1.251,3.794,3.08,7.147,5.435,9.963,2.407,2.885,5.395,5.154,8.876,6.744,3.457,1.58,7.42,2.381,11.779,2.381,3.165,0,6.07-.314,8.634-.935,2.657-.643,5.23-1.723,7.648-3.208,2.362-1.45,4.715-3.382,6.993-5.742.667-.691,1.02-1.627.977-2.586-.042-.96-.477-1.86-1.203-2.489l-3.347-2.902c-1.416-1.228-3.549-1.123-4.836.239-2.261,2.39-4.497,4.07-6.647,4.991-2.155.924-4.883,1.392-8.107,1.392-5.027,0-8.879-1.587-11.78-4.852-2.404-2.703-3.872-6.44-4.383-11.138h38.036c1.744,0,3.223-1.284,3.466-3.011.09-.638.154-1.442.198-2.467.038-.943.059-1.843.059-2.709,0-3.057-.457-6.23-1.36-9.432C357.081,102.417,355.549,99.356,353.464,96.631ZM317.785,112.781c.431-2.206,1.1-4.232,2.002-6.054,1.337-2.707,3.087-4.766,5.349-6.295,2.182-1.474,4.717-2.19,7.75-2.19,2.866,0,5.256.461,7.103,1.369,1.871.922,3.33,2.088,4.457,3.562,1.197,1.565,2.099,3.29,2.681,5.124.488,1.544.779,3.048.868,4.484H317.785Z" fill="#181818"/><path d="M420.109,105.732c-.936-3.315-2.467-6.376-4.552-9.101-2.137-2.788-4.942-5.075-8.34-6.798-3.422-1.731-7.577-2.609-12.349-2.609-4.171,0-8.016.854-11.426,2.538-3.406,1.681-6.314,4.064-8.644,7.083-2.255,2.926-4.005,6.354-5.201,10.191-1.179,3.78-1.777,7.904-1.777,12.258s.623,8.476,1.85,12.198c1.25,3.792,3.079,7.145,5.436,9.964,2.407,2.885,5.395,5.154,8.876,6.744,3.457,1.58,7.42,2.381,11.778,2.381,3.165,0,6.071-.314,8.635-.935,2.656-.643,5.23-1.723,7.648-3.208,2.362-1.45,4.714-3.382,6.993-5.742.667-.691,1.02-1.627.977-2.586-.042-.96-.477-1.86-1.203-2.489l-3.348-2.902c-1.416-1.228-3.548-1.123-4.835.239-2.261,2.39-4.498,4.07-6.647,4.991-2.155.924-4.883,1.392-8.108,1.392-5.026,0-8.879-1.587-11.781-4.852-2.403-2.703-3.871-6.44-4.381-11.138h38.035c1.742,0,3.218-1.28,3.465-3.005.088-.625.154-1.43.2-2.473.038-.943.058-1.843.058-2.709C421.468,112.107,421.011,108.934,420.109,105.732ZM379.878,112.781c.43-2.205,1.1-4.231,2.001-6.054,1.338-2.708,3.087-4.766,5.35-6.295,2.182-1.474,4.717-2.19,7.75-2.19,2.864,0,5.255.461,7.102,1.369,1.873.923,3.331,2.088,4.458,3.563,1.197,1.564,2.098,3.288,2.679,5.124.49,1.542.78,3.046.869,4.483C410.087,112.781,379.878,112.781,379.878,112.781Z" fill="#181818"/></g></svg><svg class="lbee-logo lbee-logo--neg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 197.329" role="img" aria-label="lazybee" focusable="false"><g><path d="M612.47,91.832c-4.28-9.371-12.228-14.945-18.372-17.172,1.48-2.419,3.371-3.659,4.638-4.259,4.319.672,7.75.136,10.474-1.639,2.401-1.562,3.978-3.941,4.562-6.881.58-2.929-.01-5.843-1.66-8.206-1.249-1.789-3.679-4.068-8.167-4.773-3.721-.584-7.52-.024-11.319,1.662-.059-1.514-.439-3.31-1.532-5.112-1.786-2.939-4.878-4.795-8.709-5.227-8.217-.933-16.417,5.06-21.349,15.361-1.733-5.298-4.348-10.556-7.93-15.963-10.515-15.871-24.157-18.801-31.352-19.135-9.604-.472-18.657,3.112-23.64,9.301-4.288,5.325-5.053,10.774-5.021,14.884-12.092-1.585-22.606,1.938-31.265,10.483-5.136,5.067-7.483,12.72-6.439,20.997,1.389,11.023,8.397,20.966,19.224,27.281,2.549,1.486,5.11,2.778,7.694,3.91h-15.941c-4.547,0-8.247,3.699-8.247,8.247,0,3.052,1.67,5.716,4.14,7.142h-9.176c-4.644,0-8.423,3.699-8.423,8.247s3.779,8.247,8.423,8.247h5.144c-2.166,1.488-3.59,3.979-3.59,6.8,0,4.548,3.699,8.247,8.247,8.247h23.861c-.226.352-.456.71-.696,1.082-1.88,2.907-1.649,6.644.573,9.3,2.221,2.658,5.863,3.543,9.064,2.2,7.255-3.04,10.898-4.398,12.726-4.996,9.164,6.566,21.171,10.174,33.91,10.174,1.44,0,2.903-.045,4.349-.134,24.498-1.489,52.167-22.25,64.36-48.292C617.704,109.354,615.497,98.46,612.47,91.832Z" fill="#fff"/><path d="M463.119,115.591H463.119c0-1.793,1.454-3.247,3.247-3.247h21.27c1.794,0,3.247,1.454,3.247,3.247h0c0,1.793-1.453,3.247-3.247,3.247h-21.27C464.573,118.838,463.119,117.384,463.119,115.591Z" fill="#181818"/><path d="M449.66,130.979H449.66c0-1.793,1.533-3.247,3.423-3.247h28.278c1.891,0,3.423,1.454,3.423,3.247h0c0,1.793-1.532,3.247-3.423,3.247h-28.278C451.193,134.226,449.66,132.772,449.66,130.979Z" fill="#181818"/><path d="M459.636,146.027H459.636c0-1.794,1.454-3.247,3.247-3.247h16.303c1.794,0,3.247,1.453,3.247,3.247h0c0,1.793-1.453,3.247-3.247,3.247h-16.303C461.09,149.274,459.636,147.82,459.636,146.027Z" fill="#181818"/><path d="M607.921,93.909c-3.95-8.648-11.502-13.459-16.77-14.951-1.174-.332-2.41-.635-3.69-.904,2.131-9.637,9.205-12.338,10.784-12.826,3.677.773,6.374.557,8.236-.656,1.263-.822,2.066-2.055,2.385-3.663.314-1.581.011-3.133-.854-4.372-.692-.991-2.095-2.264-4.843-2.696-8.181-1.285-15.221,5.409-17.87,8.346-3.13,3.47-5.692,9.845-6.757,14.675-2.378-.133-4.806-.127-7.252.019-.149-2.168-.132-5.87.979-10.365,1.486-6.013,5.739-8.872,7.045-9.625,5.354.734,7.281-2.039,7.958-3.797.467-1.214.629-3.265-.452-5.046-.681-1.123-2.1-2.528-4.992-2.854-6.343-.712-13.202,5.027-17.06,14.29-2.503,6.008-3.329,12.811-2.297,18.535-1.56.314-3.106.686-4.628,1.113,2.234-12.298-.691-24.348-8.906-36.748-9.294-14.029-21.164-16.612-27.413-16.902-8.046-.368-15.517,2.478-19.516,7.443-4.927,6.117-4.047,12.728-3.405,17.556l.055.422c-13.367-3.676-24.27-1.118-33.319,7.811-4.018,3.964-5.837,10.093-4.99,16.813,1.194,9.466,7.31,18.063,16.783,23.587,11.578,6.752,21.522,8.471,29.923,8.877-7.739,8.781-14.024,22.018-8.833,33.89.042.096.616,1.332.616,1.332-.33,1.26-2.725,5.782-8.59,14.857-.683,1.056-.599,2.413.208,3.377.808.965,2.132,1.287,3.291.799,4.055-1.699,13.254-5.555,15.786-5.808,8.604,6.896,20.109,10.595,32.789,10.595q2.004,0,4.045-.124c22.808-1.387,48.661-20.914,60.136-45.422C612.366,108.964,610.51,99.578,607.921,93.909Z" fill="#181818"/><path d="M509.358,39.012c6.984-6.692,18.031-6.078,27.366,3.044,7.476,7.305,14.784,19.978,12.771,38.711-.459,4.271-3.669,5.541-3.669,5.541-1.122.472-1.894-.266-2.507-1.317-5.173-8.865-13.205-16.692-25.552-23.753C506.223,54.637,502.373,45.704,509.358,39.012Z" fill="#fff"/><path d="M478.117,88.654c-15.294-13.174-6.192-25.022-.175-28.594,6.777-4.022,21.16-4.325,39.153,9.06,15.435,11.483,22.144,20.688,20.635,22.429-2.147,2.475-9.607,6.694-21.447,7.524C504.433,99.903,488.199,97.338,478.117,88.654Z" fill="#fff"/><path d="M553.445,155.686c-1.553,1.017-6.009,2.869-17.17,1.878-1.621-.144-3.135-.863-4.289-2.01-3.221-3.202-9.814-10.36-12.816-17.982-3.948-10.024-6.604-19.852-4.569-24.288.763-2.014,5.919-8.729,14.398-9.682.64-.072,1.206.418,1.203,1.062-.028,5.293-.031,15.911,5.159,26.315,5.399,10.823,12.064,18.124,18.156,23.53C553.884,154.834,553.854,155.418,553.445,155.686Z" fill="#fff203"/><path d="M583.793,137.629c-1.296,1.729-5.224,6.485-11.398,9.745-.924.488-2.03.475-2.929-.058-3.598-2.133-13.169-8.517-18.859-18.995-7.112-13.095-9.88-25.87-8.697-29.248,1.415-4.045,8.842-8.537,14.468-10.378.654-.214,1.286.44,1.195,1.123-.485,3.661-1.115,14.342,5.654,25.545,8.024,13.281,14.795,18.113,20.345,21.223C583.948,136.797,584.052,137.284,583.793,137.629Z" fill="#fff203"/><path d="M584.92,107.314c-2.169.691-4.845-1.627-5.976-5.177-1.131-3.55-.288-6.989,1.881-7.68s4.846,1.627,5.976,5.177C587.932,103.185,587.09,106.623,584.92,107.314Z" fill="#fff"/><path d="M598.08,103.683c-1.979.524-4.279-1.677-5.136-4.916-.857-3.238.052-6.288,2.031-6.812,1.979-.524,4.279,1.676,5.136,4.915C600.969,100.108,600.059,103.159,598.08,103.683Z" fill="#fff"/></g><g><path d="M51.202,138.864c-.931-.656-2.125-.818-3.194-.434-.84.3-1.613.51-2.304.625-.691.116-1.359.175-1.986.175-1.25,0-1.595-.419-1.764-.625-.18-.217-.763-1.14-.763-3.911v-66.066c0-1.933-1.567-3.5-3.5-3.5h-4.575c-1.933,0-3.5,1.567-3.5,3.5v66.848c0,4.931,1.062,8.562,3.244,11.097,2.254,2.622,5.507,4.009,9.406,4.009,1.333,0,2.703-.134,4.07-.399,1.338-.259,2.709-.65,4.078-1.162,1.367-.513,2.272-1.819,2.272-3.278v-4.018C52.686,140.586,52.133,139.519,51.202,138.864Z" fill="#fff"/><path d="M84.63,87.225c-4.963,0-9.465.939-13.382,2.791-3.956,1.872-7.563,4.927-10.72,9.081-1.133,1.49-.892,3.608.545,4.806l3.348,2.79c.731.61,1.683.898,2.622.791.945-.104,1.807-.587,2.388-1.339,2.201-2.849,4.51-4.905,6.864-6.113,2.315-1.187,5.044-1.79,8.111-1.79,4.61,0,7.883,1.099,10.002,3.357,2.041,2.179,3.126,5.525,3.23,9.954h-14.571c-3.407,0-6.582.285-9.438.847-3.111.614-5.907,1.783-8.296,3.463-2.162,1.504-3.936,3.529-5.269,6.015-1.35,2.513-2.036,5.511-2.036,8.911,0,3.921.947,7.433,2.815,10.439,1.881,3.03,4.599,5.391,8.075,7.015,3.317,1.552,7.289,2.339,11.805,2.339s8.731-1.042,12.543-3.099q2.463-1.328,4.57-3.144l.033,2.128c.03,1.912,1.589,3.445,3.5,3.445h4.464c1.932,0,3.5-1.567,3.5-3.5v-34.149c0-7.915-2.18-14.131-6.481-18.477C98.541,89.432,92.41,87.225,84.63,87.225ZM81.17,139.788c-3.815,0-6.771-.866-8.786-2.575-1.897-1.606-2.78-3.612-2.78-6.313,0-1.5.26-2.755.771-3.73.543-1.033,1.221-1.891,2.074-2.618,1.209-.795,2.714-1.369,4.476-1.711,2.076-.401,4.368-.605,6.812-.605h13.909v.294c0,3.343-.738,6.234-2.257,8.837-1.54,2.638-3.516,4.663-6.044,6.192C86.868,139.059,84.194,139.788,81.17,139.788Z" fill="#fff"/><path d="M164.756,87.894h-41.515c-1.933,0-3.5,1.567-3.5,3.5v3.906c0,1.933,1.567,3.5,3.5,3.5h29.129l-33.742,41.498c-.507.624-.784,1.404-.784,2.208v3.906c0,1.933,1.567,3.5,3.5,3.5h42.965c1.933,0,3.5-1.567,3.5-3.5v-3.906c0-1.933-1.567-3.5-3.5-3.5h-30.055l33.225-41.173c.502-.622.777-1.398.777-2.198v-4.241C168.256,89.461,166.688,87.894,164.756,87.894Z" fill="#fff"/><path d="M227.484,87.894h-5.245c-1.437,0-2.728.879-3.256,2.215l-16.162,40.964-16.162-40.964c-.527-1.336-1.818-2.215-3.256-2.215h-5.246c-1.167,0-2.258.582-2.907,1.552-.651.97-.774,2.2-.33,3.279l21.662,52.684-9.163,22.329c-.443,1.079-.319,2.308.331,3.278.65.969,1.74,1.55,2.907,1.55h5.021c1.421,0,2.701-.858,3.24-2.173l31.805-77.673c.442-1.079.318-2.308-.333-3.276C229.74,88.475,228.65,87.894,227.484,87.894Z" fill="#fff"/><path d="M283.188,91.331c-4.343-2.725-9.25-4.106-14.582-4.106-4.249,0-8.191.894-11.72,2.657-2.205,1.102-4.207,2.48-5.983,4.115v-25.369c0-1.933-1.567-3.5-3.5-3.5h-4.576c-1.933,0-3.5,1.567-3.5,3.5v77.784c0,1.933,1.567,3.5,3.5,3.5h4.576c1.933,0,3.5-1.567,3.5-3.5v-2.614c1.765,1.606,3.742,2.965,5.911,4.063,3.567,1.805,7.534,2.721,11.792,2.721,5.5,0,10.495-1.428,14.847-4.245,4.308-2.786,7.725-6.665,10.157-11.528,2.393-4.785,3.606-10.155,3.606-15.962,0-6.054-1.262-11.522-3.751-16.249C290.953,97.825,287.496,94.035,283.188,91.331ZM285.529,118.847c0,3.969-.796,7.573-2.364,10.71-1.552,3.1-3.609,5.441-6.29,7.155-2.647,1.694-5.571,2.518-8.939,2.518s-6.261-.82-8.868-2.508c-2.641-1.709-4.663-4.044-6.179-7.138-1.54-3.144-2.321-6.756-2.321-10.737,0-4.043.777-7.646,2.308-10.71,1.52-3.039,3.554-5.37,6.217-7.124,2.603-1.714,5.496-2.548,8.843-2.548s6.271.837,8.915,2.558c2.702,1.76,4.772,4.096,6.327,7.14C284.738,111.221,285.529,114.815,285.529,118.847Z" fill="#fff"/><path d="M353.465,96.631c-2.137-2.788-4.943-5.075-8.34-6.797-3.423-1.731-7.577-2.609-12.35-2.609-4.171,0-8.015.854-11.425,2.537-3.406,1.681-6.314,4.064-8.644,7.084-2.257,2.926-4.007,6.355-5.2,10.189-1.18,3.78-1.779,7.904-1.779,12.259s.623,8.476,1.851,12.2c1.251,3.793,3.08,7.146,5.435,9.963,2.408,2.884,5.395,5.153,8.876,6.743,3.457,1.58,7.42,2.382,11.779,2.382,3.165,0,6.07-.315,8.635-.935,2.656-.644,5.229-1.724,7.647-3.209,2.362-1.45,4.715-3.381,6.993-5.742.667-.691,1.021-1.627.978-2.586-.042-.96-.478-1.86-1.203-2.489l-3.348-2.902c-1.416-1.228-3.549-1.123-4.836.24-2.261,2.39-4.497,4.069-6.647,4.991-2.155.923-4.882,1.391-8.107,1.391-5.026,0-8.879-1.587-11.78-4.852-2.404-2.703-3.872-6.44-4.383-11.137h38.036c1.744,0,3.223-1.285,3.466-3.012.09-.637.154-1.442.198-2.467.038-.942.059-1.843.059-2.708,0-3.058-.457-6.231-1.36-9.433C357.081,102.418,355.55,99.357,353.465,96.631ZM317.785,112.781c.432-2.205,1.101-4.232,2.002-6.054,1.337-2.706,3.087-4.766,5.35-6.294,2.181-1.474,4.716-2.191,7.75-2.191,2.865,0,5.255.461,7.102,1.369,1.871.922,3.33,2.088,4.457,3.562,1.197,1.565,2.099,3.29,2.681,5.124.488,1.544.779,3.048.868,4.484H317.785Z" fill="#fff"/><path d="M420.109,105.732c-.935-3.314-2.467-6.375-4.552-9.101-2.136-2.788-4.942-5.075-8.339-6.797-3.423-1.731-7.578-2.609-12.35-2.609-4.171,0-8.016.854-11.426,2.537-3.406,1.681-6.313,4.064-8.643,7.084-2.256,2.925-4.006,6.354-5.202,10.19-1.179,3.78-1.777,7.904-1.777,12.258s.623,8.476,1.851,12.199c1.249,3.792,3.078,7.145,5.435,9.964,2.407,2.884,5.395,5.153,8.876,6.743,3.457,1.58,7.42,2.382,11.779,2.382,3.165,0,6.07-.315,8.634-.935,2.657-.644,5.23-1.724,7.648-3.209,2.362-1.45,4.715-3.381,6.993-5.742.667-.691,1.02-1.627.977-2.586-.042-.96-.477-1.86-1.203-2.489l-3.347-2.902c-1.416-1.228-3.549-1.123-4.836.24-2.261,2.39-4.497,4.069-6.647,4.991-2.155.923-4.883,1.391-8.108,1.391-5.026,0-8.879-1.587-11.78-4.852-2.404-2.703-3.872-6.44-4.382-11.137h38.035c1.742,0,3.219-1.281,3.465-3.005.089-.625.154-1.431.2-2.474.038-.942.059-1.843.059-2.708C421.469,112.107,421.012,108.934,420.109,105.732ZM379.878,112.781c.43-2.204,1.1-4.231,2.002-6.054,1.338-2.707,3.087-4.766,5.349-6.294,2.182-1.474,4.717-2.191,7.75-2.191,2.865,0,5.255.461,7.102,1.369,1.873.923,3.331,2.088,4.458,3.563,1.197,1.564,2.098,3.288,2.68,5.124.489,1.542.779,3.046.868,4.483H379.878Z" fill="#fff"/></g></svg>
		</span>
		<?php
	}
	/**
	 * Renders the toggle between light and dark mode.
	 *
	 * The toggle acts on the scope element of this page only.
	 *
	 * @since 2.17.0
	 */
	private function theme_toggle() {
		?>
		<?php
		// Two named icons. The Design System script shows the one that
		// matches the current mode.
		?>
		<button type="button" class="lbee-button lbee-button--ghost lbee-button--icon" data-lbee-mode-toggle aria-pressed="false">
			<?php self::icon( 'heroicons:outline:moon', 'lbee-button__icon', array( 'data-lbee-mode-icon' => 'moon' ) ); ?>
			<?php self::icon( 'heroicons:outline:sun', 'lbee-button__icon', array( 'data-lbee-mode-icon' => 'sun', 'hidden' => true ) ); ?>
			<span class="lbee-visually-hidden"><?php echo esc_html( $this->strings['theme_toggle'] ); ?></span>
		</button>
		<?php
	}
}
