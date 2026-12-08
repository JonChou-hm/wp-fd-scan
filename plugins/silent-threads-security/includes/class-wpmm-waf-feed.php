<?php
if (!defined('ABSPATH')) exit;

class WPMM_WAF_Feed {

    const OPTION    = 'wpmm_waf_feed';
    const CRON_HOOK = 'wpmm_waf_feed_sync';
    const MAX_RULES = 300;
    const TARGETS   = ['query', 'post', 'cookie', 'json', 'path', 'header.User-Agent', 'header.Referer'];

    protected static $cache = null;
    protected static $disabled = [];

    public static function init() {
        add_action(self::CRON_HOOK, [__CLASS__, 'sync']);
        if (did_action('init')) self::ensure_scheduled(); else add_action('init', [__CLASS__, 'ensure_scheduled'], 20);
    }

    public static function ensure_scheduled() {
        if (!wp_next_scheduled(self::CRON_HOOK)) wp_schedule_event(time() + 7 * MINUTE_IN_SECONDS, 'twicedaily', self::CRON_HOOK);
    }

    public static function reset_cache() { self::$cache = null; self::$disabled = []; }

    public static function status() {
        $s = get_option(self::OPTION, []);
        return is_array($s) ? $s : [];
    }

    public static function rules() {
        if (self::$cache === null) {
            $s = self::status();
            self::$cache = isset($s['rules']) && is_array($s['rules']) ? $s['rules'] : [];
        }
        return self::$cache;
    }

    protected static function fail($message) {
        $s = self::status(); $s['last_error'] = $message; $s['checked_at'] = time();
        update_option(self::OPTION, $s, false);
        return new WP_Error('wpmm_waf_feed', $message);
    }

    public static function sync() {
        if (!class_exists('WPMM_Feed_Client')) return self::fail('Feed client missing.');
        $cur = self::status();
        $data = WPMM_Feed_Client::fetch('waf-rules', (int) ($cur['version'] ?? 0), false, (string) ($cur['audience'] ?? ''));
        if (is_wp_error($data)) return self::fail($data->get_error_message());
        if (!empty($data['up_to_date'])) { $cur['checked_at'] = time(); $cur['last_error'] = ''; update_option(self::OPTION, $cur, false); return true; }

        $raw = isset($data['rules']) && is_array($data['rules']) ? $data['rules'] : null;
        if ($raw === null) return self::fail('The WAF rule feed format was not recognised.');
        if (count($raw) > self::MAX_RULES) return self::fail('The WAF rule feed contained too many rules.');

        $valid = []; $skipped = [];
        foreach ($raw as $r) {
            $v = self::validate_rule($r);
            if (is_string($v)) $skipped[] = $v; else $valid[] = $v;
        }
        update_option(self::OPTION, [
            'version' => (int) $data['version'], 'audience' => $data['audience'],
            'fetched_at' => time(), 'checked_at' => time(),
            'rules' => $valid, 'skipped' => array_slice($skipped, 0, 20), 'last_error' => '',
        ], false);
        self::reset_cache();
        if (class_exists('WPMM_Activity_Log')) WPMM_Activity_Log::log('waf_feed_updated', 'version ' . (int) $data['version'], count($valid) . ' live WAF rule(s) loaded' . ($skipped ? ', ' . count($skipped) . ' skipped as unsafe or invalid' : '') . '.');
        return true;
    }

