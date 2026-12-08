<?php
/** Accessible, dedicated operator administration page. Posts and meta are unchanged. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Reuse the real Operators admin page for the dedicated editor and directory. */
function wsnm277_render_operators_screen() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen routing.
    if ( isset( $_GET['view'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) {
        wsnm277_render_custom_operator_editor();
    } else {
        wsnm277_render_operator_directory();
    }
}

function wsnm277_render_custom_operator_editor() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'talktohim-fast-chat' ), '', array( 'response' => 403 ) );
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only operator lookup; edit/save requests verify nonces.
    $id = isset( $_GET['operator_id'] ) ? absint( wp_unslash( $_GET['operator_id'] ) ) : 0;
    $post = $id ? get_post( $id ) : null;
    if ( $id && ( ! $post || 'wsnm277_operator' !== $post->post_type ) ) {
        wp_die( esc_html__( 'Invalid operator.', 'talktohim-fast-chat' ), '', array( 'response' => 404 ) );
    }
    $name = $post ? $post->post_title : '';
    $status = $post ? $post->post_status : 'publish';
    $role = $post ? wsnm277_operator_meta( $id, 'role' ) : '';
    $description = $post ? wsnm277_operator_meta( $id, 'description' ) : '';
    $prefix = $post ? wsnm277_operator_meta( $id, 'prefix', get_option( 'wsnm277_default_prefix', '1' ) ) : get_option( 'wsnm277_default_prefix', '1' );
    $phone = $post ? wsnm277_operator_meta( $id, 'phone' ) : '';
    $message = $post ? wsnm277_operator_meta( $id, 'message' ) : '';
    $photo = $post ? absint( wsnm277_operator_meta( $id, 'photo' ) ) : 0;
    $active = $post ? wsnm277_operator_meta( $id, 'active', '1' ) === '1' : true;
    $hours = $post ? get_post_meta( $id, '_wsnm277_hours', true ) : array();
    if ( ! is_array( $hours ) ) { $hours = array(); }
    $availability_mode = $post ? wsnm277_operator_availability_mode( $id ) : 'custom';
    $directory = admin_url( 'admin.php?page=' . WSNM277_SLUG . '-operators' );
    ?>
    <div class="wrap wsnm277-v2-wrap wsnm277-operator-custom" id="wsnm277-operator-editor">
        <div class="wsnm277-operator-editor-heading">
            <a href="<?php echo esc_url( $directory ); ?>" class="wsnm277-operator-back"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'Back to Operators', 'talktohim-fast-chat' ); ?></a>
            <div class="wsnm277-v2-heading"><div><h1><?php echo $post ? esc_html__( 'Edit Operator', 'talktohim-fast-chat' ) : esc_html__( 'Add Operator', 'talktohim-fast-chat' ); ?></h1><p><?php esc_html_e( 'Manage profile, WhatsApp contact details and weekly availability.', 'talktohim-fast-chat' ); ?></p></div><span class="wsnm277-editor-status"><?php echo $active ? esc_html__( 'Enabled', 'talktohim-fast-chat' ) : esc_html__( 'Disabled', 'talktohim-fast-chat' ); ?></span></div>
        </div>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation after a nonce-protected save redirect. ?>
        <?php if ( isset( $_GET['wsnm277_saved'] ) && '1' === sanitize_key( wp_unslash( $_GET['wsnm277_saved'] ) ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Operator saved successfully.', 'talktohim-fast-chat' ); ?></p></div><?php endif; ?>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only validation notice; no state is changed. ?>
        <?php if ( isset( $_GET['wsnm277_error'] ) && 'required' === sanitize_key( wp_unslash( $_GET['wsnm277_error'] ) ) ) : ?>
            <div class="notice notice-error"><p><?php esc_html_e( 'Enter an operator name before saving.', 'talktohim-fast-chat' ); ?></p></div>
        <?php endif; ?>
        <form id="wsnm277-operator-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
            <input type="hidden" name="action" value="wsnm277_save_operator_custom" />
            <input type="hidden" name="operator_id" value="<?php echo esc_attr( $id ); ?>" />
            <?php wp_nonce_field( 'wsnm277_operator_editor_' . $id, 'wsnm277_editor_nonce' ); ?>
            <?php wp_nonce_field( 'wsnm277_save_operator', 'wsnm277_operator_nonce' ); ?>
            <div class="wsnm277-v2-layout wsnm277-operator-editor-layout">
                <div class="wsnm277-v2-main">
                    <section class="wsnm277-v2-section wsnm277-profile-card">
                        <div class="wsnm277-v2-section-title"><h2><?php esc_html_e( 'Operator Profile', 'talktohim-fast-chat' ); ?></h2><p><?php esc_html_e( 'Help visitors recognize the person they will contact.', 'talktohim-fast-chat' ); ?></p></div>
                        <div class="wsnm277-operator-editor"><div class="wsnm277-photo-selector">
                            <div class="wsnm277-photo-preview"><?php if ( $photo ) { echo wp_get_attachment_image( $photo, 'thumbnail', false, array( 'alt' => '' ) ); } else { ?><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php } ?></div>
                            <div class="wsnm277-photo-actions"><strong><?php esc_html_e( 'Profile Photo', 'talktohim-fast-chat' ); ?></strong><p><?php esc_html_e( 'Use a square image for the best results.', 'talktohim-fast-chat' ); ?></p><button type="button" class="button wsnm277-pick-photo"><?php esc_html_e( 'Choose Photo', 'talktohim-fast-chat' ); ?></button> <button type="button" class="button wsnm277-clear-photo"><?php esc_html_e( 'Remove Photo', 'talktohim-fast-chat' ); ?></button></div>
                            <input type="hidden" id="wsnm277_op_photo" name="wsnm277_op_photo" value="<?php echo esc_attr( $photo ); ?>" />
                        </div></div>
                        <div class="wsnm277-operator-form-grid">
                            <div class="wsnm277-operator-input"><label for="wsnm277_op_name"><?php esc_html_e( 'Operator Name', 'talktohim-fast-chat' ); ?> <span aria-hidden="true">*</span></label><input id="wsnm277_op_name" type="text" name="wsnm277_op_name" required maxlength="150" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php esc_attr_e( 'e.g. Alex Morgan', 'talktohim-fast-chat' ); ?>" /></div>
                            <div class="wsnm277-operator-input"><label for="wsnm277_op_role"><?php esc_html_e( 'Role', 'talktohim-fast-chat' ); ?></label><input id="wsnm277_op_role" type="text" name="wsnm277_op_role" maxlength="150" value="<?php echo esc_attr( $role ); ?>" placeholder="<?php esc_attr_e( 'e.g. Customer Support', 'talktohim-fast-chat' ); ?>" /></div>
                            <div class="wsnm277-operator-input wsnm277-operator-wide"><label for="wsnm277_op_desc"><?php esc_html_e( 'Short Description (optional)', 'talktohim-fast-chat' ); ?></label><textarea id="wsnm277_op_desc" name="wsnm277_op_description" rows="3" placeholder="<?php esc_attr_e( 'How can this operator help visitors?', 'talktohim-fast-chat' ); ?>"><?php echo esc_textarea( $description ); ?></textarea></div>
                        </div>
                    </section>
                    <section class="wsnm277-v2-section">
                        <div class="wsnm277-v2-section-title"><h2><?php esc_html_e( 'WhatsApp Contact', 'talktohim-fast-chat' ); ?></h2><p><?php esc_html_e( 'The number and optional message used when visitors select this operator.', 'talktohim-fast-chat' ); ?></p></div>
                        <div class="wsnm277-operator-form-grid">
                            <div class="wsnm277-operator-input"><label for="wsnm277_op_prefix"><?php esc_html_e( 'Country Prefix', 'talktohim-fast-chat' ); ?></label><select id="wsnm277_op_prefix" name="wsnm277_op_prefix"><?php foreach ( wsnm277_get_country_list() as $code => $country ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( (string) $prefix, (string) $code ); ?>><?php echo esc_html( $country ); ?></option><?php endforeach; ?></select></div>
                            <div class="wsnm277-operator-input"><label for="wsnm277_op_phone"><?php esc_html_e( 'WhatsApp Number (without prefix)', 'talktohim-fast-chat' ); ?></label><input id="wsnm277_op_phone" type="tel" name="wsnm277_op_phone" inputmode="numeric" value="<?php echo esc_attr( $phone ); ?>" /></div>
                            <div class="wsnm277-operator-input wsnm277-operator-wide"><label for="wsnm277_op_message"><?php esc_html_e( 'Pre-filled Message', 'talktohim-fast-chat' ); ?></label><textarea id="wsnm277_op_message" name="wsnm277_op_message" rows="3" placeholder="<?php esc_attr_e( 'Hello! I would like more information.', 'talktohim-fast-chat' ); ?>"><?php echo esc_textarea( $message ); ?></textarea><p class="description"><?php esc_html_e( 'Leave blank to use the general widget message.', 'talktohim-fast-chat' ); ?></p></div>
                        </div>
                    </section>
                    <section class="wsnm277-v2-section wsnm277-hours-card">
                        <div class="wsnm277-v2-section-title"><h2><?php esc_html_e( 'Working Hours', 'talktohim-fast-chat' ); ?></h2><p><?php esc_html_e( 'Customize each day or add multiple time ranges. Availability uses your WordPress timezone:', 'talktohim-fast-chat' ); ?> <strong><?php echo esc_html( wp_timezone_string() ); ?></strong></p></div>
                        <div class="wsnm277-hours-mode" role="group" aria-label="<?php esc_attr_e( 'Availability Mode', 'talktohim-fast-chat' ); ?>">
                            <label><input type="radio" name="wsnm277_availability_mode" value="custom" <?php checked( $availability_mode, 'custom' ); ?> /><span><?php esc_html_e( 'Custom Working Hours', 'talktohim-fast-chat' ); ?></span></label>
                            <label><input type="radio" name="wsnm277_availability_mode" value="always" <?php checked( $availability_mode, 'always' ); ?> /><span><?php esc_html_e( 'Always Available (24/7)', 'talktohim-fast-chat' ); ?></span></label>
                        </div>
                        <p class="description wsnm277-always-help"><?php esc_html_e( 'Always Available means available by configuration, not actual online status on WhatsApp. Your custom schedule is saved if you switch back.', 'talktohim-fast-chat' ); ?></p>
                        <div class="wsnm277-hours-custom" <?php if ( $availability_mode === 'always' ) { echo 'hidden'; } ?>>
                            <div class="wsnm277-hours-actions"><button type="button" class="button wsnm277-select-all-days"><?php esc_html_e( 'Select All Days', 'talktohim-fast-chat' ); ?></button><button type="button" class="button wsnm277-set-24-hours"><?php esc_html_e( 'Set 24 Hours for Selected Days', 'talktohim-fast-chat' ); ?></button></div>
                            <div class="wsnm277-hours-editor">
                            <?php foreach ( wsnm277_weekdays() as $day => $day_label ) :
                                $is_new_day = ! array_key_exists( $day, $hours );
                                $slots = $is_new_day ? ( in_array( $day, array( 'mon', 'tue', 'wed', 'thu', 'fri' ), true ) ? array( array( 'start' => '09:00', 'end' => '18:00' ) ) : array() ) : (array) $hours[ $day ];
                                $open = $is_new_day ? in_array( $day, array( 'mon', 'tue', 'wed', 'thu', 'fri' ), true ) : ! empty( $slots );
                                $full_day = wsnm277_is_full_day( $slots );
                            ?>
                                <div class="wsnm277-hours-day" data-day="<?php echo esc_attr( $day ); ?>">
                                    <div class="wsnm277-hours-day-head"><label><input type="checkbox" class="wsnm277-hours-enable" name="wsnm277_hours_open[<?php echo esc_attr( $day ); ?>]" value="1" <?php checked( $open ); ?> /><span><?php echo esc_html( $day_label ); ?></span></label><label class="wsnm277-hours-full-label"><input type="checkbox" class="wsnm277-hours-full" name="wsnm277_hours_full[<?php echo esc_attr( $day ); ?>]" value="1" <?php checked( $full_day ); ?> /><span><?php esc_html_e( '24 Hours', 'talktohim-fast-chat' ); ?></span></label><button type="button" class="button wsnm277-add-hours"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add Time Range', 'talktohim-fast-chat' ); ?></button></div>
                                    <div class="wsnm277-hours-slots" <?php if ( $full_day ) { echo 'hidden'; } ?>>
                                    <?php if ( ! $full_day ) : foreach ( $slots as $i => $slot ) : ?>
                                        <div class="wsnm277-hours-slot"><input type="time" name="wsnm277_hours[<?php echo esc_attr( $day ); ?>][<?php echo esc_attr( $i ); ?>][start]" value="<?php echo esc_attr( $slot['start'] ); ?>" aria-label="<?php esc_attr_e( 'Start', 'talktohim-fast-chat' ); ?>" /><span>–</span><input type="time" name="wsnm277_hours[<?php echo esc_attr( $day ); ?>][<?php esc_attr( $i ); ?>][end]" value="<?php echo esc_attr( $slot['end'] ); ?>" aria-label="<?php esc_attr_e( 'End', 'talktohim-fast-chat' ); ?>" /><button type="button" class="button-link-delete wsnm277-remove-hours"><?php esc_html_e( 'Remove', 'talktohim-fast-chat' ); ?></button></div>
                                    <?php endforeach; endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                            <div class="wsnm277-hours-actions"><button type="button" class="button wsnm277-copy-monday"><?php esc_html_e( 'Copy Monday to Other Days', 'talktohim-fast-chat' ); ?></button><button type="button" class="button wsnm277-restore-schedule" data-confirm="<?php esc_attr_e( 'Restore the default schedule (Monday to Friday, 09:00–18:00)? Unsaved changes to the schedule will be lost.', 'talktohim-fast-chat' ); ?>"><?php esc_html_e( 'Restore Default Schedule', 'talktohim-fast-chat' ); ?></button></div>
                        </div>
                    </section>
                </div>
                <aside class="wsnm277-v2-preview wsnm277-operator-editor-aside">
                    <div class="wsnm277-v2-section-title"><h2><?php esc_html_e( 'Operator Settings', 'talktohim-fast-chat' ); ?></h2><p><?php esc_html_e( 'Control whether this operator appears in the widget.', 'talktohim-fast-chat' ); ?></p></div>
                    <label class="wsnm277-v2-toggle"><input type="checkbox" name="wsnm277_op_active" value="1" <?php checked( $active ); ?>/><span><?php esc_html_e( 'Operator Enabled', 'talktohim-fast-chat' ); ?></span></label>
                    <div class="wsnm277-operator-input"><label for="wsnm277_op_status"><?php esc_html_e( 'Publication Status', 'talktohim-fast-chat' ); ?></label><select id="wsnm277_op_status" name="wsnm277_op_status"><option value="publish" <?php selected( $status, 'publish' ); ?>><?php esc_html_e( 'Published', 'talktohim-fast-chat' ); ?></option><option value="draft" <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'talktohim-fast-chat' ); ?></option></select><p class="description"><?php esc_html_e( 'Only enabled and published operators appear on the website.', 'talktohim-fast-chat' ); ?></p></div>
                    <button class="button button-primary button-large wsnm277-operator-save" type="submit"><?php esc_html_e( 'Save Operator', 'talktohim-fast-chat' ); ?></button>
                    <a href="<?php echo esc_url( $directory ); ?>" class="button wsnm277-operator-cancel"><?php esc_html_e( 'Cancel', 'talktohim-fast-chat' ); ?></a>
                </aside>
            </div>
        </form>
    </div>
    <?php
}

function wsnm277_save_custom_operator_editor() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'talktohim-fast-chat' ), '', array( 'response' => 403 ) );
    }
    $id = isset( $_POST['operator_id'] ) ? absint( $_POST['operator_id'] ) : 0;
    check_admin_referer( 'wsnm277_operator_editor_' . $id, 'wsnm277_editor_nonce' );
    if ( $id && 'wsnm277_operator' !== get_post_type( $id ) ) {
        wp_die( esc_html__( 'Invalid operator.', 'talktohim-fast-chat' ), '', array( 'response' => 404 ) );
    }
    $name = isset( $_POST['wsnm277_op_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wsnm277_op_name'] ) ) : '';
    $name = trim( $name );
    if ( '' === $name ) {
        wp_safe_redirect( add_query_arg( array( 'page' => WSNM277_SLUG . '-operators', 'view' => 'edit', 'operator_id' => $id, 'wsnm277_error' => 'required' ), admin_url( 'admin.php' ) ) );
        exit;
    }
    $status = isset( $_POST['wsnm277_op_status'] ) && 'draft' === sanitize_key( wp_unslash( $_POST['wsnm277_op_status'] ) ) ? 'draft' : 'publish';
    $data = array( 'post_type' => 'wsnm277_operator', 'post_title' => $name, 'post_status' => $status );
    if ( $id ) { $data['ID'] = $id; }
    // The existing save_post_wsnm277_operator handler stores the exact same metadata structure.
    $saved = wp_insert_post( wp_slash( $data ), true );
    if ( is_wp_error( $saved ) ) {
        wp_die( esc_html( $saved->get_error_message() ) );
    }
    wp_safe_redirect( add_query_arg( array( 'page' => WSNM277_SLUG . '-operators', 'view' => 'edit', 'operator_id' => $saved, 'wsnm277_saved' => '1' ), admin_url( 'admin.php' ) ) );
    exit;
}
add_action( 'admin_post_wsnm277_save_operator_custom', 'wsnm277_save_custom_operator_editor' );
