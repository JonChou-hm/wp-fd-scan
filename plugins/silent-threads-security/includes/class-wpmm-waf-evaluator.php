<?php
if (!defined('ABSPATH')) exit;

class WPMM_WAF_Rule_Evaluator {

public static function get_detector_map() {
        static $map = null;
        if ($map !== null) return $map;
        $map = [];

$sql_rules = [
            'SQLI-001' => null, 'SQLI-002' => 'blind', 'SQLI-003' => 'time', 'SQLI-004' => 'boolean',
            'SQLI-005' => 'union', 'SQLI-006' => 'error', 'SQLI-007' => 'comment', 'SQLI-008' => 'operator',
            'SQLI-009' => 'function', 'SQLI-254' => null, 'WP-035' => null, 'WP-052' => null,
        ];
        foreach ($sql_rules as $rid => $sub) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($sub) { return WPMM_WAF_Rule_Evaluator::detect_sqli($ctx, $fields, $sub); };
        }

$xss_rules = [
            'XSS-001' => null, 'XSS-002' => 'reflected', 'XSS-003' => 'stored', 'XSS-004' => 'dom',
            'XSS-005' => 'html', 'XSS-006' => 'js', 'XSS-007' => 'event', 'XSS-239' => null,
            'WP-036' => null, 'WP-053' => null,
        ];
        foreach ($xss_rules as $rid => $sub) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($sub) { return WPMM_WAF_Rule_Evaluator::detect_xss($ctx, $fields, $sub); };
        }

$lfi_rules = ['LFI-001' => 'traversal', 'LFI-002' => 'traversal', 'LFI-003' => 'lfi', 'LFI-274' => 'traversal', 'RCE-075' => 'wrapper_input', 'RCE-076' => 'wrapper_filter', 'WP-049' => 'traversal'];
        foreach ($lfi_rules as $rid => $sub) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($sub) { return WPMM_WAF_Rule_Evaluator::detect_lfi($ctx, $fields, $sub); };
        }

$rfi_rules = ['RFI-001' => null, 'RCE-077' => 'data', 'RCE-078' => 'phar'];
        foreach ($rfi_rules as $rid => $sub) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($sub) { return WPMM_WAF_Rule_Evaluator::detect_rfi($ctx, $fields, $sub); };
        }

$rce_functions = [
            'RCE-056' => 'eval', 'RCE-057' => 'assert', 'RCE-058' => 'system', 'RCE-059' => 'exec',
            'RCE-060' => 'shell_exec', 'RCE-061' => 'passthru', 'RCE-064' => 'pcntl_exec', 'RCE-065' => 'create_function',
            'RCE-066' => 'dynamic', 'WP-032' => 'generic', 'WP-048' => 'generic',
        ];
        foreach ($rce_functions as $rid => $fn) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($fn) { return WPMM_WAF_Rule_Evaluator::detect_rce($ctx, $fields, $fn); };
        }

$obs_rules = [
            'OBS-081' => 'base64', 'OBS-082' => 'nested_base64', 'OBS-083' => 'base64_exec', 'OBS-084' => 'gzinflate_exec',
            'OBS-085' => 'gzuncompress_exec', 'OBS-086' => 'gzdecode_exec', 'OBS-087' => 'rot13_exec', 'OBS-088' => 'hex',
            'OBS-089' => 'chr', 'OBS-090' => 'ord', 'OBS-091' => 'pack', 'OBS-092' => 'sprintf', 'OBS-093' => 'vsprintf', 'OBS-094' => 'implode',
        ];
        foreach ($obs_rules as $rid => $sub) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($sub) { return WPMM_WAF_Rule_Evaluator::detect_obfuscation($ctx, $fields, $sub); };
        }

$cmd_rules = ['CMD-232' => 'chain_and', 'CMD-233' => 'chain_or'];
        foreach ($cmd_rules as $rid => $sub) {
            if (!WPMM_WAF_Rule_Registry::exists($rid)) continue;
            $map[$rid] = function ($ctx, $fields) use ($sub) { return WPMM_WAF_Rule_Evaluator::detect_command_injection($ctx, $fields, $sub); };
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if ($rule['attack_type'] === 'SSRF') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_ssrf($ctx, $fields); };
            }
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if ($rule['attack_type'] === 'Object Injection') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_object_injection($ctx, $fields); };
            }
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if ($rule['attack_type'] === 'XML Attack' || $rid === 'XXE-001') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_xxe($ctx, $fields); };
            }
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if ($rule['attack_type'] === 'File Attack' && !isset($map[$rid])) {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_file_attack($ctx, $fields); };
            }
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if ($rule['attack_type'] === 'AuthZ/CSRF') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_authz($ctx, $fields); };
            }
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if (!isset($map[$rid]) && $rule['attack_type'] === 'WAF Generic') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_generic_anomaly($ctx, $fields); };
            }
        }

