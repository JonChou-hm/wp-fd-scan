<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register the top-level Origin Layout Manager admin menu.
 *
 * The existing template post type is attached to this menu without changing
 * its post type key, stored posts, or post meta.
 */
function kodealaolm_register_admin_menu()
{
    add_menu_page(
        __('Origin Layout Manager', 'origin-layouts-manager'),
        __('Origin Layout Manager', 'origin-layouts-manager'),
        'edit_posts',
        'edit.php?post_type=kodealaolm-templates',
        '',
        'dashicons-layout',
        58
    );
}

add_action('admin_menu', 'kodealaolm_register_admin_menu', 9);

// Register a custom post type for Origin Templates
function kodeala_olm_custom_post_type()
{

    // Define labels for the post type
    $labels = array(
        'name' => _x('Origin Templates', 'Post Type General Name', 'origin-layouts-manager'),
        'singular_name' => _x('Origin Template', 'Post Type Singular Name', 'origin-layouts-manager'),
        'menu_name' => __('Origin Templates', 'origin-layouts-manager'),
        'all_items' => __('Origin Templates', 'origin-layouts-manager'),
        'view_item' => __('View Template', 'origin-layouts-manager'),
        'add_new_item' => __('Add New Template', 'origin-layouts-manager'),
        'add_new' => __('Add New', 'origin-layouts-manager'),
        'edit_item' => __('Edit Template', 'origin-layouts-manager'),
        'update_item' => __('Update Template', 'origin-layouts-manager'),
        'search_items' => __('Search Template', 'origin-layouts-manager'),
        'not_found' => __('Not Found', 'origin-layouts-manager'),
        'not_found_in_trash' => __('Not found in Trash', 'origin-layouts-manager'),
    );

    // Define the arguments for the post type
    $args = array(
        'label' => __('Origin Templates', 'origin-layouts-manager'),
        'description' => __('Templates for Site Origin Page Builder', 'origin-layouts-manager'),
        'labels' => $labels,
        'supports' => array('title', 'editor', 'thumbnail'),
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => 'edit.php?post_type=kodealaolm-templates',
        'menu_position' => 50,
        'show_in_admin_bar' => false,
        'show_in_nav_menus' => false,
        'can_export' => true,
        'has_archive' => false,
        'exclude_from_search' => false,
        'publicly_queryable' => false,
        'capability_type' => 'post',
        'rewrite' => array(
            'slug' => 'kodealaolm-templates',
            'with_front' => false
        ),
        'show_in_rest' => false,
    );

    // Register the custom post type
    register_post_type('kodealaolm-templates', $args);
}

add_action('init', 'kodeala_olm_custom_post_type');

// Add a custom metabox to the post type
function kodeala_olm_add_custom_field_metabox()
{
    add_meta_box(
        'kodeala_olm_description',
        'Layout Description',
        'kodeala_olm_render_description_metabox',
        'kodealaolm-templates',
        'normal',
        'default'
    );
}

add_action('add_meta_boxes', 'kodeala_olm_add_custom_field_metabox');

// Render the content of the custom metabox
function kodeala_olm_render_description_metabox($post)
{

    // Retrieve existing description data
    $description = get_post_meta($post->ID, 'kodeala_olm_description', true);

    // Add a nonce field for verification
    wp_nonce_field('kodeala_olm_save_description', 'kodeala_olm_description_nonce');

    ?>
    <textarea id="kodeala_olm_description" name="kodeala_olm_description" rows="5"
              style="width:100%;"><?php echo esc_textarea($description); ?></textarea>
    <?php
}

// Save the data entered in the custom metabox
function kodeala_olm_save_description_metabox($post_id)
{

    // Ensure the post type is the correct one
    if ('kodealaolm-templates' !== get_post_type($post_id)) {
        return $post_id;
    }

    // Verify nonce and prevent unauthorized access
    if (!isset($_POST['kodeala_olm_description_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['kodeala_olm_description_nonce'])), 'kodeala_olm_save_description')) {
        return $post_id;
    }

    // Prevent saving during autosave
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return $post_id;
    }

    // Check user permissions
    if (!current_user_can('edit_post', $post_id)) {
        return $post_id;
    }

    // Save or update the description data
    if (isset($_POST['kodeala_olm_description'])) {
        $description = sanitize_textarea_field(wp_unslash($_POST['kodeala_olm_description']));
        update_post_meta($post_id, 'kodeala_olm_description', $description);
    }

    return $post_id;
}

add_action('save_post_kodealaolm-templates', 'kodeala_olm_save_description_metabox');
?>
