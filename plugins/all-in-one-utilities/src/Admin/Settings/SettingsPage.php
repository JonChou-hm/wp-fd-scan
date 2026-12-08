<?php
/**
 * Settings screen: tabs, sections, fields, and the documentation sidebar.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

use WordTenance\AllInOneUtilities\Admin\AdminShell;
use WordTenance\AllInOneUtilities\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a settings screen in the AdminShell layout, modeled on Yoast
 * SEO's settings screen at the user's explicit request: a left column of
 * collapsible tab groups listing each tab's sections, with a quick search
 * over every section and field; the current tab's collapsible sections in
 * a content card, with a save bar that appears once something changes; a
 * right column holding the documentation panel (its content swapped
 * client-side when a field or section's info control is activated) above
 * the promotion cards from the `aiou_settings_promo_cards` filter; and the
 * `aiou_settings_bottom_banners` banners under the card.
 *
 * Reusable across admin pages: Free's own Settings screen renders every
 * tab registered under the registry's 'default' page; a dedicated page
 * (e.g. the Woo Add-on's own "WooCommerce" submenu) renders a different
 * `$registry_page` instead, scoped to just its own tabs via `$page_slug`
 * so its tab-switch links stay on its own page. Each such page's own
 * promo-card provider filters on `$registry_page` the same way.
 */
final class SettingsPage {

	/**
	 * The settings registry.
	 *
	 * @var SettingsRegistry
	 */
	private $registry;

	/**
	 * The `admin.php?page=` slug this instance renders on.
	 *
	 * @var string
	 */
	private $page_slug;

	/**
	 * Which `add_tab()` page group to render.
	 *
	 * @var string
	 */
	private $registry_page;

	/**
	 * The screen's own `<h1>` heading.
	 *
	 * @var string
	 */
	private $heading;

	/**
	 * Constructor.
	 *
	 * @param SettingsRegistry $registry      The settings registry.
	 * @param string           $page_slug     The `admin.php?page=` slug this instance renders on.
	 *                                        Defaults to Free's own Settings screen.
	 * @param string           $registry_page Which `add_tab()` page group to render (see
	 *                                        `SettingsRegistry::get_tabs_for_page()`).
	 * @param string           $heading       The screen's own `<h1>` heading. Defaults to "Settings".
	 */
	public function __construct(
		SettingsRegistry $registry,
		string $page_slug = '',
		string $registry_page = 'default',
		string $heading = ''
	) {
		$this->registry      = $registry;
		$this->page_slug     = $page_slug;
		$this->registry_page = $registry_page;
		$this->heading       = $heading;

		if ( '' === $this->page_slug ) {
			$this->page_slug = Menu::SLUG . '-settings';
		}

		if ( '' === $this->heading ) {
			$this->heading = __( 'Settings', 'all-in-one-utilities' );
		}
	}

	/**
	 * Hook registration with the core Settings API.
	 *
	 * @return void
	 */
	public function boot(): void {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Register every tab as a WordPress option/setting.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->registry->register_with_wp();
	}

	/**
	 * Render the Settings screen.
	 *
	 * @return void
	 */
	public function render(): void {

		$tabs = $this->registry->get_tabs_for_page( $this->registry_page );

		if ( empty( $tabs ) ) {
			?>
			<div class="wrap aiou-wrap">
				<h1><?php echo esc_html( $this->heading ); ?></h1>
				<div class="aiou-card">
					<p><?php esc_html_e( 'No settings are available yet.', 'all-in-one-utilities' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}

		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selector.
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = (string) ( array_keys( $tabs )[0] ?? null );
		}

		?>
		<div class="wrap aiou-wrap aiou-shell">
			<div class="aiou-shell__grid">
				<?php AdminShell::nav( $this->heading, $this->nav_groups( $tabs, $current ), $this->search_index( $tabs ) ); ?>

				<div class="aiou-shell__main">
					<hr class="wp-header-end" />

					<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag set by options.php. ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'all-in-one-utilities' ); ?></p></div>
					<?php endif; ?>

					<?php
					// A one-off result notice from a tool run from a settings section
					// (e.g. Pro's "Delete revisions over the limits").
					$tool_notice = get_transient( 'aiou_settings_notice_' . get_current_user_id() );
					if ( is_array( $tool_notice ) ) :
						delete_transient( 'aiou_settings_notice_' . get_current_user_id() );
						?>
						<div class="notice notice-<?php echo esc_attr( (string) $tool_notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( (string) $tool_notice['message'] ); ?></p></div>
					<?php endif; ?>

