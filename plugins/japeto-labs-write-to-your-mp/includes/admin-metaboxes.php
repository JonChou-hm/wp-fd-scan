<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_admin_init() {
	add_action( 'add_meta_boxes', 'wtym_add_meta_boxes' );
	add_action( 'save_post_wtym_campaign', 'wtym_save_campaign', 10, 2 );
	add_action( 'admin_notices', 'wtym_placeholder_notice' );
}

function wtym_add_meta_boxes() {
	add_meta_box( 'wtym_shortcode', __( 'Shortcode', 'japeto-labs-write-to-your-mp' ), 'wtym_box_shortcode', 'wtym_campaign', 'side' );
	add_meta_box( 'wtym_letter', __( 'Letter template', 'japeto-labs-write-to-your-mp' ), 'wtym_box_letter', 'wtym_campaign', 'normal', 'high' );
	add_meta_box( 'wtym_fields', __( 'Supporter fields', 'japeto-labs-write-to-your-mp' ), 'wtym_box_fields', 'wtym_campaign', 'normal' );
	add_meta_box( 'wtym_branding', __( 'Organisation', 'japeto-labs-write-to-your-mp' ), 'wtym_box_branding', 'wtym_campaign', 'normal' );
}

function wtym_box_shortcode( $post ) {
	$slug = $post->post_name ? $post->post_name : (string) $post->ID;
	$code = $post->post_name ? '[wtym_write_to_mp slug="' . $post->post_name . '"]' : '[wtym_write_to_mp id="' . $post->ID . '"]';
	echo '<p>' . esc_html__( 'Paste this into an Elementor Shortcode widget (not the HTML widget) or any page:', 'japeto-labs-write-to-your-mp' ) . '</p>';
	echo '<input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( $code ) . '" />';
	if ( ! $post->post_name ) {
		echo '<p class="description">' . esc_html__( 'Publish the campaign to get a tidy slug-based shortcode.', 'japeto-labs-write-to-your-mp' ) . '</p>';
	}
}

function wtym_box_letter( $post ) {
	wp_nonce_field( 'wtym_save', 'wtym_nonce' );

	$intro   = wtym_get_meta( $post->ID, '_wtym_intro', wtym_default_intro() );
	$subject = wtym_get_meta( $post->ID, '_wtym_subject', wtym_default_subject() );
	$body    = wtym_get_meta( $post->ID, '_wtym_body', wtym_default_body() );

	wtym_render_placeholder_panel( wtym_get_fields_config( $post->ID ) );
	?>
	<p>
		<label for="wtym_intro"><strong><?php esc_html_e( 'Intro text', 'japeto-labs-write-to-your-mp' ); ?></strong></label><br />
		<input type="text" id="wtym_intro" name="wtym_intro" class="large-text" value="<?php echo esc_attr( $intro ); ?>" />
		<span class="description"><?php esc_html_e( 'Shown above the postcode box.', 'japeto-labs-write-to-your-mp' ); ?></span>
	</p>
	<p>
		<label for="wtym_subject"><strong><?php esc_html_e( 'Email subject', 'japeto-labs-write-to-your-mp' ); ?></strong></label><br />
		<input type="text" id="wtym_subject" name="wtym_subject" class="large-text" value="<?php echo esc_attr( $subject ); ?>" />
	</p>
	<p>
		<label for="wtym_body"><strong><?php esc_html_e( 'Letter body', 'japeto-labs-write-to-your-mp' ); ?></strong></label><br />
		<textarea id="wtym_body" name="wtym_body" rows="14" class="large-text code"><?php echo esc_textarea( $body ); ?></textarea>
	</p>
	<?php
}

function wtym_render_placeholder_panel( $fields ) {
	$labels = wtym_field_definitions();
	echo '<div class="wtym-placeholders" style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;padding:.5rem .9rem;margin:0 0 1rem">';

	echo '<p style="margin:.3rem 0"><strong>' . esc_html__( 'From the MP lookup (filled automatically):', 'japeto-labs-write-to-your-mp' ) . '</strong> ';
	echo '<code>{mp_name}</code> <code>{constituency}</code> <code>{party}</code></p>';

	echo '<p style="margin:.3rem 0"><strong>' . esc_html__( 'From the supporter (the fields you enable below):', 'japeto-labs-write-to-your-mp' ) . '</strong> ';
	foreach ( $labels as $key => $label ) {
		$on    = ! empty( $fields[ $key ]['show'] );
		$style = $on ? '' : ' style="opacity:.4;text-decoration:line-through"';
		$title = $on ? '' : ' title="' . esc_attr__( 'This field is turned off, so the placeholder will be removed.', 'japeto-labs-write-to-your-mp' ) . '"';
		echo '<code' . $style . $title . '>{' . esc_html( $key ) . '}</code> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inline style/title escaped above.
	}
	echo '</p></div>';
}

