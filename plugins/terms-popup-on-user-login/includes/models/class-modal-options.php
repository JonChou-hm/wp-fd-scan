<?php

class TPUL_Modal_Options {

    private $options = false;
    private $options_name = 'tpul_settings_term_modal_options';

    private $defaults = array(
        'terms_modal_pageid'           =>    '',
        'terms_modal_content'                  =>    '',
        'terms_modal_version'           =>    '0.0.1',
        'terms_modal_title'               =>    'Terms and Conditions',
        'terms_modal_subtitle'           =>    'You must read and scroll down to accept it.',
        'terms_modal_logout_text'       =>    'You are being Logged out..',
        'terms_modal_agreed_text'       =>    'You have agreed to terms.',
        'terms_modal_accept_button'       =>    'Accept',
        'terms_modal_decline_button'   =>    'Decline and Log Out',
        'terms_modal_decline_nologout' =>    0,
        'terms_modal_mandatory_checkbox'     =>    0,
        'terms_modal_mandatory_checkbox_text'     =>    'I have read and agreed to the terms and conditions.',
        'terms_modal_show_only_once' =>    0,
        'terms_modal_show_every_login' =>    0,
        'terms_modal_show_every_login_for_declined' =>    0,
        'terms_modal_reaccept_after_days' =>    '',
        'terms_modal_accept_redirect'  =>    '',
        'terms_modal_decline_redirect' =>    '/',
        'terms_modal_disable_for_new'  =>    0,
        'terms_modal_for_roles'        =>  array(),
        'terms_modal_content_from_url' =>    '',
        'terms_modal_loginpage_paths' =>    '',
        'terms_modal_customurls' =>    '',
        'terms_modal_font_size' =>    '',
        'terms_modal_asset_placement' =>    '',
        'terms_modal_track_IP' =>    0,
        'terms_modal_track_location' =>    0,
        'terms_modal_txt_logger' =>    0,
        'terms_modal_designated_test_user' =>    false,
    );

    public function __construct() {
        $this->options = get_option($this->options_name);
    }

    public function default_options() {
        return $this->defaults;
    }

    public function get_accept_redirect_url() {
        if (!empty($this->options['terms_modal_accept_redirect'])) {
            return $this->options['terms_modal_accept_redirect'];
        }
        return '';
    }

    public function get_decline_redirect_url() {
        if (!empty($this->options['terms_modal_decline_redirect'])) {
            return $this->options['terms_modal_decline_redirect'];
        }
        return '';
    }

    public function get_content_from_url() {
        if (!empty($this->options['terms_modal_content_from_url'])) {
            return $this->options['terms_modal_content_from_url'];
        }
        return '';
    }

    public function get_terms_content_url() {
        if (!empty($this->options['terms_modal_content_from_url'])) {
            return $this->options['terms_modal_content_from_url'];
        }
        return '';
    }

    public function get_loginpage_paths() {
        if (!empty($this->options['terms_modal_loginpage_paths'])) {
            return $this->options['terms_modal_loginpage_paths'];
        }
        return '';
    }

    public function get_customurl_paths() {
        if (!empty($this->options['terms_modal_customurls'])) {
            return $this->options['terms_modal_customurls'];
        }
        return '';
    }

    public function get_show_only_once() {
        if (!empty($this->options['terms_modal_show_only_once'])) {
            return $this->options['terms_modal_show_only_once'];
        }
        return 0;
    }
    public function get_track_location() {
        if (!empty($this->options['terms_modal_track_location'])) {
            return $this->options['terms_modal_track_location'];
        }
        return 0;
    }
    public function get_txt_logger() {
        if (!empty($this->options['terms_modal_txt_logger'])) {
            return $this->options['terms_modal_txt_logger'];
        }
        return 0;
    }
    public function get_track_IP() {
        if (!empty($this->options['terms_modal_track_IP'])) {
            return $this->options['terms_modal_track_IP'];
        }
        return 0;
    }

    public function get_font_size() {
        if (!empty($this->options['terms_modal_font_size'])) {
            return $this->options['terms_modal_font_size'];
        }
        return '';
    }

    public function get_asset_placement() {
        if (!empty($this->options['terms_modal_asset_placement'])) {
            return $this->options['terms_modal_asset_placement'];
        }
        return '';
    }

    public function get_terms_modal_pageid() {
        if (!empty($this->options['terms_modal_pageid'])) {
            return $this->options['terms_modal_pageid'];
        }
        return '';
    }

    public function get_terms_version() {
        if (!empty($this->options['terms_modal_version'])) {
            return $this->options['terms_modal_version'];
        }
        return '';
    }

    public function is_show_on_every_login() {
        if (!empty($this->options['terms_modal_show_every_login'])) {
            return true;
        }
        return false;
    }

    /**
     * Days after a member's own acceptance before they must accept again.
     * Empty or 0 leaves acceptance in place until a version change or a reset.
     */
    public function get_reaccept_after_days() {
        if (!is_array($this->options) || !isset($this->options['terms_modal_reaccept_after_days'])) {
            return 0;
        }

        $days = (int) $this->options['terms_modal_reaccept_after_days'];
        if ($days < 1) {
            return 0;
        }
        if ($days > 3650) {
            return 3650;
        }
        return $days;
    }

    public function get_options() {
        if (false ==  $this->options) {
            return $this->default_options();
        }
        // Merge with defaults to ensure all keys exist (important for multisite and partial option arrays)
        return wp_parse_args($this->options, $this->default_options());
    }

    public function export_all_settings() {
        // return all the atributes
        $export = $this->options;
        return $export;
    }

    public function get_mandatory_checkbox() {
        if (!empty($this->options['terms_modal_mandatory_checkbox'])) {
            return true;
        }
        return false;
    }

    public function get_mandatory_checkbox_text() {
        if (!empty($this->options['terms_modal_mandatory_checkbox_text'])) {
            return $this->options['terms_modal_mandatory_checkbox_text'];
        }
        return __('I have read and agreed to the terms and conditions.', 'terms-popup-on-user-login');
    }

    public function is_designated_test_user() {
        $is_designated_test_user = false;

        if (!empty($this->options['terms_modal_designated_test_user'])) {
            $is_designated_test_user = (get_current_user_id() == $this->options['terms_modal_designated_test_user']) ? true : false;
        } else {
            $is_designated_test_user = false;
        }


        return $is_designated_test_user;
    }
}
