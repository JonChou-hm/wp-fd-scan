<?php
if (!defined('ABSPATH')) exit;

class WPMM_WAF_Request_Context {
    public $raw_query;
    public $raw_post;
    public $raw_cookies;
    public $raw_path;
    public $raw_headers;
    public $method;
    public $endpoint;      
    public $current_user_id;
    public $capabilities;
    public $content_type;
    public $ip;

    public $normalized_query;
    public $normalized_post;
    public $normalized_cookies;
    public $normalized_path;

    public function __construct(array $data) {
        $this->raw_query = $data['query'] ?? [];
        $this->raw_post = $data['post'] ?? [];
        $this->raw_cookies = $data['cookies'] ?? [];
        $this->raw_path = $data['path'] ?? '';
        $this->raw_headers = $data['headers'] ?? [];
        $this->method = $data['method'] ?? 'GET';
        $this->endpoint = $data['endpoint'] ?? 'front';
        $this->current_user_id = $data['user_id'] ?? 0;
        $this->capabilities = $data['capabilities'] ?? [];
        $this->content_type = $data['content_type'] ?? '';
        $this->ip = $data['ip'] ?? (class_exists('WPMM_Firewall') ? WPMM_Firewall::get_client_ip() : '');
    }

    public static function from_current_request() {
        $user_id = get_current_user_id();
        $caps = [];
        if ($user_id) {
            $user = get_userdata($user_id);
            if ($user) $caps = array_keys(array_filter((array) $user->allcaps));
        }
        return new self([
            'query' => $_GET ?? [],
            'post' => $_POST ?? [], // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- WAF inspection must see the raw request; nothing is saved.
            'cookies' => $_COOKIE ?? [],
            'path' => isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '',
            'headers' => function_exists('getallheaders') ? (getallheaders() ?: []) : [],
            'method' => isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET',
            'endpoint' => self::detect_endpoint(),
            'user_id' => $user_id,
            'capabilities' => $caps,
            'content_type' => isset($_SERVER['CONTENT_TYPE']) ? sanitize_text_field(wp_unslash($_SERVER['CONTENT_TYPE'])) : '',
        ]);
    }

    protected static function detect_endpoint() {
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if (strpos($uri, '/wp-json/') !== false) return 'rest:' . preg_replace('#^.*?/wp-json#', '', strtok($uri, '?'));
        if (strpos($uri, 'admin-ajax.php') !== false) return 'ajax:' . sanitize_key($_REQUEST['action'] ?? '');
        if (strpos($uri, '/wp-admin/') !== false) return 'admin:' . basename(strtok($uri, '?'));
        return 'front';
    }
}

class WPMM_WAF_Normalizer {

    const MAX_DECODE_DEPTH = 5; 
    const MAX_CACHE_ENTRIES = 500; 
    const MAX_FIELD_LENGTH_FOR_MATCHING = 20000; 

protected static $cache = [];

    public static function normalize($value) {
        if (!is_string($value)) return $value;
        if ($value === '') return '';

if (strlen($value) > self::MAX_FIELD_LENGTH_FOR_MATCHING) {
            $value = substr($value, 0, self::MAX_FIELD_LENGTH_FOR_MATCHING);
        }

        $key = strlen($value) > 64 ? md5($value) : $value; 
        if (isset(self::$cache[$key])) return self::$cache[$key];

        $current = $value;
        for ($i = 0; $i < self::MAX_DECODE_DEPTH; $i++) {
            $next = $current;
            $next = rawurldecode($next);
            $next = html_entity_decode($next, ENT_QUOTES | ENT_HTML5, 'UTF-8');

$next = str_replace("\0", '', $next);

            if (function_exists('iconv')) {
                $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $next);
                if ($converted !== false) $next = $converted;
            }

            if ($next === $current) break; 
            $current = $next;
        }

        if (count(self::$cache) >= self::MAX_CACHE_ENTRIES) {
            self::$cache = []; 
        }
        self::$cache[$key] = $current;
        return $current;
    }

    public static function normalize_array($value) {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[self::normalize((string) $k)] = self::normalize_array($v);
            }
            return $out;
        }
        return self::normalize($value);
    }

public static function canonicalize_path($path) {
        $path = self::normalize($path);
        $path = str_replace('\\', '/', $path); 
        $path = preg_replace('#/+#', '/', $path);
        return $path;
    }
}

class WPMM_WAF_Field_Extractor {

    public static function extract(WPMM_WAF_Request_Context $ctx) {
        $fields = [];
        self::flatten($ctx->raw_query, 'query', $fields);
        self::flatten($ctx->raw_post, 'post', $fields);
        self::flatten($ctx->raw_cookies, 'cookie', $fields);
        $fields['path'] = $ctx->raw_path;

if (stripos($ctx->content_type, 'application/json') !== false) {
            $raw_body = file_get_contents('php://input');
            $decoded = json_decode($raw_body, true);
            if (is_array($decoded)) {
                self::flatten($decoded, 'json', $fields);
            }
        }

        foreach (['User-Agent', 'Referer', 'X-Forwarded-For'] as $header) {
            if (isset($ctx->raw_headers[$header])) $fields['header.' . $header] = $ctx->raw_headers[$header];
        }

        return $fields;
    }

    protected static function flatten($value, $prefix, array &$out, $depth = 0) {
        if ($depth > 8) return; 
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                self::flatten($v, $prefix . '.' . $k, $out, $depth + 1);
            }
        } else {
            $out[$prefix] = (string) $value;
        }
    }
}

class WPMM_WAF_Rule_Registry {
    protected static $rules = null;
    protected static $detectors = null;

    public static function all() {
        if (self::$rules === null) {
            self::$rules = [];
            foreach (WPMM_WAF_Rules_Data::all() as $r) {
                self::$rules[$r['rule_id']] = $r;
            }
        }
        return self::$rules;
    }

    public static function get($rule_id) {
        $all = self::all();
        return $all[$rule_id] ?? null;
    }

    public static function exists($rule_id) {
        return self::get($rule_id) !== null;
    }

    public static function count() {
        return count(self::all());
    }

    protected static function detectors() {
        if (self::$detectors === null) {
            self::$detectors = WPMM_WAF_Rule_Evaluator::get_detector_map();
        }
        return self::$detectors;
    }

    public static function has_detector($rule_id) {
        return isset(self::detectors()[$rule_id]);
    }

    public static function get_detector($rule_id) {
        return self::detectors()[$rule_id] ?? null;
    }

    public static function implemented_count() {
        return count(self::detectors());
    }

    public static function is_enabled($rule_id) {
        $override = get_option('wpmm_waf_rule_' . $rule_id . '_enabled', null);
        if ($override !== null) return (bool) $override;
        $rule = self::get($rule_id);
        return $rule !== null; 
    }
}
