<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer.
/**
 * Language Builder Page View.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.18
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$page_title = isset( $page_title )
    ? (string) $page_title
    : __( 'Language Builder', 'social-post-customizer-for-jetpack-social' );
?>
<div class="wrap jspc-tools-page">
    <header class="jspc-page-header">
        <h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
    </header>
    <div class="jspc-tools-grid">
        <div class="jspc-tools-main">
            <?php $this->includeView( 'language-builder', get_defined_vars() ); ?>
        </div>
    </div>
</div>
