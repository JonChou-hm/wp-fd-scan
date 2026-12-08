<?php
/**
 * Search title and description per TranslatePress language, for any page.
 *
 * Listed from this site's own pages, stored on this site and printed by it, so
 * it works whether or not the site is connected to the service. Included from
 * multilingual.php.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$trp      = (array) get_option( 'trp_settings', array() );
$trp_main = (string) ( $trp['default-language'] ?? '' );
$trp_more = array_values( array_diff( (array) ( $trp['translation-languages'] ?? array() ), array( $trp_main ) ) );
if ( ! $trp_more ) {
	return;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search and page number.
$search = isset( $_GET['smseo_s'] ) ? sanitize_text_field( wp_unslash( $_GET['smseo_s'] ) ) : '';
$paged  = isset( $_GET['smseo_paged'] ) ? max( 1, absint( $_GET['smseo_paged'] ) ) : 1;
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$found = new WP_Query(
	array(
		'post_type'      => SMSEO_Content_Source::auditable_post_types(),
		'post_status'    => 'publish',
		'posts_per_page' => 10,
		'paged'          => $paged,
		's'              => $search,
		'orderby'        => 'modified',
		'order'          => 'DESC',
	)
);
$base  = add_query_arg(
	array(
		'page' => SMSEO_Admin::MENU_SLUG,
		'tab'  => 'multilingual',
	),
	admin_url( 'admin.php' )
);
?>
<section class="smseo-card smseo-mt" id="smseo-language-fields">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Search title and description in your other languages', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>
	<p class="smseo-muted">
		<?php esc_html_e( 'What search results show for a translated page. Leave a field empty to keep what TranslatePress and your SEO plugin show.', 'studiometa-seo-audit-fix' ); ?>
	</p>
	<?php if ( ! in_array( SMSEO_Content_Source::detect_seo_plugin(), array( 'yoast', 'rankmath' ), true ) ) : ?>
		<p class="smseo-inline-note"><?php esc_html_e( 'These are shown through Yoast SEO or Rank Math. Neither is active on this site, so what you save here is kept but not shown yet.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php endif; ?>

	<form class="smseo-language-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( SMSEO_Admin::MENU_SLUG ); ?>" />
		<input type="hidden" name="tab" value="multilingual" />
		<label class="screen-reader-text" for="smseo-language-search"><?php esc_html_e( 'Search pages', 'studiometa-seo-audit-fix' ); ?></label>
		<input type="search" id="smseo-language-search" class="smseo-input" name="smseo_s" value="<?php echo esc_attr( $search ); ?>" />
		<button type="submit" class="smseo-btn smseo-btn-sm"><?php esc_html_e( 'Search pages', 'studiometa-seo-audit-fix' ); ?></button>
	</form>

	<?php if ( ! $found->posts ) : ?>
		<p class="smseo-muted"><?php esc_html_e( 'No published page matches.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php else : ?>
		<ul class="smseo-language-list">
			<?php foreach ( $found->posts as $item ) : ?>
				<li>
					<a href="<?php echo esc_url( (string) get_permalink( $item ) ); ?>" target="_blank" rel="noopener" dir="auto"><?php echo esc_html( '' !== trim( $item->post_title ) ? $item->post_title : __( '(no title)', 'studiometa-seo-audit-fix' ) ); ?></a>
					<?php if ( current_user_can( 'edit_post', $item->ID ) ) : ?>
						<?php foreach ( $trp_more as $code ) : ?>
							<details class="smseo-details">
								<summary>
									<code dir="ltr"><?php echo esc_html( $code ); ?></code>
									<?php if ( ! empty( SMSEO_I18n::overrides( $item->ID )[ $code ] ) ) : ?>
										<span class="smseo-tag"><?php esc_html_e( 'Saved', 'studiometa-seo-audit-fix' ); ?></span>
									<?php endif; ?>
								</summary>
								<?php smseo_override_form( $item->ID, $code ); ?>
							</details>
						<?php endforeach; ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $found->max_num_pages > 1 ) : ?>
		<p class="smseo-card-foot">
			<?php if ( $paged > 1 ) : ?>
				<a class="smseo-btn smseo-btn-sm" href="<?php echo esc_url( add_query_arg( array( 'smseo_s' => rawurlencode( $search ), 'smseo_paged' => $paged - 1 ), $base ) ); ?>"><?php esc_html_e( 'Previous', 'studiometa-seo-audit-fix' ); ?></a>
			<?php endif; ?>
			<span class="smseo-muted smseo-small">
				<?php
				printf(
					/* translators: 1: this page of the list, 2: how many pages the list has */
					esc_html__( 'Page %1$s of %2$s', 'studiometa-seo-audit-fix' ),
					esc_html( number_format_i18n( $paged ) ),
					esc_html( number_format_i18n( (int) $found->max_num_pages ) )
				);
				?>
			</span>
			<?php if ( $paged < $found->max_num_pages ) : ?>
				<a class="smseo-btn smseo-btn-sm" href="<?php echo esc_url( add_query_arg( array( 'smseo_s' => rawurlencode( $search ), 'smseo_paged' => $paged + 1 ), $base ) ); ?>"><?php esc_html_e( 'Next', 'studiometa-seo-audit-fix' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</section>
