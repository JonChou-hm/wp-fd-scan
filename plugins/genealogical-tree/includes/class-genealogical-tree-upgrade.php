<?php
/**
 * Data upgrades.
 *
 * @link       https://wordpress.org/plugins/genealogical-tree/
 * @since      2.1.8
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/includes
 */

namespace Zqe;

/**
 * Two kinds of upgrade live here:
 *
 * - `maybe_upgrade()` runs once per plugin version on admin_init (roles, rewrite rules).
 * - `ver_upgrade()` is the one-off 2.1.8 data migration, started by an administrator from the admin notice
 *   through an authenticated, nonce-checked AJAX call. It is idempotent: records that already use the current
 *   meta layout are only marked, never rewritten.
 *
 * @since      2.1.8
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/includes
 * @author     ak devs <akdevs.fr@gmail.com>
 */
class Genealogical_Tree_Upgrade {

	/**
	 * The plugin object, for the admin helpers the family migration needs.
	 *
	 * @var \Zqe\Genealogical_Tree|null
	 */
	private $plugin;

	/**
	 * Lazily created admin instance (find_or_create_family / is_wife_or_husband live there).
	 *
	 * @var \Zqe\Genealogical_Tree_Admin|null
	 */
	private $admin;

	/**
	 * Constructor.
	 *
	 * @param \Zqe\Genealogical_Tree|null $plugin The plugin object.
	 */
	public function __construct( $plugin = null ) {
		$this->plugin = $plugin;
	}