$category_fallback = [
            'SQLi' => 'detect_sqli', 'Blind SQLi' => 'detect_sqli', 'Time-based SQLi' => 'detect_sqli',
            'Boolean SQLi' => 'detect_sqli', 'UNION SQLi' => 'detect_sqli', 'Error-based SQLi' => 'detect_sqli',
            'SQL comment injection' => 'detect_sqli', 'SQL operator abuse' => 'detect_sqli', 'Database function injection' => 'detect_sqli',
            'XSS' => 'detect_xss', 'Reflected XSS' => 'detect_xss', 'Stored XSS' => 'detect_xss', 'DOM XSS' => 'detect_xss',
            'HTML injection' => 'detect_xss', 'JavaScript injection' => 'detect_xss', 'Event-handler XSS' => 'detect_xss',
            'LFI/Path Traversal' => 'detect_lfi', 'Directory traversal' => 'detect_lfi', 'Path traversal' => 'detect_lfi', 'LFI' => 'detect_lfi',
            'RFI/Wrapper Abuse' => 'detect_rfi',
            'RCE/Command Injection' => 'detect_rce',
            'Malicious upload' => 'detect_file_attack', 'Executable upload' => 'detect_file_attack', 'PHP upload' => 'detect_file_attack',
        ];
        foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if (isset($map[$rid])) continue;
            if (!isset($category_fallback[$rule['attack_type']])) continue;
            $fn = $category_fallback[$rule['attack_type']];
            $map[$rid] = function ($ctx, $fields) use ($fn) { return call_user_func([WPMM_WAF_Rule_Evaluator::class, $fn], $ctx, $fields, null); };
        }

foreach (WPMM_WAF_Rule_Registry::all() as $rid => $rule) {
            if (isset($map[$rid])) continue;
            if ($rule['attack_type'] === 'Authentication Abuse') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_auth_abuse($ctx, $fields); };
            } elseif ($rule['attack_type'] === 'DoS/Resource Abuse') {
                $map[$rid] = function ($ctx, $fields) { return WPMM_WAF_Rule_Evaluator::detect_resource_abuse($ctx, $fields); };
            }
        }

        return $map;
    }

public static function detect_auth_abuse($ctx, array $fields) {
        if (strpos($ctx->endpoint, 'wp-login') === false && !isset($fields['post.log'])) return null;
        if (!class_exists('WPMM_Firewall')) return null;

        $ip = WPMM_Firewall::get_client_ip();
        $recent_attempts = method_exists('WPMM_Firewall', 'get_recent_failed_login_count')
            ? WPMM_Firewall::get_recent_failed_login_count($ip, 300)
            : 0;

        if ($recent_attempts >= 10) {
            return new WPMM_WAF_Match_Result('login', $ip, "{$recent_attempts} failed login attempts from this IP within 5 minutes");
        }
        return null;
    }

public static function detect_resource_abuse($ctx, array $fields) {
        foreach ($fields as $field => $raw_value) {
            $value = (string) $raw_value;
            if (strlen($value) > 100000) {
                return new WPMM_WAF_Match_Result($field, '[large value, ' . strlen($value) . ' bytes]', 'Individual parameter value exceeds a sane size threshold');
            }

if (preg_match('/^[A-Za-z0-9+\/=]{20,200}$/', trim($value)) && strpos($field, 'json') !== false) {
                continue; 
            }
        }
        return null;
    }

