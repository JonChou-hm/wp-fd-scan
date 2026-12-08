<?php
/**
 * Tools screen.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Screens;

use WordTenance\AllInOneUtilities\Admin\AdminShell;
use WordTenance\AllInOneUtilities\Admin\Menu;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Admin\Settings\Sort;
use WordTenance\AllInOneUtilities\Admin\Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Tools screen in the same AdminShell layout as the Settings
 * screen: the tabs in the left column (grouped by the plugin that adds
 * them), the current tab's tools in the content card, and its tips above
 * the promotion cards on the right. Actual processing happens in Admin\Tools (and each
 * add-on's own handlers) via admin-post.php.
 *
 * Free owns the "General" and "Import/Export" tabs. Add-ons add tabs through the
 * `aiou_tools_tabs` filter and render into them on
 * `aiou_tools_tab_{id}`; anything still hooked to the older
 * `aiou_tools_widgets` action renders on the General tab.
 */
final class ToolsScreen {

	public const DEFAULT_TAB = 'general';

	/**
	 * Settings.
	 *
	 * @var SettingsRegistry
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 */
	public function __construct( SettingsRegistry $settings ) {
		$this->settings = $settings;
	}

	/**
	 * URL of a Tools tab.
	 *
	 * @param string $tab Tab id.
	 * @return string
	 */
	public static function url( string $tab = self::DEFAULT_TAB ): string {
		return add_query_arg(
			array(
				'page' => Menu::SLUG . '-tools',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Every tab, ordered by priority.
	 *
	 * @return array<string,array{label:string,description:string,tips:string[],priority:int,owner:string}>
	 */
	private function tabs(): array {

		$tabs = array(
			self::DEFAULT_TAB       => array(
				'label'       => __( 'General', 'all-in-one-utilities' ),
				'description' => __( 'Reset any of this plugin\'s settings tabs back to their defaults.', 'all-in-one-utilities' ),
				'tips'        => array(
					__( 'Only tabs you have saved at least once can be reset; the rest already use their defaults.', 'all-in-one-utilities' ),
					__( 'Changed your mind? "Undo last reset" puts back exactly what the last reset removed.', 'all-in-one-utilities' ),
				),
				'priority'    => 10,
				'owner'       => 'free',
			),
			ImportExportScreen::TAB => array(
				'label'       => __( 'Import/Export', 'all-in-one-utilities' ),
				'description' => __( 'Move this plugin\'s settings between sites, or keep a copy before big changes.', 'all-in-one-utilities' ),
				'tips'        => array(
					__( 'Export the tabs you want as a JSON file, then import that file on another site running this plugin.', 'all-in-one-utilities' ),
					__( 'Importing changes only the tabs in the file, and every value is checked the same way as when you save it on the Settings screen.', 'all-in-one-utilities' ),
				),
				'priority'    => 15,
				'owner'       => 'free',
			),
		);

		/**
		 * Filters the Tools screen's tabs. Render a tab's content on the
		 * `aiou_tools_tab_{id}` action.
		 *
		 * @since 2.1.0
		 *
		 * @param array<string,array> $tabs Tabs keyed by id, each with 'label', and optionally
		 *                                  'description', 'tips' (string[]), 'priority' and
		 *                                  'owner' ('free', 'pro', 'woo' or 'tools').
		 */
		$tabs = (array) apply_filters( 'aiou_tools_tabs', $tabs );

		foreach ( $tabs as $id => $tab ) {
			$tabs[ $id ] = array(
				'label'       => (string) ( $tab['label'] ?? $id ),
				'description' => (string) ( $tab['description'] ?? '' ),
				'tips'        => array_map( 'strval', (array) ( $tab['tips'] ?? array() ) ),
				'priority'    => (int) ( $tab['priority'] ?? 50 ),
				'owner'       => (string) ( $tab['owner'] ?? 'free' ),
			);
		}

		$tabs = Sort::by_priority( $tabs );

		return $tabs;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {

		$notice = get_transient( 'aiou_tools_notice_' . get_current_user_id() );
		delete_transient( 'aiou_tools_notice_' . get_current_user_id() );

		$tabs    = $this->tabs();
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selector.

		if ( ! isset( $tabs[ $current ] ) ) {
			$current = self::DEFAULT_TAB;
		}

		?>
		<div class="wrap aiou-wrap aiou-shell aiou-tools">
			<div class="aiou-shell__grid">
				<?php AdminShell::nav( __( 'Tools', 'all-in-one-utilities' ), $this->nav_groups( $tabs, $current ), $this->search_index( $tabs ) ); ?>

				<div class="aiou-shell__main aiou-owner-page--<?php echo esc_attr( $tabs[ $current ]['owner'] ); ?>">
					<hr class="wp-header-end" />

					<?php if ( $notice ) : ?>
						<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
					<?php endif; ?>

					<div class="aiou-shell__card">
						<header class="aiou-shell__header">
							<div>
								<h1>
									<?php echo esc_html( $tabs[ $current ]['label'] ); ?>
									<?php SettingsPage::render_owner_badge( $tabs[ $current ]['owner'] ); ?>
								</h1>
								<?php if ( $tabs[ $current ]['description'] ) : ?>
									<p><?php echo esc_html( $tabs[ $current ]['description'] ); ?></p>
								<?php endif; ?>
							</div>
						</header>

						<div class="aiou-shell__body">
							<?php
							if ( self::DEFAULT_TAB === $current ) {
								$this->render_reset();

								/**
								 * Fires on the Tools screen's General tab, for tools that
								 * aren't on a tab of their own (e.g. the Woo Add-on's).
								 *
								 * @since 2.0.0
								 */
								do_action( 'aiou_tools_widgets' );
							}

							if ( ImportExportScreen::TAB === $current ) {
								( new ImportExportScreen( $this->settings ) )->render();
							}

							/**
							 * Fires to render one Tools tab's content.
							 *
							 * @since 2.1.0
							 */
							do_action( 'aiou_tools_tab_' . $current );
							?>
						</div>
					</div>

					<?php AdminShell::bottom_banners( 'tools' ); ?>
				</div>

				<div class="aiou-shell__aside aiou-settings-sidebar">
					<aside class="aiou-settings-docs" aria-label="<?php esc_attr_e( 'Documentation', 'all-in-one-utilities' ); ?>">
						<h2 class="aiou-doc-panel__title"><?php esc_html_e( 'Tips', 'all-in-one-utilities' ); ?></h2>
						<div class="aiou-doc-panel__body">
							<?php if ( $tabs[ $current ]['tips'] ) : ?>
								<ul class="aiou-tools__tips">
									<?php foreach ( $tabs[ $current ]['tips'] as $tip ) : ?>
										<li><?php echo esc_html( $tip ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php else : ?>
								<p><?php echo esc_html( $tabs[ $current ]['description'] ); ?></p>
							<?php endif; ?>
						</div>
					</aside>

					<?php AdminShell::promo_cards( 'tools' ); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The left column's groups: the tabs, grouped by the plugin that adds
	 * them. The current tab's group starts open.
	 *
	 * @param array<string,array> $tabs    Every tab.
	 * @param string              $current Current tab id.
	 * @return array<int,array<string,mixed>>
	 */
	private function nav_groups( array $tabs, string $current ): array {

		$labels = array(
			'free'  => array( __( 'General tools', 'all-in-one-utilities' ), 'dashicons-admin-tools' ),
			'pro'   => array( __( 'Pro tools', 'all-in-one-utilities' ), 'dashicons-star-filled' ),
			'woo'   => array( __( 'WooCommerce', 'all-in-one-utilities' ), 'dashicons-cart' ),
			'tools' => array( __( 'Utility tools', 'all-in-one-utilities' ), 'dashicons-hammer' ),
		);

		$groups = array();

		foreach ( $tabs as $tab_id => $tab ) {
			$owner = $tab['owner'];

			if ( ! isset( $groups[ $owner ] ) ) {
				$groups[ $owner ] = array(
					'id'    => 'tools-' . $owner,
					'label' => $labels[ $owner ][0] ?? ucfirst( $owner ),
					'icon'  => $labels[ $owner ][1] ?? 'dashicons-admin-tools',
					'open'  => false,
					'items' => array(),
				);
			}

			$groups[ $owner ]['items'][] = array(
				'label'   => $tab['label'],
				'url'     => self::url( $tab_id ),
				'current' => $tab_id === $current,
			);

			if ( $tab_id === $current ) {
				$groups[ $owner ]['open'] = true;
			}
		}

		return array_values( $groups );
	}

	/**
	 * Quick-search entries: every tab, matched on its name, description
	 * and tips.
	 *
	 * @param array<string,array> $tabs Every tab.
	 * @return array<int,array<string,string>>
	 */
	private function search_index( array $tabs ): array {

		$index = array();

		foreach ( $tabs as $tab_id => $tab ) {
			$index[] = array(
				'label'    => $tab['label'],
				'context'  => __( 'Tools', 'all-in-one-utilities' ),
				'url'      => self::url( $tab_id ),
				'keywords' => $tab['description'] . ' ' . implode( ' ', $tab['tips'] ),
			);
		}

		return $index;
	}

	/**
	 * Label for a settings page group in the reset list.
	 *
	 * @param string $page Registry page key.
	 * @return string
	 */
	private function page_label( string $page ): string {

		$labels = array(
			'default' => __( 'Settings', 'all-in-one-utilities' ),
			'woo'     => __( 'WooCommerce', 'all-in-one-utilities' ),
		);

		return $labels[ $page ] ?? ucwords( str_replace( array( '-', '_' ), ' ', $page ) );
	}

	/**
	 * The "Reset settings" section: every settings tab as a checklist row,
	 * grouped by the screen it lives on, so any number can be reset at once.
	 *
	 * @return void
	 */
	private function render_reset(): void {

		$groups     = array();
		$customised = 0;

		foreach ( $this->settings->get_tabs() as $tab_id => $tab ) {
			$saved = get_option( $this->settings->option_name( $tab_id ), null );
			$count = is_array( $saved ) ? count( $saved ) : 0;

			$groups[ $tab['page'] ][ $tab_id ] = array(
				'label'    => $tab['label'],
				'saved'    => null !== $saved,
				'sections' => $count,
				'total'    => count( $this->settings->get_sections( $tab_id ) ),
			);

			if ( null !== $saved ) {
				++$customised;
			}
		}

		// Free's own Settings screen first, then any add-on's page.
		if ( isset( $groups['default'] ) ) {
			$groups = array( 'default' => $groups['default'] ) + $groups;
		}

		$snapshot = Tools::snapshot();

		?>
		<section class="aiou-settings-section aiou-tools__section" aria-labelledby="aiou-tools-reset">
			<h2 id="aiou-tools-reset"><?php esc_html_e( 'Reset settings to defaults', 'all-in-one-utilities' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: 1: number of customised tabs, 2: total number of tabs */
					esc_html__( '%1$d of %2$d settings tabs have saved changes. Tick the ones to reset and they go back to their defaults.', 'all-in-one-utilities' ),
					(int) $customised,
					(int) count( $this->settings->get_tabs() )
				);
				?>
			</p>

			<?php if ( $snapshot ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aiou-tools__undo">
					<input type="hidden" name="action" value="aiou_undo_reset_settings" />
					<?php wp_nonce_field( 'aiou_undo_reset_settings' ); ?>
					<span class="dashicons dashicons-backup" aria-hidden="true"></span>
					<span>
						<?php
						printf(
							/* translators: 1: comma-separated tab names, 2: how long ago */
							esc_html__( 'Last reset: %1$s, %2$s ago.', 'all-in-one-utilities' ),
							esc_html( implode( ', ', $snapshot['labels'] ) ),
							esc_html( human_time_diff( $snapshot['time'] ) )
						);
						?>
					</span>
					<button type="submit" class="aiou-btn aiou-btn--ghost button-small"><?php esc_html_e( 'Undo last reset', 'all-in-one-utilities' ); ?></button>
				</form>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aiou-confirm-form" data-confirm-message="<?php esc_attr_e( 'Reset the chosen settings tabs to their defaults?', 'all-in-one-utilities' ); ?>">
				<input type="hidden" name="action" value="aiou_reset_settings" />
				<?php wp_nonce_field( 'aiou_reset_settings' ); ?>

				<div class="aiou-list__toolbar">
					<label class="aiou-list__check-all">
						<input type="checkbox" data-aiou-check-all="aiou_reset_tabs[]" <?php disabled( 0 === $customised ); ?> />
						<?php esc_html_e( 'Select all with saved changes', 'all-in-one-utilities' ); ?>
					</label>
				</div>

				<?php foreach ( $groups as $page => $tabs ) : ?>
					<div class="aiou-list__group">
						<h3 class="aiou-list__group-title"><?php echo esc_html( $this->page_label( (string) $page ) ); ?></h3>
						<?php foreach ( $tabs as $tab_id => $tab ) : ?>
							<?php $field_id = 'aiou-reset-' . $tab_id; ?>
							<div class="aiou-list__row">
								<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="aiou_reset_tabs[]" value="<?php echo esc_attr( $tab_id ); ?>" <?php disabled( ! $tab['saved'] ); ?> />
								<label class="aiou-list__info" for="<?php echo esc_attr( $field_id ); ?>">
									<span class="aiou-list__label"><?php echo esc_html( $tab['label'] ); ?></span>
									<span class="aiou-list__desc">
										<?php
										echo esc_html(
											$tab['saved']
												/* translators: %d: number of sections */
												? sprintf( _n( '%d section stored', '%d sections stored', $tab['sections'], 'all-in-one-utilities' ), $tab['sections'] )
												/* translators: %d: number of sections */
												: sprintf( _n( '%d section, never saved', '%d sections, never saved', $tab['total'], 'all-in-one-utilities' ), $tab['total'] )
										);
										?>
									</span>
								</label>
								<span class="aiou-pill<?php echo $tab['saved'] ? ' is-dark' : ''; ?>">
									<?php echo $tab['saved'] ? esc_html__( 'Customised', 'all-in-one-utilities' ) : esc_html__( 'Defaults', 'all-in-one-utilities' ); ?>
								</span>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>

				<div class="aiou-list__footer">
					<button type="submit" class="aiou-btn aiou-btn--danger" <?php disabled( 0 === $customised ); ?>>
						<span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>
						<?php esc_html_e( 'Reset selected', 'all-in-one-utilities' ); ?>
					</button>
				</div>
			</form>
		</section>
		<?php
	}
}
