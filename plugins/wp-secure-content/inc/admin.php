<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ---------- Menu, assets, plugin row link ---------- */

add_action( 'admin_menu', 'wpsc_menu' );
function wpsc_menu() {
	add_options_page( __( 'Secure Content', 'wp-secure' ), __( 'Secure Content', 'wp-secure' ), 'manage_options', 'wp_sc', 'wpsc_settings_page' );
}

add_filter( 'plugin_action_links_' . plugin_basename( WPSC_FILE ), 'wpsc_plugin_links' );
function wpsc_plugin_links( $links ) {
	if ( ! wpsc_is_pro() ) {
		array_unshift( $links, '<a href="' . esc_url( add_query_arg( array( 'page' => 'wp_sc', 'tab' => 'pro' ), admin_url( 'options-general.php' ) ) ) . '" style="color:#3858e9;font-weight:600">' . esc_html__( 'Go Premium', 'wp-secure' ) . '</a>' );
	}
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=wp_sc' ) ) . '">' . esc_html__( 'Settings', 'wp-secure' ) . '</a>' );
	return $links;
}

add_action( 'admin_enqueue_scripts', 'wpsc_admin_assets' );
function wpsc_admin_assets( $hook ) {
	$screen = get_current_screen();
	$ours   = 'settings_page_wp_sc' === $hook || ( $screen && in_array( $screen->post_type, wpsc_settings()['post_types'], true ) );
	if ( ! $ours ) {
		return;
	}
	wp_enqueue_style( 'wpsc-admin', WPSC_URL . 'css/admin.css', array(), WPSC_VERSION );
	wp_enqueue_script( 'wpsc-admin', WPSC_URL . 'js/admin.js', array(), WPSC_VERSION, true );
}

function wpsc_role_names() {
	return wp_roles()->get_names();
}

/* ---------- Per-post "Access" box ---------- */

add_action( 'add_meta_boxes', 'wpsc_add_metabox' );
function wpsc_add_metabox() {
	foreach ( wpsc_settings()['post_types'] as $type ) {
		add_meta_box( 'wpsc_access', __( 'Content access', 'wp-secure' ), 'wpsc_metabox', $type, 'side', 'high' );
	}
}

function wpsc_metabox( $post ) {
	$s       = wpsc_settings();
	$mode    = get_post_meta( $post->ID, '_wpsc_mode', true ) ?: 'inherit';
	$roles   = (array) get_post_meta( $post->ID, '_wpsc_roles', true );
	$message = get_post_meta( $post->ID, '_wpsc_message', true );
	$has_pw  = (bool) get_post_meta( $post->ID, '_wpsc_password', true );
	$copyoff = (bool) get_post_meta( $post->ID, '_wpsc_copy_off', true );
	$def     = isset( $s['defaults'][ $post->post_type ] ) ? $s['defaults'][ $post->post_type ] : 'none';

	wp_nonce_field( 'wpsc_save_' . $post->ID, 'wpsc_meta_nonce' );
	echo '<div class="wpsc-box"><p class="wpsc-hint">' . esc_html__( 'Who can read this?', 'wp-secure' ) . '</p>';
	foreach ( wpsc_modes() as $key => $label ) {
		if ( 'inherit' === $key ) {
			/* translators: %s: current default access label */
			$label = sprintf( __( 'Default (%s)', 'wp-secure' ), wpsc_mode_label( $def ) );
		}
		printf( '<label class="wpsc-radio"><input type="radio" name="wpsc_mode" value="%1$s" %2$s> %3$s</label>', esc_attr( $key ), checked( $mode, $key, false ), esc_html( $label ) );
	}

	echo '<div class="wpsc-sub" data-wpsc-show="roles"><strong>' . esc_html__( 'Allowed roles', 'wp-secure' ) . '</strong>';
	foreach ( wpsc_role_names() as $slug => $name ) {
		printf( '<label><input type="checkbox" name="wpsc_roles[]" value="%1$s" %2$s> %3$s</label>', esc_attr( $slug ), checked( in_array( $slug, $roles, true ), true, false ), esc_html( translate_user_role( $name ) ) );
	}
	echo '</div>';

	echo '<div class="wpsc-sub" data-wpsc-show="password"><label for="wpsc_password"><strong>' . esc_html__( 'Password', 'wp-secure' ) . '</strong></label>';
	echo '<input type="text" id="wpsc_password" name="wpsc_password" autocomplete="off" class="widefat" placeholder="' . esc_attr( $has_pw ? __( 'Leave blank to keep current password', 'wp-secure' ) : __( 'Choose a password', 'wp-secure' ) ) . '">';
	if ( ! $has_pw ) {
		echo '<p class="wpsc-warn">' . esc_html__( 'No password set yet: until you set one, nobody except editors can view this.', 'wp-secure' ) . '</p>';
	}
	echo '</div>';

	echo '<div class="wpsc-sub" data-wpsc-hide="none"><label for="wpsc_message"><strong>' . esc_html__( 'Custom message (optional)', 'wp-secure' ) . '</strong></label>';
	echo '<textarea id="wpsc_message" name="wpsc_message" rows="2" class="widefat" placeholder="' . esc_attr__( 'Shown instead of the content', 'wp-secure' ) . '">' . esc_textarea( $message ) . '</textarea></div>';

	do_action( 'wpsc_metabox_fields', $post );
	if ( ! wpsc_is_pro() ) {
		echo '<div class="wpsc-sub wpsc-proteaser"><strong>' . esc_html__( 'Pro', 'wp-secure' ) . '</strong><br><span>' . esc_html__( 'Unlock by product purchase, access windows and extra passwords.', 'wp-secure' ) . '</span> <a href="' . esc_url( add_query_arg( array( 'page' => 'wp_sc', 'tab' => 'pro' ), admin_url( 'options-general.php' ) ) ) . '">' . esc_html__( 'See Pro', 'wp-secure' ) . '</a></div>';
	}
	if ( ! empty( $s['copy']['enabled'] ) ) {
		printf( '<label class="wpsc-radio wpsc-copyoff"><input type="checkbox" name="wpsc_copy_off" value="1" %s> %s</label>', checked( $copyoff, true, false ), esc_html__( 'Allow copying on this page', 'wp-secure' ) );
	}
	echo '</div>';
}

