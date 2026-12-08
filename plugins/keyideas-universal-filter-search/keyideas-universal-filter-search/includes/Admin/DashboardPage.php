<?php
/**
 * Overview admin page: status tiles, Setup Guide, recent filter sets and quick actions.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

use KeyideasUniversalFilterSearch\Core\Installer;
use KeyideasUniversalFilterSearch\Core\SearchForms;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the initial plugin admin page.
 */
class DashboardPage {

	/**
	 * Render page markup.
	 *
	 * @return void
	 */
	public function render() {
		$setup_completed    = SetupWizardPage::is_completed();
		$setup_url          = admin_url( 'admin.php?page=' . AdminMenu::SETUP_PAGE_SLUG );
		$scanner_url        = admin_url( 'admin.php?page=' . AdminMenu::DATA_SCANNER_PAGE_SLUG );
		$filter_sets_url    = admin_url( 'admin.php?page=' . AdminMenu::FILTER_SETS_PAGE_SLUG );
		$smart_search_url   = SmartSearchPage::get_page_url();
		$icon_packs_url     = admin_url( 'admin.php?page=' . AdminMenu::ICON_PACKS_PAGE_SLUG );
		$new_filter_set_url = add_query_arg(
			array(
				'page'        => AdminMenu::FILTER_SETS_PAGE_SLUG,
				'kufs_action' => 'new',
			),
			admin_url( 'admin.php' )
		);
		$filter_stats       = self::get_filter_set_stats();
		$scan_summary       = self::get_scan_summary_map();
		$search_stats       = self::get_search_stats();
		$setup_steps        = self::get_setup_steps( $setup_completed, $filter_stats, $search_stats, $setup_url, $filter_sets_url, $new_filter_set_url, $smart_search_url, $icon_packs_url );
		$required_steps     = array_filter(
			$setup_steps,
			static function ( $step ) {
				return ! $step['optional'];
			}
		);
		$done_steps         = array_filter(
			$required_steps,
			static function ( $step ) {
				return $step['done'];
			}
		);
		?>
		<div class="wrap kufs-admin-page kufs-admin-surface kufs-overview-page">
			<div class="kufs-page-heading">
				<div>
					<h1><?php esc_html_e( 'Overview', 'keyideas-universal-filter-search' ); ?></h1>
					<p><?php esc_html_e( 'Your store filters and search at a glance.', 'keyideas-universal-filter-search' ); ?></p>
				</div>
				<a class="kufs-btn-secondary" href="<?php echo esc_url( $setup_url ); ?>">
					<?php echo esc_html( $setup_completed ? __( 'Review setup', 'keyideas-universal-filter-search' ) : __( 'Open setup wizard', 'keyideas-universal-filter-search' ) ); ?>
				</a>
			</div>

			<?php
			kufs_render_admin_template(
				'admin-settings/dashboard/dashboard',
				array(
					'tiles'              => self::get_status_tiles( $filter_stats, $scan_summary, $search_stats, $filter_sets_url, $smart_search_url, $scanner_url ),
					'setup_steps'        => $setup_steps,
					'steps_done'         => count( $done_steps ),
					'steps_total'        => count( $required_steps ),
					'plan_html'          => self::get_plan_html(),
					'filter_sets_url'    => $filter_sets_url,
					'recent_sets'        => self::get_recent_filter_sets(),
					'quick_actions'      => array(
						array(
							'label' => __( 'Create filter set', 'keyideas-universal-filter-search' ),
							'url'   => $new_filter_set_url,
						),
						array(
							'label' => __( 'Manage search forms', 'keyideas-universal-filter-search' ),
							'url'   => $smart_search_url,
						),
						array(
							'label' => __( 'Manage icon packs', 'keyideas-universal-filter-search' ),
							'url'   => $icon_packs_url,
						),
						array(
							'label' => __( 'Run source scan', 'keyideas-universal-filter-search' ),
							'url'   => $scanner_url,
						),
					),
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Return the "Your plan" card markup, or '' when this build has no plans.
	 *
	 * @return string
	 */
	private static function get_plan_html() {
		$html = '';
return $html;
	}

	/**
	 * Return the status tiles shown at the top of the Overview.
	 *
	 * @param array<string, int>  $filter_stats Filter set counts.
	 * @param array<string, int>  $scan_summary Scan summary counts.
	 * @param array<string, mixed> $search_stats Smart Search counts.
	 * @param string              $filter_sets_url Filter sets URL.
	 * @param string              $smart_search_url Smart Search URL.
	 * @param string              $scanner_url Data scanner URL.
	 * @return array<int, array<string, string>>
	 */
	private static function get_status_tiles( $filter_stats, $scan_summary, $search_stats, $filter_sets_url, $smart_search_url, $scanner_url ) {
		return array(
			array(
				'label'  => __( 'Active filter sets', 'keyideas-universal-filter-search' ),
				'value'  => (string) $filter_stats['active'],
				/* translators: %d: total number of filter sets. */
				'detail' => sprintf( __( 'of %d', 'keyideas-universal-filter-search' ), $filter_stats['total'] ),
				'link'   => __( 'Manage filter sets', 'keyideas-universal-filter-search' ),
				'url'    => $filter_sets_url,
			),
			array(
				'label'  => __( 'Search forms', 'keyideas-universal-filter-search' ),
				'value'  => (string) $search_stats['forms'],
				'detail' => $search_stats['enabled'] ? __( 'Smart Search is on', 'keyideas-universal-filter-search' ) : __( 'Smart Search is off', 'keyideas-universal-filter-search' ),
				'link'   => __( 'Open Smart Search', 'keyideas-universal-filter-search' ),
				'url'    => $smart_search_url,
			),
			array(
				'label'  => __( 'Linked taxonomies', 'keyideas-universal-filter-search' ),
				'value'  => (string) $scan_summary['taxonomies'],
				'detail' => '',
				'link'   => __( 'Run source scan', 'keyideas-universal-filter-search' ),
				'url'    => $scanner_url,
			),
			array(
				'label'  => __( 'Available terms', 'keyideas-universal-filter-search' ),
				'value'  => (string) $scan_summary['terms'],
				'detail' => '',
				'link'   => __( 'Run source scan', 'keyideas-universal-filter-search' ),
				'url'    => $scanner_url,
			),
		);
	}

	/**
	 * Return search form and Smart Search switch state.
	 *
	 * @return array{forms: int, active_forms: int, enabled: bool}
	 */
	private static function get_search_stats() {
		$forms  = class_exists( SearchForms::class ) ? SearchForms::get_all() : array();
		$active = array_filter(
			(array) $forms,
			static function ( $form ) {
				return isset( $form['status'] ) && 'active' === $form['status'];
			}
		);

		return array(
			'forms'        => count( (array) $forms ),
			'active_forms' => count( $active ),
			'enabled'      => SmartSearchPage::is_enabled(),
		);
	}

	/**
	 * Return the Setup Guide steps with their done state.
	 *
	 * @param bool                 $setup_completed Whether the setup wizard is completed.
	 * @param array<string, int>   $filter_stats Filter set counts.
	 * @param array<string, mixed> $search_stats Smart Search counts.
	 * @param string               $setup_url Setup wizard URL.
	 * @param string               $filter_sets_url Filter sets URL.
	 * @param string               $new_filter_set_url New filter set URL.
	 * @param string               $smart_search_url Smart Search URL.
	 * @param string               $icon_packs_url Icon packs URL.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_setup_steps( $setup_completed, $filter_stats, $search_stats, $setup_url, $filter_sets_url, $new_filter_set_url, $smart_search_url, $icon_packs_url ) {
		$has_active_set    = $filter_stats['active'] > 0;
		$has_search_form   = $search_stats['enabled'] && $search_stats['active_forms'] > 0;

		$steps = array(
			array(
				'title'       => __( 'Run the setup wizard', 'keyideas-universal-filter-search' ),
				'description' => __( 'Pick your store type. The wizard reads your categories and attributes and builds a starter filter set.', 'keyideas-universal-filter-search' ),
				'button'      => $setup_completed ? __( 'Review setup', 'keyideas-universal-filter-search' ) : __( 'Open setup wizard', 'keyideas-universal-filter-search' ),
				'url'         => $setup_url,
				'done'        => $setup_completed,
				'optional'    => false,
			),
			array(
				'title'       => __( 'Create an active filter set', 'keyideas-universal-filter-search' ),
				'description' => __( 'Choose the filters shoppers see and where they show: the shop page or selected categories.', 'keyideas-universal-filter-search' ),
				'button'      => $has_active_set ? __( 'Go to filter sets', 'keyideas-universal-filter-search' ) : __( 'Create filter set', 'keyideas-universal-filter-search' ),
				'url'         => $has_active_set ? $filter_sets_url : $new_filter_set_url,
				'done'        => $has_active_set,
				'optional'    => false,
			),
			array(
				'title'       => __( 'Add Smart Search', 'keyideas-universal-filter-search' ),
				'description' => __( 'Turn on Smart Search and keep at least one active search form. Place it with its shortcode or let it replace the theme search box.', 'keyideas-universal-filter-search' ),
				'button'      => __( 'Go to Smart Search', 'keyideas-universal-filter-search' ),
				'url'         => $smart_search_url,
				'done'        => $has_search_form,
				'optional'    => false,
			),
			array(
				'title'       => __( 'Customize icon packs', 'keyideas-universal-filter-search' ),
				'description' => __( 'Pick icons for attribute terms so visual filters match your store.', 'keyideas-universal-filter-search' ),
				'button'      => __( 'Go to icon packs', 'keyideas-universal-filter-search' ),
				'url'         => $icon_packs_url,
				'done'        => false,
				'optional'    => true,
			),
		);

		// Open the first step that is not done yet.
		$open_index = null;
		foreach ( $steps as $index => $step ) {
			if ( ! $step['done'] && ! $step['optional'] ) {
				$open_index = $index;
				break;
			}
		}

		foreach ( $steps as $index => $step ) {
			$steps[ $index ]['open'] = $index === $open_index;
		}

		return $steps;
	}

	/**
	 * Return filter set counts for dashboard metrics.
	 *
	 * @return array<string, int>
	 */
	private static function get_filter_set_stats() {
		global $wpdb;

		$tables = Installer::get_table_names();

		if ( ! self::table_exists( $tables['filter_sets'] ) ) {
			return array(
				'total'  => 0,
				'active' => 0,
				'items'  => 0,
			);
		}

		$filter_sets_table  = esc_sql( $tables['filter_sets'] );
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$filter_sets_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$active = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$filter_sets_table} WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$items  = 0;

		if ( self::table_exists( $tables['filter_items'] ) ) {
			$filter_items_table = esc_sql( $tables['filter_items'] );
			$items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$filter_items_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		return array(
			'total'  => $total,
			'active' => $active,
			'items'  => $items,
		);
	}

	/**
	 * Return scan summary values keyed for dashboard display.
	 *
	 * @return array<string, int>
	 */
	private static function get_scan_summary_map() {
		$summary = SetupWizardPage::get_scan_summary( 'product' );

		return array(
			'taxonomies' => isset( $summary[1]['value'] ) ? absint( $summary[1]['value'] ) : 0,
			'terms'      => isset( $summary[2]['value'] ) ? absint( $summary[2]['value'] ) : 0,
		);
	}

	/**
	 * Return recent filter sets for dashboard activity.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_recent_filter_sets() {
		global $wpdb;

		$tables = Installer::get_table_names();

		if ( ! self::table_exists( $tables['filter_sets'] ) ) {
			return array();
		}

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT fs.id, fs.name, fs.status, fs.updated_at, COUNT(fi.id) AS filter_count
				FROM %i fs
				LEFT JOIN %i fi ON fi.filter_set_id = fs.id
				GROUP BY fs.id, fs.name, fs.status, fs.updated_at
				ORDER BY fs.updated_at DESC
				LIMIT 4',
				$tables['filter_sets'],
				$tables['filter_items']
			),
			ARRAY_A
		);
	}

	/**
	 * Return whether a database table exists.
	 *
	 * @param string $table_name Database table name.
	 * @return bool
	 */
	private static function table_exists( $table_name ) {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
