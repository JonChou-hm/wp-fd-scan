<?php
// https://deliciousbrains.com/managing-custom-tables-wordpress/

class TPUL_BASE_DB_API {

    static $primary_key = '_id';

    public static function get_primary_key() {
        return self::$primary_key;
    }

    public static function _table() {
        global $wpdb;
        $tablename = strtolower(get_called_class());
        $tablename = str_replace('wpas_model_', 'wpas_', $tablename);
        return $wpdb->prefix . $tablename;
    }

    private static function _fetch_sql($value) {
        global $wpdb;
        $sql = sprintf('SELECT * FROM %s WHERE %s = %%s', self::_table(), static::$primary_key);
        return $wpdb->prepare($sql, $value);
    }

    public static function valid_check($data) {
        global $wpdb;

        $conditions = [];
        $values = [];

        foreach ($data as $key => $value) {
            $conditions[] = "`" . sanitize_key($key) . "` = %s";
            $values[] = $value;
        }

        $sql_where = implode(' AND ', $conditions);
        $sql = "SELECT * FROM " . self::_table() . " WHERE $sql_where";

        $prepared_sql = $wpdb->prepare($sql, ...$values);
        $results = $wpdb->get_results($prepared_sql);

        return count($results) === 0;
    }

    public static function get($value) {
        global $wpdb;
        return $wpdb->get_row(self::_fetch_sql($value));
    }

    public static function insert($data) {
        global $wpdb;
        $result = $wpdb->insert(self::_table(), $data);
        if ($result === false) {
            error_log('Failed to insert into ' . self::_table() . '. Error: ' . $wpdb->last_error);
            error_log('Data attempted to insert: ' . print_r($data, true));
            return false;
        }
        return $wpdb->insert_id;
    }

    public static function update($data, $where) {
        global $wpdb;
        $wpdb->update(self::_table(), $data, $where);
    }

    public static function delete($value) {
        global $wpdb;
        $sql = sprintf('DELETE FROM %s WHERE %s = %%s', self::_table(), static::$primary_key);
        return $wpdb->query($wpdb->prepare($sql, $value));
    }

    public static function fetch($value) {
        global $wpdb;
        $value = intval($value);
        $sql   = 'SELECT * FROM ' . self::_table() . " WHERE `" . static::$primary_key . "` = '$value' order by `created_at` DESC";
        return $wpdb->get_results($sql);
    }

    public static function fetch_all() {
        global $wpdb;
        $sql   = 'SELECT * FROM ' . self::_table() . " order by `created_at` DESC";
        return $wpdb->get_results($sql);
    }

    public static function fetch_by_column_value($column, $value) {
        global $wpdb;
        $safe_column = sanitize_key($column);
        $sql = sprintf('SELECT * FROM %s WHERE `%s` = %%s', self::_table(), $safe_column);
        return $wpdb->get_results($wpdb->prepare($sql, $value));
    }

    public static function fetch_by_column_value_order_by($column, $value, $order_by) {
        global $wpdb;
        $sql = sprintf('SELECT * FROM %s WHERE `%s` = %%s order by %s', self::_table(), sanitize_key($column), sanitize_key($order_by));
        return $wpdb->get_results($wpdb->prepare($sql, $value));
    }

    public static function fetch_by_column_value_order_by_limit($column, $value, $order_by, $limit) {
        global $wpdb;
        $sql = sprintf('SELECT * FROM %s WHERE `%s` = %%s order by %s limit %d', self::_table(), sanitize_key($column), sanitize_key($order_by), intval($limit));
        return $wpdb->get_results($wpdb->prepare($sql, $value));
    }

    public static function fetch_by_column_value_order_by_limit_offset($column, $value, $order_by, $limit, $offset) {
        global $wpdb;
        $sql = sprintf('SELECT * FROM %s WHERE `%s` = %%s order by %s limit %d offset %d', self::_table(), sanitize_key($column), sanitize_key($order_by), intval($limit), intval($offset));
        return $wpdb->get_results($wpdb->prepare($sql, $value));
    }

    public static function fetch_by_column_value_order_by_limit_offset_desc($column, $value, $order_by, $limit, $offset) {
        global $wpdb;
        $sql = sprintf('SELECT * FROM %s WHERE `%s` = %%s order by %s DESC limit %d offset %d', self::_table(), sanitize_key($column), sanitize_key($order_by), intval($limit), intval($offset));
        return $wpdb->get_results($wpdb->prepare($sql, $value));
    }

