<?php
/**
 * HTML template for taxonomy term fields.
 * Displays the exact same tabbed design as the post editor metabox.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

wp_nonce_field( 'kinda_seo_save_seo_data', 'kinda_seo_nonce' );
?>
<tr class="form-field">
	<td colspan="2" style="padding: 0;">

		<div class="kinda-seo-metabox-wrapper" style="margin-top: 20px; border: 1px solid #dcdcde; border-radius: 4px; box-shadow: 0 1px 1px rgba(0, 0, 0, 0.04); background: #fff; max-width: 100%;">
			<!-- Header / Title -->
			<div style="padding: 15px 20px 0 20px;">
				<h3 style="margin: 0 0 5px 0; font-size: 1.3em;"><?php esc_html_e( 'Kinda SEO - SEO Settings', 'kinda-seo-manager' ); ?></h3>
				<p style="margin: 0; font-weight: normal; color: #646970; font-size: 12px;"><?php esc_html_e( 'Configure search snippet overrides, schema markup, and indexing settings.', 'kinda-seo-manager' ); ?></p>
			</div>

			<!-- Tab Navigation -->
			<ul class="kinda-seo-metabox-tabs" style="margin-top: 15px;">
				<li class="active"><a href="#kinda-tax-tab-general"><span class="dashicons dashicons-search"></span> <?php esc_html_e( 'General', 'kinda-seo-manager' ); ?></a></li>
				<li><a href="#kinda-tax-tab-social"><span class="dashicons dashicons-share"></span> <?php esc_html_e( 'Social', 'kinda-seo-manager' ); ?></a></li>
				<li><a href="#kinda-tax-tab-schema"><span class="dashicons dashicons-networking"></span> <?php esc_html_e( 'Schema', 'kinda-seo-manager' ); ?></a></li>
				<li><a href="#kinda-tax-tab-advanced"><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Advanced', 'kinda-seo-manager' ); ?></a></li>
			</ul>

			<!-- Tab Contents -->
			<div class="kinda-seo-metabox-tab-content">
				
				<!-- General Tab -->
				<div id="kinda-tax-tab-general" class="kinda-seo-tab-pane active">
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
						<label for="kinda_seo_tax_title"><?php esc_html_e( 'SEO Title Override', 'kinda-seo-manager' ); ?></label>
						<input type="text" id="kinda_seo_tax_title" name="kinda_seo_seo_title" value="<?php echo esc_attr( $seo_title ); ?>" class="large-text kinda-seo-meta-input" placeholder="<?php esc_attr_e( 'Custom title overrides...', 'kinda-seo-manager' ); ?>" />
						<div class="kinda-seo-progress-container">
							<div id="kinda-seo-title-progress" class="kinda-seo-progress-bar"></div>
						</div>
						<p class="description"><?php esc_html_e( 'Customize the page title displayed in search engines.', 'kinda-seo-manager' ); ?></p>
					</div>

					<!-- Description field -->
					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_desc"><?php esc_html_e( 'Meta Description Override', 'kinda-seo-manager' ); ?></label>
						<textarea id="kinda_seo_tax_desc" name="kinda_seo_seo_desc" rows="3" class="large-text kinda-seo-meta-input" placeholder="<?php esc_attr_e( 'Custom description overrides...', 'kinda-seo-manager' ); ?>"><?php echo esc_textarea( $seo_desc ); ?></textarea>
						<div class="kinda-seo-progress-container">
							<div id="kinda-seo-desc-progress" class="kinda-seo-progress-bar"></div>
						</div>
						<p class="description"><?php esc_html_e( 'Customize the summary snippet displayed in search engines.', 'kinda-seo-manager' ); ?></p>
					</div>

					<!-- Keywords field -->
					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_keywords"><?php esc_html_e( 'Focus Keywords / Keyphrase', 'kinda-seo-manager' ); ?></label>
						<input type="text" id="kinda_seo_tax_keywords" name="kinda_seo_seo_keywords" value="<?php echo esc_attr( $seo_keywords ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'e.g. category seo, news category', 'kinda-seo-manager' ); ?>" />
						<p class="description"><?php esc_html_e( 'Separate multiple keywords with commas.', 'kinda-seo-manager' ); ?></p>
					</div>
				</div>

				<!-- Social Tab -->
				<div id="kinda-tax-tab-social" class="kinda-seo-tab-pane">
					<!-- Facebook Settings -->
					<div class="kinda-seo-social-section-header">
						<span class="dashicons dashicons-facebook"></span> <?php esc_html_e( 'Facebook Share Settings (Open Graph)', 'kinda-seo-manager' ); ?>
					</div>
					
					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_og_title"><?php esc_html_e( 'Facebook Title', 'kinda-seo-manager' ); ?></label>
						<input type="text" id="kinda_seo_tax_og_title" name="kinda_seo_og_title" value="<?php echo esc_attr( $og_title ); ?>" class="large-text" />
					</div>

					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_og_desc"><?php esc_html_e( 'Facebook Description', 'kinda-seo-manager' ); ?></label>
						<textarea id="kinda_seo_tax_og_desc" name="kinda_seo_og_desc" rows="2" class="large-text"><?php echo esc_textarea( $og_desc ); ?></textarea>
					</div>

					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_og_image"><?php esc_html_e( 'Facebook Share Image', 'kinda-seo-manager' ); ?></label>
						<div class="kinda-seo-image-upload-wrapper">
							<input type="text" id="kinda_seo_tax_og_image" name="kinda_seo_og_image" value="<?php echo esc_url( $og_image ); ?>" class="regular-text kinda-seo-image-url-input" />
							<button type="button" class="ks-btn ks-btn--secondary ks-btn--sm kinda-seo-upload-btn"><?php esc_html_e( 'Select Image', 'kinda-seo-manager' ); ?></button>
						</div>
					</div>

					<!-- Twitter Settings -->
					<div class="kinda-seo-social-section-header margin-top-large">
						<span class="dashicons dashicons-twitter"></span> <?php esc_html_e( 'Twitter Share Settings (Twitter Cards)', 'kinda-seo-manager' ); ?>
					</div>

					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_twitter_title"><?php esc_html_e( 'Twitter Title', 'kinda-seo-manager' ); ?></label>
						<input type="text" id="kinda_seo_tax_twitter_title" name="kinda_seo_twitter_title" value="<?php echo esc_attr( $twitter_title ); ?>" class="large-text" />
					</div>

					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_twitter_desc"><?php esc_html_e( 'Twitter Description', 'kinda-seo-manager' ); ?></label>
						<textarea id="kinda_seo_tax_twitter_desc" name="kinda_seo_twitter_desc" rows="2" class="large-text"><?php echo esc_textarea( $twitter_desc ); ?></textarea>
					</div>

					<div class="kinda-seo-field-group">
						<label for="kinda_seo_tax_twitter_image"><?php esc_html_e( 'Twitter Share Image', 'kinda-seo-manager' ); ?></label>
						<div class="kinda-seo-image-upload-wrapper">
							<input type="text" id="kinda_seo_tax_twitter_image" name="kinda_seo_twitter_image" value="<?php echo esc_url( $twitter_image ); ?>" class="regular-text kinda-seo-image-url-input" />
							<button type="button" class="ks-btn ks-btn--secondary ks-btn--sm kinda-seo-upload-btn"><?php esc_html_e( 'Select Image', 'kinda-seo-manager' ); ?></button>
						</div>
					</div>
				</div>

				<!-- Schema Tab -->
				<div id="kinda-tax-tab-schema" class="kinda-seo-tab-pane">
					<h4><?php esc_html_e( 'JSON-LD Schema Markup', 'kinda-seo-manager' ); ?></h4>
					<p class="description"><?php esc_html_e( 'Add custom structured data to describe this taxonomy archive. Paste raw JSON-LD markup here without the outer script tags.', 'kinda-seo-manager' ); ?></p>
					
					<div class="kinda-seo-field-group">
						<textarea id="kinda_seo_tax_schema" name="kinda_seo_seo_schema" rows="10" class="large-text code" style="font-family: monospace;" placeholder="<?php esc_attr_e( 'Paste JSON-LD structured data here...', 'kinda-seo-manager' ); ?>"><?php echo esc_textarea( $seo_schema ); ?></textarea>
					</div>
				</div>

				<!-- Advanced Tab -->
				<div id="kinda-tax-tab-advanced" class="kinda-seo-tab-pane">
					<h4><?php esc_html_e( 'Search Engine Visibility', 'kinda-seo-manager' ); ?></h4>
					
					<div class="kinda-seo-checkbox-group">
						<label>
							<input type="checkbox" name="kinda_seo_robots_noindex" value="1" <?php checked( $robots_noindex, 1 ); ?> />
							<strong><?php esc_html_e( 'Hide this taxonomy archive page in search results (noindex)', 'kinda-seo-manager' ); ?></strong>
						</label>
					</div>

					<div class="kinda-seo-checkbox-group">
						<label>
							<input type="checkbox" name="kinda_seo_robots_nofollow" value="1" <?php checked( $robots_nofollow, 1 ); ?> />
							<strong><?php esc_html_e( 'Do not follow links on this taxonomy archive page (nofollow)', 'kinda-seo-manager' ); ?></strong>
						</label>
					</div>
				</div>
			</div>
		</div>

	</td>
</tr>
