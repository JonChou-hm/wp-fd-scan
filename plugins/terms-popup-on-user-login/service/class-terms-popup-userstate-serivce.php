<?php
class TPUL_Terms_Userstate_Service {

    private static $debug = false;

    /**
     * Fetch all user records
     */
    public static function fetch_all_user_records_by_model(TPUL_Terms_User_State_Model $user_state_model) {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_by_column_value('user_id', $user_state_model->user_id);
        
        if ($user_records === false) {
            error_log('Failed to fetch user records by model for user ID: ' . $user_state_model->user_id);
            return false;
        }
        
        return $user_records;
    }

    /** 
     * Fetch all user records by user_id
     */
    public static function fetch_all_user_records_by_userid($user_id) {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_by_column_value('user_id', $user_id);
        
        if ($user_records === false) {
            error_log('Failed to fetch user records by user ID: ' . $user_id);
            return false;
        }
        
        return $user_records;
    }

    /**
     * Fetch User last modified user record
     */
    public static function fetch_user_record_most_recent_time_last_action($user_id) {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_latest_time_last_action($user_id);
        
        if ($user_records === false) {
            error_log('Failed to fetch most recent user record for user ID: ' . $user_id);
            return null;
        }
        
        /**
         * return first record
         */
        foreach ($user_records as $key => $record) {
            $user_state_model = TPUL_Terms_User_State_Model::from_object($record);
            return $user_state_model;
        }

        return null;
    }

    /**
     * Fetch user record for content hash
     */
    public static function fetch_user_record_for_content_hash($user_id, $terms_text_snapshot_hash) {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_by_multiple_column_value(array(
            'user_id' => $user_id, 
            'terms_text_snapshot_hash' => $terms_text_snapshot_hash
        ));
        
        if ($user_records === false) {
            error_log('Failed to fetch user record for content hash. User ID: ' . $user_id . ', Hash: ' . $terms_text_snapshot_hash);
            return null;
        }
        
        foreach ($user_records as $key => $record) {
            $user_state_model = TPUL_Terms_User_State_Model::from_object($record);
            return $user_state_model;
        }
        return null;
    }

    /**
     * Fetch user record for content hash and version
     */
    public static function fetch_user_record_for_content_hashand_and_version($user_id, $terms_text_snapshot_hash, $terms_version) {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_by_multiple_column_value(array(
            'user_id' => $user_id, 
            'terms_text_snapshot_hash' => $terms_text_snapshot_hash, 
            'terms_version' => $terms_version
        ));
        
        if ($user_records === false) {
            error_log('Failed to fetch user record for content hash and version. User ID: ' . $user_id . ', Hash: ' . $terms_text_snapshot_hash . ', Version: ' . $terms_version);
            return null;
        }
        
        foreach ($user_records as $key => $record) {
            $user_state_model = TPUL_Terms_User_State_Model::from_object($record);
            return $user_state_model;
        }
        return null;
    }

    /**
     * Fetch the member's row for the current terms version.
     * The content hash stays on the row as a record of what was accepted.
     * It is not used to decide whether this row counts.
     */
    public static function fetch_user_record_for_current_content_hash_and_version($user_id) {
        // Ensure table exists (multisite: table is per-site and may not exist until first use)
        TPUL_DB_Service::create_TPUL_Userstate_table_if_missing();

        $current_version = TPUL_Terms_Content_Service::get_default_terms_content_version();
        return self::fetch_latest_user_record_for_version($user_id, $current_version);
    }

    /**
     * Latest acceptance row for this terms version, ignoring hash.
     */
    public static function fetch_latest_user_record_for_version($user_id, $current_version) {
        $user_records = self::fetch_all_user_records_by_userid($user_id);
        if (empty($user_records) || !is_array($user_records)) {
            return null;
        }

        $latest = null;
        $latest_timestamp = -1;

        foreach ($user_records as $record) {
            $stored_version = isset($record->terms_version) ? $record->terms_version : '';
            if (!TPUL_Terms_Content_Service::versions_refer_to_same_terms($stored_version, $current_version)) {
                continue;
            }

            $timestamp = isset($record->timestamp_last_action) ? (int) $record->timestamp_last_action : 0;
            if ($latest === null || $timestamp >= $latest_timestamp) {
                $latest = $record;
                $latest_timestamp = $timestamp;
            }
        }

        if ($latest === null) {
            return null;
        }

        return TPUL_Terms_User_State_Model::from_object($latest);
    }

    /**
     * Reset user record
     */
    public static function reset_user_record($user_id) {
        $user_record = self::fetch_user_record_for_current_content_hash_and_version($user_id);
        if (empty($user_record)) {
            error_log('No user record found to reset for user ID: ' . $user_id);
            return false;
        }
        $user_record->reset();
        return self::set_or_update_record_with_new_action($user_record);
    }

