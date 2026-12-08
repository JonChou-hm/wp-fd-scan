<?php
/**
 * Shared markup for audit issue severity badges.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Issue_Display {

	/**
	 * @return array<string, string>
	 */
	public static function severity_labels(): array {
		return array(
			'error'   => __( 'Error', 'boorsuc-seo' ),
			'warning' => __( 'Warning', 'boorsuc-seo' ),
			'info'    => __( 'Info', 'boorsuc-seo' ),
		);
	}

	/**
	 * Human-readable labels for audit issue codes.
	 *
	 * @return array<string, string>
	 */
	public static function code_labels(): array {
		return array(
			'broken_link'              => __( 'Broken links', 'boorsuc-seo' ),
			'missing_h1'               => __( 'Missing H1', 'boorsuc-seo' ),
			'title_duplicate'          => __( 'Duplicate title', 'boorsuc-seo' ),
			'title_generic'            => __( 'Generic title', 'boorsuc-seo' ),
			'thin_content'             => __( 'Thin content', 'boorsuc-seo' ),
			'title_short'              => __( 'Title too short', 'boorsuc-seo' ),
			'title_h1_mismatch'        => __( 'Title / H1 mismatch', 'boorsuc-seo' ),
			'heading_skip'             => __( 'Skipped heading level', 'boorsuc-seo' ),
			'missing_meta_description' => __( 'Missing meta description', 'boorsuc-seo' ),
			'missing_image_alt'        => __( 'Missing image alt', 'boorsuc-seo' ),
			'title_long'               => __( 'Title too long', 'boorsuc-seo' ),
			'no_headings'              => __( 'No headings', 'boorsuc-seo' ),
			'no_internal_links'        => __( 'No internal links', 'boorsuc-seo' ),
			'missing_excerpt'          => __( 'Missing excerpt', 'boorsuc-seo' ),
			'meta_description_long'    => __( 'Meta description too long', 'boorsuc-seo' ),
			'missing_schema_jsonld'    => __( 'Missing JSON-LD', 'boorsuc-seo' ),
			'missing_faq'              => __( 'Missing FAQ section', 'boorsuc-seo' ),
			'missing_faq_schema'       => __( 'Missing FAQ schema', 'boorsuc-seo' ),
			'stale_modified'           => __( 'Stale (modified)', 'boorsuc-seo' ),
			'stale_published'          => __( 'Stale (published)', 'boorsuc-seo' ),
		);
	}

	/**
	 * @param string $code Issue code.
	 */
	public static function code_label( string $code ): string {
		$code   = sanitize_key( $code );
		$labels = self::code_labels();

		return $labels[ $code ] ?? $code;
	}

	/**
	 * Whether a value is a known audit issue code (not a list status filter).
	 */
	public static function is_issue_code( string $code ): bool {
		$code = sanitize_key( $code );

		return '' !== $code && isset( Health_Score::tier_map()[ $code ] );
	}

	/**
	 * @param string $tier critical|high|medium|low.
	 */
	public static function tier_badge( string $tier ): string {
		$tier   = in_array( $tier, Health_Score::tier_order(), true ) ? $tier : Health_Score::TIER_LOW;
		$labels = Health_Score::tier_labels();
		$label  = $labels[ $tier ] ?? $labels[ Health_Score::TIER_LOW ];

		return sprintf(
			'<span class="boorsuc-seo-tier boorsuc-seo-tier--%1$s">%2$s</span>',
			esc_attr( $tier ),
			esc_html( $label )
		);
	}

	/**
	 * @param array<string, mixed> $issue Issue row.
	 */
	public static function tier_badge_for_issue( array $issue ): string {
		$code = (string) ( $issue['code'] ?? '' );

		return self::tier_badge( Health_Score::tier_for_code( $code ) );
	}

	/**
	 * SEO Health score card (post or site).
	 *
	 * @param int   $score     0–100.
	 * @param array $deductions From Health_Score::calculate().
	 * @param bool  $is_site   True for site-wide average.
	 */
	public static function health_score_card( int $score, array $deductions = array(), bool $is_site = false ): string {
		$band  = Health_Score::score_band( $score );
		$label = $is_site
			? __( 'Site SEO Health', 'boorsuc-seo' )
			: __( 'SEO Health', 'boorsuc-seo' );

		$bar_width = max( 0, min( 100, $score ) );

		$html = sprintf(
			'<div class="boorsuc-seo-health-card boorsuc-seo-health-card--%1$s">',
			esc_attr( $band )
		);
		$html .= '<div class="boorsuc-seo-health-card__head">';
		$html .= sprintf( '<span class="boorsuc-seo-health-card__label">%s</span>', esc_html( $label ) );
		$html .= sprintf(
			'<span class="boorsuc-seo-health-card__score"><strong>%1$d</strong><span class="boorsuc-seo-health-card__max">/100</span></span>',
			$score
		);
		$html .= '</div>';
		$html .= sprintf(
			'<div class="boorsuc-seo-health-card__bar" role="progressbar" aria-valuenow="%1$d" aria-valuemin="0" aria-valuemax="100"><span class="boorsuc-seo-health-card__bar-fill" style="width:%1$d%%"></span></div>',
			$bar_width
		);
		$html .= sprintf(
			'<p class="boorsuc-seo-health-card__note">%s</p>',
			esc_html__(
				'Based on on-page checks in Boorsuc SEO — not a Google ranking score.',
				'boorsuc-seo'
			)
		);

		if ( ! empty( $deductions ) ) {
			$html .= '<ul class="boorsuc-seo-health-card__deductions">';
			foreach ( $deductions as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$points  = (int) ( $row['points'] ?? 0 );
				$message = (string) ( $row['message'] ?? '' );
				if ( $points <= 0 || '' === $message ) {
					continue;
				}
				$html .= sprintf(
					'<li><span class="boorsuc-seo-health-card__deduct">−%1$d</span> %2$s</li>',
					$points,
					esc_html( $message )
				);
			}
			$html .= '</ul>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Compact score for list tables.
	 *
	 * @param int $score 0–100.
	 */
	public static function health_score_compact( int $score ): string {
		$band = Health_Score::score_band( $score );

		return sprintf(
			'<span class="boorsuc-seo-health-score boorsuc-seo-health-score--%1$s" title="%2$s">%3$d</span>',
			esc_attr( $band ),
			esc_attr__( 'SEO Health (unresolved audit findings)', 'boorsuc-seo' ),
			$score
		);
	}

	/**
	 * @param string $severity error|warning|info.
	 */
	public static function severity_badge( string $severity ): string {
		$severity = in_array( $severity, array( 'error', 'warning', 'info' ), true ) ? $severity : 'info';
		$labels   = self::severity_labels();
		$label    = $labels[ $severity ] ?? $labels['info'];

		return sprintf(
			'<span class="boorsuc-seo-severity boorsuc-seo-severity--%1$s">%2$s</span>',
			esc_attr( $severity ),
			esc_html( $label )
		);
	}

	/**
	 * @param array<string, mixed> $issue Issue row from audit.
	 */
	public static function issue_row_preview( array $issue ): string {
		$message = esc_html( (string) ( $issue['message'] ?? '' ) );

		return sprintf(
			'<li class="boorsuc-seo-finding-preview">%1$s <span class="boorsuc-seo-finding-preview__text">%2$s</span></li>',
			self::tier_badge_for_issue( $issue ),
			$message
		);
	}

	/**
	 * Why this issue matters for Google search, snippets, and rankings (indirect signals).
	 *
	 * @param string $code Issue code from audit rules.
	 */
	public static function search_impact( string $code ): string {
		switch ( $code ) {
			case 'title_generic':
				return __(
					'The blue link in Google comes from your page title. Names like “Blog” or “Gcgu” do not tell users or search engines what the page is about, which usually lowers clicks and weakens relevance.',
					'boorsuc-seo'
				);
			case 'title_short':
				return __(
					'Very short titles often look vague in search results and may not include the topic people query for. Clear, specific titles support relevance and click-through rate.',
					'boorsuc-seo'
				);
			case 'title_long':
				return __(
					'Google may truncate long titles in results. Put the most important topic in the first ~50–60 characters so the snippet still makes sense.',
					'boorsuc-seo'
				);
			case 'title_duplicate':
				return __(
					'Duplicate titles across pages make it harder for search engines to pick the right URL and for users to tell pages apart in results.',
					'boorsuc-seo'
				);
			case 'title_h1_mismatch':
				return __(
					'When the title tag and main H1 disagree, the page sends mixed signals about its topic. Aligning them helps users and search systems understand the page.',
					'boorsuc-seo'
				);
			case 'thin_content':
				return __(
					'Thin pages rarely satisfy search intent. More useful, on-topic content improves user engagement and is a common quality signal (not a word-count “ranking formula”).',
					'boorsuc-seo'
				);
			case 'missing_excerpt':
			case 'missing_meta_description':
				return __(
					'The meta description is often used as the gray snippet under the title in Google. A good one improves clicks; it is not a direct ranking lever but strongly affects SERP performance.',
					'boorsuc-seo'
				);
			case 'meta_description_long':
				return __(
					'Overlong meta descriptions get cut off in search results. Keep the key message within about 150–160 characters.',
					'boorsuc-seo'
				);
			case 'missing_schema_jsonld':
				return __(
					'Structured data (JSON-LD) can enable rich results and helps search engines understand page type and entity. It supports visibility; it does not guarantee rankings.',
					'boorsuc-seo'
				);
			case 'missing_faq':
				return __(
					'FAQ sections answer common questions on the page, which helps visitors and can support how search engines and AI assistants understand your content.',
					'boorsuc-seo'
				);
			case 'missing_faq_schema':
				return __(
					'FAQPage schema helps search engines map your visible questions and answers to structured data. Rich FAQ snippets in Google are limited for most sites, but schema still clarifies page content.',
					'boorsuc-seo'
				);
			case 'missing_h1':
			case 'no_headings':
			case 'heading_skip':
				return __(
					'Clear heading structure helps users scan the page and helps search engines understand topics and sections. It supports relevance and accessibility.',
					'boorsuc-seo'
				);
			case 'no_internal_links':
				return __(
					'Internal links distribute authority across your site and help crawlers discover related pages. They support site architecture and topical clusters.',
					'boorsuc-seo'
				);
			case 'missing_image_alt':
				return __(
					'Alt text describes images for accessibility and image search. It adds context for search engines when images support the page topic.',
					'boorsuc-seo'
				);
			case 'broken_link':
				return __(
					'Broken links hurt user trust and waste crawl budget. Fixing them improves experience and keeps link equity flowing.',
					'boorsuc-seo'
				);
			case 'stale_modified':
			case 'stale_published':
				return __(
					'Outdated content can drop in relevance for time-sensitive queries. Fresh, accurate pages tend to earn better engagement and trust over time.',
					'boorsuc-seo'
				);
			default:
				return '';
		}
	}

	/**
	 * Short guidance shown when the user clicks Resolve (manual fix path).
	 *
	 * @param string $code Issue code from audit rules.
	 */
	public static function resolve_hint( string $code, int $post_id = 0 ): string {
		if ( $post_id > 0 && in_array( $code, array( 'missing_h1', 'no_headings' ), true ) ) {
			$builder_hint = Page_Builder::heading_resolve_hint( $code, $post_id );
			if ( '' !== $builder_hint ) {
				return $builder_hint;
			}
		}

		switch ( $code ) {
			case 'missing_excerpt':
				return __(
					'To set an excerpt: open the editor → top right ⋮ (Options) → Preferences → Panels → enable Excerpt. On posts it may appear under Summary. Fill it in, save, then click Run audit again.',
					'boorsuc-seo'
				);
			case 'title_short':
				return __(
					'Edit the page title at the top of the editor: lead with the main topic, use at least 4 words and your min character setting, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'title_long':
				return __(
					'Shorten the title so the main topic fits in the first ~60 characters (Google may truncate longer titles). Keep the most important words first, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'title_generic':
				return __(
					'Use Resolve with AI to get a title based on what the page is about (not the page name or slug). Save the post after applying, then Run audit again.',
					'boorsuc-seo'
				);
			case 'title_duplicate':
				return __(
					'Give this page a unique title — no other published post/page should use the same one, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'title_h1_mismatch':
				return __(
					'Make the page title and the H1 heading express the same main topic (edit title and/or H1 block), save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'thin_content':
				return __(
					'Add more meaningful content in the editor (more words and headings), save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'missing_h1':
				return __(
					'Add a Heading block set to H1 in the content, or confirm the page title works as the main heading, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'no_headings':
				return __(
					'Add at least one subheading (H2 or H3) in the content to structure the page, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'heading_skip':
				return __(
					'Adjust heading levels so they do not skip (e.g. H2 then H4). Use consecutive levels, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'no_internal_links':
				return __(
					'Add links to other pages on your site where relevant, save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'missing_meta_description':
				return __(
					'Add a meta description (or use the Excerpt as the description). If you don’t use an SEO plugin, you can enable automatic meta descriptions in Boorsuc SEO → Settings.',
					'boorsuc-seo'
				);
			case 'meta_description_long':
				return __(
					'Shorten the meta description so it fits better in search results (often ~160 characters).',
					'boorsuc-seo'
				);
			case 'missing_schema_jsonld':
				return __(
					'Add JSON-LD structured data (Article/BlogPosting + Organization). If you don’t use an SEO plugin, you can enable basic JSON-LD output in Boorsuc SEO → Settings.',
					'boorsuc-seo'
				);
			case 'missing_faq':
				return __(
					'Add a FAQ section in your page builder (accordion, toggle, details blocks, etc.). Use AI Suggest for question ideas, then create the section yourself. Save and Run audit again.',
					'boorsuc-seo'
				);
			case 'missing_faq_schema':
				return __(
					'Click AI Suggest to review FAQ schema from the questions and answers already on this page, then Apply to output FAQPage JSON-LD. No page content is changed.',
					'boorsuc-seo'
				);
			case 'missing_image_alt':
				return __(
					'Select the image in the editor → open block settings → fill in Alt text (or edit the image in Media Library and set Alt Text). Save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'broken_link':
				return __(
					'Remove the broken link or image from the content. For missing Media Library files, remove the image block and add a new upload or pick another image from the library. Save, then Run audit again.',
					'boorsuc-seo'
				);
			case 'stale_modified':
				return __(
					'Refresh outdated facts, dates, links, examples, or media. Optionally check recent industry news/articles for relevant updates. Click Update (keep it published), then Run audit again.',
					'boorsuc-seo'
				);
			case 'stale_published':
				return __(
					'Review this older page/post for relevance and accuracy. If needed, make small meaningful updates and click Update (do not switch to Draft), then Run audit again.',
					'boorsuc-seo'
				);
			default:
				return __(
					'Fix this in the editor, save your changes, then click Run audit again on this page.',
					'boorsuc-seo'
				);
		}
	}

	/**
	 * Optional HTML shown under the resolve hint (e.g. image URL list).
	 *
	 * @param array<string, mixed> $issue Issue row from audit.
	 */
	public static function resolve_extra_html( array $issue ): string {
		$code = (string) ( $issue['code'] ?? '' );
		if ( 'missing_image_alt' !== $code ) {
			return '';
		}

		$meta   = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
		$images = is_array( $meta['images'] ?? null ) ? $meta['images'] : array();
		if ( empty( $images ) ) {
			return '';
		}

		$items = '';
		foreach ( $images as $img ) {
			if ( ! is_array( $img ) ) {
				continue;
			}

			$url = (string) ( $img['url'] ?? '' );
			if ( '' === $url && ! empty( $img['id'] ) ) {
				$attachment_url = wp_get_attachment_url( (int) $img['id'] );
				$url            = is_string( $attachment_url ) ? $attachment_url : '';
			}

			if ( '' === $url ) {
				continue;
			}

			$items .= sprintf(
				'<li><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></li>',
				esc_url( $url ),
				esc_html( $url )
			);
		}

		if ( '' === $items ) {
			return '';
		}

		return sprintf(
			'<p class="boorsuc-seo-resolve-extra__label">%1$s</p><ul class="boorsuc-seo-image-url-list">%2$s</ul>',
			esc_html__( 'Images missing alt:', 'boorsuc-seo' ),
			$items
		);
	}

	/**
	 * URL for the per-post issues admin screen.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function issues_url( int $post_id ): string {
		return add_query_arg(
			array(
				'page'    => 'boorsuc-seo-issues',
				'post_id' => $post_id,
			),
			admin_url( 'admin.php' )
		);
	}
}
