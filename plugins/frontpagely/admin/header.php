<?php
/**
 * Shared page header: Frontpagely mark, title, and the SeenRate / Settings switch.
 * Expects $frontpagely_current ('seenrate'|'settings') and $frontpagely_title.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var string $frontpagely_current */
/** @var string $frontpagely_title */

$frontpagely_tabs = array(
	'seenrate' => array( __( 'SeenRate', 'frontpagely' ), admin_url( 'admin.php?page=' . FRONTPAGELY_Settings::MENU_SLUG ) ),
	'settings' => array( __( 'Connect & settings', 'frontpagely' ), admin_url( 'admin.php?page=' . FRONTPAGELY_Settings::SETTINGS_SLUG ) ),
);
?>
<div class="fp-head">
	<svg class="fp-logo" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
		<rect x="2" y="2" width="60" height="60" rx="15" fill="#2F46DB"/>
		<rect x="18" y="17" width="28" height="7.667" rx="3.833" fill="#FFFFFF"/>
		<rect x="18" y="29.333" width="21.667" height="4.833" rx="2.417" fill="#FFFFFF" opacity="0.6"/>
		<rect x="18" y="37.667" width="15" height="4.833" rx="2.417" fill="#FFFFFF" opacity="0.6"/>
	</svg>
	<div>
		<h1 class="fp-title"><?php echo esc_html( $frontpagely_title ); ?></h1>
		<p class="fp-head-sub"><?php esc_html_e( 'Frontpagely for WordPress', 'frontpagely' ); ?></p>
	</div>
	<nav class="fp-nav" aria-label="<?php esc_attr_e( 'Frontpagely pages', 'frontpagely' ); ?>">
		<?php foreach ( $frontpagely_tabs as $frontpagely_id => $frontpagely_tab ) : ?>
			<a href="<?php echo esc_url( $frontpagely_tab[1] ); ?>"<?php echo $frontpagely_id === $frontpagely_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $frontpagely_tab[0] ); ?></a>
		<?php endforeach; ?>
	</nav>
</div>
<hr class="wp-header-end" />
<div id="fp-live" class="fp-sr-only" aria-live="polite"></div>