    public static function did_user_interact_with_terms($user_id) {
        $user_record = self::fetch_user_record_for_current_content_hash_and_version($user_id);
        if (empty($user_record)) {
            return false;
        }
        return $user_record->did_user_interact_with_terms();
    }

    /**
     * Find the existing row for this member and terms version.
     * A later accept or reset updates that row instead of adding another one.
     */
    public static function find_original_record(TPUL_Terms_User_State_Model $user_state_model) {
        return self::fetch_latest_user_record_for_version($user_state_model->user_id, $user_state_model->terms_version);
    }

    /**
     * Set or Update accept record
     */
    public static function set_or_update_record_with_new_action(TPUL_Terms_User_State_Model $user_state_model) {
        if (empty($user_state_model->user_id)) {
            error_log('Cannot set/update record: user_id is empty');
            return false;
        }

        /**
         * Check if table exists
         * create if it doesnt
         */
        TPUL_DB_Service::create_TPUL_Userstate_table_if_missing();

        /**
         * Update record if exists
         */
        $old_record = self::find_original_record($user_state_model);
        if (!empty($old_record)) {
            /**
             * Record already exists
             * user is re accepting the terms
             */
            if (self::$debug) {
                error_log('Record UserState Already Exists');
            }
            return self::update_record_with_new_action($user_state_model, $old_record);
        }

        /**
         * Create new record
         */
        return self::insert_new_action_record($user_state_model);
    }

    /**
     * Update accept record
     */
    public static function update_record_with_new_action(TPUL_Terms_User_State_Model $user_state_model, TPUL_Terms_User_State_Model $old_user_state_model) {
        if (self::$debug) {
            error_log('TPUL_Terms_Userstate_Service::old_record: ' . print_r($old_user_state_model, true));
            error_log('TPUL_Terms_Userstate_Service::update_record_with_new_action: ' . print_r($user_state_model, true));
        }

        /**
         * Keep history of the old record
         * makes sure we update the same record
         */
        if (self::$debug) {
            error_log('TPUL_Terms_Userstate_Service:: Copy data');
        }

        // Merge New Record with Old Record
        $user_state_model->copyOldData($old_user_state_model);
        $user_state_model->mergeUserActionCodes($old_user_state_model);
        $user_state_model->setInfo();
        $user_state_model->setActionHistory($old_user_state_model);


        // Roll GUID
        $user_state_model->rollGuid();

        // Insert to DB
        $user_state_DB = new TPUL_terms_user_state();
        $update_data = $user_state_model->to_array();
        unset($update_data['userstate_primary_key']); // Remove primary key from update data
        $user_state_DB->update($update_data, array('userstate_primary_key' => $old_user_state_model->userstate_primary_key));
    }

    /**
     * Clear session of record
     */

    public static function clear_session_record($user_id, $terms_text_snapshot_hash, $terms_version) {

        /**
         * Find record
         */
        $user_state_DB = new TPUL_terms_user_state();

        $user_records = $user_state_DB->fetch_by_multiple_column_value(
            array(
                'user_id' => $user_id,
                'terms_text_snapshot_hash' => $terms_text_snapshot_hash,
                'terms_version' => $terms_version
            )
        );
        if (empty($user_records)) {
            return false;
        }
        // Go into every record found and clear their session
        foreach ($user_records as $key => $record) {
            $user_state_model = TPUL_Terms_User_State_Model::from_object($record);
            $user_state_model->clearSession();
            $update_data = $user_state_model->to_array();
            unset($update_data['userstate_primary_key']); // Remove primary key from update data
            $user_state_DB->update($update_data, array('userstate_primary_key' => $user_state_model->userstate_primary_key));
        }
        return null;
    }

    public static function clear_session_for_default_terms($user_id) {
        $version = TPUL_Terms_Content_Service::get_default_terms_content_version();
        $user_records = self::fetch_all_user_records_by_userid($user_id);
        if (empty($user_records) || !is_array($user_records)) {
            return false;
        }

        $user_state_DB = new TPUL_terms_user_state();
        $cleared = false;
        foreach ($user_records as $record) {
            $stored_version = isset($record->terms_version) ? $record->terms_version : '';
            if (!TPUL_Terms_Content_Service::versions_refer_to_same_terms($stored_version, $version)) {
                continue;
            }
            $user_state_model = TPUL_Terms_User_State_Model::from_object($record);
            if (empty($user_state_model)) {
                continue;
            }
            $user_state_model->clearSession();
            $update_data = $user_state_model->to_array();
            unset($update_data['userstate_primary_key']);
            $user_state_DB->update($update_data, array('userstate_primary_key' => $user_state_model->userstate_primary_key));
            $cleared = true;
        }

        return $cleared ? null : false;
    }

