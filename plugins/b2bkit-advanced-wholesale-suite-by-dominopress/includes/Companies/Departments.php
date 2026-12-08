<?php
namespace B2BKit\Companies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Departments {

	public function init() {
		// Register a taxonomy for departments linked to the custom post type if we were using one,
		// but since Companies are in a custom table, we'll create a lightweight taxonomy 
		// or custom table approach. For now, we will use a taxonomy attached to users.
		add_action( 'init', array( $this, 'register_taxonomy' ) );
		
		// Add Department field to User Profile
		add_action( 'show_user_profile', array( $this, 'user_department_field' ) );
		add_action( 'edit_user_profile', array( $this, 'user_department_field' ) );
		add_action( 'personal_options_update', array( $this, 'save_user_department' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_user_department' ) );
	}

	public function register_taxonomy() {
		// Using a taxonomy allows hierarchy natively
		register_taxonomy( 'b2bkit_department', 'user', array(
			'public'       => false,
			'hierarchical' => true,
			'labels'       => array(
				'name'          => __( 'Departments', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
				'singular_name' => __( 'Department', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			),
			'show_ui'      => true,
			'show_in_menu' => 'b2bkit-dashboard',
		) );
	}

	public function user_department_field( $user ) {
		// Note: native WP doesn't natively show taxonomy UI for users easily without heavy modification,
		// so we render a simple select box for the department.
		$departments = get_terms( array(
			'taxonomy'   => 'b2bkit_department',
			'hide_empty' => false,
		) );
		
		$current = get_user_meta( $user->ID, '_b2bkit_department', true );
		?>
		<h3><?php esc_html_e( 'B2BKit Department', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></h3>
		<table class="form-table">
			<tr>
				<th><label for="b2bkit_department"><?php esc_html_e( 'Department', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></label></th>
				<td>
					<select name="b2bkit_department" id="b2bkit_department">
						<option value=""><?php esc_html_e( 'None', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></option>
						<?php foreach ( $departments as $dept ) : ?>
							<option value="<?php echo esc_attr( $dept->term_id ); ?>" <?php selected( $current, $dept->term_id ); ?>>
								<?php echo esc_html( $dept->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
		</table>
		<?php
	}

	public function save_user_department( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return false;
		}
		
		if ( isset( $_POST['b2bkit_department'] ) ) {
			update_user_meta( $user_id, '_b2bkit_department', sanitize_text_field( $_POST['b2bkit_department'] ) );
		}
	}
}
