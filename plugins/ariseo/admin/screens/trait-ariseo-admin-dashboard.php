<?php
/**
 * Dashboard: overview, next steps, site checks, features.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard: overview, next steps, site checks, features.
 */
trait AriSEO_Admin_Dashboard {

	/**
	 * Overview tab.
	 */
	private static function tab_overview() {
		$checks = self::health_checks();
		$stats  = self::content_stats();

		$tasks  = self::tasks( $checks );
		$passed = array_filter(
			$checks,
			function ( $c ) {
				return 'good' === $c['status'];
			}
		);
		self::card( __( 'Next steps', 'ariseo' ), $tasks ? sprintf( /* translators: %d: number of tasks */ _n( '%d thing to do, most important first.', '%d things to do, most important first.', count( $tasks ), 'ariseo' ), count( $tasks ) ) : __( 'Nothing to do right now. AriSEO checks again whenever you open this page.', 'ariseo' ) );
		if ( $tasks ) {
			$names = array(
				1 => __( 'Important', 'ariseo' ),
				2 => __( 'Recommended', 'ariseo' ),
				3 => __( 'When you have time', 'ariseo' ),
			);
			echo '<ol class="ariseo-tasks">';
			foreach ( $tasks as $task ) {
				echo '<li class="is-p' . (int) $task['priority'] . '"><span class="ariseo-badge ariseo-prio">' . esc_html( $names[ (int) $task['priority'] ] ) . '</span><div><strong>' . esc_html( $task['label'] ) . '</strong>';
				if ( '' !== $task['text'] ) {
					echo '<p>' . wp_kses_post( $task['text'] ) . '</p>';
				}
				echo '</div>';
				if ( '' !== $task['url'] ) {
					echo '<a class="button' . ( 1 === (int) $task['priority'] ? ' button-primary' : '' ) . ' ariseo-task-action" href="' . esc_url( $task['url'] ) . '">' . esc_html( $task['action'] ) . '</a>';
				}
				echo '</li>';
			}
			echo '</ol>';
		}
		if ( $passed ) {
			/* translators: %d: number of checks */
			echo '<details class="ariseo-details"><summary>' . esc_html( sprintf( _n( '%d check passed', '%d checks passed', count( $passed ), 'ariseo' ), count( $passed ) ) ) . '</summary><ul class="ariseo-checks">';
			foreach ( $passed as $check ) {
				echo '<li class="is-good"><span class="ariseo-dot" aria-hidden="true"></span><div><strong>' . esc_html( $check['label'] ) . '</strong>';
				if ( ! empty( $check['text'] ) ) {
					echo '<p>' . wp_kses_post( $check['text'] ) . '</p>';
				}
				echo '</div></li>';
			}
			echo '</ul></details>';
		}
		self::end_card();

		echo '<div class="ariseo-grid">';

		$audit = AriSEO_Audit::result();
		self::card( __( 'Site audit', 'ariseo' ), $audit ? sprintf( /* translators: 1: date, 2: number of pages */ __( 'Last run %1$s on %2$s pages.', 'ariseo' ), wp_date( get_option( 'date_format' ), (int) $audit['time'] ), number_format_i18n( (int) $audit['pages'] ) ) : __( 'Checks every page for duplicate titles, missing descriptions, thin content and pages nothing links to.', 'ariseo' ) );
		if ( $audit && null !== $audit['score'] ) {
			echo '<p class="ariseo-score"><span class="ariseo-score-num">' . esc_html( (string) $audit['score'] ) . '</span> / 100</p>';
		}
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=audit' ) ) . '">' . esc_html( $audit ? __( 'See the results', 'ariseo' ) : __( 'Run the audit', 'ariseo' ) ) . '</a></p>';
		self::end_card();

		self::card( __( 'Your content', 'ariseo' ), __( 'Published posts and pages in types that search engines can index.', 'ariseo' ) );
		echo '<dl class="ariseo-stats">';
		$rows = array(
			array( __( 'Published', 'ariseo' ), $stats['total'], '' ),
			array( __( 'With a focus keyphrase', 'ariseo' ), $stats['focus'], '' ),
			array( __( 'With a written meta description', 'ariseo' ), $stats['desc'], '' ),
			array( __( 'Hidden from search (noindex)', 'ariseo' ), $stats['noindex'], '' ),
		);
		foreach ( $rows as $row ) {
			echo '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . esc_html( number_format_i18n( $row[1] ) ) . '</dd></div>';
		}
		echo '</dl>';
		if ( $stats['total'] && $stats['desc'] < $stats['total'] ) {
			echo '<p class="description">' . esc_html__( 'Pages without a written description use their excerpt or opening text. Writing one for your most important pages usually improves clicks from search.', 'ariseo' ) . '</p>';
		}
		echo '<p class="ariseo-links">';
		if ( AriSEO_Sitemap::enabled() ) {
			echo '<a class="button" href="' . esc_url( AriSEO_Sitemap::url( 'index' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View sitemap', 'ariseo' ) . '</a> ';
		}
		echo '<a class="button" href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View robots.txt', 'ariseo' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( 'https://search.google.com/test/rich-results?url=' . rawurlencode( home_url( '/' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Test home page schema', 'ariseo' ) . '</a> ';
		if ( get_option( self::SETUP_DONE ) ) {
			echo '<a class="button-link" href="' . esc_url( self::setup_url( 1 ) ) . '">' . esc_html__( 'Run setup again', 'ariseo' ) . '</a>';
		}
		echo '</p>';
		self::end_card();

		$sources = AriSEO_Import::detect();
		$pending = array_filter(
			$sources,
			function ( $source ) {
				return empty( $source['imported'] ) || ! empty( $source['active'] );
			}
		);
		if ( $sources && ! $pending ) {
			// Everything is imported and the old plugin is off: a short note instead of a call to action.
			$names = implode( ', ', wp_list_pluck( $sources, 'label' ) );
			$last  = max( array_map( 'intval', wp_list_pluck( $sources, 'imported' ) ) );
			self::card( __( 'SEO data imported', 'ariseo' ) );
			/* translators: 1: plugin names, 2: date */
			echo '<p>' . esc_html( sprintf( __( 'Imported from %1$s on %2$s.', 'ariseo' ), $names, wp_date( get_option( 'date_format' ), $last ) ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=tools' ) ) . '">' . esc_html__( 'Import again', 'ariseo' ) . '</a></p>';
			self::end_card();
		}
		// Data not imported yet, or the old plugin still active: Next steps lists it.

		self::card( __( 'AriSEO Pro', 'ariseo' ), __( 'Free AriSEO covers everything a site needs to be found. Pro will add tools that save time on bigger sites.', 'ariseo' ) );
		echo '<ul class="ariseo-pro-list"><li>' . esc_html__( 'Keyword rank tracking with Google Search Console', 'ariseo' ) . '</li><li>' . esc_html__( 'Several locations for local businesses', 'ariseo' ) . '</li></ul>';
		echo '<p><span class="ariseo-badge">' . esc_html__( 'Coming soon', 'ariseo' ) . '</span></p>';
		self::end_card();
		echo '</div>';
	}

	/**
	 * The dashboard's to-do list: failed site checks, setup, import and audit findings,
	 * ranked 1 (important) to 3 (when you have time).
	 *
	 * @param array[]|null $checks Site checks (default: run them).
	 * @return array[] Items with priority, label, text (HTML), url, action.
	 */
	public static function tasks( $checks = null ) {
		$checks = null === $checks ? self::health_checks() : $checks;
		$tasks  = array();
		foreach ( $checks as $check ) {
			if ( 'good' === $check['status'] ) {
				continue;
			}
			$tasks[] = array(
				'priority' => 'bad' === $check['status'] ? 1 : 2,
				'label'    => $check['label'],
				'text'     => isset( $check['text'] ) ? (string) $check['text'] : '',
				'url'      => '',
				'action'   => '',
				'weight'   => 100,
			);
		}
		if ( ! get_option( self::SETUP_DONE ) ) {
			$tasks[] = array(
				'priority' => 1,
				'label'    => __( 'Finish the five-minute setup', 'ariseo' ),
				'text'     => esc_html__( 'Tell search engines who is behind the site, add your business details and bring over your old SEO data. Every step can be skipped.', 'ariseo' ) . ' <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ariseo_setup_done&skip=1' ), 'ariseo_setup_done' ) ) . '">' . esc_html__( 'I will set it up myself', 'ariseo' ) . '</a>',
				'url'      => self::setup_url( 1 ),
				'action'   => __( 'Start setup', 'ariseo' ),
				'weight'   => 90,
			);
		}
		foreach ( AriSEO_Import::detect() as $source ) {
			if ( empty( $source['imported'] ) ) {
				$tasks[] = array(
					'priority' => 1,
					/* translators: %s: plugin name */
					'label'    => sprintf( __( 'Import your SEO data from %s', 'ariseo' ), $source['label'] ),
					/* translators: 1: number of posts, 2: number of terms */
					'text'     => esc_html( sprintf( __( 'Found for %1$s posts and %2$s terms. Without it, those pages lose their titles and descriptions.', 'ariseo' ), number_format_i18n( $source['posts'] ), number_format_i18n( $source['terms'] ) ) ),
					'url'      => admin_url( 'admin.php?page=' . self::SLUG . '&tab=tools' ),
					'action'   => __( 'Import', 'ariseo' ),
					'weight'   => 95,
				);
			}
		}
		$audit = AriSEO_Audit::result();
		if ( ! $audit ) {
			$tasks[] = array(
				'priority' => 2,
				'label'    => __( 'Run the site audit', 'ariseo' ),
				'text'     => esc_html__( 'Finds duplicate titles, missing descriptions, thin pages and pages nothing links to.', 'ariseo' ),
				'url'      => admin_url( 'admin.php?page=' . self::SLUG . '&tab=audit' ),
				'action'   => __( 'Run the audit', 'ariseo' ),
				'weight'   => 50,
			);
		} else {
			$labels = AriSEO_Audit::issues();
			foreach ( AriSEO_Audit::WEIGHTS as $issue => $weight ) {
				$count = isset( $audit['issues'][ $issue ] ) ? count( (array) $audit['issues'][ $issue ] ) : 0;
				if ( ! $count ) {
					continue;
				}
				$tasks[] = array(
					'priority' => $weight >= 15 ? 2 : 3,
					/* translators: 1: number of pages, 2: problem */
					'label'    => sprintf( _n( '%1$s page: %2$s', '%1$s pages: %2$s', $count, 'ariseo' ), number_format_i18n( $count ), $labels[ $issue ]['label'] ),
					'text'     => esc_html( $labels[ $issue ]['fix'] ),
					'url'      => admin_url( 'admin.php?page=' . self::SLUG . '&tab=audit#ariseo-issue-' . $issue ),
					'action'   => __( 'See the pages', 'ariseo' ),
					'weight'   => $weight,
				);
			}
			if ( time() - (int) $audit['time'] > 30 * DAY_IN_SECONDS ) {
				$tasks[] = array(
					'priority' => 3,
					'label'    => __( 'Run the site audit again', 'ariseo' ),
					'text'     => esc_html__( 'The last audit is more than a month old.', 'ariseo' ),
					'url'      => admin_url( 'admin.php?page=' . self::SLUG . '&tab=audit' ),
					'action'   => __( 'Run the audit', 'ariseo' ),
					'weight'   => 1,
				);
			}
		}
		usort(
			$tasks,
			function ( $a, $b ) {
				return array( $a['priority'], -$a['weight'] ) <=> array( $b['priority'], -$b['weight'] );
			}
		);
		/**
		 * Filter the dashboard's to-do list.
		 *
		 * @param array[] $tasks Items with priority (1-3), label, text, url, action, weight.
		 */
		return apply_filters( 'ariseo_tasks', $tasks );
	}

	/**
	 * Site checks for the overview.
	 *
	 * @return array[]
	 */
	public static function health_checks() {
		$checks    = array();
		$conflicts = AriSEO_Compat::active();
		$checks[]  = $conflicts ? array(
			'status' => 'bad',
			'label'  => __( 'Another SEO plugin is active', 'ariseo' ),
			/* translators: %s: plugin names */
			'text'   => sprintf( esc_html__( '%s is active, so AriSEO is paused. Import your data, then deactivate it.', 'ariseo' ), esc_html( implode( ', ', $conflicts ) ) ),
		) : array(
			'status' => 'good',
			'label'  => __( 'AriSEO is the only SEO plugin', 'ariseo' ),
		);
		$public   = '0' !== (string) get_option( 'blog_public' );
		$checks[] = $public ? array(
			'status' => 'good',
			'label'  => __( 'Search engines may index the site', 'ariseo' ),
		) : array(
			'status' => 'bad',
			'label'  => __( 'Search engines are blocked', 'ariseo' ),
			'text'   => '<a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Untick “Discourage search engines” in Settings → Reading.', 'ariseo' ) . '</a>',
		);
		$pretty   = (bool) get_option( 'permalink_structure' );
		$checks[] = $pretty ? array(
			'status' => 'good',
			'label'  => __( 'Readable permalinks are on', 'ariseo' ),
		) : array(
			'status' => 'warn',
			'label'  => __( 'Permalinks are plain (?p=123)', 'ariseo' ),
			'text'   => '<a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Choose “Post name” in Settings → Permalinks for readable URLs.', 'ariseo' ) . '</a>',
		);
		$ml = AriSEO_Multilingual::plugin_name();
		if ( AriSEO_Multilingual::arilanguages_unreachable() ) {
			$checks[] = array(
				'status' => 'bad',
				'label'  => __( 'AriSEO cannot see your languages', 'ariseo' ),
				'text'   => '<a href="' . esc_url( admin_url( 'admin.php?page=arilang-settings' ) ) . '">' . esc_html__( 'Turn on Compatibility in Languages → Settings. AriLanguages is active, but without it AriSEO sees one language only: its titles stay in your default language, the sitemap lists one home page and no og:locale:alternate tags are printed.', 'ariseo' ) . '</a>',
			);
		} elseif ( '' !== $ml ) {
			$langs    = count( AriSEO_Multilingual::languages() );
			$checks[] = array(
				'status' => 'good',
				/* translators: %s: multilingual plugin name */
				'label'  => sprintf( __( 'Works with %s', 'ariseo' ), $ml ),
				'text'   => 'wpml' === AriSEO_Multilingual::plugin()
					? esc_html__( 'SEO fields and text settings are translated through WPML’s String Translation.', 'ariseo' )
					/* translators: %d: number of languages */
					: esc_html( sprintf( _n( '%d language found.', '%d languages found.', $langs, 'ariseo' ), $langs ) . ' ' . ( 'arilanguages' === AriSEO_Multilingual::plugin() ? __( 'Translate AriSEO’s titles and templates under Languages → Strings, group AriSEO.', 'ariseo' ) : __( 'Translate AriSEO’s titles and templates under Languages → Translations, group AriSEO.', 'ariseo' ) ) ),
			);
		}
		$checks[] = AriSEO_Sitemap::enabled() ? array(
			'status' => 'good',
			'label'  => __( 'XML sitemap is on', 'ariseo' ),
			/* translators: %s: sitemap URL */
			'text'   => sprintf( __( 'Submit %s in Google Search Console and Bing Webmaster Tools.', 'ariseo' ), '<a href="' . esc_url( AriSEO_Sitemap::url( 'index' ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( AriSEO_Sitemap::url( 'index' ) ) . '</code></a>' ),
		) : array(
			'status' => 'warn',
			'label'  => __( 'XML sitemap is off', 'ariseo' ),
		);
		$tagline  = trim( (string) get_bloginfo( 'description' ) );
		$defaults = array( 'Just another WordPress site', __( 'Just another WordPress site' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core string on purpose.
		$checks[] = ( '' !== $tagline && ! in_array( $tagline, $defaults, true ) ) || '' !== trim( (string) AriSEO_Options::get( 'home_desc' ) ) && '%tagline%' !== AriSEO_Options::get( 'home_desc' ) ? array(
			'status' => 'good',
			'label'  => __( 'Home page has a description', 'ariseo' ),
		) : array(
			'status' => 'warn',
			'label'  => __( 'Home page has no real description', 'ariseo' ),
			'text'   => '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=general' ) ) . '">' . esc_html__( 'Write one under Search appearance → Home & titles.', 'ariseo' ) . '</a>',
		);
		$has_image = (int) AriSEO_Options::get( 'default_og_image_id' ) || (int) get_option( 'site_icon' );
		$checks[]  = $has_image ? array(
			'status' => 'good',
			'label'  => __( 'Default social image is set', 'ariseo' ),
		) : array(
			'status' => 'warn',
			'label'  => __( 'No default social image', 'ariseo' ),
			'text'   => '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=business' ) ) . '">' . esc_html__( 'Pages without a featured image share with no picture. Add a default image.', 'ariseo' ) . '</a>',
		);
		if ( AriSEO_Robots::physical_robots_exists() ) {
			$listed = AriSEO_Robots::physical_robots_lists_sitemap();
			if ( true === $listed ) {
				$checks[] = array(
					'status' => 'good',
					'label'  => __( 'Your robots.txt file lists the AriSEO sitemap', 'ariseo' ),
					'text'   => esc_html__( 'A robots.txt file on the server is used instead of the one AriSEO generates. It already points search engines to your sitemap. Add any other rules to that file, not to AriSEO.', 'ariseo' ),
				);
			} else {
				$line     = 'Sitemap: ' . AriSEO_Sitemap::url( 'index' );
				$checks[] = array(
					'status' => 'warn',
					'label'  => __( 'Your robots.txt file does not list the AriSEO sitemap', 'ariseo' ),
					'text'   => esc_html__( 'A robots.txt file on the server is used instead of the one AriSEO generates. Add this line to it, or remove the file to let AriSEO generate robots.txt:', 'ariseo' ) . ' <code>' . esc_html( $line ) . '</code>',
				);
			}
		}
		if ( ! is_ssl() && 0 === strpos( home_url(), 'http://' ) ) {
			$checks[] = array(
				'status' => 'warn',
				'label'  => __( 'The site does not use HTTPS', 'ariseo' ),
				'text'   => esc_html__( 'Search engines prefer secure sites. Ask your host for a free SSL certificate.', 'ariseo' ),
			);
		}
		/**
		 * Filter the overview checks.
		 *
		 * @param array[] $checks Items with status (good|warn|bad), label and text.
		 */
		$missing = AriSEO_Images::missing_alt_count();
		if ( null !== $missing ) {
			$checks[] = 0 === $missing ? array(
				'status' => 'good',
				'label'  => __( 'Every image in the Media Library has alt text', 'ariseo' ),
			) : array(
				'status' => 'warn',
				/* translators: %s: number of images */
				'label'  => sprintf( _n( '%s image has no alt text', '%s images have no alt text', $missing, 'ariseo' ), number_format_i18n( $missing ) ),
				'text'   => '<a href="' . esc_url( admin_url( 'upload.php?mode=list&ariseo_alt=missing' ) ) . '">' . esc_html__( 'Show them in the Media Library and describe the important ones.', 'ariseo' ) . '</a>',
			);
		}
		return apply_filters( 'ariseo_health_checks', $checks );
	}

	/**
	 * Content counts for the overview.
	 *
	 * @return array
	 */
	private static function content_stats() {
		global $wpdb;
		$types = AriSEO_Context::indexable_post_types();
		$out   = array(
			'total'   => 0,
			'focus'   => 0,
			'desc'    => 0,
			'noindex' => 0,
		);
		if ( ! $types ) {
			return $out;
		}
		$cached = get_transient( 'ariseo_stats_' . md5( implode( ',', $types ) . get_option( AriSEO_Sitemap::VERSION_OPTION, '0' ) ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- counts cached below.
		$out['total'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in)", $types ) );
		foreach ( array(
			'focus'   => '_ariseo_focus',
			'desc'    => '_ariseo_desc',
			'noindex' => '_ariseo_noindex',
		) as $k => $meta ) {
			$args      = array_merge( array( $meta ), $types );
			$extra     = 'noindex' === $k ? " AND m.meta_value = '1'" : " AND m.meta_value <> ''";
			$out[ $k ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s{$extra} WHERE p.post_status = 'publish' AND p.post_type IN ($in)", $args ) );
		}
		// phpcs:enable
		set_transient( 'ariseo_stats_' . md5( implode( ',', $types ) . get_option( AriSEO_Sitemap::VERSION_OPTION, '0' ) ), $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Dashboard → Features tab: every module with one switch.
	 */
	private static function tab_features() {
		echo '<p class="ariseo-lead">' . esc_html__( 'Turn on only what this site needs. A feature that is off adds nothing to your pages; its settings are kept for when you turn it back on.', 'ariseo' ) . '</p>';
		$modules = AriSEO_Modules::all();
		foreach ( AriSEO_Modules::groups() as $group => $group_label ) {
			$in_group = array_filter(
				$modules,
				function ( $module ) use ( $group ) {
					return isset( $module['group'] ) && $module['group'] === $group;
				}
			);
			if ( ! $in_group ) {
				continue;
			}
			self::card( $group_label );
			echo '<div class="ariseo-modules">';
			foreach ( $in_group as $id => $module ) {
				echo '<div class="ariseo-module" id="ariseo-module-' . esc_attr( $id ) . '">';
				if ( isset( $module['available'] ) && ! $module['available'] ) {
					echo '<div class="ariseo-field ariseo-toggle is-disabled"><input type="checkbox" disabled id="ariseo-' . esc_attr( $module['key'] ) . '" /><label for="ariseo-' . esc_attr( $module['key'] ) . '">' . esc_html( $module['label'] ) . '</label><p class="description">' . esc_html( $module['desc'] . ' ' . ( isset( $module['note'] ) ? $module['note'] : '' ) ) . '</p></div>';
				} else {
					self::toggle( $module['key'], $module['label'], esc_html( $module['desc'] ) );
				}
				if ( ! empty( $module['tab'] ) ) {
					echo '<a class="ariseo-module-link" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $module['tab'] ) ) . '">' . esc_html__( 'Settings', 'ariseo' ) . '<span class="screen-reader-text"> ' . esc_html( $module['label'] ) . '</span></a>';
				}
				echo '</div>';
			}
			echo '</div>';
			self::end_card();
		}
	}
}
