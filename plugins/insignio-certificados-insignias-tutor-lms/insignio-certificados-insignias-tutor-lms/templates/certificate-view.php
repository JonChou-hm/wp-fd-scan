<?php
/**
 * Página independiente del certificado.
 *
 * Variables: $data (completion, hash, template, values, settings), $fonts_url.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

$cinsig_completion = $data['completion'];
$cinsig_values     = $data['values'];
$cinsig_template   = $data['template'];
$cinsig_settings   = $data['settings'];
$cinsig_is_owner   = $cinsig_completion && get_current_user_id() === (int) $cinsig_completion->user_id;
$cinsig_brand      = CINSIG_Brand::get();
$cinsig_site_name  = $cinsig_brand['name'];
/* translators: %s: course title */
$cinsig_title      = $cinsig_completion ? sprintf( __( 'Certificate — %s', 'insignio-certificados-insignias-tutor-lms' ), $cinsig_values['course_title'] ) : __( 'Certificate not found', 'insignio-certificados-insignias-tutor-lms' );
$cinsig_icon       = get_site_icon_url( 64 );
$cinsig_li_add     = ( $cinsig_is_owner && $cinsig_template && CINSIG_LinkedIn::enabled() ) ? CINSIG_LinkedIn::add_url( $cinsig_completion, $cinsig_values ) : '';
$cinsig_cert_url   = $cinsig_completion ? CINSIG_Data::certificate_url( $cinsig_completion->hash ) : '';
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $cinsig_title . ' | ' . $cinsig_site_name ); ?></title>
	<?php wp_site_icon(); ?>
	<?php if ( $cinsig_completion ) : ?>
		<meta property="og:type" content="website">
		<meta property="og:site_name" content="<?php echo esc_attr( $cinsig_site_name ); ?>">
		<meta property="og:title" content="<?php
		/* translators: %s: course title */
		echo esc_attr( sprintf( __( 'Certificate: %s', 'insignio-certificados-insignias-tutor-lms' ), $cinsig_values['course_title'] ) );
		?>">
		<meta property="og:description" content="<?php
		/* translators: 1: student name, 2: course title, 3: site name, 4: completion date, 5: certificate ID */
		echo esc_attr( sprintf( __( '%1$s completed “%2$s” at %3$s on %4$s. ID %5$s.', 'insignio-certificados-insignias-tutor-lms' ), $cinsig_values['student_name'], $cinsig_values['course_title'], $cinsig_site_name, $cinsig_values['completion_date'], $cinsig_values['certificate_id'] ) );
		?>">
		<meta property="og:url" content="<?php echo esc_url( $cinsig_cert_url ); ?>">
		<?php
		$cinsig_og_image = $cinsig_template && ! empty( $cinsig_template['bg'] ) ? $cinsig_template['bg'] : $cinsig_brand['logo_url'];
		if ( $cinsig_og_image ) :
			?>
			<meta property="og:image" content="<?php echo esc_url( $cinsig_og_image ); ?>">
		<?php endif; ?>
		<meta name="twitter:card" content="summary_large_image">
	<?php endif; ?>
	<?php wp_print_styles( $fonts_url ? array( 'cinsig-fonts', 'cinsig-view' ) : array( 'cinsig-view' ) ); ?>