	/**
	 * Version-based upgrade routine: whenever the stored version differs from the running one, resync the roles
	 * (capability changes ship with releases) and flush rewrite rules once.
	 *
	 * @since    2.2.9
	 */
	public function maybe_upgrade() {
		$stored = get_option( 'genealogical_tree_db_version', '' );
		if ( GENEALOGICAL_TREE_VERSION === $stored ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) && '' !== $stored ) {
			// Let an administrator's request do the work; nothing here is needed to serve a page.
			return;
		}
		\Zqe\Genealogical_Tree_Activator::sync_roles();
		flush_rewrite_rules();
		update_option( 'genealogical_tree_db_version', GENEALOGICAL_TREE_VERSION );
	}

	/**
	 * The admin notice that offers the 2.1.8 data migration.
	 *
	 * @since    2.1.8
	 */
	public function admin_notice__info() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%1$s <a id="Upgrade-Genealogical-Tree-Database" class="button" href="#">%2$s</a></p></div>',
			esc_html__( 'Genealogical Tree changed its database structure. Please run the upgrade, otherwise trees may not render correctly.', 'genealogical-tree' ),
			esc_html__( 'Upgrade Genealogical Tree Database', 'genealogical-tree' )
		);
	}

	/**
	 * AJAX entry point of the data migration. Administrators only, with the plugin's admin nonce.
	 *
	 * @since    2.1.8
	 */
	public function ver_upgrade() {
		if ( ! check_ajax_referer( 'gt_ajax_nonce', 'nonce', false ) ) {
			wp_send_json_error( __( 'Invalid nonce', 'genealogical-tree' ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'genealogical-tree' ), 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$this->fix_ver_upgrade_ajax();
		$this->fix218();

		if ( isset( $_POST['_gt_version_fixed_through_notice'] ) ) {
			add_site_option( '_gt_version_fixed_through_notice', time() );
		}
		wp_send_json_success( __( 'Database upgrade finished.', 'genealogical-tree' ) );
	}

	/**
	 * The admin object that owns the family helpers.
	 *
	 * @return \Zqe\Genealogical_Tree_Admin|null
	 */
	private function admin() {
		if ( null === $this->admin ) {
			if ( $this->plugin && isset( $this->plugin->admin ) && $this->plugin->admin instanceof \Zqe\Genealogical_Tree_Admin ) {
				$this->admin = $this->plugin->admin;
			} elseif ( $this->plugin ) {
				$this->admin = new \Zqe\Genealogical_Tree_Admin( $this->plugin );
			}
		}
		return $this->admin;
	}

	/**
	 * Pre-2.1.8 installs stored spouse links on the person (`wife`/`husb`/`spouses`) instead of on a family post.
	 * Create the family posts for persons that still have no fams/famc.
	 *
	 * @since    2.1.8
	 */
	public function fix_ver_upgrade_ajax() {
		$admin = $this->admin();
		if ( ! $admin ) {
			return;
		}

		$query = new \WP_Query(
			array(
				'post_type'      => 'gt-member',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'fams',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'famc',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		$members = $query->posts;

		foreach ( $members as $member_id ) {
			$wife = absint( get_post_meta( $member_id, 'wife', true ) );
			$husb = absint( get_post_meta( $member_id, 'husb', true ) );
			if ( ! $wife && ! $husb ) {
				continue;
			}
			$admin->find_or_create_family( $wife, $husb, array( array( 'id' => $member_id, 'pedi' => '' ) ) );
		}

		foreach ( $members as $member_id ) {
			$spouses = get_post_meta( $member_id, 'spouses', true );
			if ( ! is_array( $spouses ) ) {
				continue;
			}
			foreach ( $spouses as $spouse ) {
				$spouse_id = is_array( $spouse ) && isset( $spouse['id'] ) ? absint( $spouse['id'] ) : 0;
				if ( ! $spouse_id ) {
					continue;
				}
				$wife_or_husb = $admin->is_wife_or_husband( $member_id, $spouse_id );
				$wife         = isset( $wife_or_husb['wife'] ) ? absint( $wife_or_husb['wife'] ) : 0;
				$husb         = isset( $wife_or_husb['husb'] ) ? absint( $wife_or_husb['husb'] ) : 0;
				if ( $wife || $husb ) {
					$admin->find_or_create_family( $wife, $husb, array() );
				}
			}
		}
	}

	/**
	 * Whether a meta row is in the pre-2.1.8 layout (a scalar, or a list wrapper holding several items).
	 *
	 * @param mixed $row Meta row.
	 * @return bool
	 */
	private function is_legacy_list_row( $row ) {
		if ( ! is_array( $row ) ) {
			return false;
		}
		if ( empty( $row ) ) {
			return false;
		}
		return array_keys( $row ) === range( 0, count( $row ) - 1 );
	}

	/**
	 * Convert 2.1.7 meta into the 2.1.8+ layout. Only legacy rows are rewritten; rows that already use the current
	 * layout are kept as they are, so running this on a modern install changes nothing except the marker.
	 *
	 * @since    2.1.8
	 */
	public function fix218() {
		$query = new \WP_Query(
			array(
				'post_type'      => 'gt-member',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'v218f',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $query->posts as $member_id ) {
			$back = array();

			// Names: legacy installs had full_name/given_name/surname; modern ones have `names` rows already.
			$names = get_post_meta( $member_id, 'names' );
			if ( empty( $names ) ) {
				$names = array(
					array(
						'name' => (string) get_post_meta( $member_id, 'full_name', true ),
						'npfx' => '',
						'givn' => (string) get_post_meta( $member_id, 'given_name', true ),
						'nick' => '',
						'spfx' => '',
						'surn' => (string) get_post_meta( $member_id, 'surname', true ),
						'nsfx' => '',
					),
				);
				foreach ( $names as $name ) {
					add_post_meta( $member_id, 'names', $name );
				}
				$back['names'] = $names;
			}

			// fams / famc: legacy rows are bare IDs, current rows are arrays.
			foreach ( array( 'fams', 'famc' ) as $key ) {
				$rows = get_post_meta( $member_id, $key );
				if ( empty( $rows ) ) {
					continue;
				}
				$has_legacy = false;
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						$has_legacy = true;
						break;
					}
				}
				if ( ! $has_legacy ) {
					continue;
				}
				$back[ $key ] = $rows;
				delete_post_meta( $member_id, $key );
				foreach ( $rows as $row ) {
					if ( is_array( $row ) ) {
						add_post_meta( $member_id, $key, $row );
					} elseif ( 'fams' === $key ) {
						add_post_meta( $member_id, 'fams', array( 'fams' => (int) $row, 'order' => 0 ) );
					} else {
						add_post_meta( $member_id, 'famc', array( 'famc' => (int) $row, 'pedi' => '' ) );
					}
				}
			}

			// Events: legacy `event` option array → one `even` row per event.
			$events = get_post_meta( $member_id, 'event', true );
			if ( is_array( $events ) && ! empty( $events ) && ! get_post_meta( $member_id, 'even' ) ) {
				foreach ( $events as $event ) {
					if ( ! is_array( $event ) ) {
						continue;
					}
					foreach ( $event as $ev ) {
						if ( ! is_array( $ev ) ) {
							continue;
						}
						add_post_meta(
							$member_id,
							'even',
							array(
								'tag'  => isset( $ev['type'] ) ? $ev['type'] : '',
								'even' => '',
								'type' => isset( $ev['type'] ) ? $ev['type'] : '',
								'date' => isset( $ev['date'] ) ? $ev['date'] : '',
								'plac' => isset( $ev['place'] ) ? $ev['place'] : '',
							)
						);
					}
				}
			}

			// note / phone / email / address: a legacy install kept one row holding a list; now one row per item.
			foreach ( array( 'note', 'phone', 'email', 'address' ) as $key ) {
				$rows = get_post_meta( $member_id, $key );
				if ( empty( $rows ) ) {
					continue;
				}
				$changed = false;
				$new     = array();
				foreach ( $rows as $row ) {
					if ( $this->is_legacy_list_row( $row ) ) {
						$changed = true;
						foreach ( $row as $item ) {
							$new[] = $item;
						}
					} else {
						$new[] = $row;
					}
				}
				if ( ! $changed ) {
					continue;
				}
				$back[ $key ] = $rows;
				delete_post_meta( $member_id, $key );
				foreach ( $new as $item ) {
					add_post_meta( $member_id, $key, $item );
				}
			}

			if ( ! empty( $back ) ) {
				update_post_meta( $member_id, 'back_v218f', $back );
			}
			add_post_meta( $member_id, 'v218f', 'yes', true );
		}

		$query = new \WP_Query(
			array(
				'post_type'      => 'gt-family',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'v218f',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $query->posts as $family_id ) {
			$father = absint( get_post_meta( $family_id, 'father', true ) );
			$mother = absint( get_post_meta( $family_id, 'mother', true ) );
			$chills = array_unique( array_map( 'absint', (array) get_post_meta( $family_id, 'chills' ) ) );
			$slgs   = get_post_meta( $family_id, 'slgs' );
			$events = get_post_meta( $family_id, 'event', true );

			if ( $father && ! get_post_meta( $family_id, 'husb', true ) ) {
				add_post_meta( $family_id, 'husb', $father );
			}
			if ( $mother && ! get_post_meta( $family_id, 'wife', true ) ) {
				add_post_meta( $family_id, 'wife', $mother );
			}
			$existing_chil = array_map( 'absint', (array) get_post_meta( $family_id, 'chil' ) );
			foreach ( $chills as $chil ) {
				if ( $chil && ! in_array( $chil, $existing_chil, true ) ) {
					add_post_meta( $family_id, 'chil', $chil );
				}
			}
			foreach ( (array) $slgs as $slg ) {
				if ( is_array( $slg ) && isset( $slg['place'] ) && ! isset( $slg['plac'] ) ) {
					$slg['plac'] = $slg['place'];
					add_post_meta( $family_id, 'slgs', $slg );
				}
			}
			if ( is_array( $events ) && ! empty( $events ) && ! get_post_meta( $family_id, 'even' ) ) {
				foreach ( $events as $event ) {
					if ( ! is_array( $event ) ) {
						continue;
					}
					foreach ( $event as $ev ) {
						if ( ! is_array( $ev ) ) {
							continue;
						}
						add_post_meta(
							$family_id,
							'even',
							array(
								'tag'  => isset( $ev['type'] ) ? $ev['type'] : '',
								'even' => '',
								'type' => isset( $ev['type'] ) ? $ev['type'] : '',
								'date' => isset( $ev['date'] ) ? $ev['date'] : '',
								'plac' => isset( $ev['place'] ) ? $ev['place'] : '',
							)
						);
					}
				}
			}
			add_post_meta( $family_id, 'v218f', 'yes', true );
		}
	}
}