					<div class="aiou-shell__card">
						<header class="aiou-shell__header">
							<div>
								<h1><?php echo esc_html( $tabs[ $current ]['label'] ); ?></h1>
								<?php if ( $tabs[ $current ]['description'] ) : ?>
									<p><?php echo esc_html( $tabs[ $current ]['description'] ); ?></p>
								<?php endif; ?>
							</div>
							<button type="button" class="aiou-collapse-all" data-aiou-collapse-all aria-expanded="true"><?php esc_html_e( 'Collapse all', 'all-in-one-utilities' ); ?></button>
						</header>

						<form method="post" action="options.php" id="aiou-settings-form" autocomplete="off">
							<?php settings_fields( $this->registry->option_name( $current ) ); ?>
							<?php $this->render_tab( $current ); ?>

							<div class="aiou-savebar" role="region" aria-label="<?php esc_attr_e( 'Unsaved changes', 'all-in-one-utilities' ); ?>" hidden>
								<p class="aiou-savebar__text"><?php esc_html_e( 'You have unsaved changes.', 'all-in-one-utilities' ); ?></p>
								<button type="button" class="aiou-btn aiou-btn--ghost" data-aiou-discard><?php esc_html_e( 'Discard changes', 'all-in-one-utilities' ); ?></button>
								<button type="submit" name="submit" id="submit" class="aiou-btn"><?php esc_html_e( 'Save changes', 'all-in-one-utilities' ); ?></button>
							</div>
						</form>
					</div>

					<?php AdminShell::bottom_banners( $this->registry_page ); ?>
				</div>

				<div class="aiou-shell__aside aiou-settings-sidebar">
					<aside class="aiou-settings-docs" id="aiou-doc-panel" aria-live="polite">
						<h2 class="aiou-doc-panel__title"><?php esc_html_e( 'Documentation', 'all-in-one-utilities' ); ?></h2>
						<div class="aiou-doc-panel__body">
							<p><?php esc_html_e( 'Select the info icon next to any setting for details.', 'all-in-one-utilities' ); ?></p>
						</div>
					</aside>