</head>
<body class="cinsig-view">
	<header class="cinsig-topbar">
		<a class="cinsig-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php if ( $cinsig_brand['logo_url'] ) : ?>
				<img class="cinsig-brand-logo" src="<?php echo esc_url( $cinsig_brand['logo_url'] ); ?>" alt="<?php echo esc_attr( $cinsig_site_name ); ?>">
			<?php else : ?>
				<?php if ( $cinsig_icon ) : ?><img src="<?php echo esc_url( $cinsig_icon ); ?>" alt=""><?php endif; ?>
				<span><?php echo esc_html( $cinsig_site_name ); ?></span>
			<?php endif; ?>
		</a>
		<?php if ( $cinsig_completion && $cinsig_template ) : ?>
			<div class="cinsig-actions">
				<button type="button" class="cinsig-btn cinsig-btn--primary" id="cinsig-dl-pdf" disabled><?php esc_html_e( 'Download PDF', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
				<button type="button" class="cinsig-btn" id="cinsig-dl-img" disabled><?php esc_html_e( 'Download image', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
				<button type="button" class="cinsig-btn cinsig-btn--ghost" id="cinsig-print" disabled><?php esc_html_e( 'Print', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
				<?php if ( $cinsig_li_add ) : ?>
					<a class="cinsig-btn cinsig-btn--li" href="<?php echo esc_url( $cinsig_li_add ); ?>" target="_blank" rel="noopener"><?php echo CINSIG_LinkedIn::icon( 15 ); // phpcs:ignore ?><?php esc_html_e( 'Add to LinkedIn', 'insignio-certificados-insignias-tutor-lms' ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</header>

	<main class="cinsig-main">
		<?php if ( ! $cinsig_completion ) : ?>
			<section class="cinsig-notice">
				<h1><?php esc_html_e( 'Certificate not found', 'insignio-certificados-insignias-tutor-lms' ); ?></h1>
				<p>
				<?php
				printf(
					/* translators: %s: certificate ID */
					esc_html__( 'There is no certificate with the ID %s. Check that it is spelled correctly.', 'insignio-certificados-insignias-tutor-lms' ),
					'<code>' . esc_html( strtoupper( (string) ( $data['hash'] ?? '' ) ) ) . '</code>'
				);
				?>
				</p>
				<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to home', 'insignio-certificados-insignias-tutor-lms' ); ?></a></p>
			</section>
		<?php elseif ( ! $cinsig_template ) : ?>
			<section class="cinsig-notice">
				<h1><?php esc_html_e( 'Valid certificate', 'insignio-certificados-insignias-tutor-lms' ); ?></h1>
				<p>
				<?php
				printf(
					/* translators: 1: student name, 2: course title, 3: completion date */
					esc_html__( '%1$s completed the course %2$s on %3$s.', 'insignio-certificados-insignias-tutor-lms' ),
					'<strong>' . esc_html( $cinsig_values['student_name'] ) . '</strong>',
					'<strong>' . esc_html( $cinsig_values['course_title'] ) . '</strong>',
					esc_html( $cinsig_values['completion_date'] )
				);
				?>
				</p>
				<p><?php esc_html_e( 'The certificate design for this course is not yet available for download.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
			</section>
		<?php else : ?>
			<div class="cinsig-sheet" id="cinsig-sheet">
				<canvas id="cinsig-canvas" aria-label="<?php
				/* translators: 1: student name, 2: course title */
				echo esc_attr( sprintf( __( 'Certificate for %1$s — %2$s', 'insignio-certificados-insignias-tutor-lms' ), $cinsig_values['student_name'], $cinsig_values['course_title'] ) );
				?>"></canvas>
				<div class="cinsig-loading" id="cinsig-loading"><span></span><?php esc_html_e( 'Generating certificate…', 'insignio-certificados-insignias-tutor-lms' ); ?></div>
			</div>

			<?php if ( $cinsig_settings['show_verify_box'] ) : ?>
				<section class="cinsig-verify">
					<div class="cinsig-verify__badge">
						<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
					</div>
					<div class="cinsig-verify__body">
						<h2><?php esc_html_e( 'Valid certificate', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
						<dl>
							<div><dt><?php esc_html_e( 'Awarded to', 'insignio-certificados-insignias-tutor-lms' ); ?></dt><dd><?php echo esc_html( $cinsig_values['student_name'] ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Course', 'insignio-certificados-insignias-tutor-lms' ); ?></dt><dd><?php echo esc_html( $cinsig_values['course_title'] ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Date', 'insignio-certificados-insignias-tutor-lms' ); ?></dt><dd><?php echo esc_html( $cinsig_values['completion_date'] ); ?></dd></div>
							<div><dt><?php esc_html_e( 'ID', 'insignio-certificados-insignias-tutor-lms' ); ?></dt><dd><code><?php echo esc_html( $cinsig_values['certificate_id'] ); ?></code></dd></div>
						</dl>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( $cinsig_li_add ) : ?>
				<section class="cinsig-share">
					<div class="cinsig-share__icon"><?php echo CINSIG_LinkedIn::icon( 22 ); // phpcs:ignore ?></div>
					<div class="cinsig-share__body">
						<h2><?php esc_html_e( 'Show off your achievement on LinkedIn', 'insignio-certificados-insignias-tutor-lms' ); ?></h2>
						<p>
						<?php
						printf(
							/* translators: %s: name of the LinkedIn profile section ("Licenses & certifications") */
							esc_html__( 'Add it to the %s section of your profile: the course details, date, ID and verification link are filled in automatically. You can also post it so your network can see it.', 'insignio-certificados-insignias-tutor-lms' ),
							'<strong>' . esc_html__( 'Licenses & certifications', 'insignio-certificados-insignias-tutor-lms' ) . '</strong>'
						);
						?>
						</p>
						<div class="cinsig-share__actions">
							<a class="cinsig-btn cinsig-btn--li" href="<?php echo esc_url( $cinsig_li_add ); ?>" target="_blank" rel="noopener"><?php echo CINSIG_LinkedIn::icon( 15 ); // phpcs:ignore ?><?php esc_html_e( 'Add to my profile', 'insignio-certificados-insignias-tutor-lms' ); ?></a>
							<a class="cinsig-btn" href="<?php echo esc_url( CINSIG_LinkedIn::share_url( $cinsig_cert_url ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Share in a post', 'insignio-certificados-insignias-tutor-lms' ); ?></a>
						</div>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( $cinsig_is_owner && function_exists( 'tutor_utils' ) ) : ?>
				<p class="cinsig-back"><a href="<?php echo esc_url( tutor_utils()->tutor_dashboard_url( CINSIG_Frontend::DASHBOARD_SLUG ) ); ?>">← <?php esc_html_e( 'View all my certificates', 'insignio-certificados-insignias-tutor-lms' ); ?></a></p>
			<?php endif; ?>
		<?php endif; ?>
	</main>

	<?php if ( $cinsig_completion && $cinsig_template ) : ?>
		<?php wp_print_scripts( array( 'cinsig-view' ) ); ?>
	<?php endif; ?>
</body>
</html>
