<?php
/**
 * Links tab, with three sub-tabs that switch without a reload:
 *  - Links in posts: the free "Key page link" (one phrase to one page of this site).
 *  - WooCommerce and Link settings.
 * The Pro add-on fills the sub-tabs through the wgbp_pro_links_*_ui actions; without it they
 * show what Pro adds. The free plugin itself contains no Pro code.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wgbp_ml_on       = 'yes' === ( $wgbp_options['main_link_enabled'] ?? 'no' );
$wgbp_ml_phrase   = $wgbp_options['main_link_phrase'] ?? '';
$wgbp_ml_url      = $wgbp_options['main_link_url'] ?? '';
$wgbp_ml_fallback = $wgbp_options['main_link_fallback'] ?? 'skip';
$wgbp_site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
$wgbp_has_woo     = class_exists( 'WooCommerce' );

$wgbp_pro_posts    = $wgbp_is_pro && has_action( 'wgbp_pro_links_posts_ui' );
$wgbp_pro_woo      = $wgbp_is_pro && has_action( 'wgbp_pro_links_woo_ui' );
$wgbp_pro_settings = $wgbp_is_pro && has_action( 'wgbp_pro_links_settings_ui' );

$wgbp_subtabs = array(
	'posts'    => array( __( 'Links in posts', 'webgears-ai-blog-publisher' ), true ),
	'woo'      => array( __( 'WooCommerce', 'webgears-ai-blog-publisher' ), $wgbp_pro_woo ),
	'settings' => array( __( 'Link settings', 'webgears-ai-blog-publisher' ), $wgbp_pro_settings ),
);
?>

<div class="wgbp-intro">
	<span class="dashicons dashicons-admin-links wgbp-intro-icon" aria-hidden="true"></span>
	<div class="wgbp-grow">
		<h2><?php echo esc_html__( 'Links in your posts', 'webgears-ai-blog-publisher' ); ?></h2>
		<p><?php echo esc_html__( 'Choose a word or phrase and a page. Wherever the phrase appears in a new post, it becomes a link to that page — no manual work.', 'webgears-ai-blog-publisher' ); ?></p>
		<ul class="wgbp-benefits">
			<li><span class="dashicons dashicons-search" aria-hidden="true"></span><?php echo esc_html__( 'Search engines find and rank your key pages faster.', 'webgears-ai-blog-publisher' ); ?></li>
			<li><span class="dashicons dashicons-clock" aria-hidden="true"></span><?php echo esc_html__( 'Readers stay longer and see more of your site.', 'webgears-ai-blog-publisher' ); ?></li>
			<li><span class="dashicons dashicons-cart" aria-hidden="true"></span><?php echo esc_html__( 'Every new post sends visitors to your shop or service.', 'webgears-ai-blog-publisher' ); ?></li>
		</ul>
	</div>
</div>

<div class="wgbp-subtabs" role="tablist">
	<?php foreach ( $wgbp_subtabs as $wgbp_key => $wgbp_sub ) : ?>
		<button type="button" role="tab" data-subtab="<?php echo esc_attr( $wgbp_key ); ?>"<?php echo 'posts' === $wgbp_key ? ' class="is-active" aria-selected="true"' : ' aria-selected="false"'; ?>>
			<?php echo esc_html( $wgbp_sub[0] ); ?>
			<?php if ( ! $wgbp_sub[1] ) : ?>
				<span class="wgbp-badge wgbp-badge-pro">PRO</span>
			<?php endif; ?>
		</button>
	<?php endforeach; ?>
</div>

<!-- ============================================================ LINKS IN POSTS -->
<div class="wgbp-subpanel is-active" id="wgbp-links-posts" role="tabpanel">
<?php if ( $wgbp_pro_posts ) : ?>

	<?php do_action( 'wgbp_pro_links_posts_ui' ); ?>

<?php else : ?>

	<form method="post" action="options.php" class="wgbp-tab-form">
		<?php settings_fields( 'wgbp_settings_group' ); ?>

		<div class="wgbp-card wgbp-hero">
			<div class="wgbp-card-h">
				<div class="wgbp-grow">
					<h2><?php echo esc_html__( 'Key page link', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-type wgbp-type-internal"><?php echo esc_html__( 'Internal link', 'webgears-ai-blog-publisher' ); ?></span></h2>
					<p><?php echo esc_html__( 'Pick the one page you want to grow — your shop, a service or your best article — and a phrase that leads to it. Every new post links to it, so the page collects links and visitors day after day.', 'webgears-ai-blog-publisher' ); ?></p>
				</div>
				<input type="hidden" name="wgbp_settings[main_link_enabled]" value="no">
				<label class="wgbp-switch"><input type="checkbox" name="wgbp_settings[main_link_enabled]" value="yes" <?php checked( $wgbp_ml_on ); ?>> <?php echo esc_html__( 'On', 'webgears-ai-blog-publisher' ); ?></label>
			</div>
			<div class="wgbp-card-b">
				<div class="wgbp-cols">
					<div class="wgbp-field">
						<label for="wgbp-ml-phrase"><?php echo esc_html__( 'Word or phrase', 'webgears-ai-blog-publisher' ); ?></label>
						<input type="text" id="wgbp-ml-phrase" name="wgbp_settings[main_link_phrase]" value="<?php echo esc_attr( $wgbp_ml_phrase ); ?>" class="regular-text" maxlength="100" placeholder="<?php echo esc_attr__( 'garden tools', 'webgears-ai-blog-publisher' ); ?>">
						<p class="description"><?php echo esc_html__( 'The first time it appears in the text, it becomes the link. Capital letters do not matter.', 'webgears-ai-blog-publisher' ); ?></p>
					</div>
					<div class="wgbp-field">
						<label for="wgbp-ml-url"><?php echo esc_html__( 'Page of your site', 'webgears-ai-blog-publisher' ); ?></label>
						<?php WGBP_Admin::render_page_picker( 'wgbp-ml-url', 'wgbp_settings[main_link_url]', $wgbp_ml_url ); ?>
						<p class="description" id="wgbp-ml-url-help">
							<?php
							/* translators: %s: this site's domain */
							echo esc_html( sprintf( __( 'An address on %s, or a path like /shop/.', 'webgears-ai-blog-publisher' ), $wgbp_site_host ) );
							?>
						</p>
					</div>
				</div>
				<div class="wgbp-field">
					<span class="wgbp-label"><?php echo esc_html__( 'If the post does not contain the phrase', 'webgears-ai-blog-publisher' ); ?></span>
					<div class="wgbp-choices">
						<label class="wgbp-choice"><input type="radio" name="wgbp_settings[main_link_fallback]" value="skip" <?php checked( 'end' !== $wgbp_ml_fallback ); ?>><b><?php echo esc_html__( 'No link', 'webgears-ai-blog-publisher' ); ?></b><span><?php echo esc_html__( 'Only natural links inside the text.', 'webgears-ai-blog-publisher' ); ?></span></label>
						<label class="wgbp-choice"><input type="radio" name="wgbp_settings[main_link_fallback]" value="end" <?php checked( 'end', $wgbp_ml_fallback ); ?>><b><?php echo esc_html__( 'Add it at the end', 'webgears-ai-blog-publisher' ); ?></b><span><?php echo esc_html__( 'A short line “Read more: …” at the end of the post.', 'webgears-ai-blog-publisher' ); ?></span></label>
					</div>
				</div>
			</div>
			<div class="wgbp-card-b">
				<span class="wgbp-label"><?php echo esc_html__( 'Example', 'webgears-ai-blog-publisher' ); ?></span>
				<div class="wgbp-preview">
					<?php
					printf(
						/* translators: %s: the linked phrase */
						esc_html__( 'Water early in the morning and choose the right %s for small spaces — it saves time every week.', 'webgears-ai-blog-publisher' ),
						'<span class="wgbp-fake-link" id="wgbp-ml-preview">' . esc_html( $wgbp_ml_phrase ? $wgbp_ml_phrase : __( 'garden tools', 'webgears-ai-blog-publisher' ) ) . '</span>'
					);
					?>
				</div>
			</div>
			<div class="wgbp-card-f">
				<?php submit_button( __( 'Save link', 'webgears-ai-blog-publisher' ), 'primary', 'submit', false ); ?>
			</div>
		</div>
	</form>

	<div class="wgbp-card wgbp-locked">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'More links', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
				<p><?php echo esc_html__( 'A list of phrases, each with its own link: internal links to your pages, or external links to partner and affiliate sites. Backup phrases are used when the main one is not in the text.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
		</div>
		<div class="wgbp-card-b" aria-hidden="true">
			<table class="widefat striped">
				<thead><tr><th><?php echo esc_html__( 'Phrase', 'webgears-ai-blog-publisher' ); ?></th><th><?php echo esc_html__( 'Backup phrases', 'webgears-ai-blog-publisher' ); ?></th><th><?php echo esc_html__( 'Link', 'webgears-ai-blog-publisher' ); ?></th></tr></thead>
				<tbody>
					<tr><td><b>garden tools</b></td><td>tools</td><td>/shop/garden-tools/ <span class="wgbp-type wgbp-type-internal"><?php echo esc_html__( 'Internal', 'webgears-ai-blog-publisher' ); ?></span></td></tr>
					<tr><td><b>drip irrigation</b></td><td>watering system, irrigation kit</td><td>/shop/irrigation/ <span class="wgbp-type wgbp-type-internal"><?php echo esc_html__( 'Internal', 'webgears-ai-blog-publisher' ); ?></span></td></tr>
					<tr><td><b>organic fertilizer</b></td><td>compost</td><td>partner-shop.com/compost <span class="wgbp-type wgbp-type-external"><?php echo esc_html__( 'External', 'webgears-ai-blog-publisher' ); ?></span> nofollow</td></tr>
				</tbody>
			</table>
		</div>
		<?php WGBP_Admin::render_lock_cta( __( 'Grow several pages at once and add partner or affiliate links. Your key page link becomes the first one in the list.', 'webgears-ai-blog-publisher' ) ); ?>
	</div>

<?php endif; ?>
</div>

<!-- ============================================================ WOOCOMMERCE -->
<div class="wgbp-subpanel" id="wgbp-links-woo" role="tabpanel">
<?php if ( $wgbp_pro_woo ) : ?>

	<?php do_action( 'wgbp_pro_links_woo_ui' ); ?>

<?php else : ?>

	<div class="wgbp-card wgbp-locked">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'WooCommerce links', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
				<p><?php echo esc_html__( 'Turn readers into buyers: product categories mentioned in a post become links to your shop.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
			<?php if ( ! $wgbp_has_woo ) : ?>
			<span class="description"><?php echo esc_html__( 'Needs WooCommerce', 'webgears-ai-blog-publisher' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="wgbp-card-b" aria-hidden="true">
			<input type="search" class="regular-text" placeholder="<?php echo esc_attr__( 'Search categories…', 'webgears-ai-blog-publisher' ); ?>" disabled>
			<table class="widefat striped" style="margin-top:10px;">
				<thead><tr><th style="width:30px;"></th><th><?php echo esc_html__( 'Category', 'webgears-ai-blog-publisher' ); ?></th><th><?php echo esc_html__( 'Phrase', 'webgears-ai-blog-publisher' ); ?></th><th><?php echo esc_html__( 'Backup phrases', 'webgears-ai-blog-publisher' ); ?></th></tr></thead>
				<tbody>
					<tr><td><input type="checkbox" checked disabled></td><td><b>Seeds</b></td><td>seeds</td><td>sowing</td></tr>
					<tr><td><input type="checkbox" checked disabled></td><td><b>Pots &amp; planters</b></td><td>pots</td><td>planter, container</td></tr>
					<tr><td><input type="checkbox" disabled></td><td><b>Garden tools</b></td><td>garden tools</td><td>—</td></tr>
				</tbody>
			</table>
		</div>
		<?php WGBP_Admin::render_lock_cta( __( 'Every post becomes a small shop window. Search helps when you have hundreds of categories.', 'webgears-ai-blog-publisher' ) ); ?>
	</div>

<?php endif; ?>
</div>

<!-- ============================================================ LINK SETTINGS -->
<div class="wgbp-subpanel" id="wgbp-links-settings" role="tabpanel">
<?php if ( $wgbp_pro_settings ) : ?>

	<?php do_action( 'wgbp_pro_links_settings_ui' ); ?>

<?php else : ?>

	<div class="wgbp-card wgbp-locked">
		<div class="wgbp-card-h">
			<div class="wgbp-grow">
				<h2><?php echo esc_html__( 'Link settings', 'webgears-ai-blog-publisher' ); ?> <span class="wgbp-badge wgbp-badge-pro">PRO</span></h2>
				<p><?php echo esc_html__( 'Fine control over how many links a post gets and where they go.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
		</div>
		<div class="wgbp-card-b" aria-hidden="true">
			<div class="wgbp-field">
				<span class="wgbp-label"><?php echo esc_html__( 'Links per post', 'webgears-ai-blog-publisher' ); ?></span>
				<input type="number" value="3" class="small-text" disabled>
				<p class="description"><?php echo esc_html__( 'Tip: 2–4 links read naturally. Too many links in one post can hurt SEO.', 'webgears-ai-blog-publisher' ); ?></p>
			</div>
			<div class="wgbp-field">
				<span class="wgbp-label"><?php echo esc_html__( 'Which links go first', 'webgears-ai-blog-publisher' ); ?></span>
				<select disabled><option><?php echo esc_html__( 'WooCommerce, then your other links', 'webgears-ai-blog-publisher' ); ?></option></select>
			</div>
			<div class="wgbp-field">
				<span class="wgbp-label"><?php echo esc_html__( 'Related posts', 'webgears-ai-blog-publisher' ); ?></span>
				<label><input type="checkbox" checked disabled> <?php echo esc_html__( 'Add a short “Related reading” list with your matching posts at the end', 'webgears-ai-blog-publisher' ); ?></label>
			</div>
		</div>
		<?php WGBP_Admin::render_lock_cta( __( 'Example: 3 links per post, WooCommerce first, plus 3 related posts at the end.', 'webgears-ai-blog-publisher' ) ); ?>
	</div>

<?php endif; ?>
</div>