add_action( 'save_post', 'wpsc_save_metabox', 10, 2 );
function wpsc_save_metabox( $post_id, $post ) {
	if ( ! isset( $_POST['wpsc_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpsc_meta_nonce'] ) ), 'wpsc_save_' . $post_id ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$mode = isset( $_POST['wpsc_mode'] ) ? sanitize_key( wp_unslash( $_POST['wpsc_mode'] ) ) : 'inherit';
	if ( ! array_key_exists( $mode, wpsc_modes() ) ) {
		$mode = 'inherit';
	}
	update_post_meta( $post_id, '_wpsc_mode', $mode );

	$valid = array_keys( wpsc_role_names() );
	$roles = isset( $_POST['wpsc_roles'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['wpsc_roles'] ) ), $valid ) ) : array();
	update_post_meta( $post_id, '_wpsc_roles', $roles );

	if ( ! empty( $_POST['wpsc_password'] ) ) {
		update_post_meta( $post_id, '_wpsc_password', wp_hash_password( trim( wp_unslash( $_POST['wpsc_password'] ) ) ) );
	}
	do_action( 'wpsc_save_meta', $post_id );
	update_post_meta( $post_id, '_wpsc_message', isset( $_POST['wpsc_message'] ) ? wp_kses_post( wp_unslash( $_POST['wpsc_message'] ) ) : '' );

	if ( isset( $_POST['wpsc_copy_off'] ) ) {
		update_post_meta( $post_id, '_wpsc_copy_off', 1 );
	} elseif ( ! empty( wpsc_settings()['copy']['enabled'] ) ) {
		delete_post_meta( $post_id, '_wpsc_copy_off' );
	}
}

/* ---------- "Access" column and bulk actions in post lists ---------- */

