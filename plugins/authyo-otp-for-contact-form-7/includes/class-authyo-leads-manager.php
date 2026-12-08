<?php
if (!defined('ABSPATH'))
    exit;

class CF7_Authyo_Leads_Manager
{
    private $table_name;

    /**
     * ID of the most recently inserted lead row.
     * Set by capture_lead() so the WhatsApp notify module (priority 25)
     * can call update_whatsapp_status() without an extra DB query.
     *
     * @var int
     */
    public static $last_lead_id = 0;

    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'authyo_leads';

        // Initialize table
        $this->maybe_create_table();

        // Hook into CF7 submission before mail is sent
        add_action('wpcf7_before_send_mail', [$this, 'capture_lead'], 20, 1);
    }

    /**
     * Create the database table if it doesn't exist
     */
    public function maybe_create_table()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $this->table_name)) === $this->table_name;

        $current_version = get_option( 'authyo_leads_table_version_fixed' );

        if ( $current_version === '1.0.2' && $table_exists ) {
            return;
        }

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$this->table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT(20) UNSIGNED NOT NULL,
            form_title VARCHAR(255) NOT NULL,
            lead_data LONGTEXT NOT NULL,
            verification_status VARCHAR(100) DEFAULT 'unverified',
            verification_channel VARCHAR(100) DEFAULT '',
            whatsapp_status VARCHAR(20) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY form_id (form_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        dbDelta($sql);

        // Upgrade path: add whatsapp_status column to existing tables from v1.0.1.
        if ( $table_exists && $current_version === '1.0.1' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query( "ALTER TABLE {$this->table_name} ADD COLUMN IF NOT EXISTS whatsapp_status VARCHAR(20) DEFAULT NULL" );
        }

        update_option('authyo_leads_table_version_fixed', '1.0.2');
    }

    /**
     * Capture the form submission and save it to our database
     */
    public function capture_lead($contact_form)
    {
        $submission = WPCF7_Submission::get_instance();
        if (!$submission) {
            return;
        }

        // Don't capture leads or clear tokens if the submission was aborted/failed
        $status = $submission->get_status();
        if ($status === 'validation_failed' || $status === 'aborted') {
            return;
        }

        $posted_data = $submission->get_posted_data();
        $form_id = $contact_form->id();
        $form_title = $contact_form->title();

        // Extract tokens
        $token_email = sanitize_text_field($posted_data['cf7_authyo_token_email'] ?? '');
        $token_phone = sanitize_text_field($posted_data['cf7_authyo_token_phone'] ?? '');
        $token_generic = sanitize_text_field($posted_data['cf7_authyo_token'] ?? '');

        $email_status = 'unverified';
        $email_channel = '';
        $phone_status = 'unverified';
        $phone_channel = '';

        // Check Email Channel
        $t_e = $token_email ?: $token_generic;
        if ($t_e && (cf7_authyo_is_verified($t_e . ':email', (string) $form_id) || cf7_authyo_is_verified($t_e, (string) $form_id))) {
            $email_status = 'verified';
            $email_channel = 'email';
        } elseif (!empty($posted_data['cf7_authyo_skipped_email'])) {
            $email_status = 'skipped';
        }

        // Check Phone Channel
        $t_p = $token_phone ?: $token_generic;
        if ($t_p) {
            foreach (['sms', 'whatsapp', 'voicecall'] as $ch) {
                if (cf7_authyo_is_verified($t_p . ':' . $ch, (string) $form_id)) {
                    $phone_status = 'verified';
                    $phone_channel = $ch;
                    break;
                }
            }
        }
        if ($phone_status === 'unverified' && !empty($posted_data['cf7_authyo_skipped_phone'])) {
            $phone_status = 'skipped';
        }

        // Build Combined Status & Channel
        $status_parts = [];
        $channel_parts = [];

        if ($email_status === 'verified') {
            $status_parts[] = 'Verified (Email)';
            $channel_parts[] = 'Email';
        } elseif ($email_status === 'skipped') {
            $status_parts[] = 'Skipped (Email)';
        }

        if ($phone_status === 'verified') {
            $readable_ch = $phone_channel;
            if ($phone_channel === 'voicecall')
                $readable_ch = 'Voice';
            if ($phone_channel === 'sms')
                $readable_ch = 'SMS';
            $status_parts[] = 'Verified (' . ucfirst($readable_ch) . ')';
            $channel_parts[] = ucfirst($readable_ch);
        } elseif ($phone_status === 'skipped') {
            $status_parts[] = 'Skipped (Phone)';
        }

        $final_status = !empty($status_parts) ? implode(' & ', $status_parts) : 'unverified';
        $final_channel = !empty($channel_parts) ? implode(' & ', $channel_parts) : '';

        // Preparation for storage
        $clean_data = $posted_data;
        unset(
            $clean_data['cf7_authyo_token'],
            $clean_data['cf7_authyo_token_email'],
            $clean_data['cf7_authyo_token_phone'],
            $clean_data['cf7_authyo_verified'],
            $clean_data['cf7_authyo_skipped'],
            $clean_data['cf7_authyo_skipped_email'],
            $clean_data['cf7_authyo_skipped_phone'],
            $clean_data['cf7_authyo_verified_email'],
            $clean_data['cf7_authyo_verified_phone']
        );

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $this->table_name,
            [
                'form_id' => $form_id,
                'form_title' => $form_title,
                'lead_data' => wp_json_encode($clean_data),
                'verification_status' => $final_status,
                'verification_channel' => $final_channel,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s']
        );

        // Expose the inserted row ID so the WhatsApp notify module (priority 25)
        // can update whatsapp_status without an additional SELECT query.
        self::$last_lead_id = (int) $wpdb->insert_id;

        // Security Cleanup: Clear tokens after successful record
        if ($token_generic) {
            cf7_authyo_clear_verified($token_generic, (string) $form_id);
            foreach (['email', 'sms', 'whatsapp', 'voicecall'] as $ch) {
                cf7_authyo_clear_verified($token_generic . ':' . $ch, (string) $form_id);
            }
        }
        if ($token_email) {
            cf7_authyo_clear_verified($token_email, (string) $form_id);
            cf7_authyo_clear_verified($token_email . ':email', (string) $form_id);
        }
        if ($token_phone) {
            cf7_authyo_clear_verified($token_phone, (string) $form_id);
            foreach (['sms', 'whatsapp', 'voicecall'] as $ch) {
                cf7_authyo_clear_verified($token_phone . ':' . $ch, (string) $form_id);
            }
        }

        // Clear leads cache
        wp_cache_delete('authyo_leads_all', 'authyo_cf7');
    }

    /**
     * Get leads for the admin dashboard
     */
    public function get_leads($limit = -1, $offset = 0)
    {
        global $wpdb;

        if ($limit === -1 || $limit === null) {
            $cache_key = 'authyo_leads_all';
        } else {
            $cache_key = 'authyo_leads_' . (int) $limit . '_' . (int) $offset;
        }

        $leads = wp_cache_get($cache_key, 'authyo_cf7');

        if (false !== $leads) {
            return $leads;
        }

        if ($limit === -1 || $limit === null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $leads = $wpdb->get_results("SELECT * FROM {$this->table_name} ORDER BY created_at DESC");
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $leads = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table_name} ORDER BY created_at DESC LIMIT %d OFFSET %d", $limit, $offset));
        }

        wp_cache_set($cache_key, $leads, 'authyo_cf7', 300); // Cache for 5 mins

        return $leads;
    }

    /**
     * Get leads with filters for admin dashboard
     *
     * @param array $args {
     *     @type string $status     Filter by verification status: 'verified', 'skipped', 'unverified', or '' for all.
     *     @type int    $form_id    Filter by form ID, 0 for all.
     *     @type string $date_from  Filter from date (Y-m-d).
     *     @type string $date_to    Filter to date (Y-m-d).
     *     @type int    $per_page   Results per page, -1 for all.
     *     @type int    $paged      Current page number.
     * }
     * @return array { 'leads' => array, 'total' => int }
     */
    public function get_leads_filtered($args = [])
    {
        global $wpdb;

        $defaults = [
            'status'    => '',
            'form_id'   => 0,
            'date_from' => '',
            'date_to'   => '',
            'per_page'  => 20,
            'paged'     => 1,
        ];
        $args = wp_parse_args($args, $defaults);

        $where = [];
        $values = [];

        // Status filter
        if (!empty($args['status'])) {
            $status = sanitize_text_field($args['status']);
            if ($status === 'verified') {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $where[] = "LOWER(verification_status) LIKE %s";
                $values[] = '%verified%';
                $where[] = "LOWER(verification_status) NOT LIKE %s";
                $values[] = '%skipped%';
            } elseif ($status === 'skipped') {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $where[] = "LOWER(verification_status) LIKE %s";
                $values[] = '%skipped%';
            } elseif ($status === 'unverified') {
                $where[] = "verification_status = %s";
                $values[] = 'unverified';
            }
        }

        // Form filter
        if (!empty($args['form_id'])) {
            $where[] = "form_id = %d";
            $values[] = (int) $args['form_id'];
        }

        // Date range filter
        if (!empty($args['date_from'])) {
            $where[] = "created_at >= %s";
            $values[] = sanitize_text_field($args['date_from']) . ' 00:00:00';
        }
        if (!empty($args['date_to'])) {
            $where[] = "created_at <= %s";
            $values[] = sanitize_text_field($args['date_to']) . ' 23:59:59';
        }

        $where_sql = '';
        if (!empty($where)) {
            $where_sql = 'WHERE ' . implode(' AND ', $where);
        }

        // Count total matching rows
        // Placeholders (%s, %d) are inside $where_sql which is built from hardcoded column comparisons above.
        if (!empty($values)) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
            $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table_name} {$where_sql}", ...$values));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table_name}");
        }

        // Build main query
        // Placeholders (%s, %d) are inside $where_sql which is built from hardcoded column comparisons above.
        if (!empty($values)) {
            if ((int) $args['per_page'] > 0) {
                $per_page = (int) $args['per_page'];
                $offset = ((int) $args['paged'] - 1) * $per_page;
                $all_values = array_merge($values, [$per_page, $offset]);
                // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
                $leads = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table_name} {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d", ...$all_values));
                // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
            } else {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
                $leads = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table_name} {$where_sql} ORDER BY created_at DESC", ...$values));
                // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
            }
        } else {
            if ((int) $args['per_page'] > 0) {
                $per_page = (int) $args['per_page'];
                $offset = ((int) $args['paged'] - 1) * $per_page;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $leads = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table_name} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset));
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $leads = $wpdb->get_results("SELECT * FROM {$this->table_name} ORDER BY created_at DESC");
            }
        }

        return [
            'leads' => $leads,
            'total' => $total,
        ];
    }

    /**
     * Get distinct form titles and IDs for filter dropdown
     */
    public function get_distinct_forms()
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results("SELECT DISTINCT form_id, form_title FROM {$this->table_name} ORDER BY form_title ASC");
    }

    /**
     * Delete a lead (for admin management)
     */
    public function delete_lead($id)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->delete($this->table_name, ['id' => $id], ['%d']);

        if ($result) {
            wp_cache_delete('authyo_leads_all', 'authyo_cf7');
        }

        return $result;
    }

    /**
     * Update the WhatsApp notification status for a specific lead row.
     *
     * Called by CF7_Authyo_WhatsApp_Notify after the API call completes.
     * Valid values: 'sent', 'failed'.
     *
     * @param int    $lead_id The lead row ID (from $wpdb->insert_id via self::$last_lead_id).
     * @param string $status  'sent' or 'failed'.
     * @return bool           True on success, false on failure.
     */
    public function update_whatsapp_status( $lead_id, $status ) {
        global $wpdb;

        $lead_id = (int) $lead_id;
        if ( $lead_id <= 0 ) {
            return false;
        }

        $allowed = [ 'sent', 'failed' ];
        if ( ! in_array( $status, $allowed, true ) ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->update(
            $this->table_name,
            [ 'whatsapp_status' => $status ],
            [ 'id' => $lead_id ],
            [ '%s' ],
            [ '%d' ]
        );

        if ( $result !== false ) {
            wp_cache_delete( 'authyo_leads_all', 'authyo_cf7' );
        }

        return $result !== false;
    }

    /**
     * Delete multiple leads by IDs (bulk delete)
     *
     * @param array $ids Array of lead IDs to delete
     * @return int Number of rows deleted
     */
    public function delete_leads_bulk($ids)
    {
        global $wpdb;

        if (empty($ids) || !is_array($ids)) {
            return 0;
        }

        $ids = array_map('absint', $ids);
        $ids = array_filter($ids);

        if (empty($ids)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $result = $wpdb->query($wpdb->prepare("DELETE FROM {$this->table_name} WHERE id IN ({$placeholders})", ...$ids));

        if ($result) {
            wp_cache_delete('authyo_leads_all', 'authyo_cf7');
        }

        return $result;
    }

    /**
     * Get all leads matching current filters for CSV export
     *
     * @param array $args Same filter args as get_leads_filtered (without pagination)
     * @return array Array of lead objects
     */
    public function get_leads_for_export($args = [])
    {
        $args['per_page'] = -1;
        $args['paged'] = 1;
        $result = $this->get_leads_filtered($args);
        return $result['leads'];
    }
}
