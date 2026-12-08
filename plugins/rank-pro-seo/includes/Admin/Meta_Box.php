<?php
/**
 * Advanced SEO Meta Box.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

use RankProSEO\Frontend\Meta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders professional tabbed SEO meta box with live previews and rich schema builders.
 */
final class Meta_Box {
	/**
	 * Register meta box for public post types.
	 *
	 * @return void
	 */
	public static function register(): void {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'rank_pro_seo_meta',
				__( 'Rank Pro SEO SEO Suite', 'rank-pro-seo' ),
				array( self::class, 'render' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Render meta box.
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'rank_pro_seo_save_meta', 'rank_pro_seo_meta_nonce' );

		$data        = Meta::get_post_meta( $post->ID );
		$keywords    = (array) $data['keywords'];
		$score_data  = Analyzer::score_post( $post, $data );
		$score       = $score_data['score'];
		$score_label = $score_data['label'];
		$permalink   = get_permalink( $post );

		// Rich schema items
		$faq_items   = (array) get_post_meta( $post->ID, '_rank_pro_seo_faq_items', true );
		$howto_steps = (array) get_post_meta( $post->ID, '_rank_pro_seo_howto_steps', true );
		$review_data = (array) get_post_meta( $post->ID, '_rank_pro_seo_review_data', true );
		$video_data  = (array) get_post_meta( $post->ID, '_rank_pro_seo_video_data', true );
		$breadcrumb  = (string) get_post_meta( $post->ID, '_rank_pro_seo_breadcrumb_title', true );
		?>
		<div class="rank-pro-seo-metabox-wrapper">
			<!-- Header / Live Score Bar -->
			<div class="rank-pro-seo-mb-header">
				<div class="rank-pro-seo-mb-brand">
					<span class="rank-pro-seo-mb-badge">Rank Pro SEO <?php echo esc_html( RANK_PRO_SEO_VERSION ); ?></span>
					<strong><?php esc_html_e( 'SEO & Rich Snippets', 'rank-pro-seo' ); ?></strong>
				</div>
				<div class="rank-pro-seo-mb-score-meter">
					<div class="rank-pro-seo-mini-gauge" data-score="<?php echo esc_attr( (string) $score ); ?>">
						<svg viewBox="0 0 36 36" class="rank-pro-seo-gauge-svg">
							<path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
							<path class="circle-progress" stroke-dasharray="<?php echo esc_attr( (string) $score ); ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
						</svg>
						<span class="gauge-text"><?php echo esc_html( (string) $score ); ?></span>
					</div>
					<div class="score-meta">
						<span class="score-number rank-pro-seo-live-score-text"><?php echo esc_html( (string) $score ); ?>/100</span>
						<span class="score-status rank-pro-seo-live-score-label"><?php echo esc_html( $score_label ); ?></span>
					</div>
				</div>
			</div>

			<!-- Sidebar & Content Wrapper -->
			<div class="rank-pro-seo-mb-body">
				<!-- Tabbed Navigation Bar -->
				<div class="rank-pro-seo-metabox-sidebar">
					<nav class="rank-pro-seo-mb-tabs" role="tablist">
						<button type="button" class="rank-pro-seo-tab-btn active" data-tab="tab-general">
							<span class="dashicons dashicons-search"></span><?php esc_html_e( 'General & SERP', 'rank-pro-seo' ); ?>
						</button>
						<button type="button" class="rank-pro-seo-tab-btn" data-tab="tab-social">
							<span class="dashicons dashicons-share"></span><?php esc_html_e( 'Social Preview', 'rank-pro-seo' ); ?>
						</button>
						<button type="button" class="rank-pro-seo-tab-btn" data-tab="tab-schema">
							<span class="dashicons dashicons-tag"></span><?php esc_html_e( 'Rich Schema', 'rank-pro-seo' ); ?>
						</button>
						<button type="button" class="rank-pro-seo-tab-btn" data-tab="tab-analysis">
							<span class="dashicons dashicons-chart-bar"></span><?php esc_html_e( 'SEO Analysis', 'rank-pro-seo' ); ?>
							<span class="rank-pro-seo-tab-badge"><?php echo count( $score_data['checks'] ); ?></span>
						</button>
						<button type="button" class="rank-pro-seo-tab-btn" data-tab="tab-advanced">
							<span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'Advanced & Robots', 'rank-pro-seo' ); ?>
						</button>
						<button type="button" class="rank-pro-seo-tab-btn" data-tab="tab-ai">
							<span class="dashicons dashicons-superhero-alt"></span><?php esc_html_e( 'AI Assistant', 'rank-pro-seo' ); ?>
						</button>
					</nav>
				</div>

