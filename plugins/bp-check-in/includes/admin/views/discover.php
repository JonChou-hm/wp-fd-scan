<?php
/**
 * Discover partial: ecosystem cross-promotion (read-only display view).
 *
 * Rendered inside shell.php. Pure presentation — outbound product cards
 * pointing at other free Wbcom Designs tools. No forms, no settings, no
 * options, no AJAX.
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

$bpchk_ecosystem_img = BPCHK_PLUGIN_URL . 'assets/images/ecosystem/';

/*
 * Each product: brand mark (shipped in assets/images/ecosystem/), name,
 * a short admin-specific blurb (worded differently from readme.txt), and
 * the wbcomdesigns.com download URL.
 */
$bpchk_ecosystem = array(
	array(
		'name' => 'BuddyX',
		'logo' => 'buddyx.png',
		'icon' => 'admin-appearance',
		'desc' => __( 'A free, fast community theme for BuddyPress, BuddyBoss and PeepSo with a modern layout and dark mode.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/buddyx-theme/',
	),
	array(
		'name' => 'BuddyNext',
		'logo' => 'buddynext.svg',
		'desc' => __( 'Spin up a full social network on WordPress with activity feeds, member profiles, and private messaging.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/buddynext/',
	),
	array(
		'name' => 'Jetonomy',
		'logo' => 'jetonomy.svg',
		'desc' => __( 'Add forums, Q&A boards, and idea spaces that self-moderate through member trust levels.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/jetonomy/',
	),
	array(
		'name' => 'Mediaverse',
		'logo' => 'mediaverse.svg',
		'desc' => __( 'Turn your site into a photo and video community with AI-assisted content moderation built in.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/mediaverse/',
	),
	array(
		'name' => 'Eventonomy',
		'logo' => 'eventonomy.svg',
		'icon' => 'calendar-alt',
		'desc' => __( 'Run community events with RSVPs, calendars, and front-end submissions.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/eventonomy/',
	),
	array(
		'name' => 'WB Gamification',
		'logo' => 'wb-gamification.svg',
		'icon' => 'awards',
		'desc' => __( 'Reward members with points, badges, and leaderboards to keep engagement high.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/wordpress-gamification-plugin/',
	),
	array(
		'name' => 'Listora',
		'logo' => 'listora.svg',
		'desc' => __( 'Publish searchable directories across ten listing types, complete with map-based browsing.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/listora/',
	),
	array(
		'name' => 'WP Career Board',
		'logo' => 'wp-career-board.svg',
		'icon' => 'businessman',
		'desc' => __( 'Add a job board with front-end listings, applications, and employer profiles.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/wp-career-board/',
	),
	array(
		'name' => 'Learnomy',
		'logo' => 'learnomy.svg',
		'desc' => __( 'Run a free learning platform where members enroll in courses and track their own progress.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/learnomy/',
	),
	array(
		'name' => 'WP Sell Services',
		'logo' => 'wp-sell-services.svg',
		'icon' => 'cart',
		'desc' => __( 'A free service marketplace with vendor dashboards, an 11-status order flow, and Stripe or PayPal built in.', 'bp-check-in' ),
		'url'  => 'https://wbcomdesigns.com/downloads/wp-sell-services/',
	),
);
?>

<div class="bpchk-card">
	<div class="bpchk-card__head">
		<p class="bpchk-card__title"><?php printf( /* translators: %s: product or brand name. */ esc_html__( 'More Free Tools from %s', 'bp-check-in' ), esc_html( 'Wbcom Designs' ) ); ?></p>
		<p class="bpchk-card__desc"><?php printf( /* translators: %s: company name. */ esc_html__( 'Check-ins puts your members on the map. These free %s plugins round out the community around them: the theme and social network itself, discussions, media sharing, events, gamification, local directories, jobs, courses, and services.', 'bp-check-in' ), esc_html( 'Wbcom Designs' ) ); ?></p>
	</div>
	<div class="bpchk-card__body">
		<div class="bpchk-discover-grid">
			<?php foreach ( $bpchk_ecosystem as $bpchk_product ) : ?>
				<div class="bpchk-discover-card">
					<span class="bpchk-discover-card__logo" aria-hidden="true">
						<img src="<?php echo esc_url( $bpchk_ecosystem_img . $bpchk_product['logo'] ); ?>" alt="<?php echo esc_attr( $bpchk_product['name'] ); ?>" width="52" height="52" loading="lazy" />
					</span>
					<h3 class="bpchk-discover-card__title"><?php echo esc_html( $bpchk_product['name'] ); ?></h3>
					<p class="bpchk-discover-card__desc"><?php echo esc_html( $bpchk_product['desc'] ); ?></p>
					<a class="bpchk-btn bpchk-btn-secondary bpchk-discover-card__cta" href="<?php echo esc_url( $bpchk_product['url'] ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Get it free', 'bp-check-in' ); ?>
						<span class="dashicons dashicons-external" aria-hidden="true"></span>
						<span class="screen-reader-text">
							<?php
							/* translators: %s: product name. */
							echo esc_html( sprintf( __( '%s (opens in a new tab)', 'bp-check-in' ), $bpchk_product['name'] ) );
							?>
						</span>
					</a>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>
