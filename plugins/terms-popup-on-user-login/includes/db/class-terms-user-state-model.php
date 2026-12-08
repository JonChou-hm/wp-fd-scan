<?php
/**
 * Action History Record
 * is an object stored in the history field of the user state model
 * in case the user needs to accept and re accept the same version terms
 * we can keep track of the history of actions
 */
class TPUL_Action_History_Record {
    public $date;
    public $timestamp;
    public $action;
    public $terms_version;
    public $terms_page_id;
    public $terms_content_id;
    public $terms_content_url;
    public $terms_acceptance_url_reference;
    public $terms_text_snapshot_hash;
    public $order_id;
    
    public $user_useragent;
    public $user_ip_address;
    public $user_geolocation;
    public $user_language_preference;
    public $user_visitor_id;
    public $user_action_log;
    

    public function __construct($action, $terms_version = '') {
        $this->date = current_time('mysql');
        $this->timestamp = time();
        $this->action = $action;
        $this->terms_version = $terms_version;
    }

    public function to_array() {
        return array(
            'date' => $this->date,
            'timestamp' => $this->timestamp,
            'action' => $this->action,
            'terms_version' => $this->terms_version,
            'terms_page_id' => $this->terms_page_id,
            'terms_content_id' => $this->terms_content_id,
            'terms_content_url' => $this->terms_content_url,
            'terms_acceptance_url_reference' => $this->terms_acceptance_url_reference,
            'terms_text_snapshot_hash' => $this->terms_text_snapshot_hash,
            'order_id' => $this->order_id,
            'user_useragent' => $this->user_useragent,
            'user_ip_address' => $this->user_ip_address,
            'user_geolocation' => $this->user_geolocation,
            'user_language_preference' => $this->user_language_preference,
            'user_visitor_id' => $this->user_visitor_id,
            'user_action_log' => $this->user_action_log
        );
    }

    public static function from_array($array) {
        $record = new self($array['action'], isset($array['terms_version']) ? $array['terms_version'] : '');
        $record->date = $array['date'];
        $record->timestamp = $array['timestamp'];
        $record->terms_page_id = $array['terms_page_id'] ?? null;
        $record->terms_content_id = $array['terms_content_id'] ?? null;
        $record->terms_content_url = $array['terms_content_url'] ?? null;
        $record->terms_acceptance_url_reference = $array['terms_acceptance_url_reference'] ?? null;
        $record->terms_text_snapshot_hash = $array['terms_text_snapshot_hash'] ?? null;
        $record->order_id = $array['order_id'] ?? null;
        $record->user_useragent = $array['user_useragent'] ?? null;
        $record->user_ip_address = $array['user_ip_address'] ?? null;
        $record->user_geolocation = $array['user_geolocation'] ?? null;
        $record->user_language_preference = $array['user_language_preference'] ?? null;
        $record->user_visitor_id = $array['user_visitor_id'] ?? null;
        $record->user_action_log = $array['user_action_log'] ?? null;
        return $record;
    }

    public static function from_user_state_model(TPUL_Terms_User_State_Model $model) {
        $modal_options = new TPUL_Modal_Options();
        $record = new self($model->user_action, $model->terms_version);
        $record->terms_page_id = $model->terms_page_id;
        $record->terms_content_id = $model->terms_content_id;
        $record->terms_content_url = $modal_options->get_terms_content_url();
        $record->terms_acceptance_url_reference = $model->terms_acceptance_url_reference;
        $record->terms_text_snapshot_hash = $model->terms_text_snapshot_hash;
        $record->order_id = $model->order_id;
        $record->user_useragent = $model->user_useragent;
        $record->user_ip_address = $model->user_ip_address;
        $record->user_geolocation = $model->user_geolocation;
        $record->user_language_preference = $model->user_language_preference;
        $record->user_visitor_id = $model->user_visitor_id;
        $record->user_action_log = $model->user_action_log;
        return $record;
    }
}

class TPUL_Terms_User_State_Model {
    /**
     * User Action Codes:
     * 2  = Accept terms
     * 1  = Reset terms acceptance
     * -1 = Decline terms
     * 0  = Default/initial state
     */
    public $userstate_primary_key;  // Primary key
    public $guid;
    public $timestamp;
    public $timestamp_created_at;
    public $time_created_at;
    public $timestamp_last_action;
    public $time_last_action;
    public $timestamp_last_reset;
    public $time_last_reset;
    public $user_id;
    public $user_name;
    public $user_displayname;
    public $user_first_name;
    public $user_last_name;
    public $user_action;
    public $user_action_code;
    public $user_action_for_session;
    public $user_action_code_for_session;
    public $user_action_method;
    public $user_device_info;
    public $user_useragent;
    public $user_ip_address;
    public $user_geolocation;
    public $user_language_preference;
    public $user_visitor_id;
    public $user_action_log;
    public $terms_page_id;
    public $terms_content_id;
    public $terms_version;
    public $terms_acceptance_url_reference;
    public $terms_text_snapshot_hash;
    public $order_id;
    public $meta;
    public $history;