				<div class="rank-pro-seo-metabox-content">
					<!-- Tab 1: General & SERP Preview -->
					<div class="rank-pro-seo-tab-panel active" id="tab-general">
				<!-- Google SERP Live Preview Box -->
				<div class="rank-pro-seo-serp-preview-card">
					<div class="serp-preview-header">
						<span><?php esc_html_e( 'Google Search Preview', 'rank-pro-seo' ); ?></span>
						<div class="serp-view-toggle">
							<button type="button" class="serp-toggle-btn active" data-view="desktop">
								<span class="dashicons dashicons-desktop"></span> <?php esc_html_e( 'Desktop', 'rank-pro-seo' ); ?>
							</button>
							<button type="button" class="serp-toggle-btn" data-view="mobile">
								<span class="dashicons dashicons-smartphone"></span> <?php esc_html_e( 'Mobile', 'rank-pro-seo' ); ?>
							</button>
						</div>
					</div>
					<div class="serp-preview-body view-desktop" id="rank-pro-seo-serp-box">
						<div class="serp-url-row">
							<span class="serp-favicon"><img src="<?php echo esc_url( get_site_icon_url( 32 ) ?: RANK_PRO_SEO_URL . 'assets/images/rank-pro-seo-logo.png' ); ?>" alt="" /></span>
							<span class="serp-site-name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
							<span class="serp-breadcrumb"><?php echo esc_html( $permalink ); ?></span>
						</div>
						<div class="serp-title-row rank-pro-seo-serp-title">
							<?php echo esc_html( $data['title'] ?: get_the_title( $post ) . ' ' . rank_pro_seo_get_option( 'separator', '-' ) . ' ' . get_bloginfo( 'name' ) ); ?>
						</div>
						<div class="serp-desc-row rank-pro-seo-serp-desc">
							<?php echo esc_html( $data['description'] ?: ( wp_strip_all_tags( get_the_excerpt( $post ) ) ?: __( 'Please provide a meta description by editing the snippet below. If not set, Google will extract relevant sentences from your post.', 'rank-pro-seo' ) ) ); ?>
						</div>
					</div>
				</div>

				<!-- SEO Title Field -->
				<div class="rank-pro-seo-field-group">
					<div class="field-label-row">
						<label for="rank_pro_seo_title"><strong><?php esc_html_e( 'SEO Title', 'rank-pro-seo' ); ?></strong></label>
						<span class="char-counter" id="title-char-counter"><span class="current-count">0</span> / 60 chars</span>
					</div>
					<input class="widefat rank-pro-seo-watch rank-pro-seo-input" type="text" id="rank_pro_seo_title" name="rank_pro_seo_title" value="<?php echo esc_attr( $data['title'] ); ?>" placeholder="<?php echo esc_attr( get_the_title( $post ) . ' ' . rank_pro_seo_get_option( 'separator', '-' ) . ' ' . get_bloginfo( 'name' ) ); ?>" />
					<div class="rank-pro-seo-progress-bar"><div class="progress-fill" id="title-progress-fill"></div></div>
					<p class="description"><?php esc_html_e( 'Recommended length: 40-60 characters. Search engines typically display the first 50-60 characters.', 'rank-pro-seo' ); ?></p>
				</div>

