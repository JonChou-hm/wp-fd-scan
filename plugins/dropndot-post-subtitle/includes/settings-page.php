<?php
/**
 * Settings Page Template
 *
 * Admin page template for Dropndot Post Subtitle plugin.
 *
 * @package Dropndot_Post_Subtitle
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap dropposu-wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	
	<div class="dropposu-notice">
		<strong>✨ <?php esc_html_e( 'Gutenberg Editor Update', 'dropndot-post-subtitle' ); ?></strong>
		<p style="margin: 0; color: #646970;">
			<?php esc_html_e( 'The subtitle field appears in the right sidebar panel (below Featured Image) in Gutenberg editor. For Classic Editor, it appears right after the title field.', 'dropndot-post-subtitle' ); ?>
		</p>
	</div>
	
	<div class="dropposu-container">
		<div class="dropposu-main">
			<form method="post" action="">
				<?php wp_nonce_field( 'dropposu_settings', 'dropposu_settings_nonce' ); ?>
				
				<div class="dropposu-card">
					<h2><?php esc_html_e( 'Post Type Support', 'dropndot-post-subtitle' ); ?></h2>
					<p style="color: #646970; margin-bottom: 20px;">
						<?php esc_html_e( 'Select which post types should have subtitle support.', 'dropndot-post-subtitle' ); ?>
					</p>
					
					<table class="dropposu-table">
						<?php foreach ( $all_post_types as $dropposu_post_type_obj ) : ?>
							<tr>
								<th scope="row">
									<label for="dropposu_post_type_<?php echo esc_attr( $dropposu_post_type_obj->name ); ?>">
										<?php echo esc_html( $dropposu_post_type_obj->labels->name ); ?>
									</label>
								</th>
								<td>
									<label style="display: flex; align-items: center; gap: 10px;">
										<input 
											type="checkbox" 
											name="dropposu_post_types[]" 
											id="dropposu_post_type_<?php echo esc_attr( $dropposu_post_type_obj->name ); ?>" 
											value="<?php echo esc_attr( $dropposu_post_type_obj->name ); ?>"
											<?php checked( in_array( $dropposu_post_type_obj->name, $enabled_post_types, true ) ); ?>
											style="margin: 0;"
										/>
										<span style="color: #646970; font-size: 13px;">
											<?php echo esc_html( 'Enable subtitles for ' . $dropposu_post_type_obj->labels->name ); ?>
										</span>
									</label>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
				</div>
				
				<?php submit_button( __( 'Save Settings', 'dropndot-post-subtitle' ), 'primary large', 'dropposu_save_settings' ); ?>
			</form>
			
			<div class="dropposu-card">
				<h2><?php esc_html_e( 'How to Display Subtitles', 'dropndot-post-subtitle' ); ?></h2>

				<div class="dropposu-method">
					<h4>1. Simple PHP Function</h4>
					<p><?php esc_html_e( 'Add this code to your theme template files:', 'dropndot-post-subtitle' ); ?></p>
					<div class="dropposu-code-block">&lt;?php dropposu_subtitle(); ?&gt;</div>
				</div>
				
				<div class="dropposu-method">
					<h4>2. With HTML Wrapper</h4>
					<div class="dropposu-code-block">&lt;?php dropposu_subtitle(0, '&lt;h2 class="subtitle"&gt;', '&lt;/h2&gt;'); ?&gt;</div>
				</div>
				
				<div class="dropposu-method">
					<h4>3. Get Subtitle for Conditional Use</h4>
					<div class="dropposu-code-block">&lt;?php 
$subtitle = get_dropposu_subtitle();
if ($subtitle) {
	echo '&lt;div class="post-subtitle"&gt;' . $subtitle . '&lt;/div&gt;';
}
?&gt;</div>
				</div>
				
				<div class="dropposu-method">
					<h4>4. Shortcode in Content</h4>
					<p><?php esc_html_e( 'Use this shortcode in your post/page content or widgets:', 'dropndot-post-subtitle' ); ?></p>
					<div class="dropposu-code-block">[dropposu_subtitle]

With HTML wrapper:
[dropposu_subtitle before='&lt;h2&gt;' after='&lt;/h2&gt;']

For specific post:
[dropposu_subtitle post_id="123"]</div>
				</div>
				
				<div class="dropposu-method">
					<h4>5. WPGraphQL Query</h4>
					<p><?php esc_html_e( 'If you have WPGraphQL installed:', 'dropndot-post-subtitle' ); ?></p>
					<div class="dropposu-code-block">query {
	post(id: "/my-post/", idType: SLUG) {
	title
	subtitle
	slug
	}
}</div>
				</div>
				
				<div class="dropposu-method">
					<h4>6. REST API</h4>
					<p><?php esc_html_e( 'Access subtitle via WordPress REST API:', 'dropndot-post-subtitle' ); ?></p>
					<div class="dropposu-code-block"><?php echo esc_html( get_rest_url( null, 'wp/v2/posts/123' ) ); ?></div>
					<p style="margin-top: 10px; color: #646970; font-size: 13px;">
						<?php esc_html_e( 'The response includes a "dropposu_subtitle" field.', 'dropndot-post-subtitle' ); ?>
					</p>
				</div>
			</div>
			
			<div class="dropposu-card">
				<h2><?php esc_html_e( 'Function Reference', 'dropndot-post-subtitle' ); ?></h2>
				
				<div class="dropposu-method">
					<h4><code>dropposu_subtitle( $post_id, $before, $after )</code></h4>
					<p><?php esc_html_e( 'Display the subtitle.', 'dropndot-post-subtitle' ); ?></p>
					<ul style="margin-top: 10px; list-style: disc; margin-left: 20px;">
						<li><strong>$post_id</strong> (int) - <?php esc_html_e( 'Post ID. Default: current post', 'dropndot-post-subtitle' ); ?></li>
						<li><strong>$before</strong> (string) - <?php esc_html_e( 'HTML before subtitle', 'dropndot-post-subtitle' ); ?></li>
						<li><strong>$after</strong> (string) - <?php esc_html_e( 'HTML after subtitle', 'dropndot-post-subtitle' ); ?></li>
					</ul>
				</div>
				
				<div class="dropposu-method">
					<h4><code>get_dropposu_subtitle( $post_id, $before, $after )</code></h4>
					<p><?php esc_html_e( 'Get the subtitle (returns string, does not echo).', 'dropndot-post-subtitle' ); ?></p>
					<ul style="margin-top: 10px; list-style: disc; margin-left: 20px;">
						<li><strong>$post_id</strong> (int) - <?php esc_html_e( 'Post ID. Default: current post', 'dropndot-post-subtitle' ); ?></li>
						<li><strong>$before</strong> (string) - <?php esc_html_e( 'HTML before subtitle', 'dropndot-post-subtitle' ); ?></li>
						<li><strong>$after</strong> (string) - <?php esc_html_e( 'HTML after subtitle', 'dropndot-post-subtitle' ); ?></li>
					</ul>
				</div>
			</div>
		</div>
		
		<div class="dropposu-sidebar">
			<div class="dropposu-card">
				<h2>
					<?php esc_html_e( 'About Dropndot Post Subtitle', 'dropndot-post-subtitle' ); ?>
					<span class="dropposu-badge">v<?php echo esc_html( DROPPOSU_VERSION ); ?></span>
				</h2>
				<p style="line-height: 1.6; color: #646970;">
					<?php esc_html_e( 'Add subtitles to posts, pages, and custom post types.', 'dropndot-post-subtitle' ); ?>
				</p>
				
				<h3><?php esc_html_e( '✨ Key Features', 'dropndot-post-subtitle' ); ?></h3>
				<div class="dropposu-feature-list">
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'Posts, Pages & Custom Post Types', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'Gutenberg Sidebar Panel', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'Classic Editor Support', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'WPGraphQL Integration', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'REST API Support', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'Quick Edit & Admin Columns', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'Shortcode Support', 'dropndot-post-subtitle' ); ?></span>
					</div>
					<div class="dropposu-feature-item">
						<span class="dropposu-feature-icon">✓</span>
						<span><?php esc_html_e( 'Developer Friendly API', 'dropndot-post-subtitle' ); ?></span>
					</div>
				</div>
				
				<h3><?php esc_html_e( '📚 Quick Start', 'dropndot-post-subtitle' ); ?></h3>
				<ol style="line-height: 1.8; color: #646970; margin-left: 20px;">
					<li><?php esc_html_e( 'Enable subtitle support for your post types', 'dropndot-post-subtitle' ); ?></li>
					<li><?php esc_html_e( 'Edit any post - find subtitle in right sidebar', 'dropndot-post-subtitle' ); ?></li>
					<li><?php esc_html_e( 'Use <code>dropposu_subtitle()</code> in your theme', 'dropndot-post-subtitle' ); ?></li>
				</ol>
				
				<div style="padding: 15px; background: #f0f6fc; border-left: 4px solid #2271b1; margin-top: 20px; border-radius: 4px;">
					<strong style="color: #1d2327;"><?php esc_html_e( '💡 Pro Tip:', 'dropndot-post-subtitle' ); ?></strong>
					<p style="margin: 5px 0 0 0; color: #646970; font-size: 13px;">
						<?php esc_html_e( 'Use subtitles to improve SEO by adding descriptive subheadings.', 'dropndot-post-subtitle' ); ?>
					</p>
				</div>
			</div>
		</div>
	</div>
</div>