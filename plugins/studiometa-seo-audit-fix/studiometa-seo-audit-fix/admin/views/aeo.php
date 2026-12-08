<?php
/**
 * AI visibility.
 *
 * The feature no WordPress SEO plugin has: asking ChatGPT, Perplexity and
 * Google AI the questions this customer cares about and recording whether they
 * were cited — or who was cited instead.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$llms_enabled = (bool) get_option( 'smseo_llms_txt_enabled', 0 );
$llms_owner   = $llms_enabled ? SMSEO_Schema::llms_txt_owner() : 'none';
$llms_other   = array(
	'yoast'    => 'Yoast SEO',
	'rankmath' => 'Rank Math',
	'other'    => __( 'another plugin or file', 'studiometa-seo-audit-fix' ),
);
?>
<?php if ( SMSEO_License::is_connected() ) : ?>
<div id="smseo-aeo-radar" class="smseo-island">
	<div class="smseo-island-fallback">
		<div class="smseo-skeleton-rows" aria-hidden="true"><span></span><span></span><span></span></div>
	</div>
</div>
<?php else : ?>
	<?php smseo_connect_notice( __( 'The service asks AI assistants your questions and records whether they mention your site.', 'studiometa-seo-audit-fix' ) ); ?>
<?php endif; ?>

<section class="smseo-card smseo-mt">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'llms.txt', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>
	<p class="smseo-muted">
		<?php
		/*
		 * Said plainly rather than sold. llms.txt is a proposal, not a
		 * standard, and no major answer engine has committed to reading it.
		 * Claiming otherwise would be the easy marketing line and the wrong
		 * one — and the honest version is more persuasive to the kind of
		 * customer who reads this screen.
		 */
		esc_html_e(
			'A plain-text file at /llms.txt listing the pages you consider authoritative. It is a proposal rather than an agreed standard, and no major answer engine has committed to reading it — it is offered because it costs nothing and cannot hurt. The useful part is the list itself: deciding which twenty pages matter is what drives everything else on this screen.',
			'studiometa-seo-audit-fix'
		);
		?>
	</p>
	<?php if ( ! SMSEO_License::is_connected() ) : ?>
		<p class="smseo-muted smseo-small"><?php esc_html_e( 'The service builds the list of pages from your audit, so the file appears after the site is connected.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php endif; ?>
	<p>
		<label class="smseo-toggle">
			<input type="checkbox" id="smseo-llms-toggle" <?php checked( $llms_enabled ); ?> />
			<span><?php esc_html_e( 'Publish /llms.txt', 'studiometa-seo-audit-fix' ); ?></span>
		</label>
	</p>
	<?php if ( $llms_enabled && isset( $llms_other[ $llms_owner ] ) ) : ?>
		<p class="smseo-inline-note" role="status"><span>
			<?php
			printf(
				/* translators: %s: the plugin that already serves llms.txt, e.g. Yoast SEO */
				esc_html__( 'Heads up: /llms.txt on this site is already served by %s, so the file this plugin saves is not the one visitors and AI crawlers see. To use this plugin\'s file instead, turn off llms.txt in that plugin (for Yoast: SEO, Settings, Site features), then reload this page. Otherwise leave it as it is; yours is not needed.', 'studiometa-seo-audit-fix' ),
				'<strong>' . esc_html( $llms_other[ $llms_owner ] ) . '</strong>'
			);
			?>
		</span></p>
		<p><a class="smseo-link" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener">
			<?php esc_html_e( 'See the file that is live now', 'studiometa-seo-audit-fix' ); ?>
		</a></p>
	<?php elseif ( $llms_enabled ) : ?>
		<p><a class="smseo-link" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener">
			<?php echo esc_html( home_url( '/llms.txt' ) ); ?>
		</a></p>
	<?php endif; ?>
</section>
