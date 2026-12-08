<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Site_Health_Checker {

    /**
     * Run a full site health check
     *
     * @return array
     */
    public static function run_check() {
        $results = [
            'wordpress' => self::check_wordpress(),
            'php'       => self::check_php(),
            'plugins'   => self::check_plugins(),
            'security'  => self::check_security(),
            'performance' => self::check_performance(),
        ];

        $issues = [];
        foreach ($results as $category => $data) {
            if (!empty($data['issues'])) {
                foreach ($data['issues'] as $issue) {
                    $issues[] = '[' . $category . '] ' . $issue;
            }
            }
        }

        return [
            'score'  => self::calculate_score($results),
            'results' => $results,
            'issues' => $issues,
            'summary' => empty($issues) ? 'All checks passed!' : count($issues) . ' issue(s) found',
        ];
    }

    /**
     * Check WordPress version
     */
    private static function check_wordpress() {
        global $wp_version;

        $issues = [];
        if ($wp_version && version_compare($wp_version, '6.0', '<')) {
            $issues[] = "WordPress $wp_version is outdated";
        }

        return [
            'version' => $wp_version,
            'status'  => empty($issues) ? 'ok' : 'warning',
            'issues'  => $issues,
        ];
    }

    /**
     * Check PHP version
     */
    private static function check_php() {
        $issues = [];
        if (version_compare(PHP_VERSION, '8.0', '<')) {
            $issues[] = "PHP " . PHP_VERSION . " is outdated (8.0+ recommended)";
        }

        return [
            'version' => PHP_VERSION,
            'status'  => empty($issues) ? 'ok' : 'warning',
            'issues'  => $issues,
        ];
    }

    /**
     * Check plugins for updates
     */
    private static function check_plugins() {
        $updates = [];
        $plugin_count = 0;

        if (function_exists('get_plugin_updates')) {
            $updates = \get_plugin_updates();
        }

        if (function_exists('get_plugins')) {
            $plugins = \get_plugins();
            $plugin_count = count($plugins);
        }

        $issues = [];

        if (!empty($updates)) {
            $issues[] = count($updates) . " plugin(s) have updates available";
        }

        return [
            'count'  => $plugin_count,
            'updates' => count($updates),
            'status'  => empty($issues) ? 'ok' : 'info',
            'issues'  => $issues,
        ];
    }

    /**
     * Check security settings
     */
    private static function check_security() {
        $issues = [];

        if (\defined('WP_DEBUG') && WP_DEBUG) {
            $issues[] = "WP_DEBUG is enabled";
        }

        if (!\is_ssl()) {
            $issues[] = "Site not using SSL";
        }

        return [
            'status' => empty($issues) ? 'ok' : 'warning',
            'issues' => $issues,
        ];
    }

    /**
     * Check performance indicators
     */
    private static function check_performance() {
        $issues = [];

        $memory = \ini_get('memory_limit');
        if ($memory && self::convert_to_bytes($memory) < 256 * 1024 * 1024) {
            $issues[] = "Memory limit is $memory (256M+ recommended)";
        }

        $max_exec = \ini_get('max_execution_time');
        if ($max_exec && $max_exec < 30) {
            $issues[] = "Max execution time is {$max_exec}s (30s+ recommended)";
        }

        return [
            'memory_limit'   => $memory,
            'max_exec_time'  => $max_exec,
            'status'         => empty($issues) ? 'ok' : 'warning',
            'issues'         => $issues,
        ];
    }

    /**
     * Calculate overall health score
     */
    private static function calculate_score($results) {
        $total = 0;
        $issues = 0;

        foreach ($results as $data) {
            $total++;
            if ($data['status'] === 'ok') {
                // Full score
            } elseif ($data['status'] === 'warning') {
                $issues++;
            } else {
                $issues += 0.5;
            }
        }

        return $total > 0 ? round((($total - $issues) / $total) * 100) : 100;
    }

    /**
     * Convert memory string to bytes
     */
    private static function convert_to_bytes($value) {
        $value = trim($value);
        $last = strtolower($value[strlen($value) - 1]);
        $value = (int) $value;

        switch ($last) {
            case 'g': $value *= 1024 * 1024 * 1024; break;
            case 'm': $value *= 1024 * 1024; break;
            case 'k': $value *= 1024; break;
        }

        return $value;
    }

    /**
     * Get health check summary for chatbot
     *
     * @return string
     */
    public static function get_summary() {
        $check = self::run_check();

        $summary = "Site Health Score: {$check['score']}%\n";

        if (!empty($check['issues'])) {
            $summary .= "\nIssues found:\n";
            foreach ($check['issues'] as $issue) {
                $summary .= "• $issue\n";
            }
        } else {
            $summary .= "\nAll checks passed! Your site is healthy.";
        }

        return $summary;
    }
}
