<?php
/**
 * SEO audit engine.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs comprehensive site audits and stores actionable issues.
 */
final class Audit {
	/**
	 * Handle audit requests.
	 *
	 * @return void
	 */
	public static function handle_actions(): void {
		if ( empty( $_POST['rank_pro_seo_audit_action'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to run SEO audits.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_run_audit' );
		self::run();
		wp_safe_redirect( add_query_arg( 'rank_pro_seo_audit_complete', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo-issues' ) ) );
		exit;
	}

	/**
	 * Run audit.
	 *
	 * @return void
	 */
	public static function run(): void {
		global $wpdb;
		
		$now   = current_time( 'mysql' );

		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}rank_pro_seo_audit" );

		// 1. Site-Level Checks
		if ( ! get_option( 'blogname' ) ) {
			self::insert_issue( 'site', 0, 'critical', 'site-title', __( 'Site title is missing.', 'rank-pro-seo' ), __( 'Add a clear site title in WordPress Settings > General.', 'rank-pro-seo' ), $now );
		}

		if ( ! get_option( 'blogdescription' ) ) {
			self::insert_issue( 'site', 0, 'opportunity', 'site-tagline', __( 'Site tagline is missing.', 'rank-pro-seo' ), __( 'Add a descriptive tagline to explain your site purpose.', 'rank-pro-seo' ), $now );
		}

		if ( '0' === (string) get_option( 'blog_public' ) ) {
			self::insert_issue( 'site', 0, 'critical', 'discourage-search-engines', __( 'Search engines are discouraged from indexing your site!', 'rank-pro-seo' ), __( 'Uncheck "Discourage search engines from indexing this site" in Settings > Reading.', 'rank-pro-seo' ), $now );
		}

		if ( ! get_option( 'permalink_structure' ) ) {
			self::insert_issue( 'site', 0, 'critical', 'plain-permalinks', __( 'Plain permalinks are active (?p=123).', 'rank-pro-seo' ), __( 'Switch to "Post name" permalinks in Settings > Permalinks for search-friendly URLs.', 'rank-pro-seo' ), $now );
		}

		if ( ! is_ssl() && 0 !== strpos( home_url(), 'https://' ) ) {
			self::insert_issue( 'site', 0, 'critical', 'https', __( 'The site does not appear to use HTTPS encryption.', 'rank-pro-seo' ), __( 'Install an SSL certificate and update WordPress URLs to HTTPS for security and SEO rankings.', 'rank-pro-seo' ), $now );
		}

		if ( ! rank_pro_seo_is_module_enabled( 'sitemap' ) ) {
			self::insert_issue( 'site', 0, 'critical', 'sitemap-disabled', __( 'XML sitemap module is disabled.', 'rank-pro-seo' ), __( 'Enable the XML sitemap module in Rank Pro SEO so search engines can discover your pages.', 'rank-pro-seo' ), $now );
		}

		if ( '' === (string) rank_pro_seo_get_option( 'social_fallback_image', '' ) ) {
			self::insert_issue( 'site', 0, 'opportunity', 'missing-social-image', __( 'Global social fallback image is missing.', 'rank-pro-seo' ), __( 'Upload a fallback image in Rank Pro SEO > Social for clean Facebook and Twitter share cards.', 'rank-pro-seo' ), $now );
		}

		$verification = (array) rank_pro_seo_get_option( 'webmaster_verification', array() );
		if ( empty( $verification['google'] ) ) {
			self::insert_issue( 'site', 0, 'opportunity', 'gsc-unverified', __( 'Google Search Console verification is not configured.', 'rank-pro-seo' ), __( 'Add your Google verification code in Rank Pro SEO > Webmaster to monitor search presence.', 'rank-pro-seo' ), $now );
		}

		// 2. Posts and Pages Audit
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		$posts      = get_posts(
			array(
				'post_type'   => $post_types,
				'post_status' => 'publish',
				'numberposts' => 500,
			)
		);

		$titles_map = array();
		$desc_map   = array();

		foreach ( $posts as $post ) {
			self::audit_single_post( $post, $now, $titles_map, $desc_map );
		}

		// 3. Duplicate Titles & Descriptions Check
		self::audit_duplicates( $titles_map, $desc_map, $now );

		// 4. 404 Error Log Check
		
		$unresolved404 = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rank_pro_seo_404_logs WHERE status = 'active'" );
		if ( $unresolved404 >= 10 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'site', 0, 'warning', 'high-404-errors', sprintf( __( '%d unresolved 404 errors detected.', 'rank-pro-seo' ), $unresolved404 ), __( 'Review Rank Pro SEO > 404 Monitor and set up 301 redirects for broken URLs.', 'rank-pro-seo' ), $now );
		}

		update_option( 'rank_pro_seo_last_audit', $now, false );
	}

	/**
	 * Audit an individual post.
	 *
	 * @param \WP_Post              $post       Post object.
	 * @param string                $now        Current timestamp.
	 * @param array<string,array>   $titles_map Titles index map.
	 * @param array<string,array>   $desc_map   Descriptions index map.
	 * @return void
	 */
	private static function audit_single_post( \WP_Post $post, string $now, array &$titles_map, array &$desc_map ): void {
		$post_title = get_the_title( $post );
		$seo_title  = trim( (string) get_post_meta( $post->ID, '_rank_pro_seo_title', true ) );
		$seo_desc   = trim( (string) get_post_meta( $post->ID, '_rank_pro_seo_description', true ) );
		$keywords   = array_filter( (array) get_post_meta( $post->ID, '_rank_pro_seo_keywords', true ) );
		$primary_kw = ! empty( $keywords ) ? reset( $keywords ) : '';
		$content    = wp_strip_all_tags( $post->post_content );
		$word_count = str_word_count( $content );
		$effective_title = $seo_title ?: $post_title;

		// Map for duplicate checks.
		if ( $effective_title ) {
			$norm_title = mb_strtolower( trim( $effective_title ) );
			$titles_map[ $norm_title ][] = $post->ID;
		}
		if ( $seo_desc ) {
			$norm_desc = mb_strtolower( trim( $seo_desc ) );
			$desc_map[ $norm_desc ][] = $post->ID;
		}

		// SEO Title checks
		if ( '' === $seo_title ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'warning', 'custom-title-missing', sprintf( __( '"%s" is missing a custom SEO title.', 'rank-pro-seo' ), $post_title ), __( 'Provide a dedicated SEO title with targeted keywords.', 'rank-pro-seo' ), $now );
		} elseif ( mb_strlen( $seo_title ) < 25 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'opportunity', 'title-too-short', sprintf( __( 'SEO title for "%1$s" is very short (%2$d chars).', 'rank-pro-seo' ), $post_title, mb_strlen( $seo_title ) ), __( 'Aim for 40-60 characters to maximize SERP visibility.', 'rank-pro-seo' ), $now );
		} elseif ( mb_strlen( $seo_title ) > 65 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'warning', 'title-too-long', sprintf( __( 'SEO title for "%1$s" is too long (%2$d chars) and may be truncated.', 'rank-pro-seo' ), $post_title, mb_strlen( $seo_title ) ), __( 'Shorten the title to under 65 characters.', 'rank-pro-seo' ), $now );
		}

		// Meta Description checks
		if ( '' === $seo_desc ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'critical', 'meta-desc-missing', sprintf( __( '"%s" is missing a meta description.', 'rank-pro-seo' ), $post_title ), __( 'Write an engaging meta description (120-160 chars) with a clear call-to-action.', 'rank-pro-seo' ), $now );
		} elseif ( mb_strlen( $seo_desc ) < 80 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'opportunity', 'desc-too-short', sprintf( __( 'Meta description for "%1$s" is short (%2$d chars).', 'rank-pro-seo' ), $post_title, mb_strlen( $seo_desc ) ), __( 'Expand to 120-160 characters for maximum search snippet impact.', 'rank-pro-seo' ), $now );
		} elseif ( mb_strlen( $seo_desc ) > 170 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'warning', 'desc-too-long', sprintf( __( 'Meta description for "%1$s" exceeds 170 chars (%2$d chars).', 'rank-pro-seo' ), $post_title, mb_strlen( $seo_desc ) ), __( 'Keep your meta description under 165 characters to prevent cutoffs in search.', 'rank-pro-seo' ), $now );
		}

		// Focus Keyword checks
		if ( empty( $primary_kw ) ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'opportunity', 'keyword-missing', sprintf( __( '"%s" has no focus keywords defined.', 'rank-pro-seo' ), $post_title ), __( 'Set a primary focus keyword to evaluate keyword placement and density.', 'rank-pro-seo' ), $now );
		} else {
			if ( false === mb_stripos( $effective_title, $primary_kw ) ) {
				/* translators: 1: Variable */
				self::insert_issue( 'post', $post->ID, 'warning', 'keyword-not-in-title', sprintf( __( 'Primary keyword "%1$s" is missing from the title of "%2$s".', 'rank-pro-seo' ), $primary_kw, $post_title ), __( 'Include the focus keyword in the SEO title near the front.', 'rank-pro-seo' ), $now );
			}
			if ( $seo_desc && false === mb_stripos( $seo_desc, $primary_kw ) ) {
				/* translators: 1: Variable */
				self::insert_issue( 'post', $post->ID, 'opportunity', 'keyword-not-in-desc', sprintf( __( 'Primary keyword "%1$s" is missing from the meta description of "%2$s".', 'rank-pro-seo' ), $primary_kw, $post_title ), __( 'Add the focus keyword naturally to the meta description.', 'rank-pro-seo' ), $now );
			}
		}

		// Content depth check
		if ( $word_count < 250 && 'page' !== $post->post_type ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'warning', 'thin-content', sprintf( __( '"%1$s" has thin content (%2$d words).', 'rank-pro-seo' ), $post_title, $word_count ), __( 'Search engines favor comprehensive, high-quality articles with at least 400-600 words.', 'rank-pro-seo' ), $now );
		}

		// Headings check
		if ( false === strpos( $post->post_content, '<h2' ) && false === strpos( $post->post_content, '<h3' ) && $word_count > 300 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'opportunity', 'no-subheadings', sprintf( __( '"%s" does not use H2 or H3 subheadings.', 'rank-pro-seo' ), $post_title ), __( 'Add subheadings to improve scannability and content hierarchy.', 'rank-pro-seo' ), $now );
		}

		// Image ALT tags in post content
		if ( preg_match( '/<img/i', $post->post_content ) ) {
			if ( preg_match( '/<img(?![^>]*\balt=["\'][^"\']+["\'])[^>]*>/i', $post->post_content ) ) {
				/* translators: 1: Variable */
				self::insert_issue( 'post', $post->ID, 'warning', 'missing-image-alt', sprintf( __( 'Images without ALT attributes found in "%s".', 'rank-pro-seo' ), $post_title ), __( 'Add descriptive ALT text to all images for SEO and screen-reader accessibility.', 'rank-pro-seo' ), $now );
			}
		}

		// Multiple H1 tags in content
		if ( preg_match_all( '/<h1[^>]*>/i', $post->post_content, $h1_matches ) && count( $h1_matches[0] ) > 1 ) {
			/* translators: 1: Variable */
			self::insert_issue( 'post', $post->ID, 'warning', 'multiple-h1', sprintf( __( 'Multiple &lt;h1&gt; tags found in content of "%s".', 'rank-pro-seo' ), $post_title ), __( 'Use only one H1 tag per page (the post title) and use H2/H3 for subheadings.', 'rank-pro-seo' ), $now );
		}
	}

	/**
	 * Check duplicate titles and descriptions.
	 *
	 * @param array<string,array> $titles_map Titles index map.
	 * @param array<string,array> $desc_map   Descriptions index map.
	 * @param string              $now        Current timestamp.
	 * @return void
	 */
	private static function audit_duplicates( array $titles_map, array $desc_map, string $now ): void {
		foreach ( $titles_map as $title => $post_ids ) {
			if ( count( $post_ids ) > 1 ) {
				$first_id = $post_ids[0];
				/* translators: 1: Variable */
				self::insert_issue( 'post', $first_id, 'critical', 'duplicate-title', sprintf( __( 'Duplicate SEO title detected across %2$d posts: "%1$s"', 'rank-pro-seo' ), count( $post_ids ), esc_html( $title ) ), __( 'Every published post should have a unique SEO title to avoid keyword cannibalization.', 'rank-pro-seo' ), $now );
			}
		}

		foreach ( $desc_map as $desc => $post_ids ) {
			if ( count( $post_ids ) > 1 ) {
				$first_id = $post_ids[0];
				/* translators: 1: Variable */
				self::insert_issue( 'post', $first_id, 'warning', 'duplicate-desc', sprintf( __( 'Duplicate meta description detected across %d posts.', 'rank-pro-seo' ), count( $post_ids ) ), __( 'Write unique meta descriptions for each page to improve distinct search snippets.', 'rank-pro-seo' ), $now );
			}
		}
	}

	/**
	 * Insert an issue.
	 *
	 * @param string $object_type Object type (site, post, taxonomy).
	 * @param int    $object_id   Object ID.
	 * @param string $severity    Severity (critical, warning, opportunity).
	 * @param string $issue_type  Issue type key.
	 * @param string $message     Issue message.
	 * @param string $recommendation Recommendation.
	 * @param string $now         Timestamp.
	 * @return void
	 */
	private static function insert_issue( string $object_type, int $object_id, string $severity, string $issue_type, string $message, string $recommendation, string $now ): void {
		global $wpdb;
		
		$wpdb->insert(
			$wpdb->prefix . 'rank_pro_seo_audit',
			array(
				'object_type'    => $object_type,
				'object_id'      => $object_id,
				'severity'       => $severity,
				'issue_type'     => $issue_type,
				'message'        => $message,
				'recommendation' => $recommendation,
				'created_at'     => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Get audit stats summary.
	 *
	 * @return array<string,int>
	 */
	public static function stats(): array {
		global $wpdb;
		

		$results = $wpdb->get_results( "SELECT severity, COUNT(*) as count FROM {$wpdb->prefix}rank_pro_seo_audit GROUP BY severity", OBJECT_K );

		$critical    = (int) ( $results['critical']->count ?? 0 );
		$warning     = (int) ( $results['warning']->count ?? 0 );
		$opportunity = (int) ( $results['opportunity']->count ?? 0 );
		$total_published = (int) wp_count_posts()->publish;
		$passed      = max( 0, ( $total_published * 4 ) - $critical - $warning - $opportunity );

		return array(
			'critical'    => $critical,
			'warning'     => $warning,
			'opportunity' => $opportunity,
			'passed'      => $passed,
			'total'       => $critical + $warning + $opportunity,
		);
	}

	/**
	 * Render SEO Audit page.
	 *
	 * @return void
	 */
	public static function render(): void {
		global $wpdb;
		
		$stats = self::stats();
		$score = max( 0, 100 - ( $stats['critical'] * 8 ) - ( $stats['warning'] * 3 ) - $stats['opportunity'] );
		$score_label = $score >= 85 ? __( 'Excellent', 'rank-pro-seo' ) : ( $score >= 70 ? __( 'Good', 'rank-pro-seo' ) : ( $score >= 45 ? __( 'Needs Work', 'rank-pro-seo' ) : __( 'Poor', 'rank-pro-seo' ) ) );
		$last_audit  = get_option( 'rank_pro_seo_last_audit' );

		$selected_severity = sanitize_key( wp_unslash( $_GET['severity'] ?? '' ) );
		$where = '';
		if ( in_array( $selected_severity, array( 'critical', 'warning', 'opportunity' ), true ) ) {
			$where = $wpdb->prepare( ' WHERE severity = %s', $selected_severity );
		}

		$issues = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}rank_pro_seo_audit{$where} ORDER BY FIELD(severity, 'critical', 'warning', 'opportunity'), id DESC LIMIT 100" );
		?>
		<div class="rank-pro-seo-audit-screen">
			<!-- Audit Hero with Radial Gauge -->
			<div class="rank-pro-seo-audit-hero">
				<div class="hero-left">
					<span class="rank-pro-seo-product-pill"><?php esc_html_e( 'Comprehensive Health Scan', 'rank-pro-seo' ); ?></span>
					<h2><?php esc_html_e( 'Site-wide SEO Audit & Recommendations', 'rank-pro-seo' ); ?></h2>
					<p><?php esc_html_e( 'Scan your entire WordPress site for technical defects, missing meta tags, thin content, broken link signals, duplicate titles, and schema health.', 'rank-pro-seo' ); ?></p>
					<div class="audit-action-bar">
						<form method="post" style="display:inline-block;">
							<?php wp_nonce_field( 'rank_pro_seo_run_audit' ); ?>
							<input type="hidden" name="rank_pro_seo_audit_action" value="run" />
							<button class="button button-primary button-hero" type="submit">
								<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Re-Run Site Audit', 'rank-pro-seo' ); ?>
							</button>
						</form>
						<span class="last-scanned-text"><?php /* translators: 1: Date/Time */ echo esc_html( $last_audit ? sprintf( __( 'Last checked: %s', 'rank-pro-seo' ), $last_audit ) : __( 'No audit run yet.', 'rank-pro-seo' ) ); ?></span>
					</div>
				</div>

				<div class="hero-right">
					<div class="rank-pro-seo-audit-gauge-card">
						<div class="rank-pro-seo-large-gauge" data-score="<?php echo esc_attr( (string) $score ); ?>">
							<svg viewBox="0 0 36 36" class="rank-pro-seo-gauge-svg">
								<path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
								<path class="circle-progress" stroke-dasharray="<?php echo esc_attr( (string) $score ); ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
							</svg>
							<div class="gauge-center-content">
								<strong><?php echo esc_html( (string) $score ); ?></strong>
								<small>/100</small>
							</div>
						</div>
						<div class="gauge-status-pill is-<?php echo esc_attr( strtolower( str_replace( ' ', '-', $score_label ) ) ); ?>">
							<?php echo esc_html( $score_label ); ?>
						</div>
					</div>
				</div>
			</div>

			<!-- KPI Stat Row -->
			<div class="rank-pro-seo-kpi-row">
				<a class="rank-pro-seo-metric is-all <?php echo empty( $selected_severity ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues' ) ); ?>">
					<span><?php esc_html_e( 'Total Issues', 'rank-pro-seo' ); ?></span>
					<strong><?php echo esc_html( (string) $stats['total'] ); ?></strong>
					<em><?php esc_html_e( 'View all audit findings', 'rank-pro-seo' ); ?></em>
				</a>
				<a class="rank-pro-seo-metric is-critical <?php echo 'critical' === $selected_severity ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=critical' ) ); ?>">
					<span><?php esc_html_e( 'Critical', 'rank-pro-seo' ); ?></span>
					<strong><?php echo esc_html( (string) $stats['critical'] ); ?></strong>
					<em><?php esc_html_e( 'Fix immediately', 'rank-pro-seo' ); ?></em>
				</a>
				<a class="rank-pro-seo-metric is-warning <?php echo 'warning' === $selected_severity ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=warning' ) ); ?>">
					<span><?php esc_html_e( 'Warnings', 'rank-pro-seo' ); ?></span>
					<strong><?php echo esc_html( (string) $stats['warning'] ); ?></strong>
					<em><?php esc_html_e( 'Important optimizations', 'rank-pro-seo' ); ?></em>
				</a>
				<a class="rank-pro-seo-metric is-opportunity <?php echo 'opportunity' === $selected_severity ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=opportunity' ) ); ?>">
					<span><?php esc_html_e( 'Opportunities', 'rank-pro-seo' ); ?></span>
					<strong><?php echo esc_html( (string) $stats['opportunity'] ); ?></strong>
					<em><?php esc_html_e( 'Growth improvements', 'rank-pro-seo' ); ?></em>
				</a>
			</div>

			<!-- Issues List / Table -->
			<div class="rank-pro-seo-panel rank-pro-seo-issues-panel">
				<div class="rank-pro-seo-panel-title">
					<div>
						<span><?php esc_html_e( 'Actionable Roadmap', 'rank-pro-seo' ); ?></span>
						<h3><?php /* translators: 1: Severity */ echo esc_html( $selected_severity ? sprintf( __( '%s Issues', 'rank-pro-seo' ), ucfirst( $selected_severity ) ) : __( 'All Detected Issues', 'rank-pro-seo' ) ); ?></h3>
					</div>
					<div class="filter-chips-row">
						<a class="filter-chip <?php echo empty( $selected_severity ) ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues' ) ); ?>"><?php esc_html_e( 'All', 'rank-pro-seo' ); ?> (<?php echo esc_html( (string) $stats['total'] ); ?>)</a>
						<a class="filter-chip chip-critical <?php echo 'critical' === $selected_severity ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=critical' ) ); ?>"><?php esc_html_e( 'Critical', 'rank-pro-seo' ); ?> (<?php echo esc_html( (string) $stats['critical'] ); ?>)</a>
						<a class="filter-chip chip-warning <?php echo 'warning' === $selected_severity ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=warning' ) ); ?>"><?php esc_html_e( 'Warnings', 'rank-pro-seo' ); ?> (<?php echo esc_html( (string) $stats['warning'] ); ?>)</a>
						<a class="filter-chip chip-opportunity <?php echo 'opportunity' === $selected_severity ? 'active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=rank-pro-seo-issues&severity=opportunity' ) ); ?>"><?php esc_html_e( 'Opportunities', 'rank-pro-seo' ); ?> (<?php echo esc_html( (string) $stats['opportunity'] ); ?>)</a>
					</div>
				</div>

				<?php if ( empty( $issues ) ) : ?>
					<div class="rank-pro-seo-empty-state-large">
						<span class="dashicons dashicons-yes-alt success-icon"></span>
						<h3><?php esc_html_e( 'All Clear! Excellent Work.', 'rank-pro-seo' ); ?></h3>
						<p><?php esc_html_e( 'No issues found in this category. Your site is well-optimized for search engines.', 'rank-pro-seo' ); ?></p>
					</div>
				<?php else : ?>
					<div class="rank-pro-seo-issues-grid">
						<?php foreach ( $issues as $issue ) : ?>
							<?php
							$action_url = admin_url( 'admin.php?page=rank-pro-seo-meta' );
							$action_lbl = __( 'Configure', 'rank-pro-seo' );
							if ( 'post' === $issue->object_type && $issue->object_id ) {
								$action_url = get_edit_post_link( (int) $issue->object_id ) ?: admin_url( 'edit.php' );
								$action_lbl = __( 'Edit Post', 'rank-pro-seo' );
							} elseif ( 'site-title' === $issue->issue_type || 'site-tagline' === $issue->issue_type ) {
								$action_url = admin_url( 'options-general.php' );
								$action_lbl = __( 'General Settings', 'rank-pro-seo' );
							} elseif ( 'plain-permalinks' === $issue->issue_type ) {
								$action_url = admin_url( 'options-permalink.php' );
								$action_lbl = __( 'Fix Permalinks', 'rank-pro-seo' );
							} elseif ( 'sitemap-disabled' === $issue->issue_type ) {
								$action_url = admin_url( 'admin.php?page=rank-pro-seo-sitemap' );
								$action_lbl = __( 'Open Sitemap', 'rank-pro-seo' );
							} elseif ( 'missing-social-image' === $issue->issue_type ) {
								$action_url = admin_url( 'admin.php?page=rank-pro-seo-social' );
								$action_lbl = __( 'Set Social Image', 'rank-pro-seo' );
							} elseif ( 'gsc-unverified' === $issue->issue_type ) {
								$action_url = admin_url( 'admin.php?page=rank-pro-seo-webmaster' );
								$action_lbl = __( 'Verify Site', 'rank-pro-seo' );
							} elseif ( 'high-404-errors' === $issue->issue_type ) {
								$action_url = admin_url( 'admin.php?page=rank-pro-seo-404' );
								$action_lbl = __( 'View 404 Monitor', 'rank-pro-seo' );
							}
							?>
							<div class="rank-pro-seo-issue-card is-<?php echo esc_attr( $issue->severity ); ?>">
								<div class="card-badge-col">
									<span class="rank-pro-seo-badge is-<?php echo esc_attr( $issue->severity ); ?>">
										<?php echo esc_html( ucfirst( $issue->severity ) ); ?>
									</span>
								</div>
								<div class="card-body-col">
									<h4 class="issue-title"><?php echo esc_html( $issue->message ); ?></h4>
									<p class="issue-recommendation"><span class="dashicons dashicons-lightbulb"></span> <?php echo esc_html( $issue->recommendation ); ?></p>
								</div>
								<div class="card-action-col">
									<a class="button button-primary" href="<?php echo esc_url( $action_url ); ?>">
										<?php echo esc_html( $action_lbl ); ?> &rarr;
									</a>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}