add_action( 'admin_init', 'wpsc_list_hooks' );
function wpsc_list_hooks() {
	foreach ( wpsc_settings()['post_types'] as $type ) {
		add_filter( "manage_{$type}_posts_columns", function ( $cols ) {
			$cols['wpsc_access'] = __( 'Access', 'wp-secure' );
			return $cols;
		} );
		add_action( "manage_{$type}_posts_custom_column", function ( $col, $id ) {
			if ( 'wpsc_access' !== $col ) {
				return;
			}
			$rule = wpsc_rule( $id );
			printf( '<span class="wpsc-badge wpsc-badge-%1$s">%2$s</span>', esc_attr( $rule['mode'] ), esc_html( wpsc_mode_label( $rule['mode'] ) ) );
		}, 10, 2 );
		add_filter( "bulk_actions-edit-{$type}", function ( $a ) {
			$a['wpsc_login']   = __( 'Access: members only', 'wp-secure' );
			$a['wpsc_none']    = __( 'Access: make public', 'wp-secure' );
			$a['wpsc_inherit'] = __( 'Access: use default', 'wp-secure' );
			return $a;
		} );
		add_filter( "handle_bulk_actions-edit-{$type}", function ( $redirect, $action, $ids ) {
			if ( ! in_array( $action, array( 'wpsc_login', 'wpsc_none', 'wpsc_inherit' ), true ) ) {
				return $redirect;
			}
			$n = 0;
			foreach ( $ids as $id ) {
				if ( current_user_can( 'edit_post', $id ) ) {
					update_post_meta( $id, '_wpsc_mode', substr( $action, 5 ) );
					$n++;
				}
			}
			return add_query_arg( 'wpsc_bulk', $n, $redirect );
		}, 10, 3 );
	}
}

add_action( 'admin_notices', 'wpsc_bulk_notice' );
function wpsc_bulk_notice() {
	if ( isset( $_GET['wpsc_bulk'] ) ) {
		/* translators: %d: number of items */
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'Access updated for %d item.', 'Access updated for %d items.', absint( $_GET['wpsc_bulk'] ), 'wp-secure' ), absint( $_GET['wpsc_bulk'] ) ) ) . '</p></div>';
	}
}

/* ---------- Settings page ---------- */

add_action( 'admin_post_wpsc_save', 'wpsc_save_settings' );
function wpsc_save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'wp-secure' ) );
	}
	check_admin_referer( 'wpsc_save_settings' );
	$tab = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : 'protection';
	$s   = get_option( 'wpsc_settings', array() );
	$s   = is_array( $s ) ? $s : array();
	$p   = wp_unslash( $_POST );

	if ( 'protection' === $tab ) {
		$types = array_keys( wpsc_public_types() );
		$s['post_types'] = isset( $p['post_types'] ) ? array_values( array_intersect( (array) $p['post_types'], $types ) ) : array();
		$s['defaults']   = array();
		foreach ( $s['post_types'] as $t ) {
			$m = isset( $p['defaults'][ $t ] ) ? sanitize_key( $p['defaults'][ $t ] ) : 'none';
			$s['defaults'][ $t ] = in_array( $m, array( 'none', 'login', 'roles' ), true ) ? $m : 'none';
		}
		$s['default_roles'] = isset( $p['default_roles'] ) ? array_values( array_intersect( (array) $p['default_roles'], array_keys( wpsc_role_names() ) ) ) : array();
		$s['teaser']        = empty( $p['teaser'] ) ? 0 : 1;
		$s['teaser_words']  = isset( $p['teaser_words'] ) ? max( 5, min( 200, absint( $p['teaser_words'] ) ) ) : 40;
		$s['admin_bypass']  = empty( $p['admin_bypass'] ) ? 0 : 1;
		foreach ( array( 'message_login', 'message_denied', 'message_password' ) as $k ) {
			$s[ $k ] = isset( $p[ $k ] ) ? wp_kses_post( $p[ $k ] ) : '';
		}
	} elseif ( 'copy' === $tab ) {
		$c = array();
		foreach ( array( 'enabled', 'right_click', 'select', 'copy_keys', 'drag', 'devtools', 'print', 'notice' ) as $k ) {
			$c[ $k ] = empty( $p['copy'][ $k ] ) ? 0 : 1;
		}
		$c['scope']       = ( isset( $p['copy']['scope'] ) && 'protected' === $p['copy']['scope'] ) ? 'protected' : 'all';
		$c['notice_text'] = isset( $p['copy']['notice_text'] ) ? sanitize_text_field( $p['copy']['notice_text'] ) : '';
		$s['copy']        = $c;
	}
	update_option( 'wpsc_settings', $s );
	do_action( 'wpsc_settings_saved' );
	wp_safe_redirect( add_query_arg( array( 'page' => 'wp_sc', 'tab' => $tab, 'saved' => 1 ), admin_url( 'options-general.php' ) ) );
	exit;
}

function wpsc_public_types() {
	$types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $types['attachment'] );
	return $types;
}

