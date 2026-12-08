<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AlertHub_Alerts {

	private $plugin_name;
	private $version;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		
		// Handle ajax or post requests for saving alerts if needed
		add_action( 'admin_post_alerthub_save_alert', array( $this, 'save_alert' ) );
		add_action( 'admin_post_alerthub_delete_alert', array( $this, 'delete_alert' ) );
	}

	// Access point for rendering within the tabs
	public function display_alerts_content() {
		$alerts = get_option( 'alerthub_custom_alerts', array() );
		?>
		<div style="margin-top: 20px;">
			<h1 class="wp-heading-inline" style="font-size: 23px;">Alerts</h1>
			<button id="alerthub-add-new-btn" class="page-title-action">Add New</button>
			<hr class="wp-header-end">

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width: 50px;">Active</th>
						<th>Title</th>
						<th>Description</th>
						<th>Hook</th>
						<th>Level</th>
						<th>Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! empty( $alerts ) ) : ?>
						<?php foreach ( $alerts as $id => $alert ) : ?>
							<tr>
								<td>
									<?php 
										$is_active = isset($alert['active']) ? $alert['active'] : true; 
										echo $is_active ? '<span style="color:green; font-size:20px;">&#10003;</span>' : '<span style="color:red; font-size:20px;">&#10007;</span>';
									?>
								</td>
								<td><?php echo esc_html( $alert['title'] ); ?></td>
								<td><?php echo esc_html( $alert['description'] ); ?></td>
								<td><code><?php echo esc_html( $alert['hook'] ); ?></code></td>
								<td><span class="alerthub-badge alerthub-level-<?php echo esc_attr($alert['level']); ?>"><?php echo esc_html( ucfirst( $alert['level'] ) ); ?></span></td>
								<td>
									<button class="button alerthub-edit-btn" 
										data-id="<?php echo esc_attr( $id ); ?>" 
										data-title="<?php echo esc_attr( $alert['title'] ); ?>" 
										data-description="<?php echo esc_attr( $alert['description'] ); ?>" 
										data-hook="<?php echo esc_attr( $alert['hook'] ); ?>" 
										data-level="<?php echo esc_attr( $alert['level'] ); ?>"
										data-active="<?php echo $is_active ? '1' : '0'; ?>">Edit</button>
									<?php 
                                    $delete_url = wp_nonce_url( admin_url( 'admin-post.php?action=alerthub_delete_alert&id=' . $id ), 'alerthub_delete_alert_' . $id );
                                    ?>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-link-delete" onclick="return confirm('Are you sure?')">Delete</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="6">No alerts configured yet.</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
			
			<!-- Modal -->
			<div id="alerthub-modal" class="alerthub-modal" style="display:none;">
				<div class="alerthub-modal-content">
					<span class="alerthub-close">&times;</span>
					<h2 id="alerthub-modal-title">Create Alert</h2>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="alerthub_save_alert">
						<input type="hidden" name="alert_id" id="alert_id" value="">
						<?php wp_nonce_field( 'alerthub_save_alert_action', 'alerthub_save_alert_nonce' ); ?>
						
						<table class="form-table">

							<tr>
								<th><label for="alert_active">Active</label></th>
								<td><input type="checkbox" name="active" id="alert_active" value="1" checked> <span class="description">Enable this alert</span></td>
							</tr>
							
							<tr>
								<th><label for="alert_hook">WordPress Hook</label></th>
								<td>
									<select id="alert_hook_select" class="regular-text" style="margin-bottom: 8px;">
										<option value="">-- Helper: Select a common hook --</option>
										<option value="wp_login_failed">Failed Login (wp_login_failed)</option>
										<option value="wp_login">Successful Login (wp_login)</option>
										<option value="user_register">User Registration (user_register)</option>
										<option value="delete_user">User Deleted (delete_user)</option>
										<option value="publish_post">Post Published (publish_post)</option>
										<option value="trashed_post">Post Trashed (trashed_post)</option>
										<option value="deleted_post">Post Deleted (deleted_post)</option>
										<option value="comment_post">Comment posted (comment_post)</option>
										<option value="activated_plugin">Plugin Activated (activated_plugin)</option>
										<option value="deactivated_plugin">Plugin Deactivated (deactivated_plugin)</option>
										<option value="theme_switched">Theme Switched (theme_switched)</option>
									</select>
									<br>
									<input type="text" name="hook" id="alert_hook" class="regular-text" required placeholder="e.g. wp_login_failed">
									<p class="description">Select a hook above to auto-fill, or type your custom hook manually. Check the <a href="https://developer.wordpress.org/apis/hooks/action-reference" target="_blank"> available hooks list </a> for more information.</p>
								</td>
							</tr>
                            							<tr>
								<th><label for="alert_title">Title</label></th>
								<td><input type="text" name="title" id="alert_title" class="regular-text" required></td>
							</tr>
							<tr>
								<th><label for="alert_description">Description</label></th>
								<td><textarea name="description" id="alert_description" class="regular-text" rows="3"></textarea></td>
							</tr>
							<tr>
								<th><label for="alert_level">Level</label></th>
								<td>
									<select name="level" id="alert_level">
										<option value="info">Info</option>
										<option value="warning">Warning</option>
										<option value="error">Error</option>
									</select>
								</td>
							</tr>
						</table>
						<?php submit_button('Save Alert'); ?>
					</form>
				</div>
			</div>

		</div>
		<?php
	}

	public function save_alert() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

		check_admin_referer( 'alerthub_save_alert_action', 'alerthub_save_alert_nonce' );

		$alerts = get_option( 'alerthub_custom_alerts', array() );
		
		$id = !empty($_POST['alert_id']) ? sanitize_text_field( wp_unslash( $_POST['alert_id'] ) ) : uniqid();
		
		$active = isset($_POST['active']) ? true : false;
		
		$title       = isset($_POST['title']) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$description = isset($_POST['description']) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$hook        = isset($_POST['hook']) ? sanitize_text_field( wp_unslash( $_POST['hook'] ) ) : '';
		$level       = isset($_POST['level']) ? sanitize_text_field( wp_unslash( $_POST['level'] ) ) : 'info';

		$alerts[ $id ] = array(
			'title'       => $title,
			'description' => $description,
			'hook'        => $hook,
			'level'       => $level,
			'active'      => $active
		);

		update_option( 'alerthub_custom_alerts', $alerts );
		
		wp_safe_redirect( admin_url( 'tools.php?page=alerthub&tab=alerts' ) );
		exit;
	}

	public function delete_alert() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

		$id = isset($_GET['id']) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		if( ! $id ) return;

		check_admin_referer( 'alerthub_delete_alert_' . $id );

		$alerts = get_option( 'alerthub_custom_alerts', array() );
		if( isset( $alerts[$id] ) ) {
			unset( $alerts[$id] );
			update_option( 'alerthub_custom_alerts', $alerts );
		}

		wp_safe_redirect( admin_url( 'tools.php?page=alerthub&tab=alerts' ) );
		exit;
	}

}
