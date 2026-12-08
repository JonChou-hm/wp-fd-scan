<?php
/**
 * Dashboard "Getting Started with Taskbuilder" panel (included by dashboard.php).
 *
 * Guides each user to their next step, based on their own capabilities and project
 * membership (WPPM_Functions::wppm_get_started_state()), not on WordPress role names:
 *  - Users who can create projects see a 4-step checklist. A step is ticked only when
 *    its condition is really met; the panel disappears once all steps are done.
 *  - Other users see one message for their situation (no projects yet, not a member
 *    of any project, or no tasks yet). Users with projects and tasks see nothing.
 * Each user can dismiss it. The panel never creates or changes anything.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! apply_filters( 'wppm_show_get_started', true ) || get_user_meta( get_current_user_id(), 'wppm_get_started_dismissed', true ) ) {
	return;
}

$wppm_gs = WPPM_Functions::wppm_get_started_state();

$wppm_gs_url_add_project = admin_url( 'admin.php?page=wppm-projects&action=add' );
$wppm_gs_url_add_task    = admin_url( 'admin.php?page=wppm-tasks&action=add' );
$wppm_gs_url_project     = $wppm_gs['first_project'] ? admin_url( 'admin.php?page=wppm-projects&project_id=' . absint( $wppm_gs['first_project'] ) ) : admin_url( 'admin.php?page=wppm-projects&action=view' );
$wppm_gs_url_my_tasks    = admin_url( 'admin.php?page=wppm-my-tasks' );
$wppm_gs_url_tasks       = admin_url( 'admin.php?page=wppm-tasks&action=view' );

$wppm_gs_links = array(
	array( 'label' => __( 'Getting started guide', 'taskbuilder' ), 'url' => 'https://taskbuilder.net/docs/getting-started-with-taskbuilder/', 'external' => true ),
);
if ( current_user_can( 'manage_options' ) ) {
	$wppm_gs_links[] = array( 'label' => __( 'Who can create projects?', 'taskbuilder' ), 'url' => admin_url( 'users.php' ), 'external' => false, 'title' => __( 'Give users the WPPM Manager or WPPM Administrator capability on their profile (Users > Edit user).', 'taskbuilder' ) );
}
$wppm_gs_links = apply_filters( 'wppm_get_started_links', $wppm_gs_links, $wppm_gs );

$wppm_gs_steps   = array();
$wppm_gs_message = null;

if ( $wppm_gs['can_create'] ) {
	$s = $wppm_gs['steps'];
	$wppm_gs_steps = array(
		array(
			'done'    => $s['project'],
			'title'   => __( 'Create a project', 'taskbuilder' ),
			'text'    => __( 'Set up a project for your team, client, or area of work.', 'taskbuilder' ),
			'actions' => array( array( 'url' => $wppm_gs_url_add_project, 'label' => __( 'Add New Project', 'taskbuilder' ), 'primary' => true ) ),
		),
		array(
			'done'    => $s['members'],
			'title'   => __( 'Add project members', 'taskbuilder' ),
			'text'    => __( 'Add the users who need access to the project. Only project members can be assigned its tasks.', 'taskbuilder' ),
			'actions' => $s['project'] ? array( array( 'url' => $wppm_gs_url_project, 'label' => __( 'Open project', 'taskbuilder' ) ) ) : array(),
			'locked'  => ! $s['project'] ? __( 'Create a project first.', 'taskbuilder' ) : '',
		),
		array(
			'done'    => $s['tasks'],
			'title'   => __( 'Create tasks', 'taskbuilder' ),
			'text'    => __( 'Choose a project, describe the task, set a due date, and assign it to a project member.', 'taskbuilder' ),
			'actions' => $s['project'] ? array( array( 'url' => $wppm_gs_url_add_task, 'label' => __( 'Add New Task', 'taskbuilder' ), 'primary' => true ) ) : array(),
			'locked'  => ! $s['project'] ? __( 'Create a project first.', 'taskbuilder' ) : '',
		),
		array(
			'done'    => $s['progress'],
			'title'   => __( 'Track progress', 'taskbuilder' ),
			'text'    => __( 'Use My Tasks, the task list, or the Kanban board to track work and update task statuses.', 'taskbuilder' ),
			'actions' => $s['tasks'] ? array(
				array( 'url' => $wppm_gs_url_my_tasks, 'label' => __( 'My Tasks', 'taskbuilder' ) ),
				array( 'url' => $wppm_gs_url_tasks, 'label' => __( 'Task list', 'taskbuilder' ) ),
			) : array(),
			'locked'  => ! $s['tasks'] ? __( 'Create a task first.', 'taskbuilder' ) : '',
		),
	);
	$wppm_gs_steps = apply_filters( 'wppm_get_started_steps', $wppm_gs_steps, $wppm_gs );
	$wppm_gs_total = count( $wppm_gs_steps );
	$wppm_gs_done  = count( array_filter( wp_list_pluck( $wppm_gs_steps, 'done' ) ) );
	if ( ! $wppm_gs_total || $wppm_gs_done === $wppm_gs_total ) {
		return; // Fully set up: normal dashboard.
	}
} else {
	switch ( $wppm_gs['state'] ) {
		case 'no_projects_cannot_create':
			$wppm_gs_message = array(
				'icon'  => 'dashicons-portfolio',
				'title' => __( 'No projects yet', 'taskbuilder' ),
				'text'  => __( 'Projects are created by a Taskbuilder administrator or manager. Ask them to create a project and add you to it, or to give you permission to create projects.', 'taskbuilder' ),
			);
			break;
		case 'no_access':
			$wppm_gs_message = array(
				'icon'  => 'dashicons-groups',
				'title' => __( "You haven't been added to a project yet", 'taskbuilder' ),
				'text'  => __( 'Ask a project manager to add you as a project member. The project and its tasks will then show up here.', 'taskbuilder' ),
			);
			break;
		case 'no_tasks':
			$wppm_gs_message = $wppm_gs['can_add_tasks']
				? array(
					'icon'    => 'dashicons-plus-alt2',
					'title'   => __( 'Create your first task', 'taskbuilder' ),
					'text'    => __( 'Choose a project, describe the task, set a due date, and assign it to a project member.', 'taskbuilder' ),
					'actions' => array( array( 'url' => $wppm_gs_url_add_task, 'label' => __( 'Add New Task', 'taskbuilder' ), 'primary' => true ) ),
				)
				: array(
					'icon'  => 'dashicons-list-view',
					'title' => __( 'No tasks yet', 'taskbuilder' ),
					'text'  => __( 'Your projects have no tasks yet. When a task is assigned to you, it will show up in My Tasks.', 'taskbuilder' ),
				);
			break;
		default:
			return; // ready: normal dashboard.
	}
	$wppm_gs_message = apply_filters( 'wppm_get_started_message', $wppm_gs_message, $wppm_gs );
	if ( empty( $wppm_gs_message ) ) {
		return;
	}
}
?>
<section class="wppm-gs<?php echo $wppm_gs_message ? ' is-message' : ''; ?>" id="wppm_db_get_started" aria-labelledby="wppm_db_gs_title">
	<div class="wppm-gs-head">
		<?php if ( $wppm_gs_message ) { ?>
			<span class="wppm-gs-head-icon dashicons <?php echo esc_attr( $wppm_gs_message['icon'] ); ?>" aria-hidden="true"></span>
			<div class="wppm-gs-heading">
				<h2 id="wppm_db_gs_title"><?php echo esc_html( $wppm_gs_message['title'] ); ?></h2>
				<p><?php echo esc_html( $wppm_gs_message['text'] ); ?></p>
				<?php if ( ! empty( $wppm_gs_message['actions'] ) ) { ?>
					<div class="wppm-gs-actions">
						<?php foreach ( $wppm_gs_message['actions'] as $a ) { ?>
							<a class="wppm-gs-btn<?php echo ! empty( $a['primary'] ) ? ' is-primary' : ''; ?>" href="<?php echo esc_url( $a['url'] ); ?>"><?php echo esc_html( $a['label'] ); ?></a>
						<?php } ?>
					</div>
				<?php } ?>
			</div>
		<?php } else { ?>
			<span class="wppm-gs-head-icon dashicons dashicons-flag" aria-hidden="true"></span>
			<div class="wppm-gs-heading">
				<h2 id="wppm_db_gs_title"><?php esc_html_e( 'Getting Started with Taskbuilder', 'taskbuilder' ); ?></h2>
				<p><?php esc_html_e( 'Follow these steps to start managing your projects and tasks.', 'taskbuilder' ); ?></p>
			</div>
			<div class="wppm-gs-progress">
				<span class="wppm-gs-progress-text"><?php
					/* translators: 1: completed steps, 2: total steps */
					echo esc_html( sprintf( __( '%1$d of %2$d steps completed', 'taskbuilder' ), $wppm_gs_done, $wppm_gs_total ) );
				?></span>
				<span class="wppm-gs-bar" aria-hidden="true"><span style="width:<?php echo esc_attr( round( $wppm_gs_done * 100 / $wppm_gs_total ) ); ?>%"></span></span>
			</div>
		<?php } ?>
		<button type="button" class="wppm-gs-close" id="wppm_db_gs_dismiss" aria-label="<?php echo esc_attr__( 'Dismiss', 'taskbuilder' ); ?>" title="<?php echo esc_attr__( 'Dismiss', 'taskbuilder' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
	</div>

	<?php if ( $wppm_gs_steps ) { ?>
		<ol class="wppm-gs-steps">
			<?php
			$wppm_gs_next_marked = false;
			foreach ( $wppm_gs_steps as $i => $step ) {
				$is_next = ! $step['done'] && ! $wppm_gs_next_marked && empty( $step['locked'] );
				if ( $is_next ) { $wppm_gs_next_marked = true; }
				?>
				<li class="wppm-gs-step<?php echo $step['done'] ? ' is-done' : ''; ?><?php echo $is_next ? ' is-next' : ''; ?><?php echo ( ! $step['done'] && ! empty( $step['locked'] ) ) ? ' is-locked' : ''; ?>">
					<span class="wppm-gs-check" aria-hidden="true"><?php echo $step['done'] ? '<span class="dashicons dashicons-yes"></span>' : esc_html( $i + 1 ); ?></span>
					<span class="wppm-gs-step-body">
						<span class="wppm-gs-step-label"><?php
							/* translators: %d: step number */
							echo esc_html( sprintf( __( 'Step %d', 'taskbuilder' ), $i + 1 ) );
						?></span>
						<span class="wppm-gs-step-title"><?php echo esc_html( $step['title'] ); ?><?php if ( $step['done'] ) { ?><span class="screen-reader-text"> &ndash; <?php esc_html_e( 'completed', 'taskbuilder' ); ?></span><?php } ?></span>
						<span class="wppm-gs-step-text"><?php echo esc_html( $step['text'] ); ?></span>
						<?php if ( ! $step['done'] ) { ?>
							<?php if ( ! empty( $step['actions'] ) ) { ?>
								<span class="wppm-gs-actions">
									<?php foreach ( $step['actions'] as $a ) { ?>
										<a class="wppm-gs-btn<?php echo ( ! empty( $a['primary'] ) && $is_next ) ? ' is-primary' : ''; ?>" href="<?php echo esc_url( $a['url'] ); ?>"><?php echo esc_html( $a['label'] ); ?></a>
									<?php } ?>
								</span>
							<?php } elseif ( ! empty( $step['locked'] ) ) { ?>
								<span class="wppm-gs-locked"><span class="dashicons dashicons-lock" aria-hidden="true"></span><?php echo esc_html( $step['locked'] ); ?></span>
							<?php } ?>
						<?php } ?>
					</span>
				</li>
			<?php } ?>
		</ol>
	<?php } ?>

	<?php if ( ! empty( $wppm_gs_links ) ) { ?>
		<div class="wppm-gs-links">
			<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
			<?php foreach ( $wppm_gs_links as $link ) { ?>
				<a href="<?php echo esc_url( $link['url'] ); ?>"<?php echo ! empty( $link['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?><?php echo ! empty( $link['title'] ) ? ' title="' . esc_attr( $link['title'] ) . '"' : ''; ?>><?php echo esc_html( $link['label'] ); ?></a>
			<?php } ?>
		</div>
	<?php } ?>
	<script>
	(function(){
		var btn = document.getElementById('wppm_db_gs_dismiss');
		if (!btn) { return; }
		btn.addEventListener('click', function(){
			var panel = document.getElementById('wppm_db_get_started');
			if (panel) { panel.parentNode.removeChild(panel); }
			if (window.jQuery) {
				jQuery.post(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					action: 'wppm_dismiss_get_started',
					_ajax_nonce: <?php echo wp_json_encode( wp_create_nonce( 'wppm_dismiss_get_started' ) ); ?>
				});
			}
		});
	})();
	</script>
</section>