public static function detect_sqli($ctx, array $fields, $sub = null) {
        $sql_keywords = 'UNION|SELECT|INSERT|UPDATE|DELETE|DROP|ALTER|CREATE';
        $sql_functions = 'SLEEP|BENCHMARK|WAITFOR|pg_sleep|CONCAT|EXTRACTVALUE|UPDATEXML|LOAD_FILE';

        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

            switch ($sub) {
                case 'time':
                    if (preg_match('/\b(' . $sql_functions . ')\s*\(/i', $value) && preg_match('/\b(' . $sql_keywords . ')\b/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'DB delay function combined with SQL keyword');
                    }
                    break;
                case 'union':
                    if (preg_match('/\bUNION\b[\s\S]{0,60}\bSELECT\b/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'UNION SELECT syntax');
                    }
                    break;
                case 'boolean':
                    if (preg_match('/\b(AND|OR)\b\s*[\'"]?\s*\d+\s*[=<>!]+\s*\d+/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'Boolean predicate injection pattern');
                    }
                    break;
                case 'comment':
                    if (preg_match('/(--\s|\#|\/\*.*?\*\/)/i', $value) && preg_match('/\b(' . $sql_keywords . ')\b/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'SQL comment token combined with SQL keyword');
                    }
                    break;
                case 'function':
                    if (preg_match('/\b(' . $sql_functions . ')\s*\(/i', $value) && preg_match('/[\'"]\s*(OR|AND)\b/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'Database function combined with injection syntax');
                    }
                    break;
                case 'blind':
                case 'error':
                case 'operator':
                default:

$has_keyword = preg_match('/\b(' . $sql_keywords . ')\b/i', $value);
                    $has_injection_syntax = preg_match('/[\'"]\s*(OR|AND)\s+[\'"0-9]|;\s*(DROP|DELETE|UPDATE)\b/i', $value);
                    if ($has_keyword && $has_injection_syntax) {
                        return new WPMM_WAF_Match_Result($field, $value, 'SQL keyword combined with injection-style syntax');
                    }
            }
        }
        return null;
    }

public static function detect_xss($ctx, array $fields, $sub = null) {
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

            switch ($sub) {
                case 'event':
                    if (preg_match('/\bon(error|click|load|mouseover|focus)\s*=\s*[\'"]?[^\'">]*[\'"]?/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'HTML event-handler attribute with executable content');
                    }
                    break;
                case 'js':
                    if (preg_match('/javascript\s*:/i', $value) || preg_match('/<script\b/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'JavaScript source or scriptable URI');
                    }
                    break;
                case 'html':
                    if (preg_match('/<(iframe|object|embed|svg|link|meta)\b/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'Active/executable HTML element');
                    }
                    break;
                default:
                    if (preg_match('/<script\b[^>]*>|javascript\s*:|on\w+\s*=\s*[\'"]|<iframe\b|<svg\b[^>]*on\w+/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'Executable markup or scriptable URI/event-handler pattern');
                    }
            }
        }
        return null;
    }

public static function detect_lfi($ctx, array $fields, $sub = null) {
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::canonicalize_path($raw_value);
            if ($value === '') continue;

            if ($sub === 'wrapper_input' && stripos($value, 'php://input') !== false) {
                return new WPMM_WAF_Match_Result($field, $value, 'php://input wrapper supplied to a parameter');
            }
            if ($sub === 'wrapper_filter' && stripos($value, 'php://filter') !== false) {
                return new WPMM_WAF_Match_Result($field, $value, 'php://filter wrapper supplied to a parameter');
            }

            if (preg_match('#(\.\./|\.\.\\\\){2,}#', $value) || preg_match('#/etc/(passwd|shadow)#i', $value) || preg_match('#win\.ini#i', $value)) {
                return new WPMM_WAF_Match_Result($field, $value, 'Path traversal sequence or sensitive local path');
            }
        }
        return null;
    }

public static function detect_rfi($ctx, array $fields, $sub = null) {
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

            if ($sub === 'data' && preg_match('#^data://#i', $value)) {
                return new WPMM_WAF_Match_Result($field, $value, 'data:// wrapper supplied to an include-like parameter');
            }
            if ($sub === 'phar' && preg_match('#^phar://#i', $value)) {
                return new WPMM_WAF_Match_Result($field, $value, 'phar:// wrapper supplied to an include-like parameter');
            }
            if (preg_match('#^(https?|ftp)://#i', $value) && preg_match('/\b(file|path|include|page|template|load)\b/i', $field)) {
                return new WPMM_WAF_Match_Result($field, $value, 'Remote URL supplied to an include-like parameter');
            }
        }
        return null;
    }

public static function detect_rce($ctx, array $fields, $function_name = null) {
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

            if ($function_name === 'dynamic') {
                if (preg_match('/\$\w+\s*\(\s*\$_(GET|POST|REQUEST)/i', $value)) {
                    return new WPMM_WAF_Match_Result($field, $value, 'Variable-function call fed directly from request data');
                }
                continue;
            }
            if ($function_name === 'generic' || $function_name === null) {

if (preg_match('/\b(eval|assert|system|exec|shell_exec|passthru)\s*\(\s*[^)\s][^)]*\)/i', $value)) {
                    return new WPMM_WAF_Match_Result($field, $value, 'Dangerous PHP execution function present in request data');
                }
                continue;
            }
            if (preg_match('/\b' . preg_quote($function_name, '/') . '\s*\(\s*[^)\s][^)]*\)/i', $value)) {
                return new WPMM_WAF_Match_Result($field, $value, "{$function_name}() call present in request data");
            }
        }
        return null;
    }

public static function detect_obfuscation($ctx, array $fields, $sub = null) {
        $decoders = [
            'base64_exec' => 'base64_decode',
            'gzinflate_exec' => 'gzinflate',
            'gzuncompress_exec' => 'gzuncompress',
            'gzdecode_exec' => 'gzdecode',
            'rot13_exec' => 'str_rot13',
        ];

        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

            if (isset($decoders[$sub])) {
                $decoder = preg_quote($decoders[$sub], '/');

$sink_wraps_decoder = '/(eval|assert|system|exec|passthru)\s*\(\s*' . $decoder . '\s*\(/i';
                $decoder_then_sink = '/' . $decoder . '\s*\([^)]*\)[\s\S]{0,80}?(eval|assert|system)\s*\(/i';
                if (preg_match($sink_wraps_decoder, $value) || preg_match($decoder_then_sink, $value)) {
                    return new WPMM_WAF_Match_Result($field, $value, 'Decode function chained directly into a PHP execution sink');
                }
            }

            switch ($sub) {
                case 'nested_base64':
                    if (preg_match('/base64_decode\s*\(\s*base64_decode/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'Nested (double) base64 decoding');
                    }
                    break;
                case 'hex':
                    if (preg_match('/\\\\x[0-9a-f]{2}(\\\\x[0-9a-f]{2}){4,}/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'Long hex-escaped byte sequence');
                    }
                    break;
                case 'chr':
                    if (preg_match('/(chr\s*\(\s*\d+\s*\)\s*\.\s*){4,}/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'chr()-based character reconstruction chain');
                    }
                    break;
                case 'ord':
                    if (preg_match('/(ord\s*\([^)]+\)[,\s]*){4,}/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'ord()-based reconstruction pattern');
                    }
                    break;
                case 'pack':
                    if (preg_match('/pack\s*\(\s*[\'"]H\*[\'"]/i', $value)) {
                        return new WPMM_WAF_Match_Result($field, $value, 'pack() used for hex-to-binary reconstruction');
                    }
                    break;
                case 'base64':

if (class_exists('WPMM_RulePack')) {
                        $findings = WPMM_RulePack::evaluate_rulepack("<?php " . $value, false);
                        foreach ($findings as $f) {
                            if (strpos($f['rule_id'], 'WPMM-PHP-OBF') === 0) {
                                return new WPMM_WAF_Match_Result($field, $value, 'Decode chain detected by the existing chain analyzer: ' . $f['reason']);
                            }
                        }
                    }
                    break;
            }
        }
        return null;
    }

public static function detect_command_injection($ctx, array $fields, $sub) {
        $pattern = $sub === 'chain_or' ? '/\|\|\s*[a-z_\-\/]+/i' : '/&&\s*[a-z_\-\/]+/i';
        $shell_hint = '/\b(cat|ls|whoami|wget|curl|nc|bash|sh|rm|chmod)\b/i';

        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

if (preg_match($pattern, $value) && preg_match($shell_hint, $value)) {
                return new WPMM_WAF_Match_Result($field, $value, 'Shell command-chaining operator combined with a recognizable command token');
            }
        }
        return null;
    }

public static function detect_ssrf($ctx, array $fields) {

$own_host = wp_parse_url(home_url(), PHP_URL_HOST);

        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '' || !preg_match('#^https?://#i', $value)) continue;

            $host = wp_parse_url($value, PHP_URL_HOST);
            if (!$host) continue;
            if ($own_host && strcasecmp($host, $own_host) === 0) continue; 

            if (in_array($host, ['localhost', '127.0.0.1', '::1', '169.254.169.254'], true)) {
                return new WPMM_WAF_Match_Result($field, $value, 'URL points at localhost or a cloud-metadata endpoint');
            }
            if (preg_match('/^(10\.|172\.(1[6-9]|2\d|3[01])\.|192\.168\.)/', $host)) {
                return new WPMM_WAF_Match_Result($field, $value, 'URL points at a private/internal IPv4 range');
            }
        }
        return null;
    }

public static function detect_object_injection($ctx, array $fields) {
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;

if (preg_match('/O:\d+:"[^"]+":\d+:\{/', $value)) {
                return new WPMM_WAF_Match_Result($field, $value, 'Serialized PHP object structure detected');
            }
        }
        return null;
    }

public static function detect_xxe($ctx, array $fields) {
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize($raw_value);
            if ($value === '') continue;
            if (preg_match('/<!DOCTYPE[^>]*\[.*<!ENTITY/is', $value) || preg_match('/<!ENTITY[^>]*SYSTEM/i', $value)) {
                return new WPMM_WAF_Match_Result($field, $value, 'XML external entity (XXE) declaration detected');
            }
        }
        return null;
    }

public static function detect_file_attack($ctx, array $fields) {
        foreach ($fields as $field => $raw_value) {

if ($field === 'path') continue;

            $value = WPMM_WAF_Normalizer::canonicalize_path($raw_value);
            if ($value === '') continue;

$field_lower = strtolower($field);
            $has_file_context = strpos($field_lower, 'file') !== false || strpos($field_lower, 'upload') !== false
                || strpos($field_lower, 'attachment') !== false;
            if (preg_match('/\.(php\d?|phtml|phar)(\.|$)/i', $value) && $has_file_context) {
                return new WPMM_WAF_Match_Result($field, $value, 'Executable PHP-family extension in a file-related parameter');
            }
        }
        return null;
    }

public static function detect_authz($ctx, array $fields) {
        if (strpos($ctx->endpoint, 'ajax:') !== 0 && strpos($ctx->endpoint, 'admin:') !== 0) return null;
        if (!in_array($ctx->method, ['POST', 'PUT', 'DELETE'], true) || $ctx->current_user_id <= 0) return null;

        foreach (['_wpnonce', '_ajax_nonce', '_nonce', 'nonce', 'security', 'wpnonce'] as $param) {
            if (isset($ctx->raw_post[$param]) || isset($ctx->raw_query[$param])) return null;
        }
        $headers = array_change_key_case((array) $ctx->raw_headers, CASE_LOWER);
        if (!empty($headers['x-wp-nonce']) || !empty($_SERVER['HTTP_X_WP_NONCE'])) return null;

        $source = $headers['origin'] ?? (isset($_SERVER['HTTP_ORIGIN']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '');
        if ($source === '' || $source === 'null') $source = $headers['referer'] ?? (isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '');
        $source_host = $source ? strtolower((string) wp_parse_url($source, PHP_URL_HOST)) : '';
        $site_host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $admin_host = strtolower((string) wp_parse_url(admin_url(), PHP_URL_HOST));

        if ($source_host === '' || $source_host === $site_host || $source_host === $admin_host) return null;

        return new WPMM_WAF_Match_Result('origin', $source_host, 'Authenticated state-changing request from another site (' . $source_host . ') with no nonce - a cross-site request forgery pattern');
    }

public static function detect_generic_anomaly($ctx, array $fields) {
        $signals = 0;
        foreach ($fields as $field => $raw_value) {
            $value = WPMM_WAF_Normalizer::normalize((string) $raw_value);
            if ($value === '') continue;
            if (preg_match('/[<>{}$`;|&]{3,}/', $value)) $signals++;
            if (strlen($value) > 2000) $signals++;
            if (preg_match('/%[0-9a-f]{2}%[0-9a-f]{2}%[0-9a-f]{2}/i', $value)) $signals++; 
        }

if ($signals >= 2) {
            return new WPMM_WAF_Match_Result('multiple', '', 'Multiple weak anomaly signals present together (length/special-characters/multi-encoding)');
        }
        return null;
    }
}

class WPMM_WAF_Match_Result {
    public $field;
    public $value;
    public $reason;
    public function __construct($field, $value, $reason) {
        $this->field = $field;
        $this->value = $value;
        $this->reason = $reason;
    }
}