function wpsc_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'wp-secure' ) );
	}
	$tabs = array(
		'protection' => __( 'Content protection', 'wp-secure' ),
		'copy'       => __( 'Copy protection', 'wp-secure' ),
		'list'       => __( 'Protected content', 'wp-secure' ),
	);
	if ( ! wpsc_is_pro() ) {
		$tabs['pro'] = __( 'Go Pro', 'wp-secure' );
	}
	$tabs = apply_filters( 'wpsc_tabs', $tabs );
	$tab = isset( $_GET['tab'] ) && isset( $tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'protection';

	echo '<div class="wrap wpsc"><h1>' . esc_html__( 'WP Secure Content', 'wp-secure' ) . ( wpsc_is_pro() ? ' <span class="wpsc-badge wpsc-badge-roles">PRO</span>' : '' ) . '</h1>';
	if ( isset( $_GET['saved'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'wp-secure' ) . '</p></div>';
	}
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $tabs as $key => $label ) {
		printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( add_query_arg( array( 'page' => 'wp_sc', 'tab' => $key ), admin_url( 'options-general.php' ) ) ), $key === $tab ? 'nav-tab-active' : '', esc_html( $label ) );
	}
	echo '</nav>';
	if ( function_exists( 'wpsc_tab_' . $tab ) ) {
		call_user_func( 'wpsc_tab_' . $tab );
	} else {
		do_action( 'wpsc_render_tab_' . $tab );
	}
	echo '</div>';
}

function wpsc_form_open( $tab ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wpsc_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
	wp_nonce_field( 'wpsc_save_settings' );
}

