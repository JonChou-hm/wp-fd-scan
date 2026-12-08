<?php
if (! defined('ABSPATH')) exit; // Exit if accessed directly

if (!class_exists('USERPRSH_Admin')) {

    class USERPRSH_Admin
    {
        /**
        * Main function to initialize the plugin and register shortcodes.
        */
        public function userprsh_profile_shortcodes_init() {

            // Define all shortcodes and their properties
            $shortcodes_config = array(
                'userprsh_id'           => array('property' => 'ID', 'label' => 'User ID'),
                'userprsh_login'        => array('property' => 'user_login', 'label' => 'Username'),
                'userprsh_email'        => array('property' => 'user_email', 'label' => 'Email'),
                'userprsh_firstname'    => array('property' => 'first_name', 'label' => 'First Name'),
                'userprsh_lastname'     => array('property' => 'last_name', 'label' => 'Last Name'),
                'userprsh_nicename'     => array('property' => 'user_nicename', 'label' => 'Nicename'),
                'userprsh_display'      => array('property' => 'display_name', 'label' => 'Display Name'),
                'userprsh_display_name' => array('property' => 'display_name', 'label' => 'Display Name', 'is_alias' => TRUE),
                'userprsh_registered'   => array('property' => 'user_registered', 'label' => 'User Registration Date'),
                'userprsh_url'          => array('property' => 'user_url', 'label' => 'User URL'),
                'userprsh_website'      => array('property' => 'user_url', 'label' => 'User Website', 'is_alias' => TRUE),
                'userprsh_description'  => array('property' => 'user_description', 'label' => 'User Description'),
                'userprsh_bio'          => array('property' => 'user_description', 'label' => 'User Bio', 'is_alias' => TRUE)
            );

            // Register general user data shortcodes
            foreach ($shortcodes_config as $tag => $config) {
                add_shortcode( $tag, array($this, 'userprsh_display_user_data'));
            }

            add_shortcode('userprsh_meta', array($this, 'userprsh_display_user_meta'));
            add_shortcode('userprsh_avatar', array($this, 'userprsh_display_user_avatar'));
            add_shortcode('userprsh_avatar_url', array($this, 'userprsh_display_user_avatar_url'));
        }

        /**
         * Callback for general user data shortcodes (e.g., [userprsh_id], [userprsh_login])
         *
         * @param array  $atts    Shortcode attributes.
         * @param string $content Shortcode content.
         * @param string $tag     Shortcode tag.
         * @return string User data or empty string.
         */
        public function userprsh_display_user_data($atts, $content, $tag)
        {
            $atts = shortcode_atts(array(
                'id' => null, // Default to null, will be set to current user if not provided
            ), $atts, $tag);

            $user_id = $atts['id'];

            // If no ID is provided, use the current logged-in user's ID
            if (empty($user_id) && is_user_logged_in()) {
                $user_id = get_current_user_id();
            }

            // If still no valid user ID, return empty
            if (empty($user_id) || ! absint($user_id)) {
                return '';
            }

            $userdata = get_userdata($user_id);

            if (! $userdata) {
                return ''; // User not found
            }

            // Map shortcode tag to user property
            $shortcodes_map = array(
                'userprsh_id'           => 'ID',
                'userprsh_login'        => 'user_login',
                'userprsh_email'        => 'user_email',
                'userprsh_firstname'    => 'first_name',
                'userprsh_lastname'     => 'last_name',
                'userprsh_nicename'     => 'user_nicename',
                'userprsh_display'      => 'display_name',
                'userprsh_display_name' => 'display_name', // Alias
                'userprsh_registered'   => 'user_registered',
                'userprsh_url'          => 'user_url',
                'userprsh_website'      => 'user_url', // Alias
                'userprsh_description'  => 'user_description',
                'userprsh_bio'          => 'user_description', // Alias
            );

            $property = isset($shortcodes_map[$tag]) ? $shortcodes_map[$tag] : false;

            if ($property && isset($userdata->$property)) {
                return $userdata->$property;
            }

            return '';
        }

        /**
         * Callback for the [user_meta] shortcode.
         *
         * @param array $atts Shortcode attributes.
         * @return string User meta value or empty string.
         */
        public function userprsh_display_user_meta($atts){

            $atts = shortcode_atts(array(
                'id'  => null,
                'key' => '',
            ), $atts, 'userprsh_meta');

            $user_id = $atts['id'];
            $meta_key = $atts['key'];

            if (empty($user_id) && is_user_logged_in()) {
                $user_id = get_current_user_id();
            }

            if (empty($user_id) || ! absint($user_id) || empty($meta_key)) {
                return '';
            }

            return get_user_meta($user_id, $meta_key, true);
        }

        /**
         * Callback for the [userprsh_avatar] shortcode.
         *
         * @param array $atts Shortcode attributes.
         * @return string HTML for user avatar or empty string.
         */
        public function userprsh_display_user_avatar($atts) {
            $atts = shortcode_atts(array(
                'id'   => null,
                'size' => 96, // Default avatar size
            ), $atts, 'userprsh_avatar');

            $user_id = $atts['id'];

            if (empty($user_id) && is_user_logged_in()) {
                $user_id = get_current_user_id();
            }

            if (empty($user_id) || ! absint($user_id)) {
                return '';
            }

            $userdata = get_userdata($user_id);

            if ($userdata) {
                return get_avatar($userdata->user_email, $atts['size']);
            }

            return '';
        }

        /**
         * Callback for the [userprsh_avatar_url] shortcode.
         *
         * @param array $atts Shortcode attributes.
         * @return string URL of user avatar or empty string.
         */
        public function userprsh_display_user_avatar_url($atts)
        {
            $atts = shortcode_atts(array(
                'id'   => null,
                'size' => 500, // Default avatar URL size
            ), $atts, 'userprsh_avatar_url');

            $user_id = $atts['id'];

            if (empty($user_id) && is_user_logged_in()) {
                $user_id = get_current_user_id();
            }

            if (empty($user_id) || ! absint($user_id)) {
                return '';
            }

            $userdata = get_userdata($user_id);

            if ($userdata) {
                return get_avatar_url($userdata->user_email, array('size' => $atts['size']));
            }

            return '';
        }

    }
}
