<?php
if (!defined('ABSPATH')) exit;

class IWB_Dao {
    var $Utils;

    public function __construct() {
        $this->Utils=new IWB_DaoUtils();
    }

    // NOTE: The free build persists everything to wp_options via IWB_Manager /
    // IWB_PluginOptions and never creates a custom table. The metadata-driven
    // raw-SQL layer that used to live here (orm/orms/queryFor*/insert/update/
    // delete/getQuerySql) built queries by string concatenation with no
    // $wpdb->prepare() and was unreachable dead code, so it has been removed
    // rather than shipped. If a future feature needs SQL, rebuild it on
    // $wpdb->prepare()/esc_sql()/esc_like(). The two helpers below are still
    // referenced by IWB_DaoUtils and only emit backtick-quoted, lowercased
    // identifiers / a static pattern list — no request data reaches them.

    public function encodeColumn($class, $column, $alias='') {
        return '`'.strtolower($column).'`';
    }
    public function getSearchPatterns() {
        $patterns=array('Equals', 'Like', 'Ids', 'From', 'To', 's', '');
        return $patterns;
    }
}
