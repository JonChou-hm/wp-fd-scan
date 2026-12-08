<?php
/**
 * Dashboard screen.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Screens;

use WordTenance\AllInOneUtilities\Admin\AdminShell;
use WordTenance\AllInOneUtilities\Admin\Menu;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\DatabaseCleanup\AdminPage as CleanupPage;
use WordTenance\AllInOneUtilities\Modules\DatabaseCleanup\CleanupTasks;
use WordTenance\AllInOneUtilities\Modules\EmailLog\Feature as EmailLogFeature;
use WordTenance\AllInOneUtilities\Modules\EmailLog\LogAdminPage;
use WordTenance\AllInOneUtilities\Modules\EmailLog\LogRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A central overview of Free feature status, built on WordPress core's
 * own meta box/postbox system -- the same mechanism `wp-admin/index.php`
 * itself uses for "At a Glance" and friends -- per the user's own
 * request: "Display important features as widgets just like we have
 * widgets on the default WordPress dashboard screen." Every widget here
 * is draggable, collapsible, and individually hideable from Screen
 * Options, with the column count also configurable there -- all of that
 * is core's own built-in behavior once a screen registers meta boxes
 * against its own hook suffix; nothing here reimplements it.
 *
 * Pro, the Woo Add-on, and the Tools add-on register their own widgets
 * the same way `wp_add_dashboard_widget()` works for the real WordPress
 * Dashboard: by calling `add_meta_box()` themselves on the
 * `aiou_dashboard_widgets_setup` action, which fires at the one point
 * (`load-{hook}`, before the page head renders) where that's valid --
 * calling it any later, e.g. from inside `render()`, would be too late
 * for Screen Options' "Show on screen" list to see it.
 *
 * Styled like the Settings screen: a row of summary tiles on top, and each
 * widget drawn as a rounded section, tinted and badged by the plugin that
 * owns it (by id prefix -- `aiou_pro_`, `aiou_woo_`, `aiou_tools_` -- or
 * the `aiou_dashboard_widget_owner` filter).
 */
final class DashboardScreen {

	/**
	 * This screen's own hook suffix, captured once `setup()` is called
	 * with the real value `add_submenu_page()` returned -- never
	 * hardcoded, since the exact string depends on how the menu was
	 * registered (see `Menu::register_menu()`).
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Figures shared by the summary tiles and the widgets, built once.
	 *
	 * @var array<string,mixed>|null
	 */
	private $stats = null;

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
	 * Wire this screen's widget registration to its own hook suffix.
	 * Called once, from `Menu::register_menu()`, with the real value
	 * `add_submenu_page()` returned for the Dashboard entry.
	 *
	 * @param string $hook_suffix This screen's real admin page hook suffix.
	 * @return void
	 */
	public function setup( string $hook_suffix ): void {
		$this->hook_suffix = $hook_suffix;
		add_action( "load-{$hook_suffix}", array( $this, 'register_widgets' ) );
	}

	/**
	 * Register this screen's own widgets (as real meta boxes) and let
	 * other plugins register theirs. Runs on `load-{$hook_suffix}` --
	 * before `admin-header.php` renders the Screen Options panel, which
	 * is what makes "number of columns" and "Show on screen" work at all.
	 *
	 * @return void
	 */
	public function register_widgets(): void {

		add_screen_option(
			'layout_columns',
			array(
				'max'     => 2,
				'default' => 2,
			)
		);

		add_meta_box( 'aiou_dashboard_settings', __( 'Settings overview', 'all-in-one-utilities' ), array( $this, 'render_settings_widget' ), null, 'normal', 'high' );
		add_meta_box( 'aiou_dashboard_maintenance', __( 'Maintenance', 'all-in-one-utilities' ), array( $this, 'render_maintenance_widget' ), null, 'normal', 'high' );
		add_meta_box( 'aiou_dashboard_at_a_glance', __( 'Your plugins', 'all-in-one-utilities' ), array( $this, 'render_at_a_glance_widget' ), null, 'side', 'high' );
		add_meta_box( 'aiou_dashboard_system', __( 'System', 'all-in-one-utilities' ), array( $this, 'render_system_widget' ), null, 'side', 'core' );

		/**
		 * Fires while the Dashboard screen's own widgets are being
		 * registered, so Pro, the Woo Add-on, the Tools add-on, or any
		 * future module can register its own via `add_meta_box()` --
		 * exactly how a real WordPress dashboard widget is added (see
		 * `wp_add_dashboard_widget()`), just without that function's
		 * dashboard-specific extras (per-widget "Configure" links, etc.)
		 * this screen has no need for.
		 *
		 * @since 2.1.0
		 *
		 * @param \WP_Screen $screen This screen.
		 */
		do_action( 'aiou_dashboard_widgets_setup', get_current_screen() );

		$this->decorate_widgets();

		wp_enqueue_script( 'postbox' );
		wp_add_inline_script( 'postbox', 'jQuery(function($){ postboxes.add_postbox_toggles(pagenow); });' );
	}

