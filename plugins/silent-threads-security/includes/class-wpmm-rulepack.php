<?php
if (!defined('ABSPATH')) exit;

class WPMM_RulePack {

const RULEPACK_VERSION = '1.0.0';

    public static function evaluate_rulepack($content, $is_core = false) {
        $findings = [];
        $seen = [];

        foreach (self::get_all_rules() as $rule) {
            if ($is_core && !$rule['run_on_core']) continue;
            if (in_array($rule['description'], $seen, true)) continue;

            $offset = call_user_func($rule['evaluate'], $content);
            if ($offset === false) continue;

            $findings[] = [
                'severity'     => $rule['severity'],
                'reason'       => $rule['description'],
                'snippet'      => WPMM_Detector::extract_snippet($content, is_int($offset) ? $offset : 0),
                'rule_id'      => $rule['rule_id'],
                'category'     => $rule['category'],
                'attack_class' => $rule['attack_class'],
                'confidence'   => $rule['confidence'],
            ];
            $seen[] = $rule['description'];
        }

        return $findings;
    }

    public static function get_all_rules() {
        return array_merge(
            self::dynamic_execution_rules(),
            self::webshell_combination_rules(),
            self::taint_flow_rules(),
            self::credential_theft_rules(),
            self::decode_chain_rules()
        );
    }

protected static function decode_chain_rules() {
        return [
            [
                'rule_id' => 'WPMM-PHP-OBF-010',
                'name' => 'Multi-hop decode chain feeding a dangerous sink',
                'category' => 'decode-chain',
                'attack_class' => 'Obfuscation',
                'severity' => 'critical',
                'confidence' => 'high',
                'run_on_core' => false,
                'description' => 'Multiple decode/transform functions are nested inside one another (2 or more hops), and the fully-unwound result feeds into a dangerous execution/file function - this generic multi-hop pattern is a much stronger obfuscation signal than any single decode function alone, since legitimate code essentially never nests several unrelated decoding operations together before executing the result',
                'evaluate' => function ($content) {
                    $result = self::find_decode_chain($content);
                    if ($result === null) return false;
                    if ($result['hop_count'] < 2) return false; 
                    if (!$result['feeds_sink']) return false;
                    return $result['offset'];
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-OBF-011',
                'name' => 'Single-hop decode function feeding a dangerous sink',
                'category' => 'decode-chain',
                'attack_class' => 'Obfuscation',
                'severity' => 'high',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'A decode/transform function (base64_decode, gzinflate, str_rot13, hex2bin, etc) feeds directly into a dangerous execution function - lower confidence than a multi-hop chain (a single base64_decode() before eval() has some legitimate uses, e.g. decoding a legitimately configured value), but still a combination worth flagging since decoded content reaching an execution sink is inherently higher-risk than either alone',
                'evaluate' => function ($content) {
                    $result = self::find_decode_chain($content);
                    if ($result === null) return false;
                    if ($result['hop_count'] !== 1) return false; 
                    if (!$result['feeds_sink']) return false;
                    return $result['offset'];
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-OBF-012',
                'name' => 'Deeply nested decode chain (3+ hops) regardless of destination',
                'category' => 'decode-chain',
                'attack_class' => 'Obfuscation',
                'severity' => 'high',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'Three or more decode/transform functions are nested inside one another - regardless of what the final result is used for, this depth of layered encoding has essentially no legitimate purpose and is a strong standalone obfuscation signal (real-world malware frequently layers encoding specifically to defeat scanners that only check for one level of decoding)',
                'evaluate' => function ($content) {
                    $result = self::find_decode_chain($content);
                    if ($result === null || $result['hop_count'] < 3) return false;
                    return $result['offset'];
                },
            ],
        ];
    }

    protected static function decode_functions() {
        return ['base64_decode', 'gzinflate', 'gzuncompress', 'gzdecode', 'str_rot13', 'strrev', 'hex2bin', 'convert_uuencode', 'urldecode', 'rawurldecode'];
    }

    protected static function dangerous_sinks() {
        return ['eval', 'assert', 'system', 'exec', 'shell_exec', 'passthru', 'popen', 'proc_open', 'create_function', 'call_user_func', 'file_put_contents', 'include', 'include_once', 'require', 'require_once'];
    }

protected static function find_decode_chain($content) {
        $decoders = self::decode_functions();
        $sinks = self::dangerous_sinks();
        $decoder_pattern = implode('|', array_map('preg_quote', $decoders));
        $sink_pattern = implode('|', array_map('preg_quote', $sinks));

if (!preg_match('/\b(' . $sink_pattern . ')\s*\(\s*(' . $decoder_pattern . ')\s*\(/i', $content, $m, PREG_OFFSET_CAPTURE)) {

return self::find_decoder_only_chain($content, $decoder_pattern);
        }

        $offset = $m[0][1];

$current_pos = $offset + strlen($m[0][0]);
        $hop_count = 1; 

        for ($depth = 0; $depth < 6; $depth++) { 
            $remaining = substr($content, $current_pos, 60);
            if (!preg_match('/^\s*(' . $decoder_pattern . ')\s*\(/i', $remaining, $inner_m)) {
                break;
            }
            $hop_count++;
            $current_pos += strlen($inner_m[0]);
        }

        return [
            'offset' => $offset,
            'hop_count' => $hop_count,
            'feeds_sink' => true,
        ];
    }

protected static function find_decoder_only_chain($content, $decoder_pattern) {
        if (!preg_match('/\b(' . $decoder_pattern . ')\s*\(\s*(' . $decoder_pattern . ')\s*\(/i', $content, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $offset = $m[0][1];
        $hop_count = 2; 
        $current_pos = $offset + strlen($m[0][0]);

        for ($depth = 0; $depth < 6; $depth++) {
            $remaining = substr($content, $current_pos, 60);
            if (!preg_match('/^\s*(' . $decoder_pattern . ')\s*\(/i', $remaining, $inner_m)) {
                break;
            }
            $hop_count++;
            $current_pos += strlen($inner_m[0]);
        }

        return [
            'offset' => $offset,
            'hop_count' => $hop_count,
            'feeds_sink' => false,
        ];
    }

protected static function credential_theft_rules() {
        $exfil_functions = 'wp_remote_post|wp_remote_get|curl_exec|fsockopen|stream_socket_client|file_get_contents\s*\(\s*[\'"]https?:';
        return [
            [
                'rule_id' => 'WPMM-PHP-AUTH-010',
                'name' => 'WordPress auth cookie read and sent externally',
                'category' => 'credential-theft',
                'attack_class' => 'Credential Theft',
                'severity' => 'critical',
                'confidence' => 'high',
                'run_on_core' => false,
                'description' => 'This file reads a WordPress authentication cookie (the cookie that keeps an admin logged in) and appears to transmit it via an outbound HTTP request shortly after - stealing this cookie lets an attacker impersonate that logged-in user without ever needing their password',
                'evaluate' => function ($content) use ($exfil_functions) {

if (!preg_match('/\$_COOKIE\s*\[\s*(AUTH_COOKIE|SECURE_AUTH_COOKIE|LOGGED_IN_COOKIE|[\'"]wordpress_logged_in)/i', $content)) {
                        return false;
                    }
                    if (preg_match('/(' . $exfil_functions . ')/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-AUTH-011',
                'name' => 'wp_authenticate hook used to capture plaintext credentials',
                'category' => 'credential-theft',
                'attack_class' => 'Credential Theft',
                'severity' => 'critical',
                'confidence' => 'high',
                'run_on_core' => false,
                'description' => 'This file hooks WordPress\'s own login process (via the wp_authenticate/authenticate/wp_login action or filter, which normally exist for legitimate purposes like 2FA or login logging) and, within the same function, appears to send data externally - a classic technique for silently capturing every username/password entered on the login page, including from legitimate admins who type their real credentials',
                'evaluate' => function ($content) use ($exfil_functions) {
                    $hooks_login = preg_match('/add_(action|filter)\s*\(\s*[\'"](wp_authenticate|authenticate|wp_login)[\'"]/i', $content);
                    if (!$hooks_login) return false;
                    if (preg_match('/(' . $exfil_functions . ')/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-AUTH-012',
                'name' => 'Application Passwords list read and sent externally',
                'category' => 'credential-theft',
                'attack_class' => 'Credential Theft',
                'severity' => 'critical',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'This file reads a user\'s stored Application Passwords (which grant full REST API access without needing the account\'s real password) and appears to transmit that data externally - Application Passwords are specifically designed to be usable in place of a real password, so exfiltrating them is equivalent to stealing valid API credentials',
                'evaluate' => function ($content) use ($exfil_functions) {
                    $reads_app_passwords = preg_match('/(WP_Application_Passwords::get_user_application_passwords|get_user_meta\s*\([^)]*[\'"]_application_passwords[\'"])/i', $content);
                    if (!$reads_app_passwords) return false;
                    if (preg_match('/(' . $exfil_functions . ')/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-AUTH-013',
                'name' => 'wp_users table password/user_pass column read directly and sent externally',
                'category' => 'credential-theft',
                'attack_class' => 'Credential Theft',
                'severity' => 'critical',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'This file directly queries the user_pass column from the WordPress users table (bypassing WordPress\'s own user-management API entirely, which never exposes raw password hashes this way in normal use) and appears to transmit the result externally - a direct database-level credential-harvesting pattern',
                'evaluate' => function ($content) use ($exfil_functions) {
                    if (!preg_match('/SELECT[^;]*user_pass[^;]*FROM[^;]*users/i', $content)) return false;
                    if (preg_match('/(' . $exfil_functions . ')/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
        ];
    }

protected static function dynamic_execution_rules() {
        return [
            [
                'rule_id' => 'WPMM-PHP-RCE-010',
                'name' => 'Dangerous function name built from chr() calls',
                'category' => 'dynamic-execution',
                'attack_class' => 'RCE',
                'severity' => 'critical',
                'confidence' => 'high',
                'run_on_core' => false,
                'description' => 'A dangerous function name (eval/assert/system/exec/passthru/shell_exec) appears to be reconstructed one character at a time using chr() - legitimate code has no reason to spell out a function name this way instead of just writing it',
                'evaluate' => function ($content) {

if (!preg_match('/((?:chr\s*\(\s*\d+\s*\)\s*\.\s*){3,}chr\s*\(\s*\d+\s*\))/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return false;
                    }
                    preg_match_all('/chr\s*\(\s*(\d+)\s*\)/i', $m[1][0], $codes);
                    $word = strtolower(implode('', array_map(function ($c) { return chr((int) $c); }, $codes[1])));
                    $dangerous = ['eval', 'assert', 'system', 'exec', 'passthru', 'shell_exec', 'popen', 'proc_open', 'create_function', 'call_user_func'];
                    foreach ($dangerous as $d) {
                        if (strpos($word, $d) !== false) return $m[1][1];
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-RCE-011',
                'name' => 'Dangerous function name built via string concatenation',
                'category' => 'dynamic-execution',
                'attack_class' => 'RCE',
                'severity' => 'high',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'A dangerous function name appears to be split across a string concatenation (e.g. \'ev\'.\'al\') then called dynamically - a common technique to slip past scanners that only look for the function name written out in full',
                'evaluate' => function ($content) {
                    
                    if (preg_match('/[\'"](?:ev|as|sy|ex|pa)[a-z]{0,6}[\'"]\s*\.\s*[\'"][a-z_]{2,10}[\'"]\s*(?:\.\s*[\'"][a-z_]{0,10}[\'"])?\s*\)?\s*\(/i', $content, $m, PREG_OFFSET_CAPTURE)) {

$joined = strtolower(preg_replace('/[\'"\s.()]/', '', $m[0][0]));
                        foreach (['eval', 'assert', 'system', 'exec', 'passthru', 'base64decode'] as $d) {
                            if (strpos($joined, $d) !== false) return $m[0][1];
                        }
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-RCE-012',
                'name' => 'Dangerous function name built via pack()/implode() from an array',
                'category' => 'dynamic-execution',
                'attack_class' => 'RCE',
                'severity' => 'high',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'A function name appears to be reconstructed from an array of characters via implode() or pack() immediately before being called dynamically - array-based function-name reconstruction is a known technique for evading text-based malware scanners',
                'evaluate' => function ($content) {
                    if (preg_match('/\$\w+\s*=\s*(?:implode\s*\(\s*[\'"]{2}\s*,\s*array\s*\(|pack\s*\(\s*[\'"]a\*[\'"])[^;]{5,120}\)\s*;[\s\S]{0,80}?\$\w+\s*\(/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
        ];
    }

protected static function webshell_combination_rules() {
        return [
            [
                'rule_id' => 'WPMM-PHP-WEBSHELL-010',
                'name' => 'Combined file-manager + command-execution capability',
                'category' => 'webshell',
                'attack_class' => 'Backdoor',
                'severity' => 'critical',
                'confidence' => 'high',
                'run_on_core' => false,
                'description' => 'This file combines file-management capability (upload/delete/chmod) with the ability to execute operating-system commands or arbitrary PHP - individually common WordPress patterns, but this specific combination is characteristic of a webshell control panel rather than any legitimate plugin/theme feature',
                'evaluate' => function ($content) {
                    $has_file_ops = preg_match('/(move_uploaded_file|unlink\s*\(\s*\$_|chmod\s*\(\s*\$_|rename\s*\(\s*\$_)/i', $content);
                    $has_exec = preg_match('/(shell_exec|system|exec|passthru|popen|proc_open)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i', $content);
                    if ($has_file_ops && $has_exec) {
                        preg_match('/(shell_exec|system|exec|passthru|popen|proc_open)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i', $content, $m, PREG_OFFSET_CAPTURE);
                        return $m[0][1];
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-WEBSHELL-011',
                'name' => 'Tiny one-line backdoor',
                'category' => 'webshell',
                'attack_class' => 'Backdoor',
                'severity' => 'critical',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'This file is extremely short and consists almost entirely of a single line that executes arbitrary code straight from a request parameter - a classic minimal "dropper" backdoor left behind after an initial compromise, distinct from a full-featured webshell',
                'evaluate' => function ($content) {
                    $trimmed = trim($content);

if (substr_count($trimmed, "\n") > 6) return false;
                    if (preg_match('/<\?php\s*(@)?(eval|assert|system|passthru|shell_exec)\s*\(\s*\$_(GET|POST|REQUEST)\s*\[/i', $trimmed, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
        ];
    }

protected static function taint_flow_rules() {
        $sinks = 'eval|assert|system|exec|shell_exec|passthru|popen|proc_open|include|include_once|require|require_once|file_put_contents|fwrite|unlink';
        $sanitizers = 'intval|absint|sanitize_text_field|sanitize_key|esc_sql|esc_attr|esc_html|wp_kses|is_numeric|preg_match|in_array|isset|array_key_exists|\(int\)|\(float\)';
        return [
            [
                'rule_id' => 'WPMM-PHP-TAINT-010',
                'name' => 'Request data reaches a dangerous sink with no sanitization in between',
                'category' => 'taint-flow',
                'attack_class' => 'RCE',
                'severity' => 'critical',
                'confidence' => 'standard',
                'run_on_core' => false,
                'description' => 'A superglobal ($_GET/$_POST/$_REQUEST/$_COOKIE) appears to flow directly into a dangerous function (eval/system/include/file write/etc) within a very short span of code, with no sanitizing or validating call in between - this is the single most common real-world pattern behind remote code execution and file-write vulnerabilities',
                'evaluate' => function ($content) use ($sinks, $sanitizers) {

$patterns = [
                        '/\$_(GET|POST|REQUEST|COOKIE|SERVER)\s*\[[^\]]{0,60}\][\s\S]{0,150}?(' . $sinks . ')\s*\(/i',
                        '/(' . $sinks . ')\s*\([^;]{0,60}\$_(GET|POST|REQUEST|COOKIE|SERVER)\s*\[/i',
                    ];
                    foreach ($patterns as $pattern) {
                        if (!preg_match($pattern, $content, $m, PREG_OFFSET_CAPTURE)) continue;
                        $span = substr($content, $m[0][1], strlen($m[0][0]));
                        if (preg_match('/(' . $sanitizers . ')/i', $span)) continue;
                        return $m[0][1];
                    }
                    return false;
                },
            ],
            [
                'rule_id' => 'WPMM-PHP-TAINT-011',
                'name' => 'Raw request body (php://input) flows into a dangerous sink',
                'category' => 'taint-flow',
                'attack_class' => 'RCE',
                'severity' => 'critical',
                'confidence' => 'high',
                'run_on_core' => false,
                'description' => 'Content read from php://input (the raw HTTP request body, which bypasses $_POST parsing and many WAF rules that only inspect form-encoded fields) appears to flow into a dangerous function shortly afterward',
                'evaluate' => function ($content) use ($sinks) {
                    if (preg_match('/php:\/\/input[\s\S]{0,200}?(' . $sinks . ')\s*\(/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                        return $m[0][1];
                    }
                    return false;
                },
            ],
        ];
    }
}
