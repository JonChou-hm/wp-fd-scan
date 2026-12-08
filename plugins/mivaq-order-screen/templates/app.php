<?php
/**
 * Order screen app markup (used by both layouts).
 *
 * Variables provided by Mivaq_OS_Screen::maybe_render():
 *
 * @var string   $screen_title    Screen title.
 * @var string   $logo_url        Logo URL or empty.
 * @var string   $user_name       Logged-in user's display name.
 * @var string   $logout_url      Logout URL.
 * @var string[] $app_classes     Wrapper classes.
 * @var bool     $show_stats      Show today's summary.
 * @var bool     $show_fullscreen Show the full screen button.
 * @var bool     $show_credit     Show the Mivaq credit.
 * @var bool     $show_title_text Show the title next to (or instead of) the logo.
 * @var bool     $website_layout  Whether the site header and footer are shown.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;
?>
<div id="mos-app" class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $app_classes ) ) ); ?>">
	<div id="mos-start" class="mos-start">
		<div class="mos-start-box">
			<?php if ( $logo_url ) : ?>
				<img class="mos-start-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $screen_title ); ?>">
			<?php endif; ?>
			<?php if ( $show_title_text ) : ?>
				<h1><?php echo esc_html( $screen_title ); ?></h1>
			<?php endif; ?>
			<p id="mos-start-text"><?php esc_html_e( 'Tap the button to start. This turns on the order alarm for today.', 'mivaq-order-screen' ); ?></p>
			<button type="button" id="mos-start-btn" class="mos-btn mos-btn-primary mos-btn-xl"><?php esc_html_e( 'Start shift', 'mivaq-order-screen' ); ?></button>
			<ul class="mos-start-tips">
				<li><?php esc_html_e( 'Keep the volume up', 'mivaq-order-screen' ); ?></li>
				<li><?php esc_html_e( 'Keep the device plugged in and awake', 'mivaq-order-screen' ); ?></li>
				<li><?php esc_html_e( 'The alarm also rings in another tab', 'mivaq-order-screen' ); ?></li>
			</ul>
		</div>
	</div>

	<div class="mos-header">
		<div class="mos-brand">
			<?php if ( $logo_url ) : ?>
				<img class="mos-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="">
			<?php endif; ?>
			<?php if ( $show_title_text ) : ?>
				<span class="mos-title"><?php echo esc_html( $screen_title ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( $show_stats ) : ?>
			<div id="mos-stats" class="mos-stats" aria-live="polite"></div>
		<?php endif; ?>
		<div class="mos-tools">
			<span class="mos-live">
				<span id="mos-conn" class="mos-conn"></span>
				<span id="mos-clock" class="mos-clock"></span>
			</span>
			<button type="button" id="mos-test" class="mos-btn mos-btn-ghost" title="<?php esc_attr_e( 'Test alarm', 'mivaq-order-screen' ); ?>"><span aria-hidden="true">🔔</span> <span class="mos-hide-sm"><?php esc_html_e( 'Test alarm', 'mivaq-order-screen' ); ?></span></button>
			<?php if ( $show_fullscreen ) : ?>
				<button type="button" id="mos-fullscreen" class="mos-btn mos-btn-ghost" title="<?php esc_attr_e( 'Full screen', 'mivaq-order-screen' ); ?>"><span aria-hidden="true">⛶</span> <span class="mos-hide-sm"><?php esc_html_e( 'Full screen', 'mivaq-order-screen' ); ?></span></button>
			<?php endif; ?>
			<button type="button" id="mos-layout-toggle" class="mos-btn mos-btn-ghost" data-layout="<?php echo esc_attr( $website_layout ? 'standalone' : 'website' ); ?>" title="<?php echo esc_attr( $website_layout ? __( 'Hide site header and footer', 'mivaq-order-screen' ) : __( 'Show site header and footer', 'mivaq-order-screen' ) ); ?>"><span aria-hidden="true">▤</span> <span class="mos-hide-sm"><?php echo esc_html( $website_layout ? __( 'Header & footer: On', 'mivaq-order-screen' ) : __( 'Header & footer: Off', 'mivaq-order-screen' ) ); ?></span></button>
			<span class="mos-user mos-hide-sm"><?php echo esc_html( $user_name ); ?></span>
			<a class="mos-btn mos-btn-ghost" href="<?php echo esc_url( $logout_url ); ?>"><?php esc_html_e( 'Log out', 'mivaq-order-screen' ); ?></a>
		</div>
	</div>

	<div id="mos-banner" class="mos-banner" role="alert" hidden></div>

	<div class="mos-board">
		<section class="mos-col mos-col-new">
			<h2 class="mos-col-title"><span id="mos-title-new"><?php esc_html_e( 'New orders', 'mivaq-order-screen' ); ?></span> <span id="mos-count-new" class="mos-count">0</span></h2>
			<div id="mos-list-new" class="mos-list"></div>
		</section>
		<section class="mos-col mos-col-preparing">
			<h2 class="mos-col-title"><span><?php esc_html_e( 'Preparing', 'mivaq-order-screen' ); ?></span> <span id="mos-count-preparing" class="mos-count">0</span></h2>
			<div id="mos-list-preparing" class="mos-list"></div>
		</section>
	</div>

	<?php if ( $show_credit ) : ?>
		<div class="mos-credit">
			<?php
			printf(
				/* translators: %s: Mivaq website link. */
				esc_html__( 'Created by %s', 'mivaq-order-screen' ),
				'<a href="https://mivaq.com/" target="_blank" rel="noopener noreferrer">Mivaq</a>'
			);
			?>
		</div>
	<?php endif; ?>

	<div id="mos-toast" class="mos-toast" role="status" hidden></div>
	<noscript><p class="mos-noscript"><?php esc_html_e( 'Please enable JavaScript to use the order screen.', 'mivaq-order-screen' ); ?></p></noscript>
</div>
<div id="mos-print" class="mos-print" aria-hidden="true"></div>