function wtym_box_fields( $post ) {
	$config = wtym_get_fields_config( $post->ID );
	$labels = wtym_field_definitions();
	echo '<p>' . esc_html__( 'Choose which fields the supporter fills in. Their values merge into the letter via the placeholders above.', 'japeto-labs-write-to-your-mp' ) . '</p>';
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( $labels as $key => $label ) {
		$show     = ! empty( $config[ $key ]['show'] );
		$required = ! empty( $config[ $key ]['required'] );
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		echo '<label><input type="checkbox" name="wtym_fields[' . esc_attr( $key ) . '][show]" value="1" ' . checked( $show, true, false ) . ' /> ' . esc_html__( 'Show', 'japeto-labs-write-to-your-mp' ) . '</label> &nbsp; ';
		echo '<label><input type="checkbox" name="wtym_fields[' . esc_attr( $key ) . '][required]" value="1" ' . checked( $required, true, false ) . ' /> ' . esc_html__( 'Required', 'japeto-labs-write-to-your-mp' ) . '</label>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

function wtym_box_branding( $post ) {
	$org_name = wtym_get_meta( $post->ID, '_wtym_org_name', '' );
	$hint     = wtym_get_meta( $post->ID, '_wtym_reply_hint', '' );
	?>
	<p>
		<label for="wtym_org_name"><strong><?php esc_html_e( 'Organisation name', 'japeto-labs-write-to-your-mp' ); ?></strong></label><br />
		<input type="text" id="wtym_org_name" name="wtym_org_name" class="large-text" value="<?php echo esc_attr( $org_name ); ?>" />
		<span class="description"><?php esc_html_e( 'Used in the default reply hint below the send button.', 'japeto-labs-write-to-your-mp' ); ?></span>
	</p>
	<p>
		<label for="wtym_reply_hint"><strong><?php esc_html_e( 'Reply hint (optional)', 'japeto-labs-write-to-your-mp' ); ?></strong></label><br />
		<textarea id="wtym_reply_hint" name="wtym_reply_hint" rows="2" class="large-text"><?php echo esc_textarea( $hint ); ?></textarea>
		<span class="description"><?php esc_html_e( 'Leave blank to use the default, which includes your organisation name.', 'japeto-labs-write-to-your-mp' ); ?></span>
	</p>
	<?php
}

function wtym_save_campaign( $post_id, $post ) {
	if ( ! isset( $_POST['wtym_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wtym_nonce'] ) ), 'wtym_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( isset( $_POST['wtym_intro'] ) ) {
		update_post_meta( $post_id, '_wtym_intro', sanitize_text_field( wp_unslash( $_POST['wtym_intro'] ) ) );
	}
	$subject = isset( $_POST['wtym_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['wtym_subject'] ) ) : '';
	$body    = isset( $_POST['wtym_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wtym_body'] ) ) : '';
	update_post_meta( $post_id, '_wtym_subject', $subject );
	update_post_meta( $post_id, '_wtym_body', $body );
	if ( isset( $_POST['wtym_org_name'] ) ) {
		update_post_meta( $post_id, '_wtym_org_name', sanitize_text_field( wp_unslash( $_POST['wtym_org_name'] ) ) );
	}
	if ( isset( $_POST['wtym_reply_hint'] ) ) {
		update_post_meta( $post_id, '_wtym_reply_hint', sanitize_textarea_field( wp_unslash( $_POST['wtym_reply_hint'] ) ) );
	}

	$raw_fields = isset( $_POST['wtym_fields'] ) && is_array( $_POST['wtym_fields'] )
		? map_deep( wp_unslash( $_POST['wtym_fields'] ), 'sanitize_text_field' )
		: array();
	$fields = wtym_sanitize_fields_config( $raw_fields );
	update_post_meta( $post_id, WTYM_FIELDS_META, $fields );

	$warnings = wtym_validate_placeholders( $subject . "\n" . $body, $fields );
	if ( $warnings ) {
		set_transient( 'wtym_warn_' . $post_id, $warnings, MINUTE_IN_SECONDS );
	} else {
		delete_transient( 'wtym_warn_' . $post_id );
	}
}

function wtym_validate_placeholders( $text, $fields ) {
	$warnings    = array();
	$field_keys  = array_keys( wtym_field_definitions() );
	$known       = array_merge( array( 'mp_name', 'constituency', 'party' ), $field_keys );

	if ( ! preg_match_all( '/\{([a-z0-9_]+)\}/i', $text, $matches ) ) {
		return $warnings;
	}
	$seen = array();
	foreach ( $matches[1] as $token ) {
		$key = strtolower( $token );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		if ( ! in_array( $key, $known, true ) ) {
			/* translators: %s: the placeholder the user typed. */
			$warnings[] = sprintf( __( 'Unknown placeholder {%s}. It will appear word-for-word in the letter, so check for a typo.', 'japeto-labs-write-to-your-mp' ), $key );
		} elseif ( in_array( $key, $field_keys, true ) && empty( $fields[ $key ]['show'] ) ) {
			/* translators: %s: the placeholder for a disabled field. */
			$warnings[] = sprintf( __( 'The letter uses {%s} but that supporter field is turned off, so it will come out blank.', 'japeto-labs-write-to-your-mp' ), $key );
		}
	}
	return $warnings;
}

function wtym_placeholder_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'wtym_campaign' !== $screen->post_type ) {
		return;
	}
	$post_id  = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display on the post being edited.
	$warnings = $post_id ? get_transient( 'wtym_warn_' . $post_id ) : false;
	if ( ! $warnings ) {
		return;
	}
	delete_transient( 'wtym_warn_' . $post_id );
	echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__( 'Write to Your MP — placeholder check', 'japeto-labs-write-to-your-mp' ) . '</strong></p><ul style="list-style:disc;margin-left:1.5em">';
	foreach ( $warnings as $warning ) {
		echo '<li>' . esc_html( $warning ) . '</li>';
	}
	echo '</ul></div>';
}
