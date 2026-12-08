<?php
/**
 * Admin shell.
 *
 * Server-rendered: the sidebar, header and tab chrome are HTML by the time the
 * browser has it. Only the tab bodies that need real state mount a component.
 *
 * @var SMSEO_Plugin $plugin
 * @var array        $quota
 * @var array        $tabs
 * @var string       $tab
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$connected = SMSEO_License::is_connected();
$plan_key  = SMSEO_License::plan();
$is_rtl    = is_rtl();
?>
<div class="smseo-wrap<?php echo $is_rtl ? ' smseo-rtl' : ''; ?>">

	<aside class="smseo-sidebar" role="navigation" aria-label="<?php esc_attr_e( 'SEO Audit & Fix sections', 'studiometa-seo-audit-fix' ); ?>">
		<div class="smseo-brand">
			<img class="smseo-brand-mark" src="<?php echo esc_url( SMSEO_URL . 'assets/img/studiometa-mark.png' ); ?>" alt="" width="28" height="28" />
			<span class="smseo-brand-text">SEO Audit &amp; Fix<small><?php esc_html_e( 'by StudioMeta', 'studiometa-seo-audit-fix' ); ?></small></span>
		</div>

		<nav class="smseo-nav">
			<?php foreach ( $tabs as $slug => $meta ) : ?>
				<?php
				if ( ! empty( $meta['hidden'] ) ) {
					continue;
				}
				// Fixes and Links are reached from Tasks, so Tasks stays lit on them.
				$is_active = ( $slug === $tab ) || ( 'tasks' === $slug && ! empty( $tabs[ $tab ]['hidden'] ) );
				$url       = add_query_arg(
					array( 'page' => SMSEO_Admin::MENU_SLUG, 'tab' => $slug ),
					admin_url( 'admin.php' )
				);
				?>
				<a href="<?php echo esc_url( $url ); ?>"
					class="smseo-nav-item<?php echo $is_active ? ' is-active' : ''; ?>"
					<?php echo $is_active ? 'aria-current="page"' : ''; ?>>
					<?php echo smseo_icon( $meta['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
					<span><?php echo esc_html( $meta['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php $view = SMSEO_Admin::mode(); ?>
		<div class="smseo-mode" role="group" aria-label="<?php esc_attr_e( 'View', 'studiometa-seo-audit-fix' ); ?>"
			title="<?php esc_attr_e( 'Simple: only what to do next. Full: every screen.', 'studiometa-seo-audit-fix' ); ?>">
			<span class="smseo-mode-label"><?php esc_html_e( 'View', 'studiometa-seo-audit-fix' ); ?></span>
			<a class="smseo-mode-opt<?php echo 'simple' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( SMSEO_Admin::mode_url( 'simple', $tab ) ); ?>"<?php echo 'simple' === $view ? ' aria-current="true"' : ''; ?>>
				<?php esc_html_e( 'Simple', 'studiometa-seo-audit-fix' ); ?>
			</a>
			<a class="smseo-mode-opt<?php echo 'full' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( SMSEO_Admin::mode_url( 'full', $tab ) ); ?>"<?php echo 'full' === $view ? ' aria-current="true"' : ''; ?>>
				<?php esc_html_e( 'Full', 'studiometa-seo-audit-fix' ); ?>
			</a>
		</div>
		<?php if ( $connected ) : ?>
			<div class="smseo-plan-chip">
				<span class="smseo-plan-label"><?php echo esc_html( smseo_plan_label( $plan_key ) ); ?></span>
				<?php if ( 'seo_free' === $plan_key || in_array( $quota['error'] ?? '', array( 'expired', 'license_inactive' ), true ) ) : ?>
					<a class="smseo-plan-upgrade" href="<?php echo esc_url( SMSEO_Admin::upgrade_url() ); ?>">
						<?php esc_html_e( 'Upgrade', 'studiometa-seo-audit-fix' ); ?>
					</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</aside>

	<main class="smseo-main">
		<header class="smseo-header">
			<?php if ( ! empty( $tabs[ $tab ]['hidden'] ) && 'connect' !== $tab ) : ?>
				<?php // Fixes and Links are opened from Tasks; the way back is here. ?>
				<a class="smseo-back-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SMSEO_Admin::MENU_SLUG . '&tab=tasks' ) ); ?>">
					<?php echo is_rtl() ? '&rarr;' : '&larr;'; ?> <?php esc_html_e( 'Tasks', 'studiometa-seo-audit-fix' ); ?>
				</a>
			<?php endif; ?>
			<h1 class="smseo-title"><?php echo esc_html( $tabs[ $tab ]['label'] ); ?></h1>

			<?php if ( $connected ) : ?>
				<div class="smseo-header-actions">
					<?php
					/*
					 * The quota read is cache-only. An empty 'pending' payload
					 * means the cache is cold and warming; the chip renders as
					 * a skeleton rather than blocking the page on a request to
					 * our API.
					 */
					if ( ! empty( $quota['pending'] ) ) :
						?>
						<?php // admin.js asks for the numbers and fills this in; the warm-up request may never land on shared hosting. ?>
						<span class="smseo-usage smseo-skeleton" aria-hidden="true"
							data-smseo-usage="<?php /* translators: 1: pages audited so far this billing period, 2: the plan's page limit. */ echo esc_attr( __( '%1$d / %2$d pages this month', 'studiometa-seo-audit-fix' ) ); ?>"
							data-smseo-usage-title="<?php esc_attr_e( 'Pages audited this period', 'studiometa-seo-audit-fix' ); ?>"></span>
					<?php elseif ( ! empty( $quota['usage']['pages'] ) ) : ?>
						<?php
						$pages   = $quota['usage']['pages'];
						$used    = (int) $pages['used'];
						$limit   = max( 1, (int) $pages['limit'] );
						$percent = min( 100, (int) round( ( $used / $limit ) * 100 ) );
						?>
						<span class="smseo-usage" title="<?php esc_attr_e( 'Pages audited this period', 'studiometa-seo-audit-fix' ); ?>">
							<span class="smseo-usage-bar" aria-hidden="true">
								<span style="width:<?php echo (int) $percent; ?>%"></span>
							</span>
							<?php // dir="auto": on an RTL admin "23 / 150" rendered as "150 / 23". ?>
							<span class="smseo-usage-text" dir="auto">
								<?php
								/* translators: 1: pages audited so far this billing period, 2: the plan's page limit. */
								echo esc_html( sprintf( __( '%1$d / %2$d pages this month', 'studiometa-seo-audit-fix' ), $used, $limit ) );
								?>
							</span>
						</span>
					<?php endif; ?>

					<button type="button" class="smseo-btn smseo-btn-primary" id="smseo-run-audit">
						<?php esc_html_e( 'Run audit', 'studiometa-seo-audit-fix' ); ?>
					</button>
				</div>
			<?php endif; ?>
		</header>

		<div class="smseo-content">
			<?php
			$view = SMSEO_PATH . 'admin/views/' . $tab . '.php';
			if ( file_exists( $view ) ) {
				include $view;
			} else {
				include SMSEO_PATH . 'admin/views/dashboard.php';
			}
			?>
		</div>
	</main>
</div>