    public static function validate_rule($r) {
        if (!is_array($r)) return 'not an object';
        $id = (string) ($r['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $id)) return 'invalid id';
        $pattern = (string) ($r['pattern'] ?? '');
        if ($pattern === '' || strlen($pattern) > 1000) return $id . ': pattern missing or too long';
        if (!preg_match('/^(.).+\1([a-zA-Z]*)$/s', $pattern, $pm) || strpos($pm[2], 'e') !== false) return $id . ': pattern delimiters or modifiers not allowed';
        if (!class_exists('WPMM_Signature_Feed') || !WPMM_Signature_Feed::regex_is_safe($pattern)) return $id . ': pattern failed the safety test';
        $targets = [];
        foreach ((array) ($r['targets'] ?? []) as $t) if (is_string($t) && self::valid_field_name($t)) $targets[] = $t;
        $targets = array_values(array_unique($targets));
        if (!$targets) return $id . ': no valid targets';
        $require = [];
        $raw_req = $r['require'] ?? [];
        if (!is_array($raw_req) || count($raw_req) > 5) return $id . ': too many conditions';
        foreach ($raw_req as $c) {
            if (!is_array($c) || !isset($c['field'], $c['pattern']) || !is_string($c['field']) || !is_string($c['pattern'])) return $id . ': invalid condition';
            if (!self::valid_field_name($c['field'], true)) return $id . ': invalid condition field';
            if (strlen($c['pattern']) > 300 || !preg_match('/^(.).+\1([a-zA-Z]*)$/s', $c['pattern'], $cm) || strpos($cm[2], 'e') !== false || !WPMM_Signature_Feed::regex_is_safe($c['pattern'])) return $id . ': unsafe condition pattern';
            $require[] = ['field' => $c['field'], 'pattern' => $c['pattern']];
        }
        $severity = strtolower((string) ($r['severity'] ?? ''));
        if (!in_array($severity, ['critical', 'high', 'medium', 'low'], true)) return $id . ': invalid severity';
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', wp_check_invalid_utf8((string) ($r['name'] ?? ''), true)));
        if ($name === '' || mb_strlen($name) > 120) return $id . ': name missing or too long';
        $methods = array_values(array_intersect(array_map('strtoupper', (array) ($r['methods'] ?? [])), ['GET', 'POST', 'PUT', 'DELETE', 'PATCH']));
        return ['id' => $id, 'name' => $name, 'pattern' => $pattern, 'targets' => $targets, 'severity' => $severity,
                'mode' => ($r['mode'] ?? '') === 'enforce' ? 'enforce' : 'report', 'methods' => $methods, 'require' => $require];
    }

    public static function valid_field_name($name, $exact_only = false) {
        if (in_array($name, ['path', 'header.User-Agent', 'header.Referer'], true)) return true;
        if (!$exact_only && in_array($name, self::TARGETS, true)) return true;
        return (bool) preg_match('/^(query|post|cookie|json)\.[A-Za-z0-9_\-]{1,64}(\.[A-Za-z0-9_\-]{1,64}){0,3}$/', $name);
    }

    protected static function conditions_met(array $rule, array $fields) {
        foreach ($rule['require'] ?? [] as $c) {
            if (!isset($fields[$c['field']])) return false;
            $r = @preg_match($c['pattern'], (string) $fields[$c['field']]);
            if ($r !== 1) return false;
        }
        return true;
    }

    public static function find_match(WPMM_WAF_Request_Context $ctx, array $fields) {
        foreach (self::rules() as $rule) {
            if (isset(self::$disabled[$rule['id']])) continue;
            if ($rule['methods'] && !in_array($ctx->method, $rule['methods'], true)) continue;
            if (!empty($rule['require']) && !self::conditions_met($rule, $fields)) continue;
            foreach ($fields as $key => $value) {
                $hit = false;
                foreach ($rule['targets'] as $t) { if ($key === $t || strpos($key, $t . '.') === 0) { $hit = true; break; } }
                if (!$hit || $value === '' || strlen($value) > 65536) continue;
                $r = @preg_match($rule['pattern'], (string) $value);
                if ($r === false || preg_last_error() !== PREG_NO_ERROR) { self::$disabled[$rule['id']] = true; break; }
                if ($r) return [$rule, $key, (string) $value];
            }
        }
        return null;
    }

    public static function evaluate(WPMM_WAF_Request_Context $ctx, array $fields, $correlation_id) {
        $found = self::find_match($ctx, $fields);
        if (!$found) return;
        [$rule, $key, $value] = $found;
        if (class_exists('WPMM_WAF_False_Positive_Manager') && WPMM_WAF_False_Positive_Manager::is_excepted($rule['id'], $ctx)) return;

        $enforce = $rule['mode'] === 'enforce';
        $action = ($enforce && in_array($rule['severity'], ['critical', 'high'], true)) ? 'block' : 'log';
        $registry_rule = ['rule_id' => $rule['id'], 'name' => ($enforce ? '' : '[Live rule - report only] ') . $rule['name'], 'severity' => $rule['severity']];
        $match = new WPMM_WAF_Match_Result($key, mb_substr($value, 0, 200), 'Matched live WAF rule ' . $rule['id']);
        $confidence = $enforce ? 0.9 : 0.5;
        WPMM_WAF_Event_Logger::log($registry_rule, $match, $confidence, $action, $ctx, $correlation_id);
        if ($action === 'block') {
            if (class_exists('WPMM_Progressive_Response')) WPMM_Progressive_Response::respond($ctx->ip);
            WPMM_WAF_Action_Manager::execute('block', $registry_rule, $match);
        }
    }
}
