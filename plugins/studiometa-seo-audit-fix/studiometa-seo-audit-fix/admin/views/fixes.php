<?php
/**
 * Fix queue.
 *
 * Where this product differs from every competitor: a list of proposed
 * rewrites with a word-level diff and an apply button, not a checklist.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'The service writes the suggested changes that wait here for your approval. Changes you already applied are listed on the Dashboard, where Undo works without a connection.', 'studiometa-seo-audit-fix' ) );
	return;
}

// TranslatePress translates the text of one post rather than keeping a post per
// language, so a fix written for /fr/ would be saved into the original post.
// Say why those pages get no suggestions instead of leaving it a mystery.
$smseo_translated = 'translatepress' === SMSEO_I18n::detect_plugin() && count( SMSEO_I18n::site_locales() ) > 1;
?>
<?php if ( $smseo_translated ) : ?>
	<div class="smseo-inline-note">
		<?php
		esc_html_e(
			'Suggestions are written for pages in your main language. Translated pages are not listed here: TranslatePress keeps their text as translations of the original page, so fix those in TranslatePress.',
			'studiometa-seo-audit-fix'
		);
		?>
	</div>
<?php endif; ?>

<div id="smseo-fix-queue" class="smseo-island">
	<div class="smseo-island-fallback">
		<div class="smseo-skeleton-rows" aria-hidden="true"><span></span><span></span><span></span></div>
	</div>
</div>
