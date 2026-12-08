<?php
/**
 * Translation Checker module.
 *
 * Multilingual sites (WPML or Polylang): content missing in a language, content without a
 * language, outdated translations (WPML), and hreflang tags on the front end.
 * Every site: plugins and themes that have no translation for the site language, and
 * translation updates waiting to be installed.
 *
 * @package Clearyvo\SiteChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Translation checks.
 */
final class CVTR_Translation {

	const PAGE   = 'sitechecker-translation';
	const OPTION = 'cvsc_translation';
	const LIMIT  = 3000; // Items read per post type.
	const ID      = 'translation';   // family catalog id
	const VERSION = '1.0.5';         // module version (module.php)
	const NONCE   = 'cvsc_module';   // AJAX nonce shared with Site Toolkit's checkers
	const BUTTON  = 'Check translations';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_cvsc_translation_export', array( __CLASS__, 'export' ) );
		add_filter( 'wpsitechecker_health', array( __CLASS__, 'health_row' ) );
		self::ajax( 'cvsc_translation_scan', array( __CLASS__, 'ajax_scan' ) );
	}

	/**
	 * Register an AJAX handler of this checker: nonce and capability are checked first; the handler returns an array
	 * (success data) or a WP_Error. Same protocol as Site Toolkit's former CVSC_UI::ajax() (nonce cvsc_module), so the
	 * family's job buttons (ui.js) drive it.
	 *
	 * @param string   $action  Action name (without wp_ajax_).
	 * @param callable $handler Handler.
	 */
	private static function ajax( $action, $handler ) {
		add_action(
			'wp_ajax_' . $action,
			function () use ( $handler ) {
				check_ajax_referer( self::NONCE, 'nonce' );
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
				}
				$r = call_user_func( $handler );
				if ( is_wp_error( $r ) ) {
					wp_send_json_error( array( 'message' => $r->get_error_message() ) );
				}
				wp_send_json_success( is_array( $r ) ? $r : array() );
			}
		);
	}

	/**
	 * Page in the Clearyvo menu (Site Toolkit, or the separate plugin's own).
	 */
	public static function menu() {
		WPSiteChecker_Family::add_page( self::ID, 'manage_options', array( __CLASS__, 'render' ) );
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Stored data.
	 *
	 * @return array
	 */
	public static function data() {
		$d = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $d ) ? $d : array(), array( 'time' => 0, 'engine' => '', 'languages' => array(), 'missing' => array(), 'nolang' => array(), 'outdated' => array(), 'hreflang' => array() ) );
	}

	/**
	 * Which multilingual plugin runs.
	 *
	 * @return string wpml|polylang|translatepress|weglot|''
	 */
	public static function engine() {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && function_exists( 'icl_object_id' ) ) {
			return 'wpml';
		}
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post_translations' ) ) {
			return 'polylang';
		}
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			return 'translatepress';
		}
		if ( defined( 'WEGLOT_VERSION' ) ) {
			return 'weglot';
		}
		return '';
	}

	/**
	 * Translated post types.
	 *
	 * @param string $engine Engine.
	 * @return string[]
	 */
	private static function post_types( $engine ) {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		if ( 'polylang' === $engine && function_exists( 'pll_is_translated_post_type' ) ) {
			$types = array_values( array_filter( $types, 'pll_is_translated_post_type' ) );
		}
		if ( 'wpml' === $engine ) {
			$types = array_values(
				array_filter(
					$types,
					function ( $t ) {
						return (bool) apply_filters( 'wpml_is_translated_post_type', false, $t ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
					}
				)
			);
		}
		return $types;
	}

	/**
	 * Polylang analysis.
	 *
	 * @return array
	 */
	private static function polylang() {
		$langs   = pll_languages_list( array( 'fields' => 'slug' ) );
		$names   = pll_languages_list( array( 'fields' => 'name' ) );
		$default = function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';
		$out     = array( 'languages' => array_combine( $langs, $names ), 'default' => $default, 'missing' => array(), 'nolang' => array(), 'counts' => array() );
		foreach ( self::post_types( 'polylang' ) as $type ) {
			$ids = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => self::LIMIT, 'fields' => 'ids', 'lang' => '', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => false ) );
			$seen = array();
			foreach ( $ids as $id ) {
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				$lang = (string) pll_get_post_language( $id, 'slug' );
				if ( '' === $lang ) {
					$out['nolang'][] = $id;
					continue;
				}
				$tr = (array) pll_get_post_translations( $id );
				foreach ( $tr as $tid ) {
					$seen[ $tid ] = true;
				}
				$group = array_map( 'intval', $tr );
				$miss  = array_values( array_diff( $langs, array_keys( $tr ) ) );
				$out['counts'][ $type ] = isset( $out['counts'][ $type ] ) ? $out['counts'][ $type ] + 1 : 1;
				foreach ( $miss as $m ) {
					$out['missing'][ $m ][] = array( 'id' => isset( $group[ $default ] ) ? $group[ $default ] : $id, 'type' => $type );
				}
			}
		}
		return $out;
	}

	/**
	 * WPML analysis (reads its translation tables directly).
	 *
	 * @return array
	 */
	private static function wpml() {
		global $wpdb;
		$langs   = (array) apply_filters( 'wpml_active_languages', array(), array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
		$codes   = array_keys( $langs );
		$names   = array();
		foreach ( $langs as $code => $l ) {
			$names[ $code ] = isset( $l['translated_name'] ) ? $l['translated_name'] : $code;
		}
		$default = (string) apply_filters( 'wpml_default_language', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
		$out     = array( 'languages' => $names, 'default' => $default, 'missing' => array(), 'nolang' => array(), 'outdated' => array(), 'counts' => array() );
		$t       = $wpdb->prefix . 'icl_translations';
		foreach ( self::post_types( 'wpml' ) as $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WPML table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.trid, t.language_code, t.element_id, t.source_language_code FROM %i t JOIN %i p ON p.ID = t.element_id WHERE t.element_type = %s AND p.post_status = 'publish' LIMIT %d", $t, $wpdb->posts, 'post_' . $type, self::LIMIT * max( 1, count( $codes ) ) ) );
			$groups = array();
			foreach ( $rows as $r ) {
				$groups[ $r->trid ][ $r->language_code ] = (int) $r->element_id;
			}
			foreach ( $groups as $g ) {
				$out['counts'][ $type ] = isset( $out['counts'][ $type ] ) ? $out['counts'][ $type ] + 1 : 1;
				$src                    = isset( $g[ $default ] ) ? $g[ $default ] : reset( $g );
				foreach ( array_diff( $codes, array_keys( $g ) ) as $m ) {
					$out['missing'][ $m ][] = array( 'id' => $src, 'type' => $type );
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WPML table.
			$none = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p LEFT JOIN %i t ON t.element_id = p.ID AND t.element_type = %s WHERE p.post_type = %s AND p.post_status = 'publish' AND t.element_id IS NULL LIMIT 200", $wpdb->posts, $t, 'post_' . $type, $type ) );
			$out['nolang'] = array_merge( $out['nolang'], array_map( 'intval', $none ) );
		}
		$st = $wpdb->prefix . 'icl_translation_status';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $st ) ) === $st ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WPML tables.
			$out['outdated'] = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT t.element_id FROM %i s JOIN %i t ON t.translation_id = s.translation_id WHERE s.needs_update = 1 AND t.element_type LIKE %s LIMIT 300', $st, $t, $wpdb->esc_like( 'post_' ) . '%' ) ) );
		}
		return $out;
	}

	/**
	 * Locales the site is shown in: every language of a multilingual site, else the site language.
	 *
	 * @return string[]
	 */
	private static function locales() {
		$engine = self::engine();
		if ( 'polylang' === $engine ) {
			$l = pll_languages_list( array( 'fields' => 'locale' ) );
		} elseif ( 'wpml' === $engine ) {
			$l = array();
			foreach ( (array) apply_filters( 'wpml_active_languages', array(), array( 'skip_missing' => 0 ) ) as $lang ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML hook.
				if ( ! empty( $lang['default_locale'] ) ) {
					$l[] = $lang['default_locale'];
				}
			}
		} else {
			$opt = (string) get_option( 'WPLANG' );
			$l   = array( $opt ? $opt : get_locale() );
		}
		return array_values( array_diff( array_unique( array_filter( (array) $l ) ), array( 'en_US' ) ) );
	}

	/**
	 * Language packs: active plugins and the theme without a translation for the site's locales.
	 *
	 * @return array{locales:string[], missing:array, updates:int}
	 */
	public static function language_packs() {
		$locales = self::locales();
		$out     = array( 'locales' => $locales, 'missing' => array(), 'updates' => 0 );
		if ( ! $locales ) {
			return $out;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'wp_get_installed_translations' ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		}
		$installed = array(
			'plugins' => wp_get_installed_translations( 'plugins' ),
			'themes'  => wp_get_installed_translations( 'themes' ),
		);
		$has = function ( $kind, $domain, $dir, $domain_path, $locale ) use ( $installed ) {
			if ( isset( $installed[ $kind ][ $domain ][ $locale ] ) ) {
				return true;
			}
			foreach ( array( WP_LANG_DIR . '/' . $kind . '/' . $domain . '-' . $locale, $dir . '/' . trim( (string) $domain_path, '/' ) . '/' . $domain . '-' . $locale, $dir . '/languages/' . $domain . '-' . $locale, $dir . '/languages/' . $locale ) as $base ) {
				if ( file_exists( $base . '.mo' ) || file_exists( $base . '.l10n.php' ) ) {
					return true;
				}
			}
			return false;
		};
		$check = function ( $kind, $label, $name, $domain, $dir, $domain_path ) use ( $has, $locales, &$out ) {
			$miss = array();
			foreach ( $locales as $loc ) {
				if ( ! $has( $kind, $domain, $dir, $domain_path, $loc ) ) {
					$miss[] = $loc;
				}
			}
			if ( $miss ) {
				$out['missing'][] = array( 'kind' => $label, 'name' => $name, 'locales' => $miss );
			}
		};
		$all  = get_plugins();
		$ours = array( 'clearyvo-site-toolkit', 'clearyvo-seo', 'clearyvo-seo-pro', 'clearyvo-pro', 'clearyvo-media-cleanup-pro', 'clearyvo-image-alt-seo-pro', 'sitechecker', 'wp-sitechecker', 'sitechecker-pro', 'wp-sitechecker-pro', 'mediachecker-pro', 'image-alt-seo-checker-pro' );
		foreach ( WPSiteChecker_Family::catalog() as $c ) {
			if ( ! empty( $c['folder'] ) ) {
				$ours = array_merge( $ours, array( $c['folder'] ), (array) ( $c['alt'] ?? array() ) );
			}
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( ! isset( $all[ $file ] ) || in_array( dirname( $file ), $ours, true ) ) {
				continue; // The Clearyvo family is English-only for now; do not list ourselves.
			}
			$data   = $all[ $file ];
			$domain = $data['TextDomain'] ? $data['TextDomain'] : dirname( $file );
			if ( '.' === $domain ) {
				continue;
			}
			$check( 'plugins', 'Plugin', $data['Name'], $domain, WP_PLUGIN_DIR . '/' . dirname( $file ), $data['DomainPath'] );
		}
		$theme = wp_get_theme();
		foreach ( array_unique( array( $theme->get_stylesheet(), $theme->get_template() ) ) as $slug ) {
			$t = wp_get_theme( $slug );
			$check( 'themes', 'Theme', $t->get( 'Name' ), $t->get( 'TextDomain' ) ? $t->get( 'TextDomain' ) : $slug, $t->get_stylesheet_directory(), $t->get( 'DomainPath' ) );
		}
		if ( function_exists( 'wp_get_translation_updates' ) ) {
			$out['updates'] = count( wp_get_translation_updates() );
		}
		return $out;
	}

	/**
	 * hreflang tags on the home page and one translated item.
	 *
	 * @param array $res Engine result.
	 * @return array
	 */
	private static function hreflang( array $res ) {
		$urls = array( home_url( '/' ) );
		if ( 'polylang' === self::engine() && function_exists( 'pll_home_url' ) ) {
			foreach ( array_keys( $res['languages'] ) as $l ) {
				$urls[] = pll_home_url( $l );
			}
		}
		$out = array();
		foreach ( array_slice( array_unique( $urls ), 0, 4 ) as $u ) {
			$r = wp_remote_get( $u, array( 'timeout' => 15, 'cookies' => array(), 'sslverify' => apply_filters( 'https_local_ssl_verify', false ), 'limit_response_size' => MB_IN_BYTES ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
			if ( is_wp_error( $r ) ) {
				$out[ $u ] = array( 'error' => $r->get_error_message(), 'tags' => array(), 'lang' => '' );
				continue;
			}
			$html = (string) wp_remote_retrieve_body( $r );
			$tags = array();
			if ( preg_match_all( '#<link\b[^>]*rel=["\']alternate["\'][^>]*hreflang=["\']([^"\']+)["\'][^>]*>#i', $html, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $hit ) {
					$href                = preg_match( '#href=["\']([^"\']+)#i', $hit[0], $hm ) ? $hm[1] : '';
					$tags[ $hit[1] ] = html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
			$lang      = preg_match( '#<html\b[^>]*\blang=["\']([^"\']+)#i', $html, $lm ) ? $lm[1] : '';
			$out[ $u ] = array( 'error' => '', 'tags' => $tags, 'lang' => $lang );
		}
		return $out;
	}

	/**
	 * AJAX: run.
	 *
	 * @return array
	 */
	public static function ajax_scan() {
		$engine = self::engine();
		$res    = array( 'languages' => array(), 'default' => '', 'missing' => array(), 'nolang' => array(), 'outdated' => array(), 'counts' => array() );
		if ( 'polylang' === $engine ) {
			$res = array_merge( $res, self::polylang() );
		} elseif ( 'wpml' === $engine ) {
			$res = array_merge( $res, self::wpml() );
		}
		foreach ( $res['missing'] as $l => $items ) {
			$res['missing_n'][ $l ] = count( $items );
			$res['missing'][ $l ]   = array_slice( $items, 0, 300 );
		}
		$data = array_merge(
			$res,
			array(
				'time'     => time(),
				'engine'   => $engine,
				'packs'    => self::language_packs(),
				'hreflang' => in_array( $engine, array( 'polylang', 'wpml' ), true ) ? self::hreflang( $res ) : array(),
			)
		);
		update_option( self::OPTION, $data, false );
		return array( 'message' => 'Check finished.' );
	}

	/**
	 * Findings.
	 *
	 * @param array $d Data.
	 * @return array[]
	 */
	public static function findings( array $d ) {
		$rows = array();
		if ( in_array( $d['engine'], array( 'polylang', 'wpml' ), true ) ) {
			foreach ( (array) ( $d['missing_n'] ?? array() ) as $l => $n ) {
				$name   = isset( $d['languages'][ $l ] ) ? $d['languages'][ $l ] : $l;
				$rows[] = array( 'warn', $n . ( 1 === (int) $n ? ' item is' : ' items are' ) . ' not translated into ' . $name, 'Visitors switching to ' . $name . ' land on the home page or a fallback instead of the same content.', 'missing' );
			}
			if ( $d['nolang'] ) {
				$rows[] = array( 'bad', count( $d['nolang'] ) . ( 1 === count( $d['nolang'] ) ? ' published item has' : ' published items have' ) . ' no language', 'They may not show up in any language, or show up in all of them. Assign a language in the post list.', 'missing' );
			}
			if ( ! empty( $d['outdated'] ) ) {
				$rows[] = array( 'warn', count( $d['outdated'] ) . ( 1 === count( $d['outdated'] ) ? ' translation is outdated' : ' translations are outdated' ), 'The original changed after these were translated (WPML "needs update").', '' );
			}
			$home = home_url( '/' );
			foreach ( $d['hreflang'] as $u => $h ) {
				if ( $h['error'] ) {
					continue;
				}
				if ( ! $h['tags'] && count( $d['languages'] ) > 1 ) {
					$rows[] = array( 'warn', 'No hreflang tags on ' . $u, 'Search engines use hreflang to show each visitor the right language version. Your multilingual plugin normally adds them; check its SEO settings.', 'hreflang' );
				} elseif ( $h['tags'] && ! isset( $h['tags']['x-default'] ) && $u === $home ) {
					$rows[] = array( 'info', 'No x-default hreflang on the home page', 'x-default tells search engines which version to show visitors whose language you do not offer.', 'hreflang' );
				}
			}
		} elseif ( in_array( $d['engine'], array( 'translatepress', 'weglot' ), true ) ) {
			$rows[] = array( 'info', ( 'weglot' === $d['engine'] ? 'Weglot' : 'TranslatePress' ) . ' translates text strings, not separate posts', 'Missing-content checks do not apply; use the plugin\'s own translation editor to find untranslated strings.', '' );
		}
		$p = isset( $d['packs'] ) ? wp_parse_args( $d['packs'], array( 'missing' => array(), 'updates' => 0, 'locales' => array() ) ) : array( 'missing' => array(), 'updates' => 0, 'locales' => array() );
		if ( $p['missing'] ) {
			$rows[] = array( 'warn', count( $p['missing'] ) . ( 1 === count( $p['missing'] ) ? ' plugin/theme lacks a translation for ' : ' plugins/themes lack a translation for ' ) . implode( ', ', $p['locales'] ), 'Their texts (admin screens, and for some plugins also what visitors see, such as shop buttons and form messages) appear in English.', 'packs' );
		}
		if ( $p['updates'] ) {
			$rows[] = array( 'info', $p['updates'] . ( 1 === (int) $p['updates'] ? ' translation update is waiting' : ' translation updates are waiting' ), 'Install them on Dashboard → Updates ("Update translations").', 'updates' );
		}
		return $rows;
	}

	/**
	 * Dashboard summary.
	 *
	 * @return array
	 */
	public static function summary() {
		$d = self::data();
		if ( ! $d['time'] ) {
			return array( 'status' => 'none', 'message' => 'Not checked yet.', 'action' => 'Check translations' );
		}
		$f    = self::findings( $d );
		$bad  = count( wp_list_filter( $f, array( 0 => 'bad' ) ) );
		$warn = count( wp_list_filter( $f, array( 0 => 'warn' ) ) );
		$miss = array_sum( (array) ( $d['missing_n'] ?? array() ) );
		return array(
			'status'  => $bad ? 'bad' : ( $warn ? 'warn' : 'good' ),
			'metrics' => array(
				array( $d['languages'] ? (string) count( $d['languages'] ) : '1', 'languages', '' ),
				array( (string) $miss, 'missing translations', $miss ? 'warn' : 'good' ),
				array( (string) count( $d['packs']['missing'] ?? array() ), 'plugins without translation', ! empty( $d['packs']['missing'] ) ? 'warn' : 'good' ),
			),
		);
	}

	/**
	 * Severity of a finding level (bad / warn / info).
	 *
	 * @param string $level Level.
	 * @return string critical|warning|notice
	 */
	private static function severity( $level ) {
		$m = array(
			'bad'  => 'critical',
			'warn' => 'warning',
		);
		return isset( $m[ $level ] ) ? $m[ $level ] : 'notice';
	}

	/**
	 * Where a finding is handled.
	 *
	 * @param string $view View key of a finding.
	 * @return string URL or ''.
	 */
	private static function fix_url( $view ) {
		if ( 'updates' === $view ) {
			return admin_url( 'update-core.php' );
		}
		return '' !== $view ? self::url( array( 'view' => $view ) ) : '';
	}

	/**
	 * Is a multilingual plugin with separate posts per language active (in the stored data)?
	 *
	 * @param array $d Data.
	 * @return bool
	 */
	private static function multilingual( array $d ) {
		return in_array( $d['engine'], array( 'polylang', 'wpml' ), true );
	}

	/**
	 * Site health row (contract v2: counts and issues). The score keeps the module's three levels.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	public static function health_row( $rows ) {
		$d   = self::data();
		$row = array(
			'id'       => self::ID,
			'url'      => 'admin.php?page=' . self::PAGE,
			'score'    => null,
			'headline' => 'Not checked yet',
			'todo'     => self::BUTTON,
			'why'      => 'Looks good 100, worth a look 70, needs attention 40: published items without a language need attention; missing translations, plugins without a translation for the site language and missing hreflang tags are worth a look.',
		);
		if ( $d['time'] ) {
			$sum    = self::summary();
			$score  = array( 'good' => 100, 'warn' => 70, 'bad' => 40 );
			$counts = array( 'critical' => 0, 'warning' => 0, 'notice' => 0 );
			$issues = array();
			$f      = self::findings( $d );
			foreach ( $f as $r ) {
				$sev = self::severity( $r[0] );
				++$counts[ $sev ];
				$issues[] = array(
					'severity' => $sev,
					'title'    => $r[1],
					'detail'   => $r[2],
					'fix_url'  => '' !== self::fix_url( $r[3] ) ? self::fix_url( $r[3] ) : self::url(),
				);
			}
			$row['score']    = $score[ $sum['status'] ];
			$row['ts']       = (int) $d['time'];
			$row['headline'] = $f ? $f[0][1] : 'No translations missing';
			$row['todo']     = 'good' !== $sum['status'] ? 'Review the findings' : '';
			$row['counts']   = $counts;
			$row['issues']   = $issues;
		}
		$rows[] = $row;
		return $rows;
	}

	/**
	 * Views (the multilingual ones only on WPML or Polylang sites).
	 *
	 * @param array $d Data.
	 * @return array
	 */
	private static function views( array $d ) {
		$v = array( 'overview' => 'Overview' );
		if ( self::multilingual( $d ) || in_array( self::engine(), array( 'polylang', 'wpml' ), true ) ) {
			$n            = array_sum( (array) ( isset( $d['missing_n'] ) ? $d['missing_n'] : array() ) ) + count( (array) $d['nolang'] );
			$v['missing'] = array(
				'label' => 'Missing translations',
				'count' => $n ? $n : null,
			);
			$v['hreflang'] = 'hreflang';
		}
		$p          = isset( $d['packs']['missing'] ) ? count( (array) $d['packs']['missing'] ) : 0;
		$v['packs'] = array(
			'label' => 'Plugins and themes',
			'count' => $p ? $p : null,
		);
		return $v;
	}

	/**
	 * Page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$d     = self::data();
		$views = self::views( $d );
		$view  = WPSiteChecker_UI::current_view( $views );
		WPSiteChecker_UI::page_open(
			self::ID,
			array(
				'version' => self::VERSION,
				'intro'   => 'Missing translations on multilingual sites, and plugins or themes without a translation for your site language.',
			)
		);
		WPSiteChecker_UI::subnav( $views, $view, 'view', 'Translation Checker views' );
		if ( 'overview' !== $view && ! $d['time'] ) {
			WPSiteChecker_UI::empty_not_run(
				'Translation Checker',
				self::BUTTON,
				'check',
				array(
					'label'   => self::BUTTON,
					'url'     => self::url(),
					'primary' => true,
				)
			);
		} elseif ( 'missing' === $view ) {
			self::view_missing( $d );
		} elseif ( 'hreflang' === $view ) {
			self::view_hreflang( $d );
		} elseif ( 'packs' === $view ) {
			self::view_packs( $d );
		} else {
			self::view_overview( $d );
		}
		WPSiteChecker_UI::page_close( 'overview' === $view );
	}

	/**
	 * Overview: cards, Check translations, findings, How it works.
	 *
	 * @param array $d Data.
	 */
	private static function view_overview( array $d ) {
		$ran     = (bool) $d['time'];
		$engines = array(
			'polylang'       => 'Polylang',
			'wpml'           => 'WPML',
			'translatepress' => 'TranslatePress',
			'weglot'         => 'Weglot',
			''               => 'none (single-language site)',
		);
		$miss    = array_sum( (array) ( isset( $d['missing_n'] ) ? $d['missing_n'] : array() ) );
		$packs   = isset( $d['packs']['missing'] ) ? count( (array) $d['packs']['missing'] ) : 0;
		$multi   = self::multilingual( $d );
		$cards   = array(
			array(
				'label' => 'Languages',
				'value' => $ran ? ( $d['languages'] ? count( $d['languages'] ) : 1 ) : null,
				'tone'  => 'neutral',
			),
			array(
				'label' => 'Missing translations',
				'value' => $ran && $multi ? $miss : null,
				'tone'  => 'warning',
				'url'   => $ran && $miss ? self::url( array( 'view' => 'missing' ) ) : '',
				'hint'  => $ran && ! $multi ? 'Needs WPML or Polylang' : '',
			),
			array(
				'label' => 'Items without a language',
				'value' => $ran && $multi ? count( (array) $d['nolang'] ) : null,
				'tone'  => 'critical',
				'url'   => $ran && $d['nolang'] ? self::url( array( 'view' => 'missing' ) ) : '',
				'hint'  => $ran && ! $multi ? 'Needs WPML or Polylang' : '',
			),
			array(
				'label' => 'Plugins and themes without a translation',
				'value' => $ran && ! empty( $d['packs']['locales'] ) ? $packs : null,
				'tone'  => 'warning',
				'url'   => $ran && $packs ? self::url( array( 'view' => 'packs' ) ) : '',
				'hint'  => $ran && empty( $d['packs']['locales'] ) ? 'The site language is English' : '',
			),
		);
		WPSiteChecker_UI::cards( $cards );
		$locales = isset( $d['packs']['locales'] ) ? (array) $d['packs']['locales'] : array();
		WPSiteChecker_UI::action_bar(
			array(
				'buttons'   => array(
					array(
						'label'   => self::BUTTON,
						'primary' => true,
						'id'      => 'cvsc-translation-run',
						'job'     => array(
							'action' => 'cvsc_translation_scan',
							'nonce'  => self::NONCE,
							'start'  => 'Checking… this takes a few seconds',
							'done'   => 'Check finished. Reloading…',
							'error'  => 'The check stopped: %s',
						),
					),
				),
				'status'    => WPSiteChecker_UI::last_run_text( (int) $d['time'], 'check' ),
				'status_id' => 'cvsc-translation-status',
				'note'      => 'Multilingual plugin: ' . $engines[ self::engine() ] . ' · Languages checked for translations: ' . ( $locales ? implode( ', ', $locales ) : ( $ran ? 'English only' : 'the site language' ) ) . '. Reads the content and the installed translations; on multilingual sites it also requests the home page of each language for hreflang tags.',
				'progress'  => 'cvsc-translation-progress',
			)
		);
		WPSiteChecker_UI::heading( 'Findings', 'cvsc-translation-findings' );
		$f = $ran ? self::findings( $d ) : array();
		if ( ! $ran ) {
			WPSiteChecker_UI::empty_not_run( 'Translation Checker', self::BUTTON, 'check' );
		} elseif ( ! $f ) {
			WPSiteChecker_UI::empty_clean( (int) $d['time'], 'check' );
		} else {
			$sev = array( '' => 'All severities' );
			foreach ( WPSiteChecker_UI::severity_labels() as $k => $l ) {
				if ( 'ok' !== $k ) {
					$sev[ $k ] = $l;
				}
			}
			WPSiteChecker_UI::filter_bar(
				array(
					'mode'       => 'client',
					'target'     => '#cvsc-translation-table',
					'label'      => 'Filter findings',
					'filters'    => array(
						array(
							'name'    => 'severity',
							'label'   => 'Severity',
							'options' => $sev,
						),
					),
					'search'     => array(
						'placeholder' => 'Search findings…',
						'label'       => 'Search findings',
					),
					'export_url' => WPSiteChecker_UI::export_url( 'cvsc_translation_export', array( 'what' => 'findings' ) ),
				)
			);
			WPSiteChecker_UI::table_open(
				array(
					'id'    => 'cvsc-translation-table',
					'label' => 'Findings',
				)
			);
			WPSiteChecker_UI::table_head(
				array(
					'severity' => 'Severity',
					'item'     => 'Finding',
					'details'  => 'Details',
					'actions'  => 'Actions',
				)
			);
			$h = '<tbody>';
			foreach ( $f as $r ) {
				$sev = self::severity( $r[0] );
				$url = self::fix_url( $r[3] );
				$h  .= '<tr data-severity="' . esc_attr( $sev ) . '"><td class="column-severity">' . WPSiteChecker_UI::severity_badge_html( $sev ) . '</td><td class="column-item"><strong>' . esc_html( $r[1] ) . '</strong></td>'
					. '<td class="column-details">' . esc_html( $r[2] ) . '</td><td class="column-actions">'
					. ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( 'updates' === $r[3] ? 'Updates' : 'View' ) . '</a>' : WPSiteChecker_UI::none_html( 'No action' ) ) . '</td></tr>';
			}
			WPSiteChecker_UI::html( $h . '</tbody>' );
			WPSiteChecker_UI::table_close();
		}
		WPSiteChecker_UI::pro_box( self::ID );
		WPSiteChecker_UI::how_it_works(
			array(
				'items' => array(
					'Multilingual sites (WPML or Polylang): published content of the translated post types that is missing in a language, content without a language, outdated translations (WPML "needs update"), and hreflang tags on the home page of each language. TranslatePress and Weglot translate strings, not posts, so only the language packs are checked there.',
					'Every site: active plugins and the theme that have no translation (language pack or bundled file) for the site\'s languages, and translation updates waiting on Dashboard → Updates. The Clearyvo plugins are English-only and not listed.',
					sprintf( 'Limits: up to %s items per post type; lists keep the first 300 items per language.', number_format( self::LIMIT ) ),
					'Data and privacy: the last result is stored in the option cvsc_translation. No external services: only this site\'s home pages are requested, from your server.',
				),
			)
		);
	}

	/**
	 * Missing translations and items without a language.
	 *
	 * @param array $d Data.
	 */
	private static function view_missing( array $d ) {
		WPSiteChecker_UI::heading( 'Missing translations', 'cvsc-translation-missing' );
		WPSiteChecker_UI::intro( 'Published items that have no version in a language. Visitors switching language land on the home page or a fallback instead of the same content.' );
		$rows = array();
		foreach ( (array) $d['missing'] as $l => $items ) {
			$name = isset( $d['languages'][ $l ] ) ? $d['languages'][ $l ] : $l;
			foreach ( $items as $it ) {
				$rows[] = array( 'warning', (int) $it['id'], (string) $it['type'], 'Not in ' . $name, (string) $l );
			}
		}
		foreach ( (array) $d['nolang'] as $id ) {
			$rows[] = array( 'critical', (int) $id, (string) get_post_type( $id ), 'No language', 'none' );
		}
		if ( ! $rows ) {
			WPSiteChecker_UI::empty_clean( (int) $d['time'], 'check' );
			return;
		}
		$langs = array( '' => 'All languages' );
		foreach ( array_keys( (array) $d['missing'] ) as $l ) {
			$langs[ $l ] = 'Not in ' . ( isset( $d['languages'][ $l ] ) ? $d['languages'][ $l ] : $l );
		}
		if ( $d['nolang'] ) {
			$langs['none'] = 'No language';
		}
		WPSiteChecker_UI::filter_bar(
			array(
				'mode'       => 'client',
				'target'     => '#cvsc-translation-missing-table',
				'label'      => 'Filter missing translations',
				'filters'    => array(
					array(
						'name'    => 'lang',
						'label'   => 'Language',
						'options' => $langs,
					),
				),
				'search'     => array(
					'placeholder' => 'Search titles…',
					'label'       => 'Search titles',
				),
				'export_url' => WPSiteChecker_UI::export_url( 'cvsc_translation_export', array( 'what' => 'missing' ) ),
			)
		);
		WPSiteChecker_UI::table_open(
			array(
				'id'    => 'cvsc-translation-missing-table',
				'label' => 'Missing translations',
			)
		);
		WPSiteChecker_UI::table_head(
			array(
				'severity' => 'Severity',
				'item'     => 'Item',
				'details'  => 'Type',
				'status'   => 'Status',
				'actions'  => 'Actions',
			)
		);
		$h = '<tbody>';
		foreach ( $rows as $r ) {
			$t  = get_the_title( $r[1] );
			$t  = '' !== $t ? $t : '#' . $r[1];
			$h .= '<tr data-lang="' . esc_attr( $r[4] ) . '"><td class="column-severity">' . WPSiteChecker_UI::severity_badge_html( $r[0] ) . '</td><td class="column-item">' . esc_html( $t ) . '</td><td class="column-details">' . esc_html( $r[2] ) . '</td>'
				. '<td class="column-status">' . WPSiteChecker_UI::status_badge_html( $r[3], 'critical' === $r[0] ? 'critical' : 'warning' ) . '</td>'
				. '<td class="column-actions"><a href="' . esc_url( (string) get_edit_post_link( $r[1] ) ) . '" aria-label="' . esc_attr( 'Edit ' . $t ) . '">Edit</a></td></tr>';
		}
		WPSiteChecker_UI::html( $h . '</tbody>' );
		WPSiteChecker_UI::table_close();
		$cut = array();
		foreach ( (array) ( isset( $d['missing_n'] ) ? $d['missing_n'] : array() ) as $l => $n ) {
			if ( (int) $n > count( (array) $d['missing'][ $l ] ) ) {
				$cut[] = sprintf( '%1$s: %2$s of %3$s shown', isset( $d['languages'][ $l ] ) ? $d['languages'][ $l ] : $l, number_format( count( (array) $d['missing'][ $l ] ) ), number_format( (int) $n ) );
			}
		}
		if ( $cut ) {
			WPSiteChecker_UI::html( '<p class="cvf-detail">' . esc_html( implode( '; ', $cut ) . '.' ) . '</p>' );
		}
	}

	/**
	 * hreflang tags of the home pages.
	 *
	 * @param array $d Data.
	 */
	private static function view_hreflang( array $d ) {
		WPSiteChecker_UI::heading( 'hreflang', 'cvsc-translation-hreflang' );
		WPSiteChecker_UI::intro( 'Search engines use hreflang tags to show each visitor the right language version; x-default names the version for everybody else.' );
		if ( ! $d['hreflang'] ) {
			WPSiteChecker_UI::empty_state(
				array(
					'title' => 'Nothing to show',
					'text'  => 'hreflang is checked on WPML and Polylang sites. Check translations again after activating one.',
				)
			);
			return;
		}
		WPSiteChecker_UI::table_open( array( 'label' => 'hreflang' ) );
		WPSiteChecker_UI::table_head(
			array(
				'severity' => 'Severity',
				'item'     => 'Page',
				'details'  => 'html lang',
				'tags'     => 'hreflang tags',
			)
		);
		$h = '<tbody>';
		foreach ( $d['hreflang'] as $u => $x ) {
			$sev = $x['error'] ? 'warning' : ( ! $x['tags'] && count( $d['languages'] ) > 1 ? 'warning' : ( isset( $x['tags']['x-default'] ) || ! $x['tags'] ? 'ok' : 'notice' ) );
			$h  .= '<tr><td class="column-severity">' . WPSiteChecker_UI::severity_badge_html( $sev ) . '</td><td class="column-item"><a class="cvf-break" href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( $u ) . '<span class="screen-reader-text"> (opens in a new tab)</span></a></td>'
				. '<td class="column-details">' . ( '' !== $x['lang'] ? esc_html( $x['lang'] ) : WPSiteChecker_UI::none_html( 'No lang attribute' ) ) . '</td><td class="column-tags">' . esc_html( $x['error'] ? $x['error'] : ( $x['tags'] ? implode( ', ', array_keys( $x['tags'] ) ) : 'none' ) ) . '</td></tr>';
		}
		WPSiteChecker_UI::html( $h . '</tbody>' );
		WPSiteChecker_UI::table_close();
	}

	/**
	 * Plugins and themes without a translation.
	 *
	 * @param array $d Data.
	 */
	private static function view_packs( array $d ) {
		WPSiteChecker_UI::heading( 'Plugins and themes without a translation', 'cvsc-translation-packs' );
		WPSiteChecker_UI::intro( 'WordPress downloads translations automatically when they exist on translate.wordpress.org. If a plugin has none, you can translate it with Loco Translate, or contribute at translate.wordpress.org.' );
		$p = isset( $d['packs'] ) ? wp_parse_args( (array) $d['packs'], array( 'missing' => array(), 'locales' => array() ) ) : array( 'missing' => array(), 'locales' => array() );
		if ( ! $p['locales'] ) {
			WPSiteChecker_UI::empty_state(
				array(
					'title' => 'English only',
					'text'  => 'The site language is English, so no translations are needed.',
				)
			);
			return;
		}
		if ( ! $p['missing'] ) {
			WPSiteChecker_UI::empty_clean( (int) $d['time'], 'check' );
			return;
		}
		WPSiteChecker_UI::filter_bar(
			array(
				'mode'       => 'client',
				'target'     => '#cvsc-translation-packs-table',
				'label'      => 'Filter plugins and themes',
				'filters'    => array(
					array(
						'name'    => 'kind',
						'label'   => 'Kind',
						'options' => array(
							''       => 'Plugins and themes',
							'plugin' => 'Plugins',
							'theme'  => 'Themes',
						),
					),
				),
				'search'     => array(
					'placeholder' => 'Search names…',
					'label'       => 'Search names',
				),
				'export_url' => WPSiteChecker_UI::export_url( 'cvsc_translation_export', array( 'what' => 'packs' ) ),
			)
		);
		WPSiteChecker_UI::table_open(
			array(
				'id'    => 'cvsc-translation-packs-table',
				'label' => 'Plugins and themes without a translation',
			)
		);
		WPSiteChecker_UI::table_head(
			array(
				'severity' => 'Severity',
				'item'     => 'Name',
				'details'  => 'Kind',
				'status'   => 'Status',
			)
		);
		$h = '<tbody>';
		foreach ( $p['missing'] as $m ) {
			$h .= '<tr data-kind="' . esc_attr( strtolower( (string) $m['kind'] ) ) . '"><td class="column-severity">' . WPSiteChecker_UI::severity_badge_html( 'warning' ) . '</td><td class="column-item">' . esc_html( $m['name'] ) . '</td><td class="column-details">' . esc_html( $m['kind'] ) . '</td>'
				. '<td class="column-status">' . WPSiteChecker_UI::status_badge_html( 'Missing: ' . implode( ', ', (array) $m['locales'] ), 'warning' ) . '</td></tr>';
		}
		WPSiteChecker_UI::html( $h . '</tbody>' );
		WPSiteChecker_UI::table_close();
	}

	/**
	 * CSV export of a list of the last check.
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'cvsc_translation_export' );
		$what   = isset( $_GET['what'] ) ? sanitize_key( wp_unslash( $_GET['what'] ) ) : 'findings';
		$d      = self::data();
		$labels = WPSiteChecker_UI::severity_labels();
		$date   = $d['time'] ? WPSiteChecker_UI::csv_date( (int) $d['time'] ) : '';
		$rows   = array();
		if ( 'missing' === $what ) {
			foreach ( (array) $d['missing'] as $l => $items ) {
				foreach ( $items as $it ) {
					$rows[] = array( $labels['warning'], get_the_title( (int) $it['id'] ), (string) $it['type'], (string) get_permalink( (int) $it['id'] ), 'Not in ' . ( isset( $d['languages'][ $l ] ) ? $d['languages'][ $l ] : $l ), $date );
				}
			}
			foreach ( (array) $d['nolang'] as $id ) {
				$rows[] = array( $labels['critical'], get_the_title( (int) $id ), (string) get_post_type( $id ), (string) get_permalink( (int) $id ), 'No language', $date );
			}
			WPSiteChecker_UI::csv_download( 'translation-missing', array( 'Severity', 'Item', 'Type', 'Address', 'Status', 'Last Checked' ), $rows );
		}
		if ( 'packs' === $what ) {
			foreach ( (array) ( isset( $d['packs']['missing'] ) ? $d['packs']['missing'] : array() ) as $m ) {
				$rows[] = array( $labels['warning'], $m['name'], $m['kind'], 'Missing: ' . implode( ', ', (array) $m['locales'] ), $date );
			}
			WPSiteChecker_UI::csv_download( 'translation-packs', array( 'Severity', 'Name', 'Kind', 'Status', 'Last Checked' ), $rows );
		}
		if ( $d['time'] ) {
			foreach ( self::findings( $d ) as $r ) {
				$rows[] = array( $labels[ self::severity( $r[0] ) ], $r[1], $r[2], $date );
			}
		}
		WPSiteChecker_UI::csv_download( 'translation-findings', array( 'Severity', 'Finding', 'Details', 'Last Checked' ), $rows );
	}
}