    public function __construct($data = array()) {
        if (!empty($data)) {
            $this->from_array($data);
        }
    }

    public function from_array($array) {
        if (!is_array($array)) {
            error_log('Invalid data provided to from_array: ' . print_r($array, true));
            return;
        }

        foreach ($array as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    public function to_array() {
        $array = array();
        foreach (get_object_vars($this) as $key => $value) {
            $array[$key] = $value;
        }
        return $array;
    }

    public function to_array_without_primary_key() {
        $array = $this->to_array();
        unset($array['userstate_primary_key']);
        return $array;
    }

    public function copyOldData(TPUL_Terms_User_State_Model $other) {
        if (!is_object($other)) {
            error_log('Invalid object provided to copyOldData');
            return;
        }

        $this->userstate_primary_key = $other->userstate_primary_key;
        $this->timestamp_created_at = $other->timestamp_created_at;
        $this->time_created_at = $other->time_created_at;
    }

    public function mergeUserActionCodes(TPUL_Terms_User_State_Model $other) {
        if (!is_object($other)) {
            error_log('Invalid object provided to mergeUserActionCodes');
            return;
        }

        // Codes are stored in a varchar column, so MySQL returns them as strings.
        $old_code = (int) $other->getUserActionCode();
        $current_code = (int) $this->getUserActionCode();
        $code_after_merge = 0;

        /**
         * If current code is 2 its an accept we keep it as is
         */
        if (2 === $current_code) {
            $code_after_merge = 2;
        }

        /**
         * If current code is 1 its a reset
         */
        if (1 === $current_code) {
            // this is a reset
            if (2 === $old_code) {
                // if old code was accept
                // we reset it
                $code_after_merge = 1;
            } else {
                //anything else we keep it as to havee an accurate history
                $code_after_merge = $old_code;
            }
        }

        if (-1 === $current_code) {
            // this is a second time decline
            // we keep it as is
            $code_after_merge = -1;
        }

        $this->setUserActionCode($code_after_merge);
    }

    public function rollGuid() {
        $this->guid = wp_generate_uuid4();
    }

    public function getUserActionCode() {
        if ($this->user_action_code === null || $this->user_action_code === '') {
            return 0;
        }
        return (int) $this->user_action_code;
    }

    public function setUserActionCode($code) {
        $this->user_action_code = $code;
    }

    public function getUserActionCodeForSession() {
        return $this->user_action_code_for_session;
    }

    public function setUserActionCodeForSession($code) {
        $this->user_action_code_for_session = $code;
    }

    public function getUserVisitorId() {
        return $this->user_visitor_id;
    }

    public function getUserUseragent() {
        return $this->user_useragent;
    }

    public function getUserGeolocation() {
        return $this->user_geolocation;
    }

    public function getUserIpAddress() {
        return $this->user_ip_address;
    }

    public function getTimestampLastAction() {
        return $this->timestamp_last_action;
    }

    public function setTimestampLastAction($timestamp) {
        $this->timestamp_last_action = $timestamp;
    }

    public function getTimestampLastReset() {
        return $this->timestamp_last_reset;
    }

    public function setTimestampLastReset($timestamp) {
        $this->timestamp_last_reset = $timestamp;
    }

    public function getTimeLastReset() {
        return $this->time_last_reset;
    }

    public function setTimeLastReset($time) {
        $this->time_last_reset = $time;
    }

    public function did_user_interact_with_terms() {
        return !empty($this->user_action_code);
    }

    public function compare_terms(TPUL_Terms_User_State_Model $other) {
        if (!is_object($other)) {
            error_log('Invalid object provided to compare_terms');
            return false;
        }

        return (
            ($this->terms_text_snapshot_hash === $other->terms_text_snapshot_hash) &&
            ($this->terms_version === $other->terms_version) &&
            ($this->terms_page_id === $other->terms_page_id) &&
            ($this->terms_content_id === $other->terms_content_id) &&
            ($this->order_id === $other->order_id)
        );
    }

    public static function from_object($obj) {
        if (!is_object($obj)) {
            error_log('Invalid object provided to from_object');
            return null;
        }

        return new self(array(
            'userstate_primary_key' => $obj->userstate_primary_key ?? null,
            'guid' => $obj->guid ?? null,
            'timestamp' => $obj->timestamp ?? null,
            'timestamp_created_at' => $obj->timestamp_created_at ?? null,
            'time_created_at' => $obj->time_created_at ?? null,
            'timestamp_last_action' => $obj->timestamp_last_action ?? null,
            'time_last_action' => $obj->time_last_action ?? null,
            'timestamp_last_reset' => $obj->timestamp_last_reset ?? null,
            'time_last_reset' => $obj->time_last_reset ?? null,
            'user_id' => $obj->user_id ?? null,
            'user_name' => $obj->user_name ?? null,
            'user_displayname' => $obj->user_displayname ?? null,
            'user_first_name' => $obj->user_first_name ?? null,
            'user_last_name' => $obj->user_last_name ?? null,
            'user_action' => $obj->user_action ?? null,
            'user_action_code' => $obj->user_action_code ?? null,
            'user_action_for_session' => $obj->user_action_for_session ?? null,
            'user_action_code_for_session' => $obj->user_action_code_for_session ?? null,
            'user_action_method' => $obj->user_action_method ?? null,
            'user_device_info' => $obj->user_device_info ?? null,
            'user_useragent' => $obj->user_useragent ?? null,
            'user_ip_address' => $obj->user_ip_address ?? null,
            'user_geolocation' => $obj->user_geolocation ?? null,
            'user_language_preference' => $obj->user_language_preference ?? null,
            'user_visitor_id' => $obj->user_visitor_id ?? null,
            'user_action_log' => $obj->user_action_log ?? null,
            'terms_version' => $obj->terms_version ?? null,
            'terms_page_id' => $obj->terms_page_id ?? null,
            'terms_content_id' => $obj->terms_content_id ?? null,
            'terms_acceptance_url_reference' => $obj->terms_acceptance_url_reference ?? null,
            'terms_text_snapshot_hash' => $obj->terms_text_snapshot_hash ?? null,
            'order_id' => $obj->order_id ?? null,
            'meta' => $obj->meta ?? null,
            'history' => $obj->history ?? null
        ));
    }

    public function clearSession() {
        $this->user_action_for_session = null;
        $this->user_action_code_for_session = null;
    }

    public function setActionAcceptedTerms() {
        $current_time = time();
        $current_mysql_time = current_time('mysql');
        
        $this->timestamp_last_action = $current_time;
        $this->time_last_action = $current_mysql_time;
        
        $this->user_action = 'Accepted';
        $this->user_action_code = 2;
        $this->user_action_for_session = 'Accepted';
        $this->user_action_code_for_session = 2;

        // Store action in history using the new from_user_state_model method
        $action_record = TPUL_Action_History_Record::from_user_state_model($this);
        $history = json_decode($this->history ?: '[]', true);
        $history[] = $action_record->to_array();
        $this->history = json_encode($history);
    }

    public function setActionDeclinedTerms() {
        $current_time = time();
        $current_mysql_time = current_time('mysql');
        
        $this->timestamp_last_action = $current_time;
        $this->time_last_action = $current_mysql_time;
        
        $this->user_action = 'Declined';
        $this->user_action_code = -1;
        $this->user_action_for_session = 'Declined';
        $this->user_action_code_for_session = -1;

        // Store action in history using the new from_user_state_model method
        $action_record = TPUL_Action_History_Record::from_user_state_model($this);
        $history = json_decode($this->history ?: '[]', true);
        $history[] = $action_record->to_array();
        $this->history = json_encode($history);
    }

    public function setCreationTimestamps() {
        $current_time = time();
        $current_mysql_time = current_time('mysql');
        
        $this->timestamp_created_at = $current_time;
        $this->time_created_at = $current_mysql_time;
        
        // Set reset timestamps to current time for new records
        $this->timestamp_last_reset = $current_time;
        $this->time_last_reset = $current_mysql_time;


    }

    /**
     * Set action history, keep history from old record and add new action
     * if old user state is null or empty or not provided
     * set the current user action as the first action in history
     */
    public function setActionHistory(?TPUL_Terms_User_State_Model $old_user_state_model) {
        // Create new action record for current action using the new from_user_state_model method
        $new_action = TPUL_Action_History_Record::from_user_state_model($this);
        
        // Get old history and prepend new action
        $old_history = $old_user_state_model ? json_decode($old_user_state_model->history ?: '[]', true) : [];
        array_unshift($old_history, $new_action->to_array());
        
        // Set the updated history
        $this->history = json_encode($old_history);
    }


    public function setInfo() {
        if (!empty($this->user_id)) {
            $user = get_userdata($this->user_id);
            if ($user) {
                $this->user_name = $user->user_login;
                $this->user_displayname = $user->display_name;
                $this->user_first_name = $user->first_name;
                $this->user_last_name = $user->last_name;
            }
        }

        // Set required non-null fields
        $this->timestamp = current_time('mysql');
        $this->user_useragent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $this->user_action_log = json_encode(['Initial Record']);
        $this->terms_acceptance_url_reference = $_SERVER['HTTP_REFERER'] ?? '';
        $this->terms_text_snapshot_hash = $this->terms_text_snapshot_hash ?? '';
        $this->meta = json_encode([]);
        $this->history = json_encode([]);
    }

    /**
     * Reset the user's terms acceptance status
     * This will:
     * 1. Set the user action to 'reset'
     * 2. Update the reset timestamps
     * 3. Clear the session
     */
    public function reset() {
        $this->user_action = 'Reset';
        $this->setUserActionCode(1); // 1 is the code for reset
        $this->timestamp_last_reset = time();
        $this->time_last_reset = current_time('mysql');
        $this->clearSession();
    }
}
