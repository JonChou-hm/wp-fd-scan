<?php

class TPUL_UserState_Migrate_Service {
    var $export_head_user_id = 0;
    var $expot_batch_size = 100;

    public function __construct() {
    }

    public static function get_data_of_user($user_id) {

        $new_user_state_model = new TPUL_Terms_User_State_Model([]);
        $user = get_user_by('id', $user_id);
        // any user object data that startws with tpul_ is considered as user state data
        $user_state_data = [];
        // get_user_meta($user_id);

        $user_meta = get_user_meta($user_id);


        $tpul_user_accepted_terms = get_user_meta($user_id, 'tpul_user_accepted_terms');
        $tpul_user_acc_for_this_session = get_user_meta($user_id, 'tpul_user_acc_for_this_session');
        $tpul_last_user_action = get_user_meta($user_id, 'tpul_last_user_action');
        $tpul_user_accepted_terms_date = get_user_meta($user_id, 'tpul_user_accepted_terms_date');
        $tpul_user_accepted_useragent = get_user_meta($user_id, 'tpul_user_accepted_useragent');
        $tpul_visitor_id = get_user_meta($user_id, 'tpul_visitor_id');
        $tpul_user_clientIP = get_user_meta($user_id, 'tpul_user_clientIP');
        $tpul_user_location_coordinates = get_user_meta($user_id, 'tpul_user_location_coordinates');

        // error_log("user_meta: " . print_r($user_state_data, true));
    }
}