				<!-- Meta Description Field -->
				<div class="rank-pro-seo-field-group">
					<div class="field-label-row">
						<label for="rank_pro_seo_description"><strong><?php esc_html_e( 'Meta Description', 'rank-pro-seo' ); ?></strong></label>
						<span class="char-counter" id="desc-char-counter"><span class="current-count">0</span> / 160 chars</span>
					</div>
					<textarea class="widefat rank-pro-seo-watch rank-pro-seo-textarea" rows="3" id="rank_pro_seo_description" name="rank_pro_seo_description" placeholder="<?php esc_attr_e( 'Write a compelling summary of your content with targeted keywords...', 'rank-pro-seo' ); ?>"><?php echo esc_textarea( $data['description'] ); ?></textarea>
					<div class="rank-pro-seo-progress-bar"><div class="progress-fill" id="desc-progress-fill"></div></div>
					<p class="description"><?php esc_html_e( 'Recommended length: 120-160 characters for best CTR in search results.', 'rank-pro-seo' ); ?></p>
				</div>

				<!-- Focus Keywords (Tag Chips System) -->
				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_keywords_input"><strong><?php esc_html_e( 'Focus Keywords (Unlimited)', 'rank-pro-seo' ); ?></strong></label>
					<div class="rank-pro-seo-keyword-chips-container" id="rank-pro-seo-keywords-wrapper">
						<div class="chips-list" id="rank-pro-seo-chips-list">
							<?php foreach ( $keywords as $idx => $kw ) : ?>
								<span class="rank-pro-seo-chip <?php echo 0 === $idx ? 'primary-chip' : ''; ?>" data-keyword="<?php echo esc_attr( $kw ); ?>">
									<?php if ( 0 === $idx ) : ?><strong class="primary-badge"><?php esc_html_e( 'Primary', 'rank-pro-seo' ); ?></strong><?php endif; ?>
									<span class="chip-text"><?php echo esc_html( $kw ); ?></span>
									<button type="button" class="chip-remove" aria-label="<?php esc_attr_e( 'Remove', 'rank-pro-seo' ); ?>">&times;</button>
								</span>
							<?php endforeach; ?>
						</div>
						<div class="chip-input-row">
							<input type="text" id="rank_pro_seo_keywords_input" class="rank-pro-seo-input" placeholder="<?php esc_attr_e( 'Type keyword and press Enter or comma to add...', 'rank-pro-seo' ); ?>" />
							<button type="button" class="button" id="rank-pro-seo-add-keyword-btn"><?php esc_html_e( 'Add Keyword', 'rank-pro-seo' ); ?></button>
						</div>
					</div>
					<textarea name="rank_pro_seo_keywords" id="rank_pro_seo_keywords" style="display:none;"><?php echo esc_textarea( implode( "\n", $keywords ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Add unlimited focus keywords. The first keyword is treated as primary for on-page SEO scoring.', 'rank-pro-seo' ); ?></p>
				</div>

				<!-- Canonical URL -->
				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_canonical"><strong><?php esc_html_e( 'Canonical URL', 'rank-pro-seo' ); ?></strong></label>
					<input class="widefat rank-pro-seo-input" type="url" id="rank_pro_seo_canonical" name="rank_pro_seo_canonical" value="<?php echo esc_attr( $data['canonical'] ); ?>" placeholder="<?php echo esc_url( $permalink ); ?>" />
					<p class="description"><?php esc_html_e( 'Leave blank to automatically use the default permalink URL.', 'rank-pro-seo' ); ?></p>
				</div>
			</div>

			<!-- Tab 2: Social Preview & Metadata -->
			<div class="rank-pro-seo-tab-panel" id="tab-social">
				<div class="rank-pro-seo-social-preview-card">
					<div class="social-preview-tabs">
						<button type="button" class="social-tab-btn active" data-network="facebook"><span class="dashicons dashicons-facebook"></span> Facebook</button>
						<button type="button" class="social-tab-btn" data-network="twitter"><span class="dashicons dashicons-twitter"></span> X / Twitter</button>
					</div>

					<div class="social-mockup facebook-mockup" id="social-preview-mockup">
						<div class="mockup-image-container">
							<img src="<?php echo esc_url( $data['social_image'] ?: ( get_the_post_thumbnail_url( $post, 'full' ) ?: ( (string) rank_pro_seo_get_option( 'social_fallback_image', '' ) ?: RANK_PRO_SEO_URL . 'assets/images/rank-pro-seo-logo.png' ) ) ); ?>" id="social-mockup-img" alt="" />
						</div>
						<div class="mockup-text-container">
							<span class="mockup-domain"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span>
							<h4 class="mockup-title" id="social-mockup-title"><?php echo esc_html( $data['social_title'] ?: ( $data['title'] ?: get_the_title( $post ) ) ); ?></h4>
							<p class="mockup-desc" id="social-mockup-desc"><?php echo esc_html( $data['social_description'] ?: ( $data['description'] ?: wp_strip_all_tags( get_the_excerpt( $post ) ) ) ); ?></p>
						</div>
					</div>
				</div>

				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_social_title"><strong><?php esc_html_e( 'Social Title', 'rank-pro-seo' ); ?></strong></label>
					<input class="widefat rank-pro-seo-watch rank-pro-seo-input" type="text" id="rank_pro_seo_social_title" name="rank_pro_seo_social_title" value="<?php echo esc_attr( $data['social_title'] ); ?>" placeholder="<?php esc_attr_e( 'Leave blank to use SEO Title', 'rank-pro-seo' ); ?>" />
				</div>

				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_social_description"><strong><?php esc_html_e( 'Social Description', 'rank-pro-seo' ); ?></strong></label>
					<textarea class="widefat rank-pro-seo-watch rank-pro-seo-textarea" rows="2" id="rank_pro_seo_social_description" name="rank_pro_seo_social_description" placeholder="<?php esc_attr_e( 'Leave blank to use Meta Description', 'rank-pro-seo' ); ?>"><?php echo esc_textarea( $data['social_description'] ); ?></textarea>
				</div>

				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_social_image"><strong><?php esc_html_e( 'Social Sharing Image (OG Image)', 'rank-pro-seo' ); ?></strong></label>
					<div class="rank-pro-seo-media-uploader-box">
						<input class="widefat rank-pro-seo-input" type="url" id="rank_pro_seo_social_image" name="rank_pro_seo_social_image" value="<?php echo esc_attr( $data['social_image'] ); ?>" placeholder="https://..." />
						<div class="uploader-buttons">
							<button type="button" class="button button-primary rank-pro-seo-upload-button" data-target="rank_pro_seo_social_image"><?php esc_html_e( 'Upload Image', 'rank-pro-seo' ); ?></button>
							<?php if ( has_post_thumbnail( $post ) ) : ?>
								<button type="button" class="button" id="rank-pro-seo-use-featured-btn" data-src="<?php echo esc_url( get_the_post_thumbnail_url( $post, 'full' ) ); ?>"><?php esc_html_e( 'Use Featured Image', 'rank-pro-seo' ); ?></button>
							<?php endif; ?>
						</div>
					</div>
					<p class="description"><?php esc_html_e( 'Recommended resolution: 1200 x 630 pixels for crystal-clear social sharing cards.', 'rank-pro-seo' ); ?></p>
				</div>
			</div>

			<!-- Tab 3: Rich Schema & Structured Data -->
			<div class="rank-pro-seo-tab-panel" id="tab-schema">
				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_schema_type"><strong><?php esc_html_e( 'Primary Schema Type', 'rank-pro-seo' ); ?></strong></label>
					<select class="widefat rank-pro-seo-select" id="rank_pro_seo_schema_type" name="rank_pro_seo_schema_type">
						<?php
						$schema_types = array(
							'Article'             => __( 'Article (General)', 'rank-pro-seo' ),
							'BlogPosting'         => __( 'Blog Posting', 'rank-pro-seo' ),
							'NewsArticle'         => __( 'News Article', 'rank-pro-seo' ),
							'WebPage'             => __( 'Web Page', 'rank-pro-seo' ),
							'FAQPage'             => __( 'FAQ Page (Accordion / Q&A)', 'rank-pro-seo' ),
							'HowTo'               => __( 'How-To Guide', 'rank-pro-seo' ),
							'Review'              => __( 'Product / Item Review', 'rank-pro-seo' ),
							'Recipe'              => __( 'Recipe', 'rank-pro-seo' ),
							'VideoObject'         => __( 'Video Content', 'rank-pro-seo' ),
							'Event'               => __( 'Event', 'rank-pro-seo' ),
							'Course'              => __( 'Educational Course', 'rank-pro-seo' ),
							'SoftwareApplication' => __( 'Software / Mobile App', 'rank-pro-seo' ),
							'JobPosting'          => __( 'Job Posting', 'rank-pro-seo' ),
						);
						foreach ( $schema_types as $stype => $slabel ) :
							?>
							<option value="<?php echo esc_attr( $stype ); ?>" <?php selected( $data['schema_type'], $stype ); ?>><?php echo esc_html( $slabel ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<!-- Dynamic FAQ Schema Builder -->
				<div class="rank-pro-seo-schema-builder-section" id="schema-faq-builder">
					<div class="builder-header">
						<h4><span class="dashicons dashicons-editor-help"></span> <?php esc_html_e( 'FAQ Schema Generator', 'rank-pro-seo' ); ?></h4>
						<button type="button" class="button button-small" id="add-faq-item-btn"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add Question', 'rank-pro-seo' ); ?></button>
					</div>
					<p class="description"><?php esc_html_e( 'Add questions and answers for Google FAQ rich snippet stars/dropdowns.', 'rank-pro-seo' ); ?></p>
					<div class="schema-items-list" id="faq-items-list">
						<?php
						if ( ! empty( $faq_items ) ) :
							foreach ( $faq_items as $f_idx => $f_item ) :
								?>
								<div class="schema-item-card">
									<div class="item-card-header">
										<strong><?php esc_html_e( 'Question #', 'rank-pro-seo' ); ?><span class="item-num"><?php echo esc_html( (string) ( $f_idx + 1 ) ); ?></span></strong>
										<button type="button" class="button-link item-remove-btn text-danger">&times; <?php esc_html_e( 'Remove', 'rank-pro-seo' ); ?></button>
									</div>
									<input type="text" name="rank_pro_seo_faq_q[]" class="widefat rank-pro-seo-input" placeholder="<?php esc_attr_e( 'Enter question...', 'rank-pro-seo' ); ?>" value="<?php echo esc_attr( $f_item['question'] ?? '' ); ?>" />
									<textarea name="rank_pro_seo_faq_a[]" rows="2" class="widefat rank-pro-seo-textarea" placeholder="<?php esc_attr_e( 'Enter answer...', 'rank-pro-seo' ); ?>"><?php echo esc_textarea( $f_item['answer'] ?? '' ); ?></textarea>
								</div>
								<?php
							endforeach;
						endif;
						?>
					</div>
				</div>

				<!-- Dynamic HowTo Schema Builder -->
				<div class="rank-pro-seo-schema-builder-section" id="schema-howto-builder">
					<div class="builder-header">
						<h4><span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'How-To Steps Builder', 'rank-pro-seo' ); ?></h4>
						<button type="button" class="button button-small" id="add-howto-step-btn"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add Step', 'rank-pro-seo' ); ?></button>
					</div>
					<div class="schema-items-list" id="howto-steps-list">
						<?php
						if ( ! empty( $howto_steps ) ) :
							foreach ( $howto_steps as $h_idx => $h_step ) :
								?>
								<div class="schema-item-card">
									<div class="item-card-header">
										<strong><?php esc_html_e( 'Step #', 'rank-pro-seo' ); ?><span class="item-num"><?php echo esc_html( (string) ( $h_idx + 1 ) ); ?></span></strong>
										<button type="button" class="button-link item-remove-btn text-danger">&times; <?php esc_html_e( 'Remove', 'rank-pro-seo' ); ?></button>
									</div>
									<input type="text" name="rank_pro_seo_howto_title[]" class="widefat rank-pro-seo-input" placeholder="<?php esc_attr_e( 'Step Title (e.g. Gather Ingredients)', 'rank-pro-seo' ); ?>" value="<?php echo esc_attr( $h_step['title'] ?? '' ); ?>" />
									<textarea name="rank_pro_seo_howto_text[]" rows="2" class="widefat rank-pro-seo-textarea" placeholder="<?php esc_attr_e( 'Step detailed instructions...', 'rank-pro-seo' ); ?>"><?php echo esc_textarea( $h_step['text'] ?? '' ); ?></textarea>
								</div>
								<?php
							endforeach;
						endif;
						?>
					</div>
				</div>

				<!-- Review Schema Fields -->
				<div class="rank-pro-seo-schema-builder-section" id="schema-review-builder">
					<h4><span class="dashicons dashicons-star-filled"></span> <?php esc_html_e( 'Review & Rating Schema', 'rank-pro-seo' ); ?></h4>
					<div class="rank-pro-seo-grid-2">
						<p>
							<label><strong><?php esc_html_e( 'Reviewed Item Name', 'rank-pro-seo' ); ?></strong></label>
							<input type="text" name="rank_pro_seo_review_item" class="widefat rank-pro-seo-input" value="<?php echo esc_attr( $review_data['item_name'] ?? '' ); ?>" placeholder="e.g. WordPress Hosting Pro" />
						</p>
						<p>
							<label><strong><?php esc_html_e( 'Rating Score (e.g. 4.5)', 'rank-pro-seo' ); ?></strong></label>
							<input type="number" step="0.1" min="1" max="5" name="rank_pro_seo_review_rating" class="widefat rank-pro-seo-input" value="<?php echo esc_attr( $review_data['rating'] ?? '5' ); ?>" />
						</p>
					</div>
				</div>
			</div>

			<!-- Tab 4: SEO & Readability Analysis -->
			<div class="rank-pro-seo-tab-panel" id="tab-analysis">
				<div class="rank-pro-seo-analysis-dashboard">
					<div class="analysis-stats-row">
						<div class="stat-pill">
							<span class="dashicons dashicons-edit"></span>
							<span><strong><?php echo esc_html( (string) $score_data['word_count'] ); ?></strong> <?php esc_html_e( 'Words', 'rank-pro-seo' ); ?></span>
						</div>
						<div class="stat-pill">
							<span class="dashicons dashicons-clock"></span>
							<span><strong><?php echo esc_html( (string) max( 1, (int) round( $score_data['word_count'] / 200 ) ) ); ?></strong> <?php esc_html_e( 'Min Read', 'rank-pro-seo' ); ?></span>
						</div>
						<div class="stat-pill">
							<span class="dashicons dashicons-book"></span>
							<span><strong><?php echo esc_html( (string) $score_data['flesch_score'] ); ?>/100</strong> <?php esc_html_e( 'Reading Ease', 'rank-pro-seo' ); ?></span>
						</div>
					</div>

					<div class="analysis-checks-container">
						<?php foreach ( $score_data['checks'] as $check ) : ?>
							<div class="analysis-check-row status-<?php echo esc_attr( $check['status'] ); ?>">
								<span class="check-icon">
									<?php if ( 'passed' === $check['status'] ) : ?>
										<span class="dashicons dashicons-yes-alt"></span>
									<?php elseif ( 'critical' === $check['status'] ) : ?>
										<span class="dashicons dashicons-dismiss"></span>
									<?php else : ?>
										<span class="dashicons dashicons-warning"></span>
									<?php endif; ?>
								</span>
								<div class="check-content">
									<strong><?php echo esc_html( $check['title'] ); ?></strong>
									<p><?php echo esc_html( $check['message'] ); ?></p>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<!-- Tab 5: Advanced & Robots Directives -->
			<div class="rank-pro-seo-tab-panel" id="tab-advanced">
				<div class="rank-pro-seo-field-group">
					<label><strong><?php esc_html_e( 'Robots Meta Directives', 'rank-pro-seo' ); ?></strong></label>
					<div class="rank-pro-seo-checkbox-grid">
						<?php
						$robots_options = array(
							'noindex'      => __( 'noindex (Do not display this page in search results)', 'rank-pro-seo' ),
							'nofollow'     => __( 'nofollow (Do not follow links on this page)', 'rank-pro-seo' ),
							'noarchive'    => __( 'noarchive (Do not show cached link in search results)', 'rank-pro-seo' ),
							'nosnippet'    => __( 'nosnippet (Do not show text snippet or video preview)', 'rank-pro-seo' ),
							'noimageindex' => __( 'noimageindex (Do not index images on this page)', 'rank-pro-seo' ),
							'notranslate'  => __( 'notranslate (Do not offer translation in search results)', 'rank-pro-seo' ),
						);
						foreach ( $robots_options as $r_key => $r_label ) :
							?>
							<label class="checkbox-card">
								<input type="checkbox" name="rank_pro_seo_robots[]" value="<?php echo esc_attr( $r_key ); ?>" <?php checked( in_array( $r_key, $data['robots'], true ) ); ?> />
								<span><?php echo esc_html( $r_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="rank-pro-seo-field-group">
					<label for="rank_pro_seo_breadcrumb_title"><strong><?php esc_html_e( 'Breadcrumbs Title Override', 'rank-pro-seo' ); ?></strong></label>
					<input type="text" id="rank_pro_seo_breadcrumb_title" name="rank_pro_seo_breadcrumb_title" class="widefat rank-pro-seo-input" value="<?php echo esc_attr( $breadcrumb ); ?>" placeholder="<?php esc_attr_e( 'Leave blank to use regular post title', 'rank-pro-seo' ); ?>" />
				</div>
			</div>

			<!-- Tab 6: AI SEO Assistant -->
			<div class="rank-pro-seo-tab-panel" id="tab-ai">
				<div class="rank-pro-seo-ai-assistant-box">
					<div class="ai-box-header">
						<span class="ai-sparkle-icon"><span class="dashicons dashicons-superhero"></span></span>
						<div>
							<h4><?php esc_html_e( 'AI SEO Meta Generator', 'rank-pro-seo' ); ?></h4>
							<p><?php esc_html_e( 'Instantly generate high-converting SEO Titles and Meta Descriptions tailored to your content.', 'rank-pro-seo' ); ?></p>
						</div>
					</div>

					<div class="ai-actions-bar">
						<button type="button" class="button button-primary" id="rank-pro-seo-ai-generate-btn">
							<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Generate SEO Ideas', 'rank-pro-seo' ); ?>
						</button>
					</div>

					<div class="ai-suggestions-list" id="rank-pro-seo-ai-results" style="display:none;">
						<h5><?php esc_html_e( 'Generated Suggestions:', 'rank-pro-seo' ); ?></h5>
						<div class="ai-suggestion-card">
							<div class="ai-card-title"><strong>Title Suggestion</strong></div>
							<p class="ai-title-text" id="ai-res-title"></p>
							<button type="button" class="button button-small apply-ai-title-btn"><?php esc_html_e( 'Apply Title', 'rank-pro-seo' ); ?></button>
						</div>
						<div class="ai-suggestion-card">
							<div class="ai-card-title"><strong>Description Suggestion</strong></div>
							<p class="ai-desc-text" id="ai-res-desc"></p>
							<button type="button" class="button button-small apply-ai-desc-btn"><?php esc_html_e( 'Apply Description', 'rank-pro-seo' ); ?></button>
						</div>
					</div>
				</div>
			</div>
			</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save meta box values.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public static function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['rank_pro_seo_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rank_pro_seo_meta_nonce'] ) ), 'rank_pro_seo_save_meta' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save SEO Title & Description
		if ( isset( $_POST['rank_pro_seo_title'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_title', sanitize_text_field( wp_unslash( $_POST['rank_pro_seo_title'] ) ) );
		}
		if ( isset( $_POST['rank_pro_seo_description'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_description', sanitize_textarea_field( wp_unslash( $_POST['rank_pro_seo_description'] ) ) );
		}

		// Save Focus Keywords
		if ( isset( $_POST['rank_pro_seo_keywords'] ) ) {
			$raw_keywords = preg_split( '/\r\n|\r|\n|,/', sanitize_textarea_field( wp_unslash( $_POST['rank_pro_seo_keywords'] ) ) );
			$keywords     = array_values( array_filter( array_unique( array_map( 'trim', (array) $raw_keywords ) ) ) );
			update_post_meta( $post_id, '_rank_pro_seo_keywords', $keywords );
		}

		// Save Canonical URL & Schema Type
		if ( isset( $_POST['rank_pro_seo_canonical'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_canonical', esc_url_raw( wp_unslash( $_POST['rank_pro_seo_canonical'] ) ) );
		}
		if ( isset( $_POST['rank_pro_seo_schema_type'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_schema_type', sanitize_text_field( wp_unslash( $_POST['rank_pro_seo_schema_type'] ) ) );
		}

		// Save Robots
		$robots = isset( $_POST['rank_pro_seo_robots'] ) ? array_map( 'sanitize_key', (array) $_POST['rank_pro_seo_robots'] ) : array();
		update_post_meta( $post_id, '_rank_pro_seo_robots', $robots );

		// Save Social
		if ( isset( $_POST['rank_pro_seo_social_title'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_social_title', sanitize_text_field( wp_unslash( $_POST['rank_pro_seo_social_title'] ) ) );
		}
		if ( isset( $_POST['rank_pro_seo_social_description'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_social_description', sanitize_textarea_field( wp_unslash( $_POST['rank_pro_seo_social_description'] ) ) );
		}
		if ( isset( $_POST['rank_pro_seo_social_image'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_social_image', esc_url_raw( wp_unslash( $_POST['rank_pro_seo_social_image'] ) ) );
		}

		// Save Breadcrumb override
		if ( isset( $_POST['rank_pro_seo_breadcrumb_title'] ) ) {
			update_post_meta( $post_id, '_rank_pro_seo_breadcrumb_title', sanitize_text_field( wp_unslash( $_POST['rank_pro_seo_breadcrumb_title'] ) ) );
		}

		// Save Dynamic FAQ Items
		if ( isset( $_POST['rank_pro_seo_faq_q'] ) && is_array( $_POST['rank_pro_seo_faq_q'] ) ) {
			$faq_questions = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['rank_pro_seo_faq_q'] ) );
			$faq_answers   = isset( $_POST['rank_pro_seo_faq_a'] ) ? array_map( 'wp_kses_post', (array) wp_unslash( $_POST['rank_pro_seo_faq_a'] ) ) : array();
			$faq_items     = array();
			foreach ( $faq_questions as $idx => $q ) {
				$a = $faq_answers[ $idx ] ?? '';
				if ( '' !== trim( $q ) && '' !== trim( $a ) ) {
					$faq_items[] = array(
						'question' => $q,
						'answer'   => $a,
					);
				}
			}
			update_post_meta( $post_id, '_rank_pro_seo_faq_items', $faq_items );
		} else {
			delete_post_meta( $post_id, '_rank_pro_seo_faq_items' );
		}

		// Save Dynamic HowTo Steps
		if ( isset( $_POST['rank_pro_seo_howto_title'] ) && is_array( $_POST['rank_pro_seo_howto_title'] ) ) {
			$howto_titles = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['rank_pro_seo_howto_title'] ) );
			$howto_texts  = isset( $_POST['rank_pro_seo_howto_text'] ) ? array_map( 'sanitize_textarea_field', (array) wp_unslash( $_POST['rank_pro_seo_howto_text'] ) ) : array();
			$howto_steps  = array();
			foreach ( $howto_titles as $idx => $t ) {
				$txt = $howto_texts[ $idx ] ?? '';
				if ( '' !== trim( $t ) || '' !== trim( $txt ) ) {
					$howto_steps[] = array(
						'title' => $t,
						'text'  => $txt,
					);
				}
			}
			update_post_meta( $post_id, '_rank_pro_seo_howto_steps', $howto_steps );
		} else {
			delete_post_meta( $post_id, '_rank_pro_seo_howto_steps' );
		}

		// Save Review Data
		if ( isset( $_POST['rank_pro_seo_review_item'] ) ) {
			$review_data = array(
				'item_name' => sanitize_text_field( wp_unslash( $_POST['rank_pro_seo_review_item'] ) ),
				'rating'    => floatval( $_POST['rank_pro_seo_review_rating'] ?? 5 ),
			);
			update_post_meta( $post_id, '_rank_pro_seo_review_data', $review_data );
		}
	}
}