					<?php AdminShell::promo_cards( $this->registry_page ); ?>
				</div>
			</div>
		</div>
		<?php
		$this->render_doc_templates( $current );
	}

	/**
	 * The admin page slug that renders a tab from the given `add_tab()`
	 * page group: this screen for its own group, Free's Settings screen
	 * for the default group.
	 *
	 * @param string $registry_page The tab's page group.
	 * @return string
	 */
	private function page_slug_for( string $registry_page ): string {
		return ( $registry_page === $this->registry_page || 'default' !== $registry_page ) ? $this->page_slug : Menu::SLUG . '-settings';
	}

	/**
	 * An unticked checkbox posts nothing, and `SettingsRegistry::save_mirrors()`
	 * skips fields it didn't receive, so a mirrored checkbox sends an
	 * explicit "off" first (the checkbox itself overrides it when ticked).
	 *
	 * @param Field  $field       Mirrored field.
	 * @param string $name_prefix Its input name prefix.
	 * @return void
	 */
	private static function render_mirror_off_input( Field $field, string $name_prefix ): void {
		if ( 'checkbox' === $field->type ) {
			printf( '<input type="hidden" name="%s" value="0" />', esc_attr( $name_prefix . '[' . $field->id . ']' ) );
		}
	}

	/**
	 * URL of one of this screen's tabs.
	 *
	 * @param string $tab_id Tab id.
	 * @param string $anchor Optional element id to jump to.
	 * @return string
	 */
	private function tab_url( string $tab_id, string $anchor = '' ): string {
		$url = add_query_arg(
			array(
				'page' => $this->page_slug,
				'tab'  => $tab_id,
			),
			admin_url( 'admin.php' )
		);
		return '' !== $anchor ? $url . '#' . $anchor : $url;
	}

	/**
	 * The left column's groups: one per tab, listing its sections. Only the
	 * current tab's group starts open.
	 *
	 * @param array<string,array> $tabs    This screen's tabs.
	 * @param string              $current Current tab id.
	 * @return array<int,array<string,mixed>>
	 */
	private function nav_groups( array $tabs, string $current ): array {

		$groups = array();

		foreach ( $tabs as $tab_id => $tab ) {
			$items = array();

			foreach ( $this->registry->get_sections( $tab_id ) as $section_id => $section ) {
				$anchor  = 'aiou-section-' . $section_id;
				$items[] = array(
					'label'  => $section['label'],
					'url'    => $tab_id === $current ? '#' . $anchor : $this->tab_url( $tab_id, $anchor ),
					'anchor' => $tab_id === $current ? $anchor : '',
				);
			}

			$groups[] = array(
				'id'    => $tab_id,
				'label' => $tab['label'],
				'icon'  => AdminShell::tab_icon( $tab_id ),
				'open'  => $tab_id === $current,
				'items' => $items,
			);
		}

		return $groups;
	}

	/**
	 * Quick-search entries for every section and labelled field on this
	 * screen, across all of its tabs.
	 *
	 * @param array<string,array> $tabs This screen's tabs.
	 * @return array<int,array<string,string>>
	 */
	private function search_index( array $tabs ): array {

		$index = array();

		foreach ( $tabs as $tab_id => $tab ) {
			foreach ( $this->registry->get_sections( $tab_id ) as $section_id => $section ) {
				$index[] = array(
					'label'    => $section['label'],
					'context'  => $tab['label'],
					'url'      => $this->tab_url( $tab_id, 'aiou-section-' . $section_id ),
					'keywords' => $section['description'],
				);

				foreach ( $this->registry->get_fields( $tab_id, $section_id ) as $field ) {
					if ( '' === $field->label ) {
						continue;
					}
					$index[] = array(
						'label'    => $field->label,
						'context'  => $tab['label'] . ' › ' . $section['label'],
						'url'      => $this->tab_url( $tab_id, 'aiou-row-' . $section_id . '-' . $field->id ),
						'keywords' => (string) ( $field->args['toggle_label'] ?? '' ),
					);
				}
			}
		}

		return $index;
	}

	/**
	 * Close a section before it's painted if this browser last left it
	 * closed (`admin-settings.js` saves the choice in localStorage under
	 * `aiouClosedSections`). Runs first inside the section's body.
	 *
	 * @return void
	 */
	private static function restore_section_state(): void {
		?>
		<script>try{(function(b){var s=b.closest('[data-aiou-section-key]'),c=JSON.parse(window.localStorage.getItem('aiouClosedSections')||'[]');if(s&&-1!==c.indexOf(s.getAttribute('data-aiou-section-key'))){b.hidden=true;s.querySelector('.aiou-section-toggle').setAttribute('aria-expanded','false');}})(document.currentScript.parentNode);}catch(e){}</script>
		<?php
	}

	/**
	 * Render one tab's sections and fields.
	 *
	 * @param string $tab_id Tab id.
	 * @return void
	 */
	private function render_tab( string $tab_id ): void {

		$values      = $this->registry->get_values( $tab_id );
		$name_prefix = $this->registry->option_name( $tab_id );

		foreach ( $this->registry->get_sections( $tab_id ) as $section_id => $section ) {
			$inactive = $this->registry->inactive_fields( $tab_id, $section_id, $values[ $section_id ] ?? array() );
			$body_id  = 'aiou-section-body-' . $section_id;
			$toggles  = array_filter(
				$this->registry->get_fields( $tab_id, $section_id ),
				static function ( Field $field ): bool {
					return 'checkbox' === $field->type;
				}
			);
			$on       = count(
				array_filter(
					$toggles,
					static function ( Field $field ) use ( $values, $section_id ): bool {
						return ! empty( $values[ $section_id ][ $field->id ] );
					}
				)
			);
			?>
			<section class="aiou-settings-section aiou-owner--<?php echo esc_attr( $section['owner'] ); ?>" aria-labelledby="aiou-section-<?php echo esc_attr( $section_id ); ?>" data-aiou-section-key="<?php echo esc_attr( $this->page_slug . '/' . $tab_id . '/' . $section_id ); ?>">
				<h2 id="aiou-section-<?php echo esc_attr( $section_id ); ?>">
					<span class="aiou-section-icon dashicons <?php echo esc_attr( AdminShell::section_icon( $tab_id, $section_id ) ); ?>" aria-hidden="true"></span>
					<?php echo esc_html( $section['label'] ); ?>
					<?php if ( $toggles ) : ?>
						<?php /* translators: 1: number of settings switched on, 2: number of on/off settings in the section */ ?>
						<span class="aiou-section-count" data-aiou-count><?php echo esc_html( sprintf( __( '(%1$d out of %2$d on)', 'all-in-one-utilities' ), $on, count( $toggles ) ) ); ?></span>
					<?php endif; ?>
					<?php if ( $section['description'] ) : ?>
						<?php $this->render_info_button( 'section-' . $section_id, $section['label'] ); ?>
					<?php endif; ?>
					<?php self::render_owner_badge( $section['owner'] ); ?>
					<button type="button" class="aiou-section-toggle" aria-expanded="true" aria-controls="<?php echo esc_attr( $body_id ); ?>">
						<?php /* translators: %s: settings section name */ ?>
						<span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Show or hide %s', 'all-in-one-utilities' ), $section['label'] ) ); ?></span>
					</button>
				</h2>
				<div class="aiou-settings-section__body" id="<?php echo esc_attr( $body_id ); ?>">
				<?php self::restore_section_state(); ?>
				<?php if ( $section['description'] ) : ?>
					<p class="description"><?php echo esc_html( $section['description'] ); ?></p>
				<?php endif; ?>

				<table class="form-table" role="presentation">
					<tbody>
					<?php foreach ( $this->registry->get_fields( $tab_id, $section_id ) as $field ) : ?>
						<?php
						$field_html_id = 'aiou-field-' . $section_id . '-' . $field->id;
						$depends_on    = $field->args['depends_on'] ?? null;
						$field_owner   = $this->registry->get_field_owner( $tab_id, $section_id, $field->id );
						$row_classes   = $field_owner !== $section['owner'] ? array( 'aiou-field-row', 'aiou-owner--' . $field_owner ) : array();
						$row_attrs     = ' id="' . esc_attr( 'aiou-row-' . $section_id . '-' . $field->id ) . '"';

						if ( $depends_on ) {
							$row_attrs .= ' data-aiou-depends="' . esc_attr( 'aiou-field-' . $section_id . '-' . $depends_on ) . '"';

							if ( ! empty( $field->args['depends_hide'] ) ) {
								$row_attrs .= ' data-aiou-depends-hide';
							}

							// Shown, but greyed out and inert (or hidden), while what it depends on is off.
							if ( isset( $inactive[ $field->id ] ) ) {
								$row_classes[] = 'aiou-is-inactive';
								$row_attrs    .= empty( $field->args['depends_hide'] ) ? ' inert' : ' inert hidden';
							}
						}

						if ( $row_classes ) {
							$row_attrs .= ' class="' . esc_attr( implode( ' ', $row_classes ) ) . '"';
						}
						?>
						<tr<?php echo $row_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built entirely from esc_attr()'d values and a literal ' inert' above. ?>>
							<?php if ( ! empty( $field->args['full_width'] ) ) : ?>
							<td colspan="2" class="aiou-full-width-cell">
								<?php FieldRenderer::render( $field, $values[ $section_id ][ $field->id ] ?? $field->default, $name_prefix . '[' . $section_id . ']', $field_html_id ); ?>
							</td>
							<?php elseif ( ! empty( $field->args['label_above'] ) ) : ?>
							<td colspan="2" class="aiou-stacked-cell">
								<div class="aiou-stacked-label">
									<label for="<?php echo esc_attr( $field_html_id ); ?>"><?php echo esc_html( $field->label ); ?></label>
									<?php if ( $field->doc ) : ?>
										<?php $this->render_info_button( 'field-' . $section_id . '-' . $field->id, $field->label ); ?>
									<?php endif; ?>
									<?php if ( $field_owner !== $section['owner'] ) : ?>
										<?php self::render_owner_badge( $field_owner ); ?>
									<?php endif; ?>
								</div>
								<?php FieldRenderer::render( $field, $values[ $section_id ][ $field->id ] ?? $field->default, $name_prefix . '[' . $section_id . ']', $field_html_id ); ?>
							</td>
							<?php else : ?>
							<th scope="row">
								<label for="<?php echo esc_attr( $field_html_id ); ?>"><?php echo esc_html( $field->label ); ?></label>
								<?php if ( $field->doc ) : ?>
									<?php $this->render_info_button( 'field-' . $section_id . '-' . $field->id, $field->label ); ?>
								<?php endif; ?>
								<?php if ( $field_owner !== $section['owner'] ) : ?>
									<?php self::render_owner_badge( $field_owner ); ?>
								<?php endif; ?>
							</th>
							<td>
								<?php FieldRenderer::render( $field, $values[ $section_id ][ $field->id ] ?? $field->default, $name_prefix . '[' . $section_id . ']', $field_html_id ); ?>
							</td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
					<?php $this->render_mirrors( $tab_id, $section_id ); ?>
					</tbody>
				</table>
				</div>
			</section>
			<?php
		}
	}

	/**
	 * Render the fields another tab owns that are also shown in this
	 * section (see `SettingsRegistry::add_mirror()`), under a note saying
	 * where else they live. They post under the source tab's option name;
	 * saving this tab writes them back there.
	 *
	 * @param string $tab_id     Tab being rendered.
	 * @param string $section_id Section being rendered.
	 * @return void
	 */
	private function render_mirrors( string $tab_id, string $section_id ): void {

		$mirrors = $this->registry->get_mirrors( $tab_id, $section_id );

		if ( ! $mirrors ) {
			return;
		}

		$tabs     = $this->registry->get_tabs();
		$sources  = array_unique( wp_list_pluck( $mirrors, 'tab' ) );
		$values   = array();
		$headings = array_filter( wp_list_pluck( $mirrors, 'heading' ) );
		$heading  = $headings ? (string) reset( $headings ) : __( 'Related emails', 'all-in-one-utilities' );
		$mirrored = array();

		foreach ( $sources as $source ) {
			$values[ $source ] = $this->registry->get_values( $source );
		}

		foreach ( $mirrors as $mirror ) {
			$mirrored[ $mirror['tab'] . '/' . $mirror['section'] ][ $mirror['field']->id ] = true;
		}

		?>
		<tr class="aiou-mirror-head">
			<td colspan="2">
				<h3><?php echo esc_html( $heading ); ?></h3>
				<p class="aiou-mirror-note">
					<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
					<span>
						<?php
						$links = array();
						foreach ( $sources as $source ) {
							$links[] = sprintf(
								'<a href="%1$s">%2$s</a>',
								esc_url(
									add_query_arg(
										array(
											'page' => $this->page_slug_for( $tabs[ $source ]['page'] ?? 'default' ),
											'tab'  => $source,
										),
										admin_url( 'admin.php' )
									)
								),
								esc_html( $tabs[ $source ]['label'] ?? $source )
							);
						}
						printf(
							/* translators: %s: link(s) to the settings tab(s) these fields also appear on */
							esc_html__( 'These are the same settings shown on the %s tab. Changes saved here or there update both.', 'all-in-one-utilities' ),
							implode( ', ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link is built from esc_url()/esc_html() above.
						);
						?>
					</span>
				</p>
			</td>
		</tr>
		<?php

		foreach ( $mirrors as $mirror ) {

			$field = $mirror['field'];
			$value = $values[ $mirror['tab'] ][ $mirror['section'] ][ $field->id ] ?? $field->default;
			$name  = $this->registry->option_name( $mirror['tab'] ) . '[' . $mirror['section'] . ']';
			$id    = 'aiou-mirror-' . $mirror['section'] . '-' . $field->id;
			$owner = 'free' !== $mirror['owner'] ? ' aiou-field-row aiou-owner--' . $mirror['owner'] : '';
			$attrs = '';

			// Keep a `depends_on` link working when its controller is mirrored here too.
			$depends_on = (string) ( $field->args['depends_on'] ?? '' );

			if ( '' !== $depends_on && isset( $mirrored[ $mirror['tab'] . '/' . $mirror['section'] ][ $depends_on ] ) ) {
				$attrs .= ' data-aiou-depends="' . esc_attr( 'aiou-mirror-' . $mirror['section'] . '-' . $depends_on ) . '"';

				$inactive = $this->registry->inactive_fields( $mirror['tab'], $mirror['section'], $values[ $mirror['tab'] ][ $mirror['section'] ] ?? array() );

				if ( isset( $inactive[ $field->id ] ) ) {
					$owner .= ' aiou-is-inactive';
					$attrs .= ' inert';
				}
			}
			?>
			<tr class="aiou-mirror-row<?php echo esc_attr( $owner ); ?>"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr()'d values and a literal ' inert' above. ?>>
				<?php if ( ! empty( $field->args['full_width'] ) ) : ?>
					<td colspan="2" class="aiou-full-width-cell">
						<?php self::render_mirror_off_input( $field, $name ); ?>
						<?php FieldRenderer::render( $field, $value, $name, $id ); ?>
					</td>
				<?php else : ?>
					<th scope="row">
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field->label ); ?></label>
						<?php self::render_owner_badge( $mirror['owner'] ); ?>
					</th>
					<td>
						<?php self::render_mirror_off_input( $field, $name ); ?>
						<?php FieldRenderer::render( $field, $value, $name, $id ); ?>
					</td>
				<?php endif; ?>
			</tr>
			<?php
		}
	}

	/**
	 * Render a small "Pro" / "Woo" / "Tools" badge naming the plugin a
	 * section or field comes from, so the color coding never relies on
	 * color alone. Nothing for Free's own settings.
	 *
	 * @param string $owner Owner key from `SettingsRegistry`.
	 * @return void
	 */
	public static function render_owner_badge( string $owner ): void {

		if ( 'free' === $owner || '' === $owner ) {
			return;
		}

		$labels = array(
			'pro'      => __( 'Pro', 'all-in-one-utilities' ),
			'woo'      => __( 'Woo', 'all-in-one-utilities' ),
			'tools'    => __( 'Tools', 'all-in-one-utilities' ),
			'chat'     => __( 'Chat', 'all-in-one-utilities' ),
			'external' => __( 'Add-on', 'all-in-one-utilities' ),
		);

		printf(
			' <span class="aiou-owner-badge aiou-owner-badge--%1$s">%2$s</span>',
			esc_attr( $owner ),
			esc_html( $labels[ $owner ] ?? ucfirst( $owner ) )
		);
	}

	/**
	 * Render an "i" info-control button.
	 *
	 * @param string $target     Doc template target key.
	 * @param string $for_label  Label used to build an accessible name.
	 * @return void
	 */
	private function render_info_button( string $target, string $for_label ): void {
		printf(
			' <button type="button" class="aiou-info-toggle" data-doc-target="%1$s" aria-label="%2$s"><span aria-hidden="true">i</span></button>',
			esc_attr( $target ),
			/* translators: %s: field or section label */
			esc_attr( sprintf( __( 'More information about %s', 'all-in-one-utilities' ), $for_label ) )
		);
	}

	/**
	 * Render hidden <template> blocks the documentation panel JS swaps in.
	 *
	 * @param string $tab_id Current tab id.
	 * @return void
	 */
	private function render_doc_templates( string $tab_id ): void {

		foreach ( $this->registry->get_sections( $tab_id ) as $section_id => $section ) {

			if ( ! empty( $section['description'] ) ) {
				?>
				<template id="aiou-doc-tpl-section-<?php echo esc_attr( $section_id ); ?>">
					<h2 class="aiou-doc-panel__title"><?php echo esc_html( $section['label'] ); ?></h2>
					<div class="aiou-doc-panel__body">
						<p><?php echo esc_html( $section['description'] ); ?></p>
					</div>
				</template>
				<?php
			}

			foreach ( $this->registry->get_fields( $tab_id, $section_id ) as $field ) {

				if ( ! $field->doc ) {
					continue;
				}

				$doc = $field->doc;
				?>
				<template id="aiou-doc-tpl-field-<?php echo esc_attr( $section_id . '-' . $field->id ); ?>">
					<h2 class="aiou-doc-panel__title"><?php echo esc_html( $doc->title ); ?></h2>
					<div class="aiou-doc-panel__body">
						<?php if ( $doc->short ) : ?>
							<p><strong><?php echo esc_html( $doc->short ); ?></strong></p>
						<?php endif; ?>
						<?php if ( $doc->detailed ) : ?>
							<p><?php echo esc_html( $doc->detailed ); ?></p>
						<?php endif; ?>
						<?php if ( $doc->examples ) : ?>
							<p><strong><?php esc_html_e( 'Examples', 'all-in-one-utilities' ); ?></strong></p>
							<ul>
								<?php foreach ( $doc->examples as $example ) : ?>
									<li><?php echo esc_html( $example ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php if ( $doc->warnings ) : ?>
							<p class="aiou-doc-warning">
								<strong><?php esc_html_e( 'Warning', 'all-in-one-utilities' ); ?>:</strong>
							</p>
							<ul>
								<?php foreach ( $doc->warnings as $warning ) : ?>
									<li><?php echo esc_html( $warning ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php if ( $doc->link ) : ?>
							<p><a href="<?php echo esc_url( $doc->link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'all-in-one-utilities' ); ?></a></p>
						<?php endif; ?>
					</div>
				</template>
				<?php
			}
		}
	}
}