    public static function fetch_by_column_value_order_by_limit_offset_asc($column, $value, $order_by, $limit, $offset) {
        global $wpdb;
        $sql = sprintf('SELECT * FROM %s WHERE `%s` = %%s order by %s ASC limit %d offset %d', self::_table(), sanitize_key($column), sanitize_key($order_by), intval($limit), intval($offset));
        return $wpdb->get_results($wpdb->prepare($sql, $value));
    }

    public static function fetch_by_multiple_column_value($data) {
        global $wpdb;
        $conditions = [];
        $values = [];

        foreach ($data as $key => $value) {
            $conditions[] = "`" . sanitize_key($key) . "` = %s";
            $values[] = $value;
        }

        $sql = "SELECT * FROM " . self::_table() . " WHERE " . implode(' AND ', $conditions);
        $prepared_sql = $wpdb->prepare($sql, ...$values);

        return $wpdb->get_results($prepared_sql);
    }

    public static function count_all() {
        global $wpdb;
        $sql   = 'SELECT COUNT(*) FROM ' . self::_table();
        return $wpdb->get_var($sql);
    }

    public static function purge_older_than($date) {
        global $wpdb;
        $sql   = 'DELETE FROM ' . self::_table() . " WHERE `created_at` < %s";
        return $wpdb->query($wpdb->prepare($sql, $date));
    }

    public static function does_table_exist() {
        global $wpdb;
        $table_name = self::_table();
        $query = $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name));
        return $wpdb->get_var($query) === $table_name;
    }

    public static function insert_id() {
        global $wpdb;
        return $wpdb->insert_id;
    }

    public static function date_to_time($date) {
        return strtotime($date . ' GMT');
    }

    public static function time_to_date($time) {
        return gmdate('Y-m-d H:i:s', $time);
    }

    public static function now() {
        return self::time_to_date(time());
    }
}

class TPUL_terms_user_state extends TPUL_BASE_DB_API {

    static $primary_key = 'userstate_primary_key';

    public static function get_primary_key() {
        return self::$primary_key;
    }

    public static function fetch_latest_time_last_action($user_id) {
        global $wpdb;

        if (!is_numeric($user_id)) {
            error_log('Invalid user_id provided to fetch_latest_time_last_action: ' . $user_id);
            return false;
        }

        $sql = $wpdb->prepare(
            'SELECT * FROM ' . self::_table() . ' WHERE `user_id` = %d ORDER BY `timestamp_last_action` DESC LIMIT 1',
            $user_id
        );

        $results = $wpdb->get_results($sql);
        if ($wpdb->last_error) {
            error_log('Database error in fetch_latest_time_last_action: ' . $wpdb->last_error);
            return false;
        }

        return $results;
    }

    public static function insert($data) {
        global $wpdb;
        if (empty($data)) {
            error_log('No data provided for insert');
            return false;
        }
        $result = $wpdb->insert(self::_table(), $data);
        if ($result === false) {
            error_log('Database error in insert: ' . $wpdb->last_error);
            return false;
        }
        return $wpdb->insert_id;
    }

    public static function update($data, $where) {
        global $wpdb;
        if (empty($data) || empty($where)) {
            error_log('Missing data or where clause for update');
            return false;
        }
        $result = $wpdb->update(self::_table(), $data, $where);
        if ($result === false) {
            error_log('Database error in update: ' . $wpdb->last_error);
            return false;
        }
        return $result;
    }

    public static function fetch_by_column_value($column, $value) {
        global $wpdb;
        if (empty($column)) {
            error_log('No column specified for fetch_by_column_value');
            return false;
        }
        $sql = $wpdb->prepare(
            'SELECT * FROM ' . self::_table() . ' WHERE `' . sanitize_key($column) . '` = %s',
            $value
        );

        $results = $wpdb->get_results($sql);
        if ($wpdb->last_error) {
            error_log('Database error in fetch_by_column_value: ' . $wpdb->last_error);
            return false;
        }
        return $results;
    }

    public static function fetch_by_multiple_column_value($conditions) {
        global $wpdb;
        if (empty($conditions)) {
            error_log('No conditions provided for fetch_by_multiple_column_value');
            return false;
        }
        $where_clauses = [];
        $values = [];
        foreach ($conditions as $column => $value) {
            $where_clauses[] = "`" . sanitize_key($column) . "` = %s";
            $values[] = $value;
        }
        $sql = 'SELECT * FROM ' . self::_table() . ' WHERE ' . implode(' AND ', $where_clauses);
        $prepared_sql = $wpdb->prepare($sql, ...$values);
        $results = $wpdb->get_results($prepared_sql);
        if ($wpdb->last_error) {
            error_log('Database error in fetch_by_multiple_column_value: ' . $wpdb->last_error);
            return false;
        }
        return $results;
    }
}
