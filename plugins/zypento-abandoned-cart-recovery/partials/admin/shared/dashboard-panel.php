<?php
/**
 * Dashboard panel — the empty shell + welcome card + widget slot.
 *
 * SHARED — sync to every Zypento plugin.
 * Every plugin (Tier 1 + Tier 2) ships a byte-identical copy at
 * `partials/admin/shared/dashboard-panel.php`. The plugin that wins
 * the `$GLOBALS['zypento_owned_panels_rendered']` race actually
 * `include`s this file; the rest no-op. Whichever copy is included,
 * it must render the same chrome — see
 * architecture/plugin-shell.md "Shared-assets drift contract".
 *
 * Local variables in scope (the calling render method sets these
 * before including):
 *   $hello_greeting  string  "Hi, NAME 👋" with the plugin's text domain
 *   $hello_subline   string  Welcome subline with the plugin's text domain
 *
 * The `do_action( 'zypento_admin_dashboard' )` is the widget slot —
 * every Zypento plugin can hook in to contribute a section, ordered
 * by hook priority (lower = renders first). Cart-recovery's
 * `render_dashboard_kpis` callback contributes the empty-state +
 * stats grid at default priority 10. Future plugins push their own
 * widgets (e.g. "5 wishlists this week", "12 quick views today").
 *
 * @package zypento
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<section class="zypento-panel" data-panel=".zypento-dashboard">

	<div class="zypento-hello">
		<h2><?php echo esc_html( $hello_greeting ); ?></h2>
		<p><?php echo esc_html( $hello_subline ); ?></p>
	</div>

	<?php
	// Widget slot — every plugin can contribute a section here via
	// `add_action( 'zypento_admin_dashboard', $cb, $priority )`.
	// Priority controls render order (lower = higher in the panel).
	// When no plugin hooks in, the panel renders just the welcome
	// card and ends there — that's the intended standalone Tier 2
	// experience.
	do_action( 'zypento_admin_dashboard' );
	?>

</section>
