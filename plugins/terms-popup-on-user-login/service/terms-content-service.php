<?php
class TPUL_Terms_Content_Service {
    public static function get_the_default_terms_content($do_shortcode = false) {

        $modal_options = new TPUL_Modal_Options();
        $terms_options_data = $modal_options->get_options();

        $license_key_handler = new TPUL_LicenseKeyHandler(new TPUL_LicsenseKeyDataProvider());
        $license_is_active = $license_key_handler->is_active();


        $content_from_url = $modal_options->get_content_from_url();
        if (!empty($content_from_url) && $license_is_active) {
            $url = $terms_options_data['terms_modal_content_from_url'];
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $content = curl_exec($ch);
            curl_close($ch);
            return wpautop(wp_kses($content, self::__get_body_allowed_html()));
        }

        $content_page_id = $modal_options->get_terms_modal_pageid();
        if (!empty($content_page_id) && $license_is_active) {
            $post_content = get_post($content_page_id);
            $content = $post_content->post_content;
            if ($do_shortcode) {
                return do_shortcode(wpautop(wp_kses_post($content)));
            }
            return wpautop(wp_kses_post($content, self::__get_body_allowed_html()));
        }

        $content = $terms_options_data['terms_modal_content'];
        if ($license_is_active) {
            return wpautop(wp_kses($content, self::__get_body_allowed_html()));
        }
        return wpautop(wp_kses_post($content));
    }

    /**
     * Get hash for terms content tracking
     * 
     * NOTE: This method now uses version-only hashing instead of content+version
     * to prevent the popup from showing on every content change. This ensures
     * users only need to re-accept when the version changes, not when content
     * is updated within the same version.
     * 
     * @return string Hash based on version only
     */
    public static function get_default_terms_content_hash() {
        // Use version-only hash instead of content+version to prevent popup on every content change
        $version = self::get_default_terms_content_version();
        return TPUL_Text_Hash_Utility::get_hash_from_text($version);
    }

    public static function get_default_terms_content_version() {
        $modal_options = new TPUL_Modal_Options();
        // Use the saved version only. Do not fill in the "0.0.1" default from
        // get_options(): that value is not what acceptance records are stored with
        // when the admin has never set a version, and it makes the popup return
        // on every page after Accept (2.1.1 / 2.1.2).
        return $modal_options->get_terms_version();
    }

    /**
     * Whether two stored version strings refer to the same terms.
     *
     * An unset version is stored as an empty string. 2.1.1 and 2.1.2 also
     * compared that unset version against the placeholder "0.0.1".
     */
    public static function versions_refer_to_same_terms($stored_version, $current_version) {
        $stored_version = trim((string) $stored_version);
        $current_version = trim((string) $current_version);

        if ($stored_version === $current_version) {
            return true;
        }

        $unset_versions = array('', '0.0.1');
        return in_array($stored_version, $unset_versions, true) && in_array($current_version, $unset_versions, true);
    }


    public static function __get_body_allowed_html() {

        $allowed_tags = array(
            'a' => array(
                'class' => array(),
                'href'  => array(),
                'rel'   => array(),
                'title' => array(),
            ),
            'b' => array(
                'class' => array(),
                'title' => array(),
                'style' => array(),
            ),
            'blockquote' => array(
                'cite'  => array(),
            ),
            'cite' => array(
                'title' => array(),
            ),
            'code' => array(),
            'div' => array(
                'class' => array(),
                'title' => array(),
                'style' => array(),
            ),
            'dl' => array(),
            'dt' => array(),
            'em' => array(),
            'h1' => array(),
            'h2' => array(),
            'h3' => array(),
            'h4' => array(),
            'h5' => array(),
            'h6' => array(),
            'i' => array(),
            'img' => array(
                'alt'    => array(),
                'class'  => array(),
                'height' => array(),
                'src'    => array(),
                'width'  => array(),
            ),
            'li' => array(
                'class' => array(),
            ),
            'ol' => array(
                'class' => array(),
            ),
            'p' => array(
                'class' => array(),
            ),
            'span' => array(
                'class' => array(),
                'title' => array(),
                'style' => array(),
            ),
            'strong' => array(),
            'ul' => array(
                'class' => array(),
            ),
        );

        return $allowed_tags;
    }
}
