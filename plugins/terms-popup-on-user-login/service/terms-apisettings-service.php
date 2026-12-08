<?php
class Terms_Popup_ApiSettings_Service {

    private $popup_type;
    private $woo_options;
    private $gen_options;
    private $last_reset_ran;
    private $should_save_cookie = 0;

    /**
     * constructor
     */
    public function __construct() {

        $this->popup_type = new TPUL_Popup_Type();
        $this->woo_options = new TPUL_Woo_Options();
        $this->gen_options = new TPUL_Modal_Options();

        /***
         * Get last reset ran
         */
        $this->last_reset_ran = TPUL_Reset_Service::get_last_reset_ran();

        /**
         * Check if the cookie should be saved for acceptance
         */
        if (
            $this->popup_type->is_modal_customurl() ||
            $this->popup_type->is_modal_anypage_everyone()
        ) {
            $this->should_save_cookie = 1;
        }
        if ($this->popup_type->is_woo_modal()) {
            $this->should_save_cookie = $this->woo_options->should_save_cookie() ? 1 : 0;
        }
    }

    public function get_tpulApiSettings() {

        /**
         * Should check cookie
         */
        // cookie settings only used for
        // anonymous users for 
        // -> woo type popup
        // is cookie setting is turned on, modal will check 
        // if anonymous user has already accepted the modal
        // and will not throw woo modal for anonymous users is they already have a cokkie
        // to prevent modal popup for every product visit
        $should_check_cookie = 1;
        if (
            (!is_user_logged_in()) &&
            (
                (
                    ($this->popup_type->is_woo_modal()) &&
                    !$this->woo_options->should_save_cookie()
                )
            )
        ) {
            $should_check_cookie = 0;
        }

        /**
         * Get user state
         */
        $user_id = get_current_user_id();
        $userState = new TPUL_User_State($user_id);

        /**
         * Did user accept for this session
         */
        $did_user_accept = 0;


        return array(
            'root' => esc_url_raw(rest_url()),
            'tpul_time' => time(),
            'tpul_geolocation' => ($this->gen_options->get_track_location()) ? 1 : '',
            'tpul_last_reset_ran' => $this->last_reset_ran,
            'user_is_logged_in' => (is_user_logged_in()) ? 1 : 0,
            'user_accepted' => (is_user_logged_in() && !$userState->should_show_popup()) ? 1 : 0,
            'user_session_accepted' => $userState->did_user_acc_for_this_session(),
            'user_terms_accepted_timestamp' => $userState->get_terms_accepted_timestamp(),
            'popup_saves_cookie' => $this->should_save_cookie,
            'popup_check_cookie' => $should_check_cookie,
            'popup_type' => $this->popup_type->get_popup_type(),
            'popup_is_on' => $this->popup_type->is_modal_on(),
            'popup_is_test' => $this->popup_type->is_test_modal(),
            'popup_is_loginpage' => $this->popup_type->is_loginpage_modal(),
        );
    }
}
