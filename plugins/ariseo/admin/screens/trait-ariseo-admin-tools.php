<?php
/**
 * Content tools: site audit, import and export.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Content tools: site audit, import and export.
 */
trait AriSEO_Admin_Tools {

	/**
	 * Import & export tab.
	 */
	private static function tab_tools() {
		self::import_card();
		self::tools_cards();
	}

	/**
	 * Site audit tab.
	 */
	private static function tab_audit() {
		$result = AriSEO_Audit::result();
		self::card( __( 'Site audit', 'ariseo' ), __( 'Checks every published page search engines may index for the problems that most often cost clicks. It runs on your site; nothing is sent anywhere.', 'ariseo' ) );
		if ( $result && null !== $result['score'] ) {
			echo '<p class="ariseo-score"><span class="ariseo-score-num">' . esc_html( (string) $result['score'] ) . '</span> / 100</p>';
			echo '<p class="description">' . esc_html__( 'AriSEO’s own measure of how well your pages are set up, from the share of pages with each problem. It is not a Google ranking.', 'ariseo' ) . '</p>';
			/* translators: 1: date and time, 2: number of pages */
			echo '<p>' . esc_html( sprintf( __( 'Last run %1$s on %2$s pages.', 'ariseo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $result['time'] ), number_format_i18n( (int) $result['pages'] ) ) ) . '</p>';
		} elseif ( $result ) {
			echo '<p>' . esc_html__( 'There were no published pages to check.', 'ariseo' ) . '</p>';
		}
		echo '<p><button type="button" class="button button-primary ariseo-audit-run">' . esc_html( $result ? __( 'Run the audit again', 'ariseo' ) : __( 'Run the audit', 'ariseo' ) ) . '</button></p>';
		echo '<div class="ariseo-audit-progress" hidden><progress max="100" value="0"></progress> <span class="ariseo-audit-status" role="status" aria-live="polite"></span></div>';
		self::end_card();

		if ( ! $result || ! $result['pages'] ) {
			return;
		}
		$bulk = array(
			'dup_title' => 'dup_title',
			'dup_desc'  => 'dup_desc',
			'no_desc'   => 'no_desc',
		);
		foreach ( AriSEO_Audit::issues() as $key => $issue ) {
			$ids = isset( $result['issues'][ $key ] ) ? array_values( array_filter( array_map( 'intval', $result['issues'][ $key ] ), 'get_post' ) ) : array();
			if ( ! $ids ) {
				continue;
			}
			/* translators: 1: issue, 2: number of pages */
			self::card( sprintf( _n( '%1$s: %2$s page', '%1$s: %2$s pages', count( $ids ), 'ariseo' ), $issue['label'], number_format_i18n( count( $ids ) ) ), $issue['fix'], 'ariseo-issue-' . $key );
			echo '<ul class="ariseo-audit-list">';
			foreach ( array_slice( $ids, 0, 25 ) as $id ) {
				$edit  = get_edit_post_link( $id );
				$title = get_the_title( $id );
				echo '<li>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' : '' ) . esc_html( '' !== $title ? $title : __( '(no title)', 'ariseo' ) ) . ( $edit ? '</a>' : '' ) . ' <span class="description">' . esc_html( (string) wp_make_link_relative( (string) get_permalink( $id ) ) ) . '</span></li>';
			}
			echo '</ul>';
			if ( count( $ids ) > 25 ) {
				/* translators: %s: number of pages */
				echo '<p class="description">' . esc_html( sprintf( __( 'And %s more.', 'ariseo' ), number_format_i18n( count( $ids ) - 25 ) ) ) . '</p>';
			}
			if ( isset( $bulk[ $key ] ) ) {
				// One link per post type, since the bulk editor shows one type at a time.
				$types = array_unique( array_map( 'get_post_type', $ids ) );
				echo '<p>';
				foreach ( $types as $type ) {
					$obj = get_post_type_object( $type );
					if ( ! $obj ) {
						continue;
					}
					$text = 1 === count( $types ) ? __( 'Fix them in the bulk editor', 'ariseo' ) : sprintf( /* translators: %s: post type name */ __( 'Fix the %s in the bulk editor', 'ariseo' ), strtolower( $obj->labels->name ) );
					echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=bulk&type=' . $type . '&show=' . $bulk[ $key ] ) ) . '">' . esc_html( $text ) . '</a> ';
				}
				echo '</p>';
			}
			if ( 'orphan' === $key ) {
				echo '<p class="description">' . esc_html__( 'Links inside the page text and in menus are counted. Links that only appear in widgets, the footer or lists of latest posts are not.', 'ariseo' ) . '</p>';
			}
			self::end_card();
		}
	}

	/**
	 * Card: import from another SEO plugin (the buttons run in admin.js).
	 */
	private static function import_card() {
		$sources = AriSEO_Import::detect();
		self::card( __( 'Import from another SEO plugin', 'ariseo' ), __( 'Copies SEO titles, descriptions, focus keyphrases, canonical URLs, noindex settings, social titles and images, breadcrumb titles and primary categories. Verification codes and social profiles are copied when AriSEO has none yet. Nothing is deleted from the other plugin.', 'ariseo' ) );
		if ( ! $sources ) {
			echo '<p>' . esc_html__( 'No data from a supported SEO plugin was found. AriSEO imports from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, SureRank, Slim SEO, SiteSEO, SmartCrawl and SEO Simple Pack.', 'ariseo' ) . '</p>';
		} else {
			echo '<div class="ariseo-import">';
			foreach ( $sources as $id => $source ) {
				echo '<div class="ariseo-import-row" data-source="' . esc_attr( $id ) . '"><div><strong>' . esc_html( $source['label'] ) . '</strong>';
				if ( $source['active'] ) {
					echo ' <span class="ariseo-badge is-warn">' . esc_html__( 'Active', 'ariseo' ) . '</span>';
				}
				if ( $source['imported'] ) {
					echo ' <span class="ariseo-badge is-good">' . esc_html(
						/* translators: %s: date */
						sprintf( __( 'Imported %s', 'ariseo' ), wp_date( get_option( 'date_format' ), $source['imported'] ) )
					) . '</span>';
				}
				/* translators: 1: number of posts, 2: number of terms */
				echo '<p class="description">' . esc_html( sprintf( __( 'Data found for %1$s posts and %2$s terms.', 'ariseo' ), number_format_i18n( $source['posts'] ), number_format_i18n( $source['terms'] ) ) ) . '</p>';
				echo '<p class="ariseo-import-status" role="status" aria-live="polite"></p></div>';
				echo '<button type="button" class="button button-primary ariseo-import-run">' . esc_html__( 'Import', 'ariseo' ) . '</button></div>';
			}
			echo '<label class="ariseo-overwrite"><input type="checkbox" id="ariseo-import-overwrite" /> ' . esc_html__( 'Replace values already set in AriSEO', 'ariseo' ) . '</label>';
			echo '</div>';
			echo '<p class="description">' . esc_html__( 'After importing, check a few pages, then deactivate the old plugin. AriSEO starts printing tags as soon as it is the only SEO plugin.', 'ariseo' ) . '</p>';
		}
		self::end_card();
	}

	/**
	 * Cards: settings export and import.
	 */
	private static function tools_cards() {

		self::card( __( 'Export settings', 'ariseo' ), __( 'Copy these settings to another site running AriSEO.', 'ariseo' ) );
		$export = AriSEO_Options::saved();
		unset( $export['indexnow_key'] );
		echo '<textarea readonly class="large-text code ariseo-export" rows="6" aria-label="' . esc_attr__( 'Settings as JSON', 'ariseo' ) . '">' . esc_textarea( (string) wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</textarea>';
		echo '<p><button type="button" class="button ariseo-copy" data-copy=".ariseo-export">' . esc_html__( 'Copy', 'ariseo' ) . '</button></p>';
		self::end_card();

		self::card( __( 'Import settings', 'ariseo' ), __( 'Paste settings exported from another site. They replace the matching settings here.', 'ariseo' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ariseo_import_settings' );
		echo '<input type="hidden" name="action" value="ariseo_import_settings" />';
		echo '<textarea name="ariseo_json" class="large-text code" rows="6" aria-label="' . esc_attr__( 'Settings JSON to import', 'ariseo' ) . '"></textarea>';
		submit_button( __( 'Import settings', 'ariseo' ), 'secondary' );
		echo '</form>';
		self::end_card();
	}

	/**
	 * Handle the settings JSON import.
	 */
	public static function import_settings_json() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ariseo' ) );
		}
		check_admin_referer( 'ariseo_import_settings' );
		$json = isset( $_POST['ariseo_json'] ) ? wp_unslash( $_POST['ariseo_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and sanitised key by key below.
		$data = json_decode( (string) $json, true );
		$msg  = 'import_error';
		if ( is_array( $data ) && $data ) {
			$known = AriSEO_Options::defaults();
			$clean = array();
			foreach ( $data as $key => $value ) {
				$key = sanitize_key( $key );
				if ( 'indexnow_key' === $key || ( ! array_key_exists( $key, $known ) && null === AriSEO_Options::dynamic_default( $key ) ) ) {
					continue;
				}
				$clean[ $key ] = self::sanitize_value( $key, is_scalar( $value ) ? $value : '' );
			}
			if ( $clean ) {
				AriSEO_Options::update( $clean );
				update_option( 'ariseo_flush_rules', 1, false );
				$msg = 'imported';
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=tools&ariseo_msg=' . $msg ) );
		exit;
	}
}
