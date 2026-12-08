<?php
if (!defined('ABSPATH')) exit;

class WPMM_Scoring_Engine {

const SIGNAL_WEIGHTS = [
        'dangerous_execution' => 15,
        'obfuscation'         => 15,
        'user_controlled_input' => 20,
        'file_write'          => 20,
        'remote_connection'   => 20,
        'persistence'         => 25,
        'hidden_behavior'     => 30,
        'known_ioc'           => 50,
        'checksum_mismatch'   => 40,
        'credential_access'   => 25,
        'checkout_data'       => 20,
        'encoding'            => 10,
    ];

    const THRESHOLD_LOW = 15;
    const THRESHOLD_MEDIUM = 35;
    const THRESHOLD_HIGH = 60;
    const THRESHOLD_CRITICAL = 85;

protected static function categorize_finding($finding) {
        $signals = [];
        $rule_id = $finding['rule_id'] ?? '';
        $category = $finding['category'] ?? '';
        $reason = strtolower($finding['reason'] ?? '');

        if (strpos($rule_id, 'TAINT') !== false || strpos($reason, 'sink') !== false) {
            $signals[] = 'user_controlled_input';
            $signals[] = 'dangerous_execution';
        }
        if (strpos($rule_id, 'RCE') !== false || $category === 'dynamic-execution') {
            $signals[] = 'dangerous_execution';
        }
        if (strpos($reason, 'obfuscat') !== false || strpos($reason, 'encoded') !== false || strpos($reason, 'decode') !== false) {
            $signals[] = 'obfuscation';
        }
        if ($category === 'webshell' || strpos($rule_id, 'WEBSHELL') !== false) {
            $signals[] = 'dangerous_execution';
            $signals[] = 'hidden_behavior';
        }
        if ($category === 'credential-theft' || strpos($rule_id, 'AUTH') !== false) {
            $signals[] = 'credential_access';
            $signals[] = 'remote_connection';
        }
        if ($category === 'woocommerce-skimmer') {
            $signals[] = 'checkout_data';
            $signals[] = 'encoding';
            $signals[] = 'remote_connection';
        }
        if ($category === 'hidden_plugin' || $category === 'plugin_list_filter') {
            $signals[] = 'hidden_behavior';
        }
        if (in_array($category, ['important_file', 'theme_bootstrap'], true) || strpos($reason, 'persist') !== false) {
            $signals[] = 'persistence';
        }
        if (strpos($reason, 'checksum') !== false || strpos($reason, 'core integrity') !== false) {
            $signals[] = 'checksum_mismatch';
        }
        if (strpos($reason, 'outbound') !== false || strpos($reason, 'external') !== false || strpos($reason, 'c2') !== false || strpos($reason, 'beacon') !== false) {
            $signals[] = 'remote_connection';
        }
        if (strpos($reason, 'file_put_contents') !== false || strpos($reason, 'file write') !== false || strpos($reason, 'fwrite') !== false) {
            $signals[] = 'file_write';
        }
        if (strpos($reason, 'known') !== false && strpos($reason, 'malware') !== false) {
            $signals[] = 'known_ioc';
        }

        return array_unique($signals);
    }

public static function score_finding_group(array $findings) {
        $all_signals = [];
        foreach ($findings as $finding) {
            $all_signals = array_merge($all_signals, self::categorize_finding($finding));
        }
        $distinct_signals = array_unique($all_signals);

        $score = 0;
        foreach ($distinct_signals as $signal) {
            $score += self::SIGNAL_WEIGHTS[$signal] ?? 0;
        }
        $score = min(100, $score);

$has = array_flip($distinct_signals);
        $named_critical_combo = false;
        if (isset($has['user_controlled_input'], $has['obfuscation'], $has['dangerous_execution'])) {
            $named_critical_combo = true; 
        }
        if (isset($has['file_write'], $has['remote_connection'], $has['encoding'])) {
            $named_critical_combo = true; 
        }
        if (isset($has['checkout_data'], $has['encoding'], $has['remote_connection'])) {
            $named_critical_combo = true; 
        }
        if ($named_critical_combo) {
            $score = max($score, self::THRESHOLD_CRITICAL);
        }

        return [
            'score' => $score,
            'severity' => self::score_to_severity($score),
            'signals' => array_values($distinct_signals),
            'named_combination_triggered' => $named_critical_combo,
        ];
    }

    public static function score_to_severity($score) {
        if ($score >= self::THRESHOLD_CRITICAL) return 'critical';
        if ($score >= self::THRESHOLD_HIGH) return 'high';
        if ($score >= self::THRESHOLD_MEDIUM) return 'medium';
        if ($score >= self::THRESHOLD_LOW) return 'low';
        return 'informational';
    }
}