	/**
	 * Tint every registered widget in its plugin's color and add that
	 * plugin's badge to its title, like the Settings screen's sections.
	 *
	 * @return void
	 */
	private function decorate_widgets(): void {

		global $wp_meta_boxes;

		$screen = get_current_screen();
		if ( ! $screen || empty( $wp_meta_boxes[ $screen->id ] ) ) {
			return;
		}

		foreach ( $wp_meta_boxes[ $screen->id ] as $context => $priorities ) {
			foreach ( (array) $priorities as $priority => $boxes ) {
				foreach ( (array) $boxes as $id => $box ) {

					if ( ! is_array( $box ) ) {
						continue;
					}

					$owner = 'free';
					foreach ( array( 'pro', 'woo', 'tools' ) as $candidate ) {
						if ( str_starts_with( (string) $id, 'aiou_' . $candidate . '_' ) ) {
							$owner = $candidate;
						}
					}

					/**
					 * Filters which plugin a Dashboard widget belongs to
					 * ('free', 'pro', 'woo', 'tools'), for its tint and badge.
					 *
					 * @since 2.1.0
					 *
					 * @param string $owner Owner.
					 * @param string $id    Widget (meta box) id.
					 */
					$owner = sanitize_key( (string) apply_filters( 'aiou_dashboard_widget_owner', $owner, (string) $id ) );

					add_filter(
						"postbox_classes_{$screen->id}_{$id}",
						static function ( array $classes ) use ( $owner ): array {
							$classes[] = 'aiou-owner--' . $owner;
							return $classes;
						}
					);

					if ( 'free' !== $owner ) {
						ob_start();
						SettingsPage::render_owner_badge( $owner );
						$wp_meta_boxes[ $screen->id ][ $context ][ $priority ][ $id ]['title'] .= (string) ob_get_clean(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- adding a badge to an already-registered meta box's title.
					}
				}
			}
		}
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {

		$screen      = get_current_screen();
		$columns     = $screen ? absint( $screen->get_columns() ) : 2;
		$columns_css = $columns ? " columns-{$columns}" : '';
		$stats       = $this->stats();

		AdminShell::page_start(
			array(
				/* translators: %s: the current user's display name */
				'title'       => sprintf( __( 'Hi %s,', 'all-in-one-utilities' ), wp_get_current_user()->display_name ),
				'description' => __( 'Welcome to your All-In-One Utilities dashboard! See which utilities are switched on, what is waiting to be cleaned, and how your plugins are doing.', 'all-in-one-utilities' ),
				'class'       => 'aiou-dashboard',
			)
		);
		?>

			<div class="aiou-stats">
				<a class="aiou-stat" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-settings' ) ); ?>">
					<span class="aiou-stat__label"><?php esc_html_e( 'Switches on', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['switches_on'] ) ); ?></span>
					<?php /* translators: 1: number of settings tabs with something switched on, 2: all tabs */ ?>
					<span class="aiou-stat__note"><?php echo esc_html( sprintf( __( 'in %1$s of %2$s settings tabs', 'all-in-one-utilities' ), number_format_i18n( $stats['tabs_in_use'] ), number_format_i18n( count( $stats['tabs'] ) ) ) ); ?></span>
				</a>
				<a class="aiou-stat<?php echo $stats['to_clean'] ? ' aiou-stat--alert' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . CleanupPage::PAGE_SLUG ) ); ?>">
					<span class="aiou-stat__label"><?php esc_html_e( 'Items to clean', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['to_clean'] ) ); ?></span>
					<span class="aiou-stat__note"><?php esc_html_e( 'in Database Cleanup', 'all-in-one-utilities' ); ?></span>
				</a>
				<a class="aiou-stat" href="<?php echo esc_url( null === $stats['emails'] ? admin_url( 'admin.php?page=' . Menu::SLUG . '-settings&tab=emails' ) : admin_url( 'admin.php?page=' . LogAdminPage::PAGE_SLUG ) ); ?>">
					<span class="aiou-stat__label"><?php esc_html_e( 'Emails, last 7 days', 'all-in-one-utilities' ); ?></span>
					<?php if ( null === $stats['emails'] ) : ?>
						<span class="aiou-stat__value">&mdash;</span>
						<span class="aiou-stat__note"><?php esc_html_e( 'Email Log is off', 'all-in-one-utilities' ); ?></span>
					<?php else : ?>
						<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['emails']['sent'] ) ); ?></span>
						<?php /* translators: %s: number of failed emails */ ?>
						<span class="aiou-stat__note"><?php echo esc_html( sprintf( _n( '%s failed', '%s failed', $stats['emails']['failed'], 'all-in-one-utilities' ), number_format_i18n( $stats['emails']['failed'] ) ) ); ?></span>
					<?php endif; ?>
				</a>
				<a class="aiou-stat" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-about' ) ); ?>">
					<span class="aiou-stat__label"><?php esc_html_e( 'Plugins active', 'all-in-one-utilities' ); ?></span>
					<span class="aiou-stat__value"><?php echo esc_html( number_format_i18n( $stats['plugins_active'] ) . ' / ' . number_format_i18n( count( $stats['plugins'] ) ) ); ?></span>
					<span class="aiou-stat__note"><?php esc_html_e( 'All-in-One Utilities family', 'all-in-one-utilities' ); ?></span>
				</a>
			</div>

			<div id="dashboard-widgets-wrap">
				<div id="dashboard-widgets" class="metabox-holder<?php echo esc_attr( $columns_css ); ?>">
					<div id="postbox-container-1" class="postbox-container">
						<?php do_meta_boxes( $this->hook_suffix, 'normal', null ); ?>
					</div>
					<div id="postbox-container-2" class="postbox-container">
						<?php do_meta_boxes( $this->hook_suffix, 'side', null ); ?>
					</div>
				</div>
			</div>

			<?php
			wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
			wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce', false );

			AdminShell::page_aside();
			AdminShell::page_end();
	}

	/**
	 * The figures the tiles and widgets show.
	 *
	 * @return array<string,mixed>
	 */
	private function stats(): array {

		if ( null !== $this->stats ) {
			return $this->stats;
		}

		// Settings: switches on, per tab. A switch is a checkbox, or a
		// dropdown with an "Off" choice (e.g. Duplicate Posts' scheduled
		// scan), which is on when set to anything else.
		$tabs = array();
		$on   = 0;
		$used = 0;
		foreach ( $this->settings->get_tabs() as $tab_id => $tab ) {
			$values = $this->settings->get_values( $tab_id );
			$count  = 0;
			$total  = 0;
			foreach ( $this->settings->get_sections( $tab_id ) as $section ) {
				foreach ( $this->settings->get_fields( $tab_id, $section['id'] ) as $field ) {
					$value = $values[ $section['id'] ][ $field->id ] ?? $field->default;
					if ( 'checkbox' === $field->type ) {
						$is_on = ! empty( $value );
					} elseif ( 'select' === $field->type && isset( ( (array) ( $field->args['choices'] ?? array() ) )['off'] ) ) {
						$is_on = 'off' !== $value;
					} else {
						continue;
					}
					++$total;
					if ( $is_on ) {
						++$count;
					}
				}
			}
			if ( 0 === $total ) {
				continue;
			}
			$tabs[ $tab_id ] = array(
				'label' => $tab['label'],
				'page'  => $tab['page'],
				'on'    => $count,
				'total' => $total,
			);
			$on             += $count;
			$used           += $count > 0 ? 1 : 0;
		}

		// Database Cleanup: items in every category that deletes something.
		$to_clean = 0;
		foreach ( CleanupTasks::all() as $task ) {
			if ( 'optimize_tables' !== $task->id ) {
				$to_clean += (int) ( $task->count )();
			}
		}

		// Email Log, when it's on.
		$emails = null;
		if ( EmailLogFeature::is_enabled() ) {
			$since  = wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS );
			$emails = array(
				'sent'   => LogRepository::count( array( 'date_from' => $since ) ),
				'failed' => LogRepository::count(
					array(
						'date_from' => $since,
						'status'    => 'failed',
					)
				),
			);
		}

		$plugins = AboutScreen::products();

		$this->stats = array(
			'tabs'           => $tabs,
			'switches_on'    => $on,
			'tabs_in_use'    => $used,
			'to_clean'       => $to_clean,
			'emails'         => $emails,
			'plugins'        => $plugins,
			'plugins_active' => count(
				array_filter(
					$plugins,
					static function ( array $p ): bool {
						return 'active' === ( $p['status'] ?? '' );
					}
				)
			),
		);

		return $this->stats;
	}

	/**
	 * "Settings overview" widget: every settings tab with how many of its
	 * switches are on, grouped by page.
	 *
	 * @return void
	 */
	public function render_settings_widget(): void {

		$groups = array();
		foreach ( $this->stats()['tabs'] as $tab_id => $tab ) {
			$is_woo                      = 'woo' === $tab['page'];
			$group                       = $is_woo ? __( 'WooCommerce', 'all-in-one-utilities' ) : __( 'Settings', 'all-in-one-utilities' );
			$tab['url']                  = admin_url( 'admin.php?page=' . ( $is_woo ? 'aiou-woo' : Menu::SLUG . '-settings' ) . '&tab=' . $tab_id );
			$groups[ $group ][ $tab_id ] = $tab;
		}
		ksort( $groups ); // "Settings" before "WooCommerce".

		foreach ( $groups as $group => $tabs ) :
			?>
			<h3 class="aiou-list__group-title"><?php echo esc_html( (string) $group ); ?></h3>
			<ul class="aiou-dash__rows aiou-dash__rows--grid">
				<?php foreach ( $tabs as $tab ) : ?>
					<li>
						<a href="<?php echo esc_url( $tab['url'] ); ?>"><?php echo esc_html( $tab['label'] ); ?></a>
						<span class="aiou-pill<?php echo $tab['on'] ? ' is-dark' : ''; ?>">
							<?php
							/* translators: 1: switches on, 2: all switches */
							echo esc_html( sprintf( __( '%1$s of %2$s on', 'all-in-one-utilities' ), number_format_i18n( $tab['on'] ), number_format_i18n( $tab['total'] ) ) );
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php
		endforeach;
	}

	/**
	 * "Maintenance" widget: what needs attention, with a button for each.
	 *
	 * @return void
	 */
	public function render_maintenance_widget(): void {

		$stats = $this->stats();
		?>
		<ul class="aiou-dash__tasks">
			<li>
				<span class="aiou-dash__task-info">
					<strong><?php esc_html_e( 'Database Cleanup', 'all-in-one-utilities' ); ?></strong>
					<span class="aiou-muted">
						<?php
						echo $stats['to_clean']
							/* translators: %s: number of items */
							? esc_html( sprintf( _n( '%s leftover item can be removed.', '%s leftover items can be removed.', $stats['to_clean'], 'all-in-one-utilities' ), number_format_i18n( $stats['to_clean'] ) ) )
							: esc_html__( 'Nothing to clean right now.', 'all-in-one-utilities' );
						?>
					</span>
				</span>
				<a class="aiou-btn<?php echo $stats['to_clean'] ? '' : ' aiou-btn--ghost'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . CleanupPage::PAGE_SLUG ) ); ?>"><?php echo $stats['to_clean'] ? esc_html__( 'Review', 'all-in-one-utilities' ) : esc_html__( 'Open', 'all-in-one-utilities' ); ?></a>
			</li>
			<li>
				<span class="aiou-dash__task-info">
					<strong><?php esc_html_e( 'Email Log', 'all-in-one-utilities' ); ?></strong>
					<span class="aiou-muted">
						<?php
						if ( null === $stats['emails'] ) {
							esc_html_e( 'Off -- turn it on to keep a record of every email this site sends.', 'all-in-one-utilities' );
						} elseif ( $stats['emails']['failed'] ) {
							/* translators: %s: number of failed emails */
							echo esc_html( sprintf( _n( '%s email failed to send in the last 7 days.', '%s emails failed to send in the last 7 days.', $stats['emails']['failed'], 'all-in-one-utilities' ), number_format_i18n( $stats['emails']['failed'] ) ) );
						} else {
							/* translators: %s: number of emails */
							echo esc_html( sprintf( _n( '%s email sent in the last 7 days, none failed.', '%s emails sent in the last 7 days, none failed.', $stats['emails']['sent'], 'all-in-one-utilities' ), number_format_i18n( $stats['emails']['sent'] ) ) );
						}
						?>
					</span>
				</span>
				<?php if ( null === $stats['emails'] ) : ?>
					<a class="aiou-btn aiou-btn--ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-settings&tab=emails' ) ); ?>"><?php esc_html_e( 'Turn on', 'all-in-one-utilities' ); ?></a>
				<?php else : ?>
					<a class="aiou-btn<?php echo $stats['emails']['failed'] ? '' : ' aiou-btn--ghost'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . LogAdminPage::PAGE_SLUG . ( $stats['emails']['failed'] ? '&status=failed' : '' ) ) ); ?>"><?php echo $stats['emails']['failed'] ? esc_html__( 'See failures', 'all-in-one-utilities' ) : esc_html__( 'Open', 'all-in-one-utilities' ); ?></a>
				<?php endif; ?>
			</li>
			<li>
				<span class="aiou-dash__task-info">
					<strong><?php esc_html_e( 'Settings backup', 'all-in-one-utilities' ); ?></strong>
					<span class="aiou-muted"><?php esc_html_e( 'Export your settings to a file before big changes, or to copy them to another site.', 'all-in-one-utilities' ); ?></span>
				</span>
				<a class="aiou-btn aiou-btn--ghost" href="<?php echo esc_url( ToolsScreen::url( ImportExportScreen::TAB ) ); ?>"><?php esc_html_e( 'Export', 'all-in-one-utilities' ); ?></a>
			</li>
		</ul>
		<?php
	}

	/**
	 * "Your plugins" widget -- which plugins in the WordTenance family are
	 * active, the same statuses as the About screen.
	 *
	 * @return void
	 */
	public function render_at_a_glance_widget(): void {
		?>
		<ul class="aiou-dash__rows">
			<?php foreach ( $this->stats()['plugins'] as $id => $plugin ) : ?>
				<li>
					<a href="<?php echo esc_url( 'active' === $plugin['status'] && ! empty( $plugin['links'] ) ? (string) reset( $plugin['links'] ) : admin_url( 'admin.php?page=' . Menu::SLUG . '-about#' . $id ) ); ?>">
						<?php echo esc_html( $plugin['short'] ); ?>
					</a>
					<?php AboutScreen::render_status( $plugin ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="aiou-dash__more"><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-about' ) ); ?>"><?php esc_html_e( 'What each plugin adds', 'all-in-one-utilities' ); ?> &rarr;</a></p>
		<?php
	}

	/**
	 * "System" widget.
	 *
	 * @return void
	 */
	public function render_system_widget(): void {

		global $wpdb;

		$items = array(
			__( 'All-in-One Utilities', 'all-in-one-utilities' ) => AIOU_VERSION,
			__( 'WordPress', 'all-in-one-utilities' ) => get_bloginfo( 'version' ),
			__( 'PHP', 'all-in-one-utilities' )       => PHP_VERSION,
			__( 'Database', 'all-in-one-utilities' )  => (string) $wpdb->db_server_info(),
		);
		?>
		<dl class="aiou-dash__system">
			<?php foreach ( $items as $label => $value ) : ?>
				<div>
					<dt><?php echo esc_html( (string) $label ); ?></dt>
					<dd><?php echo esc_html( (string) preg_replace( '/^(\d+\.\d+(\.\d+)?).*$/', '$1', $value ) ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
		<p class="aiou-dash__actions">
			<a class="aiou-btn aiou-btn--ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-system-report' ) ); ?>"><?php esc_html_e( 'System report', 'all-in-one-utilities' ); ?></a>
			<a class="aiou-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::SLUG . '-system-report#aiou-support' ) ); ?>">
				<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
				<?php esc_html_e( 'Email support', 'all-in-one-utilities' ); ?>
			</a>
		</p>
		<?php
	}
}
