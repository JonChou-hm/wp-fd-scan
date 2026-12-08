<?php
/**
 * Zypento plugin admin — the SHELL partial.
 *
 * SHARED — sync to every Zypento plugin.
 * Every plugin ships a byte-identical copy at
 * `partials/admin/zypento.php`. Whichever plugin wins the
 * `add_menu_page('zypento', ...)` race renders its own copy; if any
 * plugin's copy drifts, behavior becomes load-order dependent. Edit
 * this file → paste the same change into every other plugin's copy.
 * Adding an icon key (e.g. 'heart', 'flame') means adding the SVG
 * case to every copy. See architecture/plugin-shell.md
 * "Shared-assets drift contract".
 *
 * Owned by the first-loaded Zypento plugin (the one that wins the
 * `add_menu_page('zypento', ...)` registration race). This file
 * draws the three-column chrome that every Zypento plugin shares,
 * and exposes the extension points that other plugins use to
 * contribute nav entries, content panels, and right-rail cards.
 *
 * Vars in scope (set by Core\Admin::admin_page_display):
 *   $zypento_nav  array  Grouped navigation structure. See
 *                        Core\Admin::default_nav() for the
 *                        contract. Already filtered by
 *                        `zypento_admin_nav`.
 *
 * Extension points for other Zypento plugins:
 *   - filter `zypento_admin_nav`        — add a group + items.
 *   - action `zypento_admin_page_content` — echo your panel(s).
 *                                        Wrap each in
 *                                        <section class="zypento-panel"
 *                                                 data-panel="<target>">
 *                                        where <target> matches the
 *                                        `target` your nav entry
 *                                        registered.
 *   - action `zypento_admin_page_rail`   — echo right-rail cards.
 *                                        Use <div class="zypento-rail-card"
 *                                                 data-rail-scope="*"
 *                                                  or ".zypento-..."
 *                                        >. Omitted/'*' = global.
 *   - filter `zypento_admin_variables`   — inject JS vars.
 *
 * @package zypento-abandoned-cart-recovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( $zypento_nav ) || ! is_array( $zypento_nav ) ) {
	$zypento_nav = array();
}
?>

<div class="zypento-layout">

	<!-- =============== Left rail =============== -->
	<aside class="zypento-rail-left">

		<div class="zypento-rail-brand">
			<div class="zypento-brand-mark">Z</div>
			<span class="zypento-brand-name">Zypento</span>
		</div>

		<?php foreach ( $zypento_nav as $group_key => $group ) :
			if ( ! is_array( $group ) || empty( $group['items'] ) || ! is_array( $group['items'] ) ) {
				continue;
			}
			$group_title = isset( $group['title'] ) ? (string) $group['title'] : '';
		?>
			<div class="zypento-nav-group" data-nav-group="<?php echo esc_attr( $group_key ); ?>">

				<?php if ( '' !== $group_title ) : ?>
					<div class="zypento-nav-label"><?php echo esc_html( $group_title ); ?></div>
				<?php endif; ?>

				<?php foreach ( $group['items'] as $item_key => $item ) :
					$item_title  = isset( $item['title'] )  ? (string) $item['title']  : '';
					$item_target = isset( $item['target'] ) ? (string) $item['target'] : '';
					$item_icon   = isset( $item['icon'] )   ? (string) $item['icon']   : '';
					$item_tag    = isset( $item['tag'] )    ? (string) $item['tag']    : ''; // 'pro' | 'new' | ''
					if ( '' === $item_target ) { continue; }
				?>
					<a class="zypento-nav-item"
					   data-nav-target="<?php echo esc_attr( $item_target ); ?>"
					   role="button" tabindex="0">

						<?php
						// Inline icons — small set, swapped by key. New
						// icons can be added by this case or by a plugin
						// filter on `zypento_admin_nav_icon` in future.
						switch ( $item_icon ) {
							case 'grid': ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
							<?php break;
							case 'settings': ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
							<?php break;
							case 'bell': ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
							<?php break;
							case 'cart': ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
							<?php break;
							case 'heart': ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
							<?php break;
							case 'eye': ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
							<?php break;
							default: ?>
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/></svg>
							<?php
						}
						?>
						<span><?php echo esc_html( $item_title ); ?></span>

						<?php if ( 'pro' === $item_tag ) : ?>
							<span class="zypento-nav-tag is-pro">PRO</span>
						<?php elseif ( 'new' === $item_tag ) : ?>
							<span class="zypento-nav-tag is-new">NEW</span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>

			</div>
		<?php endforeach; ?>

	</aside>

	<!-- =============== Middle shell =============== -->
	<main class="zypento-col-main">
		<div class="zypento-shell">

			<?php
			// Shell-owned panels (Dashboard, Connection,
			// Notifications) are rendered by Core\Admin via this
			// action, hooked at priority 0 so they appear first.
			// Other plugins hook at the default 10 priority.
			do_action( 'zypento_admin_page_content' );
			?>

		</div>
	</main>

	<!-- =============== Right rail =============== -->
	<aside class="zypento-rail-right">

		<?php
		// ===== Plugin contribution slot =====
		// Plugins emit additional cards here. Each card should be
		// wrapped in <div class="zypento-rail-card" data-rail-scope="...">
		// where data-rail-scope is either '*' (or omitted) for
		// always-visible, or a panel target selector (e.g.
		// '.zypento-privacy-capture') so the card only shows when
		// that panel is active.
		do_action( 'zypento_admin_page_rail' );
		?>

		<!-- Shell-rendered Need help card (always visible, bottom) -->
		<div class="zypento-rail-card is-help" data-rail-scope="*">
			<h3><?php esc_html_e( 'Need help?', 'zypento-abandoned-cart-recovery' ); ?></h3>
			<p><?php esc_html_e( 'Open a ticket and our team will reply in under 24 hours.', 'zypento-abandoned-cart-recovery' ); ?></p>
			<a href="https://zypento.com/support" target="_blank" rel="noopener"><?php esc_html_e( 'Contact support', 'zypento-abandoned-cart-recovery' ); ?></a>
		</div>

	</aside>

</div>