    /**
     * Insert new action record
     */
    public static function insert_new_action_record(TPUL_Terms_User_State_Model $user_state_model) {

        if (empty($user_state_model->user_id)) {
            error_log('Cannot insert record: user_id is empty');
            return false;
        }

        error_log('Attempting to insert new action record for user: ' . $user_state_model->user_id);
        
        $user_state_model->rollGuid();

        // Set creation timestamps
        $user_state_model->setCreationTimestamps();
        $user_state_model->setInfo();
        // Set action history - this is the first action, we still put it in history so we have a record for it
        // when the user will eventually overwrite it
        $user_state_model->setActionHistory(null);
       
        $user_state_DB = new TPUL_terms_user_state();
        
        // Log the data being inserted
        $data = $user_state_model->to_array_without_primary_key();
        error_log('Data to insert: ' . print_r($data, true));
        
        // Insert and check result
        $result = $user_state_DB->insert($data);
        
        if ($result === false) {
            error_log('Failed to insert new action record');
            return false;
        }
        
        error_log('Successfully inserted new action record with ID: ' . $result);
        return $result;
    }

    /**
     * Fetch all user records
     */
    public static function fetch_all_user_records() {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_all();
        
        if ($user_records === false) {
            error_log('Failed to fetch all user records');
            return false;
        }
        
        return $user_records;
    }

    /**
     * fetch all visitor IDs for a user
     * @param $user_id
     */
    public static function fetch_all_visitor_ids_for_user($user_id) {
        $user_state_DB = new TPUL_terms_user_state();
        $user_records = $user_state_DB->fetch_by_column_value('user_id', $user_id);
        $visitor_ids = array();
        foreach ($user_records as $key => $record) {
            $user_state_model = TPUL_Terms_User_State_Model::from_object($record);
            $visitor_ids[] = $user_state_model->getUserVisitorId();
        }
        return $visitor_ids;



        // @TODO

        // MEgnezni hogy kinek a felhasználói azonosítóját kell visszaadni
        // a vizitor ID az a felhasználói azonosító, amit a felhasználó kapott a cookie-ban, amikor elfogadta a feltételeket
        // vissza kella dni oket a fugvennyel, ezt jelenitjuk emg az edit page-n
        // ugynakakor tobbet kell tudjunk megjegyezni ebbol



        // function guidv4($data = null) {
        //     // Generate 16 bytes (128 bits) of random data or use the data passed into the function.
        //     $data = $data ?? random_bytes(16);
        //     assert(strlen($data) == 16);

        //     // Set version to 0100
        //     $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        //     // Set bits 6-7 to 10
        //     $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

        //     // Output the 36 character UUID.
        //     return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Generate CSV data from user history records
     * 
     * @param int $user_id The user ID to generate history for
     * @return array|false Array of CSV rows or false on error
     */
    public static function generate_user_history_csv($user_id) {
        // Get all user records
        $user_records = self::fetch_all_user_records_by_userid($user_id);
        
        if (empty($user_records)) {
            error_log('No user records found for user ID: ' . $user_id);
            return false;
        }

        // Prepare CSV data array
        $csv_data = array();
        $csv_data[] = array(
            'Date',
             'Action',
             'User Display Name',
             'Username',
             'Terms Version',
             'IP Address',
             'User Agent',
             'Terms Content URL',
             'Terms Acceptance URL Reference'
            ); // Headers

        // Process each record
        foreach ($user_records as $record) {
            // Get the history from the record
            $history = json_decode($record->history, true);
            
            if (!empty($history)) {
                // Process each history item
                foreach ($history as $history_item) {
                    // Format the date
                    $date = new DateTime($history_item['date']);
                    $formatted_date = $date->format('Y-m-d H:i:s');
                    
                    $csv_data[] = array(
                        $history_item['date'],
                        $history_item['action'],
                        $record->user_displayname,
                        $record->user_name,
                        $history_item['terms_version'],
                        $history_item['user_ip_address'],
                        $history_item['user_useragent'],
                        $history_item['terms_content_url'],
                        $history_item['terms_acceptance_url_reference'],
                    );
                }
            } else {
                // If no history, add the current record
                $csv_data[] = array(
                    $record->time_last_action,
                    $record->user_action,
                    $record->user_displayname,
                    $record->user_name,
                    $record->terms_version,
                    $record->user_ip_address,
                    $record->user_useragent,
                    $record->terms_content_url,
                    $record->terms_acceptance_url_reference
                );
            }
        }

        return $csv_data;
    }
}
