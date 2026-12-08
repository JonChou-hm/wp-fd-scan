<?php
/**
 * Dashboard Welcome screen (included by dashboard.php).
 *
 * Shown instead of the regular dashboard while the site has no projects yet and the
 * current user can create one: one clear action (Create Your First Project) plus
 * optional guidance the user can ignore. Nothing is created or changed here.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$wppm_wc_add_project = admin_url( 'admin.php?page=wppm-projects&action=add' );
$wppm_wc_guide_url   = 'https://taskbuilder.net/docs/getting-started-with-taskbuilder/';

$wppm_wc_guidance = array(
	array(
		'icon'  => 'dashicons-portfolio',
		'title' => __( 'How to create a project', 'taskbuilder' ),
		'text'  => __( 'Click Create Your First Project, give it a name, and pick a category and dates if you need them. Everything else can be changed later.', 'taskbuilder' ),
	),
	array(
		'icon'  => 'dashicons-list-view',
		'title' => __( 'How to add tasks', 'taskbuilder' ),
		'text'  => __( 'Open your project and click Add New Task. Describe the work, set a due date, and assign it to a project member.', 'taskbuilder' ),
	),
	array(
		'icon'  => 'dashicons-groups',
		'title' => __( 'How to invite team members', 'taskbuilder' ),
		'text'  => __( 'Open a project and add WordPress users as members. Only project members can be assigned its tasks.', 'taskbuilder' ),
	),
);
// Quick-start video: shown only when a URL is set, e.g.
// add_filter( 'wppm_quickstart_video_url', fn() => 'https://www.youtube.com/watch?v=...' );
$wppm_wc_video_url = apply_filters( 'wppm_quickstart_video_url', '' );
if ( $wppm_wc_video_url ) {
	$wppm_wc_guidance[] = array(
		'icon'  => 'dashicons-video-alt3',
		'title' => __( 'Watch the quick-start video', 'taskbuilder' ),
		'text'  => __( 'A short walkthrough of projects, tasks and team members.', 'taskbuilder' ),
		'url'   => $wppm_wc_video_url,
		'link'  => __( 'Watch video', 'taskbuilder' ),
	);
}
$wppm_wc_guidance = apply_filters( 'wppm_welcome_guidance', $wppm_wc_guidance );
?>
<div class="wppm-dashboard wppm-db-shell">
	<section class="wppm-gs wppm-welcome" aria-labelledby="wppm_welcome_title">
		<div class="wppm-welcome-hero">
			<span class="wppm-welcome-icon dashicons dashicons-clipboard" aria-hidden="true"></span>
			<h1 id="wppm_welcome_title"><?php esc_html_e( 'Welcome to Taskbuilder', 'taskbuilder' ); ?></h1>
			<p class="wppm-welcome-sub"><?php esc_html_e( 'Start managing your projects and tasks.', 'taskbuilder' ); ?></p>
			<span class="wppm-welcome-eyebrow"><?php esc_html_e( 'Get started', 'taskbuilder' ); ?></span>
			<a class="wppm-gs-btn is-primary wppm-welcome-cta" href="<?php echo esc_url( $wppm_wc_add_project ); ?>">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
				<?php esc_html_e( 'Create Your First Project', 'taskbuilder' ); ?>
			</a>
		</div>

		<?php if ( ! empty( $wppm_wc_guidance ) ) { ?>
			<div class="wppm-welcome-guide">
				<h2><?php esc_html_e( 'New to Taskbuilder? A few tips', 'taskbuilder' ); ?> <span><?php esc_html_e( '(optional)', 'taskbuilder' ); ?></span></h2>
				<ul class="wppm-welcome-cards">
					<?php foreach ( $wppm_wc_guidance as $item ) { ?>
						<li class="wppm-welcome-card">
							<span class="wppm-welcome-card-icon dashicons <?php echo esc_attr( $item['icon'] ); ?>" aria-hidden="true"></span>
							<span class="wppm-welcome-card-title"><?php echo esc_html( $item['title'] ); ?></span>
							<span class="wppm-welcome-card-text"><?php echo esc_html( $item['text'] ); ?></span>
							<?php if ( ! empty( $item['url'] ) ) { ?>
								<a class="wppm-welcome-card-link" href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item['link'] ); ?></a>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
				<div class="wppm-gs-links">
					<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
					<a href="<?php echo esc_url( $wppm_wc_guide_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the full getting started guide', 'taskbuilder' ); ?></a>
				</div>
			</div>
		<?php } ?>
	</section>
</div>
<style type="text/css">
	#wpfooter{ display: none; }
</style>