function wpsc_tab_protection() {
	$s = wpsc_settings();
	echo '<p class="wpsc-lead">' . esc_html__( 'Choose which content types can be locked, and what happens by default. You can override any single post, page or product from its edit screen (look for the "Content access" box).', 'wp-secure' ) . '</p>';
	wpsc_form_open( 'protection' );

	echo '<div class="wpsc-card"><h2>' . esc_html__( '1. Content types and defaults', 'wp-secure' ) . '</h2><table class="widefat striped wpsc-types"><thead><tr><th>' . esc_html__( 'Enable', 'wp-secure' ) . '</th><th>' . esc_html__( 'Content type', 'wp-secure' ) . '</th><th>' . esc_html__( 'Default access', 'wp-secure' ) . '</th></tr></thead><tbody>';
	foreach ( wpsc_public_types() as $slug => $obj ) {
		$on  = in_array( $slug, $s['post_types'], true );
		$def = isset( $s['defaults'][ $slug ] ) ? $s['defaults'][ $slug ] : 'none';
		echo '<tr><td><input type="checkbox" name="post_types[]" value="' . esc_attr( $slug ) . '" ' . checked( $on, true, false ) . '></td><td>' . esc_html( $obj->labels->name ) . '</td><td><select name="defaults[' . esc_attr( $slug ) . ']" class="wpsc-default">';
		foreach ( array( 'none' => __( 'Public', 'wp-secure' ), 'login' => __( 'Members only', 'wp-secure' ), 'roles' => __( 'Specific roles', 'wp-secure' ) ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $def, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
	}
	echo '</tbody></table>';
	echo '<div class="wpsc-roles" id="wpsc-default-roles"><strong>' . esc_html__( 'Roles allowed when a default is "Specific roles"', 'wp-secure' ) . '</strong><div>';
	foreach ( wpsc_role_names() as $slug => $name ) {
		echo '<label><input type="checkbox" name="default_roles[]" value="' . esc_attr( $slug ) . '" ' . checked( in_array( $slug, (array) $s['default_roles'], true ), true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . '</label>';
	}
	echo '</div></div></div>';

	echo '<div class="wpsc-card"><h2>' . esc_html__( '2. What visitors see', 'wp-secure' ) . '</h2>';
	echo '<p><label><input type="checkbox" name="teaser" value="1" ' . checked( $s['teaser'], 1, false ) . '> ' . esc_html__( 'Show a short preview (teaser) above the lock message', 'wp-secure' ) . '</label> ';
	echo '<input type="number" name="teaser_words" min="5" max="200" value="' . esc_attr( $s['teaser_words'] ) . '" class="small-text"> ' . esc_html__( 'words', 'wp-secure' ) . '</p>';
	$msgs = array(
		'message_login'    => __( 'Message for logged-out visitors', 'wp-secure' ),
		'message_denied'   => __( 'Message when the role is not allowed', 'wp-secure' ),
		'message_password' => __( 'Message above the password box', 'wp-secure' ),
	);
	foreach ( $msgs as $k => $label ) {
		echo '<p><label for="' . esc_attr( $k ) . '"><strong>' . esc_html( $label ) . '</strong></label><br><textarea id="' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" rows="2" class="large-text">' . esc_textarea( $s[ $k ] ) . '</textarea></p>';
	}
	echo '</div>';

	echo '<div class="wpsc-card"><h2>' . esc_html__( '3. Exceptions', 'wp-secure' ) . '</h2><label><input type="checkbox" name="admin_bypass" value="1" ' . checked( $s['admin_bypass'], 1, false ) . '> ' . esc_html__( 'Always let administrators, and editors of a post, see it (and skip copy protection)', 'wp-secure' ) . '</label></div>';

	echo '<div class="wpsc-card"><h2>' . esc_html__( 'Protect just part of a page', 'wp-secure' ) . '</h2><p>' . esc_html__( 'Wrap anything in a shortcode:', 'wp-secure' ) . '</p><code>[wpsc_protect]Members only text[/wpsc_protect]</code><br><code>[wpsc_protect roles="subscriber,customer" message="Customers only."]...[/wpsc_protect]</code></div>';
	submit_button( __( 'Save changes', 'wp-secure' ) );
	echo '</form>';
}

function wpsc_tab_copy() {
	$c = wpsc_settings()['copy'];
	echo '<p class="wpsc-lead">' . esc_html__( 'Discourage casual copying of your text and images. This only deters ordinary visitors; anyone technical can still get around it, so use "Content protection" for anything truly private.', 'wp-secure' ) . '</p>';
	wpsc_form_open( 'copy' );
	echo '<div class="wpsc-card"><p><label class="wpsc-switch"><input type="checkbox" name="copy[enabled]" value="1" ' . checked( $c['enabled'], 1, false ) . '> <strong>' . esc_html__( 'Turn on copy protection', 'wp-secure' ) . '</strong></label></p>';
	echo '<p><strong>' . esc_html__( 'Where', 'wp-secure' ) . '</strong><br><label><input type="radio" name="copy[scope]" value="all" ' . checked( $c['scope'], 'all', false ) . '> ' . esc_html__( 'Whole site', 'wp-secure' ) . '</label> &nbsp; <label><input type="radio" name="copy[scope]" value="protected" ' . checked( $c['scope'], 'protected', false ) . '> ' . esc_html__( 'Only on content that has an access rule', 'wp-secure' ) . '</label></p>';
	echo '<p><strong>' . esc_html__( 'Block', 'wp-secure' ) . '</strong></p><div class="wpsc-checks">';
	$opts = array(
		'right_click' => __( 'Right-click menu', 'wp-secure' ),
		'select'      => __( 'Text selection', 'wp-secure' ),
		'copy_keys'   => __( 'Copy / cut / select-all shortcuts', 'wp-secure' ),
		'drag'        => __( 'Dragging images and text', 'wp-secure' ),
		'devtools'    => __( 'View-source, save and developer-tools shortcuts', 'wp-secure' ),
		'print'       => __( 'Printing', 'wp-secure' ),
	);
	foreach ( $opts as $k => $l ) {
		echo '<label><input type="checkbox" name="copy[' . esc_attr( $k ) . ']" value="1" ' . checked( $c[ $k ], 1, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	echo '</div><p><label><input type="checkbox" name="copy[notice]" value="1" ' . checked( $c['notice'], 1, false ) . '> ' . esc_html__( 'Show a small notice when something is blocked:', 'wp-secure' ) . '</label> <input type="text" name="copy[notice_text]" value="' . esc_attr( $c['notice_text'] ) . '" class="regular-text"></p>';
	echo '<p class="description">' . esc_html__( 'Forms and text fields always keep working. To allow copying on one page, tick "Allow copying on this page" in its Content access box.', 'wp-secure' ) . '</p></div>';
	submit_button( __( 'Save changes', 'wp-secure' ) );
	echo '</form>';
}

function wpsc_tab_list() {
	$s   = wpsc_settings();
	$ids = $s['post_types'] ? get_posts( array(
		'post_type'      => $s['post_types'],
		'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
		'posts_per_page' => 1000,
		'fields'         => 'ids',
		'orderby'        => 'type title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	) ) : array();
	$rows = array();
	foreach ( $ids as $id ) {
		$rule = wpsc_rule( $id );
		if ( 'none' !== $rule['mode'] ) {
			$rows[ $id ] = $rule;
		}
	}
	if ( ! $s['post_types'] ) {
		echo '<div class="wpsc-card"><p>' . esc_html__( 'No content types are enabled yet. Turn some on in "Content protection".', 'wp-secure' ) . '</p></div>';
		return;
	}
	if ( ! $rows ) {
		echo '<div class="wpsc-card wpsc-empty"><h2>' . esc_html__( 'Nothing is protected yet', 'wp-secure' ) . '</h2><p>' . esc_html__( 'Open any post, page or product and use the "Content access" box, or select several in a list and use Bulk actions → "Access: members only". You can also set a default for a whole content type in "Content protection".', 'wp-secure' ) . '</p></div>';
		return;
	}
	echo '<p class="wpsc-lead">' . esc_html( sprintf( _n( '%d item is protected.', '%d items are protected.', count( $rows ), 'wp-secure' ), count( $rows ) ) ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Title', 'wp-secure' ) . '</th><th>' . esc_html__( 'Type', 'wp-secure' ) . '</th><th>' . esc_html__( 'Access', 'wp-secure' ) . '</th><th>' . esc_html__( 'Set by', 'wp-secure' ) . '</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $id => $rule ) {
		$detail = '';
		if ( 'roles' === $rule['mode'] && $rule['roles'] ) {
			$detail = ': ' . implode( ', ', array_map( 'esc_html', $rule['roles'] ) );
		}
		echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ?: __( '(no title)', 'wp-secure' ) ) . '</a></td><td>' . esc_html( get_post_type_object( get_post_type( $id ) )->labels->singular_name ) . '</td>';
		echo '<td><span class="wpsc-badge wpsc-badge-' . esc_attr( $rule['mode'] ) . '">' . esc_html( wpsc_mode_label( $rule['mode'] ) ) . '</span>' . $detail . '</td>';
		echo '<td>' . esc_html( 'post' === $rule['source'] ? __( 'This item', 'wp-secure' ) : __( 'Type default', 'wp-secure' ) ) . '</td>';
		echo '<td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html__( 'Edit', 'wp-secure' ) . '</a> | <a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'wp-secure' ) . '</a></td></tr>';
	}
	echo '</tbody></table>';
}

/* ---------- "Go Pro" tab (free version only) ---------- */

function wpsc_tab_pro() {
	$features = array(
		__( 'Unlock by purchase', 'wp-secure' )      => __( 'Content opens for customers who bought a chosen WooCommerce product. Locked pages show buy buttons.', 'wp-secure' ),
		__( 'Access windows', 'wp-secure' )          => __( 'Set a start and end date per item: schedule a release or let access expire automatically.', 'wp-secure' ),
		__( 'Multiple passwords', 'wp-secure' )      => __( 'Give different clients or groups their own password for the same content, and revoke one without affecting the rest.', 'wp-secure' ),
		__( 'Category and term rules', 'wp-secure' ) => __( 'Lock everything in a category, tag or product category with a single rule.', 'wp-secure' ),
	);
	echo '<div class="wpsc-card wpsc-pro"><h2>' . esc_html__( 'WP Secure Content Pro', 'wp-secure' ) . '</h2><p class="wpsc-lead">' . esc_html__( 'Turn protected content into a membership or paid-content business.', 'wp-secure' ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Feature', 'wp-secure' ) . '</th><th>' . esc_html__( 'Free', 'wp-secure' ) . '</th><th>Pro</th></tr></thead><tbody>';
	$free = array( __( 'Members-only, role and password protection', 'wp-secure' ), __( 'Defaults, bulk actions and protected list', 'wp-secure' ), __( 'REST, excerpt and WooCommerce purchase protection', 'wp-secure' ), __( 'Shortcode and copy protection', 'wp-secure' ) );
	foreach ( $free as $f ) {
		echo '<tr><td>' . esc_html( $f ) . '</td><td>&#10003;</td><td>&#10003;</td></tr>';
	}
	foreach ( $features as $name => $desc ) {
		echo '<tr><td><strong>' . esc_html( $name ) . '</strong><br><span class="description">' . esc_html( $desc ) . '</span></td><td>&mdash;</td><td>&#10003;</td></tr>';
	}
	echo '</tbody></table><p><a class="button button-primary button-hero" href="' . esc_url( wpsc_upgrade_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Pro', 'wp-secure' ) . '</a></p>';
	echo '<p class="description">' . esc_html__( 'Already bought Pro? Copy the pro folder it contains into this plugin folder and the features switch on automatically.', 'wp-secure' ) . '</p></div>';
}
