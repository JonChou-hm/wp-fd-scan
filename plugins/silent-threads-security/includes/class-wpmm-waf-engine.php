<?php
if (!defined('ABSPATH')) exit;

class WPMM_WAF_Engine {

    public static function init() {
        add_action('init', [__CLASS__, 'evaluate_request'], 2);
    }

    public static function evaluate_request() {
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) return;
        if (!(bool) get_option('wpmm_waf_engine_enabled', true)) return;
        if (is_admin() && current_user_can('manage_options') && !wp_doing_ajax()) {

return;
        }

        $ctx = WPMM_WAF_Request_Context::from_current_request();
        $fields = WPMM_WAF_Field_Extractor::extract($ctx);
        $correlation_id = wp_generate_password(12, false, false);

foreach (WPMM_WAF_CVE_Engine::evaluate($ctx, $fields) as $cve_match) {
            $rule = ['rule_id' => $cve_match['cve_id'], 'name' => 'CVE: ' . $cve_match['product'], 'severity' => $cve_match['severity']];
            $match = new WPMM_WAF_Match_Result($cve_match['field'], $cve_match['value'], "Matched known exploit pattern for {$cve_match['cve_id']}");
            $band = WPMM_WAF_Confidence_Scorer::confidence_band($cve_match['confidence']);
            $action = WPMM_WAF_Action_Manager::decide($band);
            WPMM_WAF_Event_Logger::log($rule, $match, $cve_match['confidence'], $action, $ctx, $correlation_id);
            if (class_exists('WPMM_Progressive_Response')) {
                WPMM_Progressive_Response::respond($ctx->ip);
            }
            if ($action === 'block') {
                WPMM_WAF_Action_Manager::execute($action, $rule, $match);
                return;
            }
        }

        foreach (WPMM_WAF_Rule_Registry::all() as $rule_id => $rule) {
            if (!WPMM_WAF_Rule_Registry::is_enabled($rule_id)) continue;
            $detector = WPMM_WAF_Rule_Registry::get_detector($rule_id);
            if (!$detector) continue; 

            $match = call_user_func($detector, $ctx, $fields);
            if ($match === null) continue;

            if (WPMM_WAF_False_Positive_Manager::is_excepted($rule_id, $ctx)) continue;

            $confidence = WPMM_WAF_Confidence_Scorer::score($rule, $match, $ctx);
            $band = WPMM_WAF_Confidence_Scorer::confidence_band($confidence);
            $action = WPMM_WAF_Action_Manager::decide($band);

            WPMM_WAF_Event_Logger::log($rule, $match, $confidence, $action, $ctx, $correlation_id);
            if (class_exists('WPMM_Progressive_Response')) {
                WPMM_Progressive_Response::respond($ctx->ip);
            }

            if ($action === 'block') {
                WPMM_WAF_Action_Manager::execute($action, $rule, $match);
                return; 
            }
        }

        if (class_exists('WPMM_WAF_Feed')) WPMM_WAF_Feed::evaluate($ctx, $fields, $correlation_id);
    }

public static function evaluate_context_for_testing(WPMM_WAF_Request_Context $ctx, $only_rule_id = null) {
        $fields = WPMM_WAF_Field_Extractor::extract($ctx);
        $results = [];

        foreach (WPMM_WAF_Rule_Registry::all() as $rule_id => $rule) {
            if ($only_rule_id !== null && $rule_id !== $only_rule_id) continue;
            if (!WPMM_WAF_Rule_Registry::is_enabled($rule_id)) continue;
            $detector = WPMM_WAF_Rule_Registry::get_detector($rule_id);
            if (!$detector) continue;

            $match = call_user_func($detector, $ctx, $fields);
            if ($match === null) continue;

            $confidence = WPMM_WAF_Confidence_Scorer::score($rule, $match, $ctx);
            $band = WPMM_WAF_Confidence_Scorer::confidence_band($confidence);
            $action = WPMM_WAF_Action_Manager::decide($band);

            $results[] = [
                'rule_id' => $rule_id, 'rule_name' => $rule['name'], 'match' => $match,
                'confidence' => $confidence, 'confidence_band' => $band, 'action' => $action,
            ];
        }
        return $results;
    }

public static function coverage_report() {
        $all = WPMM_WAF_Rule_Registry::all();
        $rows = [];
        foreach ($all as $rule_id => $rule) {
            $implemented = WPMM_WAF_Rule_Registry::has_detector($rule_id);
            $rows[] = [
                'rule_id' => $rule_id,
                'name' => $rule['name'],
                'registered' => true,
                'implemented' => $implemented,
                'severity' => $rule['severity'],
                'action' => $rule['action'],
            ];
        }
        return [
            'total' => count($all),
            'implemented' => WPMM_WAF_Rule_Registry::implemented_count(),
            'rows' => $rows,
        ];
    }
}
