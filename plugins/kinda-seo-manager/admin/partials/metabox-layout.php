<?php
/**
 * HTML template for post editing SEO metabox.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

wp_nonce_field( 'kinda_seo_save_seo_data', 'kinda_seo_nonce' );
?>
<div class="kinda-seo-metabox-wrapper">
	<!-- Tab Navigation -->
	<ul class="kinda-seo-metabox-tabs">
		<li class="active"><a href="#kinda-tab-general"><span class="dashicons dashicons-search"></span> <?php esc_html_e( 'General', 'kinda-seo-manager' ); ?></a></li>
		<li><a href="#kinda-tab-social"><span class="dashicons dashicons-share"></span> <?php esc_html_e( 'Social', 'kinda-seo-manager' ); ?></a></li>
		<li><a href="#kinda-tab-schema"><span class="dashicons dashicons-networking"></span> <?php esc_html_e( 'Schema', 'kinda-seo-manager' ); ?></a></li>
		<li><a href="#kinda-tab-advanced"><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Advanced', 'kinda-seo-manager' ); ?></a></li>
	</ul>

	<!-- Tab Contents -->
	<div class="kinda-seo-metabox-tab-content">
		
		<!-- General Tab -->
		<div id="kinda-tab-general" class="kinda-seo-tab-pane active">
			<!-- Google Preview -->
			<div class="kinda-seo-google-preview-container">
				<h4><?php esc_html_e( 'Google Snippet Preview', 'kinda-seo-manager' ); ?></h4>
				<div class="kinda-seo-google-preview">
					<div class="kinda-seo-preview-url-container">
						<span class="kinda-seo-preview-favicon"></span>
						<span class="kinda-seo-preview-site-url"><?php echo esc_url( home_url( '/' ) ); ?></span>
						<span class="kinda-seo-preview-breadcrumb"></span>
					</div>
					<h3 class="kinda-seo-preview-title"></h3>
					<div class="kinda-seo-preview-description"></div>
				</div>
			</div>

			<!-- Title field -->
			<div class="kinda-seo-field-group">
				<label for="kinda_seo_title"><?php esc_html_e( 'SEO Title', 'kinda-seo-manager' ); ?></label>
				<input type="text" id="kinda_seo_title" name="kinda_seo_seo_title" value="<?php echo esc_attr( $seo_title ); ?>" class="large-text kinda-seo-meta-input" placeholder="<?php esc_attr_e( 'Add a custom title...', 'kinda-seo-manager' ); ?>" />
				<div class="kinda-seo-progress-container">
					<div id="kinda-seo-title-progress" class="kinda-seo-progress-bar"></div>
				</div>
				<p class="description"><?php esc_html_e( 'Saves as custom meta title tag. Fallback to site settings if left blank.', 'kinda-seo-manager' ); ?></p>
			</div>

			<!-- Description field -->
			<div class="kinda-seo-field-group">
				<label for="kinda_seo_desc"><?php esc_html_e( 'Meta Description', 'kinda-seo-manager' ); ?></label>
				<textarea id="kinda_seo_desc" name="kinda_seo_seo_desc" rows="3" class="large-text kinda-seo-meta-input" placeholder="<?php esc_attr_e( 'Add a custom meta description...', 'kinda-seo-manager' ); ?>"><?php echo esc_textarea( $seo_desc ); ?></textarea>
				<div class="kinda-seo-progress-container">
					<div id="kinda-seo-desc-progress" class="kinda-seo-progress-bar"></div>
				</div>
				<p class="description"><?php esc_html_e( 'Write a summary. Recommended length is between 120-160 characters.', 'kinda-seo-manager' ); ?></p>
			</div>

			<!-- Keywords field -->
			<div class="kinda-seo-field-group">
				<label for="kinda_seo_keywords"><?php esc_html_e( 'Focus Keywords / Keyphrase', 'kinda-seo-manager' ); ?></label>
				<input type="text" id="kinda_seo_keywords" name="kinda_seo_seo_keywords" value="<?php echo esc_attr( $seo_keywords ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'e.g. plugin seo settings, focus keywords', 'kinda-seo-manager' ); ?>" />
				<p class="description"><?php esc_html_e( 'Separate multiple keywords with commas.', 'kinda-seo-manager' ); ?></p>
			</div>
		</div>

		<!-- Social Tab -->
		<div id="kinda-tab-social" class="kinda-seo-tab-pane">
			
			<!-- Facebook Settings -->
			<div class="kinda-seo-social-section-header">
				<span class="dashicons dashicons-facebook"></span> <?php esc_html_e( 'Facebook Share Settings (Open Graph)', 'kinda-seo-manager' ); ?>
			</div>
			
			<div class="kinda-seo-field-group">
				<label for="kinda_seo_og_title"><?php esc_html_e( 'Facebook Title', 'kinda-seo-manager' ); ?></label>
				<input type="text" id="kinda_seo_og_title" name="kinda_seo_og_title" value="<?php echo esc_attr( $og_title ); ?>" class="large-text" />
			</div>

			<div class="kinda-seo-field-group">
				<label for="kinda_seo_og_desc"><?php esc_html_e( 'Facebook Description', 'kinda-seo-manager' ); ?></label>
				<textarea id="kinda_seo_og_desc" name="kinda_seo_og_desc" rows="2" class="large-text"><?php echo esc_textarea( $og_desc ); ?></textarea>
			</div>

			<div class="kinda-seo-field-group">
				<label for="kinda_seo_og_image"><?php esc_html_e( 'Facebook Share Image', 'kinda-seo-manager' ); ?></label>
				<div class="kinda-seo-image-upload-wrapper">
					<input type="text" id="kinda_seo_og_image" name="kinda_seo_og_image" value="<?php echo esc_url( $og_image ); ?>" class="regular-text kinda-seo-image-url-input" />
					<button type="button" class="ks-btn ks-btn--secondary ks-btn--sm kinda-seo-upload-btn"><?php esc_html_e( 'Select Image', 'kinda-seo-manager' ); ?></button>
				</div>
			</div>

			<!-- Twitter Settings -->
			<div class="kinda-seo-social-section-header margin-top-large">
				<span class="dashicons dashicons-twitter"></span> <?php esc_html_e( 'Twitter Share Settings (Twitter Cards)', 'kinda-seo-manager' ); ?>
			</div>

			<div class="kinda-seo-field-group">
				<label for="kinda_seo_twitter_title"><?php esc_html_e( 'Twitter Title', 'kinda-seo-manager' ); ?></label>
				<input type="text" id="kinda_seo_twitter_title" name="kinda_seo_twitter_title" value="<?php echo esc_attr( $twitter_title ); ?>" class="large-text" />
			</div>

			<div class="kinda-seo-field-group">
				<label for="kinda_seo_twitter_desc"><?php esc_html_e( 'Twitter Description', 'kinda-seo-manager' ); ?></label>
				<textarea id="kinda_seo_twitter_desc" name="kinda_seo_twitter_desc" rows="2" class="large-text"><?php echo esc_textarea( $twitter_desc ); ?></textarea>
			</div>

			<div class="kinda-seo-field-group">
				<label for="kinda_seo_twitter_image"><?php esc_html_e( 'Twitter Share Image', 'kinda-seo-manager' ); ?></label>
				<div class="kinda-seo-image-upload-wrapper">
					<input type="text" id="kinda_seo_twitter_image" name="kinda_seo_twitter_image" value="<?php echo esc_url( $twitter_image ); ?>" class="regular-text kinda-seo-image-url-input" />
					<button type="button" class="ks-btn ks-btn--secondary ks-btn--sm kinda-seo-upload-btn"><?php esc_html_e( 'Select Image', 'kinda-seo-manager' ); ?></button>
				</div>
			</div>
		</div>

		<!-- Advanced Tab -->
		<div id="kinda-tab-advanced" class="kinda-seo-tab-pane">
			<h4><?php esc_html_e( 'Search Engine Visibility', 'kinda-seo-manager' ); ?></h4>
			
			<div class="kinda-seo-checkbox-group">
				<label>
					<input type="checkbox" name="kinda_seo_robots_noindex" value="1" <?php checked( $robots_noindex, 1 ); ?> />
					<strong><?php esc_html_e( 'Apply noindex tag', 'kinda-seo-manager' ); ?></strong>
					<span class="subdescription"><?php esc_html_e( '(Instructs search engines not to show this content in search results.)', 'kinda-seo-manager' ); ?></span>
				</label>
			</div>

			<div class="kinda-seo-checkbox-group">
				<label>
					<input type="checkbox" name="kinda_seo_robots_nofollow" value="1" <?php checked( $robots_nofollow, 1 ); ?> />
					<strong><?php esc_html_e( 'Apply nofollow tag', 'kinda-seo-manager' ); ?></strong>
					<span class="subdescription"><?php esc_html_e( '(Instructs search engines not to follow links on this page.)', 'kinda-seo-manager' ); ?></span>
				</label>
			</div>
		</div>

		<!-- Schema Tab -->
		<div id="kinda-tab-schema" class="kinda-seo-tab-pane">
			<h4><?php esc_html_e( 'JSON-LD Schema Markup', 'kinda-seo-manager' ); ?></h4>
			<p class="description"><?php esc_html_e( 'Add custom structured data to describe this page for search engines. Paste raw JSON-LD markup here without outer script tags.', 'kinda-seo-manager' ); ?></p>
			
			<div class="kinda-seo-field-group">
				<textarea id="kinda_seo_schema" name="kinda_seo_seo_schema" rows="10" class="large-text code" style="font-family: monospace;" placeholder="<?php esc_attr_e( 'Paste JSON-LD structured data here...', 'kinda-seo-manager' ); ?>"><?php echo esc_textarea( $seo_schema ); ?></textarea>
			</div>
		</div>
	</div>
</div>
