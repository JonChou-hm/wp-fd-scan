<?php
namespace LSDPACCON\PTypes;

use LSDPACCON\Base;

class Inquiry extends Base
{
    public $PT;

    public function __construct()
    {
        $this->PT = Base::PTYPE_INQUIRY;
    }

    public function init()
    {
        // Register Post Type
        add_action('init', [$this, 'register_post_type']);

        // Metaboxes
        add_action('add_meta_boxes', [$this, 'register_metaboxes'], 10, 2);

        add_filter('manage_' . $this->PT . '_posts_columns', [$this, 'filter_columns']);
        add_action('manage_' . $this->PT . '_posts_custom_column', [$this, 'filter_columns_content'], 10, 2);

        // Save Inquiry
        add_action('lsd_contact_owner', [$this, 'listing']);
        add_action('lsd_profile_contact', [$this, 'profile']);
    }

    public function register_post_type()
    {
        $args = [
            'labels' => [
                'name' => esc_html__('Inquiries', 'listdom-connect'),
                'singular_name' => esc_html__('Inquiry', 'listdom-connect'),
                'add_new' => esc_html__('Add Inquiry', 'listdom-connect'),
                'add_new_item' => esc_html__('Add New Inquiry', 'listdom-connect'),
                'edit_item' => esc_html__('Edit Inquiry', 'listdom-connect'),
                'new_item' => esc_html__('New Inquiry', 'listdom-connect'),
                'view_item' => esc_html__('View Inquiry', 'listdom-connect'),
                'view_items' => esc_html__('View Inquiries', 'listdom-connect'),
                'search_items' => esc_html__('Search Inquiries', 'listdom-connect'),
                'not_found' => esc_html__('No inquiries found!', 'listdom-connect'),
                'not_found_in_trash' => esc_html__('No inquiries found in Trash!', 'listdom-connect'),
                'all_items' => esc_html__('All Inquiries', 'listdom-connect'),
                'archives' => esc_html__('Inquiry Archives', 'listdom-connect'),
            ],
            'public' => false,
            'has_archive' => false,
            'show_ui' => true,
            'show_in_menu' => false,
            'show_in_rest' => false,
            'supports' => ['title'],
            'capabilities' => [
                'create_posts' => 'do_not_allow',
                'edit_post' => 'manage_options',
                'read_post' => 'manage_options',
                'delete_post' => 'manage_options',
                'edit_posts' => 'manage_options',
                'edit_others_posts' => 'manage_options',
                'delete_posts' => 'manage_options',
                'publish_posts' => 'manage_options',
                'read_private_posts' => 'manage_options',
            ],
        ];

        register_post_type($this->PT, apply_filters('lsdaddcon_ptype_inquiry_args', $args));
    }

    public function filter_columns($columns)
    {
        // Move the date column to the end
        $date = $columns['date'];
        unset($columns['date']);

        $columns['source'] = esc_html__('Source', 'listdom-connect');
        $columns['date'] = $date;

        return $columns;
    }

    public function filter_columns_content($column_name, $post_id)
    {
        if ($column_name == 'source')
        {
            $source = get_post_meta($post_id, 'lsd_source', true);
            if (!trim($source)) $source = 'listing';

            echo '<strong>' . esc_html(ucfirst($source)) . '</strong>';
        }
    }

    public function register_metaboxes()
    {
        add_meta_box('lsdaddcon_metabox_details', esc_html__('Inquiry', 'listdom-connect'), [$this, 'metabox_details'], $this->PT, 'normal', 'high');
    }

    public function metabox_details($post)
    {
        // Generate output
        include $this->include_html_file('metabox.php', ['return_path' => true]);
    }

    public function listing(array $data = [])
    {
        // Data
        $name = $data['name'] ?? '';
        $email = $data['email'] ?? '';
        $phone = $data['phone'] ?? '';
        $message = $data['message'] ?? '';
        $listing_id = $data['post_id'] ?? 0;

        // No enough data
        if (!$email || !$listing_id) return 0;

        // Listing
        $listing = get_post($listing_id);

        // Invalid Listing
        if ($listing->post_type !== \LSD_Base::PTYPE_LISTING) return 0;

        $sender_id = get_current_user_id();
        $receiver_id = $listing->post_author;

        // Save Inquiry Post
        $inquiry_id = wp_insert_post([
            'post_type' => Base::PTYPE_INQUIRY,
            'post_title' => $email . ' - ' . $listing->post_title,
            'post_content' => $message,
            'post_status' => 'publish',
            'post_author' => $receiver_id,
        ]);

        // Metadata
        update_post_meta($inquiry_id, 'lsd_name', $name);
        update_post_meta($inquiry_id, 'lsd_email', $email);
        update_post_meta($inquiry_id, 'lsd_phone', $phone);
        update_post_meta($inquiry_id, 'lsd_message', $message);
        update_post_meta($inquiry_id, 'lsd_source', 'listing');
        update_post_meta($inquiry_id, 'lsd_listing', $listing_id);
        update_post_meta($inquiry_id, 'lsd_sender_id', $sender_id);
        update_post_meta($inquiry_id, 'lsd_receiver_id', $receiver_id);

        return $inquiry_id;
    }

    public function profile(array $data = [])
    {
        // Data
        $name = $data['name'] ?? '';
        $email = $data['email'] ?? '';
        $phone = $data['phone'] ?? '';
        $message = $data['message'] ?? '';
        $user_id = $data['user_id'] ?? 0;

        // Not enough data
        if (!$email || !$user_id) return 0;

        // Get User
        $user = get_userdata($user_id);

        // Invalid user
        if (!$user) return 0;

        $sender_id = get_current_user_id();
        $receiver_id = $user->ID;

        // Save Inquiry Post
        $inquiry_id = wp_insert_post([
            'post_type'    => Base::PTYPE_INQUIRY,
            'post_title'   => $email . ' - ' .sprintf(esc_html__('Inquiry to %s', 'listdom-connect'), $user->display_name),
            'post_content' => $message,
            'post_status'  => 'publish',
            'post_author'  => $receiver_id,
        ]);

        if (is_wp_error($inquiry_id)) return 0;

        // Metadata
        update_post_meta($inquiry_id, 'lsd_name', $name);
        update_post_meta($inquiry_id, 'lsd_email', $email);
        update_post_meta($inquiry_id, 'lsd_phone', $phone);
        update_post_meta($inquiry_id, 'lsd_message', $message);
        update_post_meta($inquiry_id, 'lsd_source', 'profile');
        update_post_meta($inquiry_id, 'lsd_user', $receiver_id);
        update_post_meta($inquiry_id, 'lsd_sender_id', $sender_id);
        update_post_meta($inquiry_id, 'lsd_receiver_id', $receiver_id);

        return $inquiry_id;
    }
}
