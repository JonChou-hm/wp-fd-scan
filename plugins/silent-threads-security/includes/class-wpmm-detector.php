<?php
if (!defined('ABSPATH')) exit;

class WPMM_Detector {

protected static function own_host_pattern() {
        $host = function_exists('home_url') ? wp_parse_url(home_url(), PHP_URL_HOST) : null;
        return preg_quote($host ?: 'wpmm-no-site-context.invalid', '/');
    }

    public static function get_rules() {
        return [

'/eval\s*\(\s*(gzinflate|gzuncompress|gzdecode|base64_decode|str_rot13|convert_uudecode)\s*\(\s*[\'"][A-Za-z0-9+\/=]*[\'"]\s*\)\s*\)\s*;?/i'
                => ['critical', 'eval() combined with an encoded/obfuscated payload - a common backdoor loader pattern', true, true],

            '/eval\s*\(\s*(gzinflate|gzuncompress|gzdecode|base64_decode|str_rot13)/i'
                => ['critical', 'eval() combined with an encoded/obfuscated payload - a common backdoor loader pattern', true, false],

            '/(gzinflate|gzuncompress|gzdecode)\s*\(\s*openssl_decrypt/i'
                => ['critical', 'Loader pattern that decrypts an encrypted blob and then executes it', true, false],

            '/create_function\s*\(/i'
                => ['high', 'Use of create_function() - a technique common in older backdoors', true, false],

'/create_function\s*\([^)]*,\s*[^)]*(base64_decode|gzinflate|gzuncompress|str_rot13)\s*\(/i'
                => ['critical', 'create_function() body is built from a decoded/obfuscated payload - a known backdoor loader pattern', true, false],

            '/base64_decode\s*\([^)]*\)\s*;?\s*[\r\n]*\s*(eval|assert|create_function)\s*\(/i'
                => ['critical', 'The result of base64_decode() is executed directly', true, false],

            '/\bassert\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['high', 'assert() is being called with user input - a code-execution risk', true, false],

'/\bassert\s*\(\s*(\'[^\']{3,}\'|"[^"]{3,}")\s*\)/i'
                => ['high', 'assert() is being called with a string literal - assert() executes string arguments as PHP code, making it a common eval() substitute used to evade basic scanners', true, false],

'/\$(\w+)\s*=\s*[\'"](eval|assert|system|exec|passthru|shell_exec|create_function|call_user_func)[\'"]\s*;[\s\S]{0,200}?\$\1\s*\(/i'
                => ['critical', 'A dangerous function name is stored in a variable as a plain string and then called indirectly - a common technique to evade text-based scanners that only look for direct calls', true, false],

            '/preg_replace\s*\(\s*[\'"][^\'"]*\/e[\'"]/i'
                => ['critical', 'The /e modifier of preg_replace() - a deprecated code-execution technique', true],

'/\$_(GET|POST|REQUEST|COOKIE)\s*\[\s*[\'"][^\'"]{1,32}[\'"]\s*\]\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['critical', 'A function name is being dynamically called from user input - a classic webshell pattern', true],

            '/\bsystem\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['critical', 'User input is being passed directly into a system() command', true],

            '/call_user_func(_array)?\s*\(\s*\$_(GET|POST|REQUEST|COOKIE|SERVER)/i'
                => ['critical', 'call_user_func() is being called with a function name taken from user input', true],

            '/call_user_func(_array)?\s*\([^)]*file_get_contents\s*\(\s*[\'"]php:\/\/input/i'
                => ['critical', 'call_user_func() is being called with a function name read from the raw request body (php://input) - a technique used to smuggle a dynamic call past simple $_POST/$_GET-only scanners', true],

            '/\b(array_map|array_filter|array_walk|usort|uasort)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['critical', 'An array function is using user input as its callback - a technique used to disguise arbitrary code execution', true],

            '/extract\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['high', 'extract() is turning user input directly into PHP variables - a known code-injection enabler', true],

            '/\$\$\w+\s*=\s*\$_(GET|POST|REQUEST)|\$\{\s*\$_(GET|POST|REQUEST)/i'
                => ['high', 'Variable-variables are being created directly from user input', true],

            '/\b(shell_exec|passthru|proc_open|popen|pcntl_exec)\s*\(/i'
                => ['medium', 'A system-command execution function was found in this file', false],

            '/move_uploaded_file\s*\([^)]*\$_(GET|POST|REQUEST|FILES)/i'
                => ['high', 'File-upload handling code was found that appears to lack validation', true],

            '/@include\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['critical', 'A file is being included from user input (Local File Inclusion risk)', true],

'/file_put_contents\s*\([^)]*\$_(GET|POST|REQUEST|FILES)[^)]*\.(php|phtml)/i'
                => ['critical', 'Code is writing a new .php file using user-controlled content - a dropper/self-installing backdoor pattern', true],

            '/(curl_exec|file_get_contents)\s*\(\s*\$_(GET|POST|REQUEST)/i'
                => ['high', 'A remote URL taken from user input is being fetched - can be used to download additional malicious payloads (RFI/SSRF risk)', true],

'/(\\\\x[0-9a-fA-F]{2}){6,}/'
                => ['medium', 'A long sequence of hex-escaped characters was found - a common way to hide code from simple text-based scanning', false],

            '/\$\w+\s*=\s*(chr\(\d+\)\s*\.\s*){3,}/i'
                => ['high', 'A function name is being built using chr() concatenation - used to hide a call to a sensitive function', true],

            '/[\'"](ev|as|sy|ex|cr)[\'"]\s*\.\s*[\'"](al|sert|stem|ec|eate_function)[\'"]/i'
                => ['critical', 'A sensitive function name (eval/assert/system/exec/create_function) is split into string fragments to evade text-based detection', true],

            '/strrev\s*\(\s*[\'"](lave|tressa|metsys|cexe|noitcnuf_etaerc)[\'"]\s*\)/i'
                => ['critical', 'A dangerous function name is reversed with strrev() to evade detection', true],

'/GIF89a.{0,200}<\?php/is'
                => ['critical', 'A file disguised as an image (GIF header) contains embedded PHP code - a classic image-based webshell technique', true],

            '/\xff\xd8\xff.{0,200}<\?php/is'
                => ['critical', 'A file disguised as a JPEG image contains embedded PHP code - a classic image-based webshell technique', true],

'/wp_vcd|class\.wp\.php|wp_temp_setupx/i'
                => ['critical', 'A marker associated with the "WP-VCD" WordPress virus was found', true],

            '/str_rot13\s*\(\s*[\'"]riny[\'"]\s*\)|str_rot13\s*\(\s*[\'"]onfr64_qrpbqr[\'"]\s*\)/i'
                => ['critical', 'ROT13-encoded reference to eval/base64_decode found - a common WP-VCD-style obfuscation', true],

'/FilesMan|c99shell|c100shell|r57shell|b374k|wso[_\s-]*shell|Antichat\s*Shell|Indo[Xx]ploit|Mini\s*Shell\s*by|WSO\s*[0-9]|Cyber\s*Shell|Locus7s|Cknife|WeBaCoo|PAS\s*Tool\s*Web\s*Shell|Azrail|g00nshell|DxShell|Mafia\s*Shell|Predator\s*Shell|Vergelis|ru24_post|Ninja\s*Shell|Fx29Shell|Alfa\s*Shell|Alfa\s*Team|w4ck1ng|Cru5h3r|Bypass\s*Shell|Simorgh\s*Shell|Aria\s*Shell|Yaseen\s*Shell|X-Shell|Priv8\s*Shell|Ak-74\s*Shell|Kacak\s*Shell|Madspot\s*Shell|Silic0n/i'
                => ['critical', 'Signature/name of a known public webshell was found', true],

'/AddType\s+application\/x-httpd-php\s+\.(jpg|jpeg|png|gif|txt)/i'
                => ['critical', 'A ".htaccess" style directive is making image/text files execute as PHP - a common technique to hide a webshell as a media file', false],

            '/php_value\s+auto_prepend_file/i'
                => ['high', 'auto_prepend_file directive found - can be used to silently inject malicious code into every page load', false],

'/(RecursiveDirectoryIterator|RecursiveIteratorIterator|glob\s*\(|scandir\s*\()[\s\S]{0,500}?\b(unlink|rmdir)\s*\(/i'
                => ['critical', 'Recursive directory enumeration combined with a delete operation - a common pattern for a mass-deletion "wiper" payload rather than a normal single-file cleanup', true, false],

            '/\b(unlink|rmdir)\s*\([^)]*\)[\s\S]{0,100}?\b(unlink|rmdir)\s*\([^)]*\)[\s\S]{0,100}?\b(unlink|rmdir)\s*\(/i'
                => ['high', 'Multiple delete operations found close together in the same file - could be legitimate cleanup code, but is also how a targeted wiper deletes several known WordPress files in sequence', false, false],

            '/\b(unlink|rmdir)\s*\([^)]*(wp-config\.php|wp-admin|wp-includes|\.htaccess|index\.php)/i'
                => ['critical', 'Code that deletes a core WordPress file (wp-config.php, wp-admin, wp-includes, .htaccess, or index.php) was found - this would break or destroy the site', true, false],

'/wp_ajax_nopriv_\w+[\s\S]{0,600}?\b(file_put_contents|fwrite|system|exec|shell_exec|passthru|eval)\s*\(/i'
                => ['critical', 'An unauthenticated AJAX handler (wp_ajax_nopriv_) is wired to a filesystem-write or command-execution function - this can be triggered by anyone, logged in or not', true, false],

            '/register_rest_route\s*\([^)]*\'permission_callback\'\s*=>\s*\'__return_true\'/i'
                => ['high', 'A REST API route explicitly disables its own permission check (permission_callback => __return_true) - verify this endpoint doesn\'t expose anything sensitive', false, false],

'/function\s+\w*(authenticate|user_can|current_user_can)\w*\s*\([^)]*\)\s*\{\s*return\s+true\s*;\s*\}/i'
                => ['critical', 'A function overriding authentication/capability checks to unconditionally return true was found - a classic authentication-bypass backdoor', true, false],

            '/wp_set_auth_cookie\s*\(\s*\d+\s*\)|wp_set_current_user\s*\(\s*1\s*\)/i'
                => ['critical', 'Code directly logs in as a hard-coded user ID (often the first administrator) without any password check - a common backdoor login technique', true, false],

'/\$_(GET|POST|REQUEST)\s*\[\s*[\'"](cmd|pass|token|key|action)[\'"]\s*\][\s\S]{0,200}?\b(eval|system|exec|shell_exec|passthru|unlink)\s*\(/i'
                => ['critical', 'A commonly-used backdoor trigger parameter name (cmd/pass/token/key/action) is wired directly to a code-execution or file-deletion function', true, false],

'/\bunserialize\s*\(\s*(\$_(GET|POST|REQUEST|COOKIE)|file_get_contents\s*\(\s*[\'"]php:\/\/input)/i'
                => ['critical', 'unserialize() is being called directly on user-controlled input - a known vector for PHP object-injection attacks', true, false],

'/php:\/\/filter\/[^\'"]*(convert\.base64-decode|string\.rot13)/i'
                => ['high', 'The php://filter stream wrapper is being used to decode data on the fly (base64/rot13) - a technique used to smuggle an encoded payload past text-based scanners', true, false],

            '/file_get_contents\s*\(\s*[\'"]php:\/\/input[\'"]\s*\)[\s\S]{0,300}?\b(eval|assert|create_function|unserialize)\s*\(/i'
                => ['critical', 'The raw HTTP request body (php://input) is read and passed directly into a code-execution or deserialization function - a common webshell technique that avoids using $_POST/$_GET directly', true, false],

            '/\bPhar::(loadPhar|load|createDefaultStub)\s*\(|phar:\/\/[^\'"\s]+\.phar/i'
                => ['high', 'Code interacts with a PHAR archive (Phar::load / phar:// wrapper) - PHAR files can trigger PHP object-injection when read by many built-in functions, even without a direct unserialize() call', false, false],

'/new\s+ZipArchive\s*\(\s*\)[\s\S]{0,300}?->extractTo\s*\(/i'
                => ['medium', 'Code extracts the contents of a ZIP archive to disk - legitimate for plugin/theme installers, but also how an uploaded archive full of PHP files gets deployed onto the site', false],

'/php_value\s+auto_append_file|auto_append_file\s*=/i'
                => ['high', 'auto_append_file directive found - like auto_prepend_file, this can silently inject malicious code into every page load', false],

'/(SetHandler|AddHandler)\s+.*(php|cgi-script|x-httpd)/i'
                => ['high', 'A SetHandler/AddHandler directive routes some file type through a script handler - verify this isn\'t making an unexpected file extension (e.g. .jpg, .txt) execute as PHP', false],

'/\$_SERVER\[[\'"](HTTP_USER_AGENT|HTTP_REFERER)[\'"]\][\s\S]{0,300}?(wp_redirect|wp_safe_redirect|header\s*\(\s*[\'"]Location:)[^;]*https?:\/\/(?!' . self::own_host_pattern() . ')/i'
                => ['high', 'A redirect to an external domain is conditional on the visitor\'s user-agent or referrer - a common SEO-spam/cloaking technique that only redirects search-engine traffic or visitors coming from search results', true, false],

            '/<meta[^>]*http-equiv=[\'"]refresh[\'"][^>]*url=https?:\/\/(?!' . self::own_host_pattern() . ')/i'
                => ['medium', 'A meta-refresh redirect to an external domain was found - can be used for spam/malware redirects', true],

'/\$(_GET|_POST|_COOKIE|_REQUEST|_SERVER)\b[\s\S]{0,200}?\b(dns_get_record|gethostbyname|gethostbynamel|checkdnsrr|dns_check_record)\s*\(/i'
                => ['critical', 'A DNS lookup function is being called shortly after request/superglobal data is read - a known technique for exfiltrating stolen data by encoding it into DNS queries (data never appears in normal HTTP logs this way)', false, false],

            '/(base64_encode|bin2hex|md5|sha1)\s*\([^)]*\)[\s\S]{0,150}?\b(dns_get_record|gethostbyname|gethostbynamel|checkdnsrr|dns_check_record)\s*\(/i'
                => ['high', 'A DNS lookup function is being called shortly after a value is encoded/hashed - consistent with DNS-based data exfiltration rather than a genuine domain lookup', false, false],

'/if\s*\(\s*(date|time|strtotime|mktime)\s*\([^)]*\)[^{]{0,60}(==|===|>=|<=|>|<)[^{]{0,60}\)\s*\{[\s\S]{0,150}?\b(eval|assert|system|exec|shell_exec|passthru|create_function)\s*\(/i'
                => ['critical', 'A dangerous function only runs when a specific date/time condition is met - a common way to keep a backdoor dormant and unnoticed until a chosen moment', false, false],

            '/if\s*\(\s*\$_SERVER\s*\[\s*[\'"](HTTP_REFERER|HTTP_USER_AGENT|HTTP_X_[A-Z_]+)[\'"]\s*\][^{]{0,80}(==|===)[^{]{0,80}\)\s*\{[\s\S]{0,150}?\b(eval|assert|system|exec|shell_exec|passthru|create_function|base64_decode)\s*\(/i'
                => ['critical', 'A dangerous function only runs when a specific referrer/user-agent/header value matches - lets a backdoor stay hidden from normal visitors and only respond to the attacker who knows the exact trigger value', false, false],

'/(goto\s+\w+;[\s\S]{0,50}?){4,}/i'
                => ['medium', 'Unusually dense use of goto statements was found - a control-flow obfuscation technique used to make malicious code harder to read top-to-bottom', false],

            '/(\\\\[0-7]{3}){8,}/'
                => ['medium', 'A long sequence of octal-escaped characters was found - a common way to hide code from simple text-based scanning', false],

            '/(\\\\u[0-9a-fA-F]{4}){6,}/'
                => ['medium', 'A long sequence of unicode-escaped characters was found - a common way to hide code from simple text-based scanning', false],

            '/pack\s*\(\s*[\'"]H\*[\'"]\s*,\s*[\'"0-9a-fx.\s]{50,}?\)/i'
                => ['high', 'pack() is being used to convert a long hex string into binary data - a technique used to reconstruct a payload without any recognizable function names visible in the source', true, false],

'/\b(system|exec|shell_exec|passthru|popen|proc_open)\s*\([^)]*(base64_decode|gzinflate|str_rot13)\s*\(/i'
                => ['critical', 'A command-execution function is being called with an obfuscated/encoded argument - hides the actual command being run from simple text-based review', true, false],

'/(curl_exec|file_get_contents\s*\(\s*[\'"]https?:\/\/|wp_remote_get|wp_remote_post|fsockopen|stream_socket_client)\s*\([\s\S]{0,400}?(file_put_contents|fwrite)\s*\([^)]*\.(php|phtml|phar)[\'"]/i'
                => ['critical', 'Remote content is downloaded and then written to a .php file - a complete dropper/installer chain for planting a backdoor', false, false],

'/wp_insert_user\s*\([\s\S]{0,300}?[\'"]role[\'"]\s*=>\s*[\'"]administrator[\'"]/i'
                => ['high', 'Code calls wp_insert_user() with the administrator role hard-coded - verify this isn\'t a hidden backdoor account creator', false, false],

            '/\$wpdb->insert\s*\(\s*\$wpdb->users/i'
                => ['critical', 'Code inserts a row directly into the wp_users table via raw SQL, bypassing WordPress\'s own user-creation functions (and the validation/hooks that come with them) - a technique used to create a hidden account that other security tools watching wp_insert_user() won\'t notice', false, false],

'/\x89PNG\r\n\x1a\n[\s\S]{0,300}<\?php/'
                => ['critical', 'A file disguised as a PNG image contains embedded PHP code - a classic image-based webshell technique', true],

            '/%PDF-1\.[0-9][\s\S]{0,500}<\?php/'
                => ['critical', 'A file disguised as a PDF document contains embedded PHP code - a polyglot backdoor technique', true],

'/\b(include|require)(_once)?\s*\(?\s*\$_(GET|POST|REQUEST|COOKIE)/i'
                => ['critical', 'A file is being include()/require()\'d using a path taken directly from user input - Local/Remote File Inclusion risk', true, false],

            '/\b(include|require)(_once)?\s*\(?\s*[\'"]https?:\/\//i'
                => ['critical', 'A file is being included directly from a remote URL - executes whatever code is hosted there as if it were local', true, false],

'/add_action\s*\(\s*[\'"](init|wp_loaded|admin_init|wp_head|wp_footer)[\'"][\s\S]{0,400}?(curl_exec|file_get_contents\s*\(\s*[\'"]https?:\/\/|wp_remote_get|wp_remote_post)\s*\([\s\S]{0,400}?(file_put_contents|fwrite)\s*\(/i'
                => ['critical', 'A WordPress action hook downloads remote content and writes it to a file in the same callback - a common way to hide a dropper/backdoor installer inside what looks like ordinary plugin/theme code', false, false],

'/coinhive\.min\.js|CoinHive\.(Anonymous|User|Token)|authedmine\.com/i'
                => ['critical', 'A reference to the Coinhive cryptomining library was found - browser-based cryptojacking', false],

            '/coin-?hive|crypto-?loot|webmine\.pro|coinimp|minero\.pw|jsecoin/i'
                => ['critical', 'A reference to a known browser-cryptomining service was found - this runs mining code in every visitor\'s browser without consent', false],

            '/new\s+WebSocket\s*\(\s*[\'"]wss?:\/\/[^\'"]*(?:mine|miner|xmr|monero|stratum)[^\'"]*[\'"]/i'
                => ['critical', 'A WebSocket connection to what appears to be a mining pool relay was found - the architecture Coinhive-style browser miners use to communicate with a mining pool', false],

            '/CryptonightWASMWrapper|cryptonight\.wasm|deepMiner|webminepool/i'
                => ['high', 'A reference to a cryptomining WASM/JS library was found', false],

'/(display\s*:\s*none|visibility\s*:\s*hidden|position\s*:\s*absolute[^;]*;\s*(left|top)\s*:\s*-\d{3,}px|font-size\s*:\s*0(px)?).{0,300}?(viagra|cialis|casino|payday\s*loan|replica\s*watch|porn|pharmacy|escort)/is'
                => ['high', 'Text styled to be invisible to visitors (hidden via CSS) contains common spam/pharma/casino keywords - a classic SEO spam injection technique', false],

            '/<a[^>]*style=[\'"][^\'"]*(display\s*:\s*none|visibility\s*:\s*hidden)[^\'"]*[\'"][^>]*href=[\'"]https?:\/\//i'
                => ['high', 'A hyperlink hidden via inline CSS (display:none/visibility:hidden) was found - hidden links are used to manipulate search rankings without visitors seeing them', false],

'/\$_SERVER\[[\'"]HTTP_USER_AGENT[\'"]\][^;]*(googlebot|bingbot|yandexbot|baiduspider|slurp|facebookexternalhit|twitterbot|adsbot)/i'
                => ['high', 'Code branches its behavior based on whether the visitor\'s user-agent looks like a search-engine crawler - a common cloaking technique that shows search engines different content than real visitors', false],
        ];
    }

public static function check_cloaking($url) {
        if (!function_exists('wp_remote_get')) {
            return ['ok' => false, 'error' => 'This check requires WordPress\'s HTTP API.'];
        }

        $normal = wp_remote_get($url, [
            'timeout'    => 10,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ]);
        $googlebot = wp_remote_get($url, [
            'timeout'    => 10,
            'user-agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        ]);

        if (is_wp_error($normal) || is_wp_error($googlebot)) {
            return ['ok' => false, 'error' => 'Could not fetch the site to compare - it may be unreachable from itself (some hosting blocks self-requests).'];
        }

        $body_normal = wp_remote_retrieve_body($normal);
        $body_bot = wp_remote_retrieve_body($googlebot);

$normalize = function ($html) {
            $html = preg_replace('/[a-f0-9]{10,}/i', '', $html); 
            $html = preg_replace('/\d{10,}/', '', $html); 
            return $html;
        };
        $norm_normal = $normalize($body_normal);
        $norm_bot = $normalize($body_bot);

        if ($norm_normal === $norm_bot) {
            return ['ok' => true, 'cloaking_detected' => false];
        }

        similar_text($norm_normal, $norm_bot, $percent);

if ($percent < 70) {
            return [
                'ok' => true,
                'cloaking_detected' => true,
                'similarity' => round($percent, 1),
            ];
        }

        return ['ok' => true, 'cloaking_detected' => false, 'similarity' => round($percent, 1)];
    }

public static function get_risk_weights() {
        return [
            'base64_decode'    => 20,
            'eval'             => 30,
            'remote_request'   => 20,
            'variable_function'=> 15,
            'obfuscation'      => 20,
            'high_entropy'     => 15,
            'outside_wp_dir'   => 15,
            'recently_created' => 10,
            'mtime_anomaly'    => 12,
            'high_risk_location' => 15,
            'evasive_filename' => 8,
            'known_malware'    => 80,
        ];
    }

    public static function risk_band($score) {
        if ($score <= 20) return ['label' => 'Safe', 'color' => '#16a34a'];
        if ($score <= 40) return ['label' => 'Low Risk', 'color' => '#B58A45'];
        if ($score <= 60) return ['label' => 'Suspicious', 'color' => '#d97706'];
        if ($score <= 80) return ['label' => 'High Risk', 'color' => '#ea580c'];
        return ['label' => 'Critical', 'color' => '#dc2626'];
    }

public static function shannon_entropy($string) {
        $length = strlen($string);
        if ($length === 0) return 0.0;

        $frequencies = count_chars($string, 1); 
        $entropy = 0.0;
        foreach ($frequencies as $count) {
            $p = $count / $length;
            $entropy -= $p * log($p, 2);
        }
        return $entropy;
    }

protected static function extract_string_literals($content) {
        $literals = [];
        if (preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/s', $content, $m)) {
            $literals = array_merge($literals, $m[1]);
        }
        if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/s", $content, $m)) {
            $literals = array_merge($literals, $m[1]);
        }
        return $literals;
    }

    public static function entropy_threshold() {

return function_exists('apply_filters') ? apply_filters('wpmm_entropy_threshold', 5.7) : 5.7;
    }

    public static function entropy_min_length() {

return function_exists('apply_filters') ? apply_filters('wpmm_entropy_min_length', 40) : 40;
    }

    public static function base64_block_min_length() {
        return function_exists('apply_filters') ? apply_filters('wpmm_base64_block_min_length', 500) : 500;
    }

public static function scan_entropy($content) {
        $findings = [];
        $threshold = self::entropy_threshold();
        $min_length = self::entropy_min_length();
        $base64_min_length = self::base64_block_min_length();
        $reported_snippets = [];

        foreach (self::extract_string_literals($content) as $literal) {
            $len = strlen($literal);
            if ($len < $min_length) continue;

            $entropy = self::shannon_entropy($literal);
            $looks_like_base64 = (bool) preg_match('/^[A-Za-z0-9+\/=]+$/', $literal);

            if ($looks_like_base64 && $len >= $base64_min_length) {
                $key = substr($literal, 0, 40);
                if (isset($reported_snippets[$key])) continue;
                $reported_snippets[$key] = true;
                $findings[] = [
                    'severity' => 'high',
                    'reason'   => "A base64-encoded block of $len characters was found embedded in this file (entropy " . round($entropy, 2) . " bits/byte) - legitimate code rarely embeds long encoded blocks directly; this is commonly how obfuscated payloads are hidden",
                    'snippet'  => self::extract_snippet($content, strpos($content, $literal) ?: 0),
                ];
            } elseif ($entropy >= $threshold) {
                $key = substr($literal, 0, 40);
                if (isset($reported_snippets[$key])) continue;
                $reported_snippets[$key] = true;
                $findings[] = [
                    'severity' => 'medium',
                    'reason'   => "A high-entropy string ($len characters, " . round($entropy, 2) . " bits/byte - typical of encoded, compressed, or encrypted data) was found - this alone isn't proof of anything malicious (minified assets and genuine encoded data also score high), but combined with other signals it raises confidence",
                    'snippet'  => self::extract_snippet($content, strpos($content, $literal) ?: 0),
                ];
            }
        }

        return $findings;
    }

    public static function compute_risk_score($content, $context = []) {
        $weights = self::get_risk_weights();
        $score = 0;
        $factors = [];

        if (preg_match('/base64_decode\s*\(/i', $content)) {
            $score += $weights['base64_decode'];
            $factors[] = 'Base64 decode (+' . $weights['base64_decode'] . ')';
        }
        if (preg_match('/\beval\s*\(/i', $content)) {
            $score += $weights['eval'];
            $factors[] = 'eval() (+' . $weights['eval'] . ')';
        }
        if (preg_match('/\b(curl_exec|file_get_contents|fsockopen|fopen)\s*\(\s*[\'"]https?:\/\//i', $content)
            || preg_match('/\b(curl_exec|fsockopen)\s*\(/i', $content)) {
            $score += $weights['remote_request'];
            $factors[] = 'Remote HTTP request capability (+' . $weights['remote_request'] . ')';
        }
        if (preg_match('/\$\{?\$\w+\}?\s*\(/i', $content) || preg_match('/\$\w+\s*=\s*[\'"]\w+[\'"]\s*;\s*\$\w+\s*\(/i', $content)) {
            $score += $weights['variable_function'];
            $factors[] = 'Variable function call (+' . $weights['variable_function'] . ')';
        }
        if (preg_match('/[\'"][A-Za-z0-9+\/=!@%^*_]{200,}[\'"]/', $content) || preg_match('/(chr\(\d+\)\s*\.\s*){3,}/i', $content)) {
            $score += $weights['obfuscation'];
            $factors[] = 'Obfuscated/encoded content (+' . $weights['obfuscation'] . ')';
        }

$entropy_hits = self::scan_entropy($content);
        if (!empty($entropy_hits)) {
            $score += $weights['high_entropy'];
            $factors[] = 'High-entropy encoded block detected (+' . $weights['high_entropy'] . ')';
        }
        if (!empty($context['outside_wp_dir'])) {
            $score += $weights['outside_wp_dir'];
            $factors[] = 'Located outside standard WordPress directories (+' . $weights['outside_wp_dir'] . ')';
        }
        if (!empty($context['recently_created'])) {
            $score += $weights['recently_created'];
            $factors[] = 'Recently created file (+' . $weights['recently_created'] . ')';
        }
        if (!empty($context['mtime_anomaly'])) {
            $score += $weights['mtime_anomaly'];
            $factors[] = "File's age is inconsistent with its siblings in the same folder (+" . $weights['mtime_anomaly'] . ')';
        }
        if (!empty($context['high_risk_location'])) {
            $score += $weights['high_risk_location'];
            $factors[] = 'Located in a tmp/upgrade/languages folder - not a normal place for PHP code to live long-term (+' . $weights['high_risk_location'] . ')';
        }
        if (!empty($context['evasive_filename'])) {
            $score += $weights['evasive_filename'];
            $factors[] = 'Filename resembles a common malware-naming pattern (e.g. mimicking a real WordPress file, or a hidden dotfile) - not proof on its own, but a small additional signal (+' . $weights['evasive_filename'] . ')';
        }
        if (!empty($context['known_malware_match'])) {
            $score += $weights['known_malware'];
            $factors[] = 'Matches a known malware signature (+' . $weights['known_malware'] . ')';
        }

        $score = min(100, $score);
        $band = self::risk_band($score);

        return ['score' => $score, 'band' => $band['label'], 'color' => $band['color'], 'factors' => $factors];
    }

public static function classify_attack_type($reasons) {
        $text = strtolower(implode(' | ', $reasons));
        $matched_categories = [];

        $patterns = [
            'Website Wiper / Mass File Deletion' => ['recursive directory enumeration combined with a delete', 'deletes a core wordpress file'],
            'Webshell' => ['classic webshell pattern', 'file-upload handling code', 'executable php file was found in the uploads folder'],
            'Dropper / Backdoor Installer' => ['dropper/installer chain', 'downloads remote content and writes it to a file'],
            'Authentication Bypass Backdoor' => ['authentication-bypass backdoor', 'hard-coded user id', 'unconditionally return true'],
            'Rogue Admin Creator' => ['hidden admin account', 'granted administrator', 'backdoor account creator'],
            'Unauthenticated Remote-Control Endpoint' => ['unauthenticated ajax handler', 'permission check', 'unauthenticated requests'],
            'Obfuscated Code-Execution Chain' => ['decode-and-execute chain', 'multi-step decode', 'obfuscated/encoded argument'],
            'Object-Injection / Deserialization Attack' => ['object-injection', 'phar archive'],
            'SEO Spam / Cloaking' => ['hidden to visitors', 'search-engine crawler', 'external domain is conditional'],
            'Cryptomining Script' => ['cryptomining', 'mining pool relay', 'cryptojacking'],
            'File-Inclusion Backdoor (LFI/RFI)' => ['local/remote file inclusion', 'included directly from a remote url'],
            'Known Webshell Family (Fuzzy Match)' => ['fuzzy-hash match'],
        ];

        foreach ($patterns as $label => $keywords) {
            foreach ($keywords as $kw) {
                if (strpos($text, $kw) !== false) {
                    $matched_categories[] = $label;
                    break;
                }
            }
        }

        return array_values(array_unique($matched_categories));
    }

public static function cross_engine_confidence($reasons) {
        $text = strtolower(implode(' | ', $reasons));
        $engines_fired = 0;

        if (preg_match('/entropy|base64-encoded block/', $text)) $engines_fired++;
        if (strpos($text, 'fuzzy-hash match') !== false) $engines_fired++;
        if (strpos($text, 'behaviorally suspicious') !== false) $engines_fired++;
        if (strpos($text, 'decode-and-execute chain') !== false) $engines_fired++;

if ($engines_fired < count($reasons) && count($reasons) > 0) $engines_fired++;

        if ($engines_fired >= 3) return ['label' => 'Very High (confirmed by ' . $engines_fired . ' independent detection methods)', 'level' => 3];
        if ($engines_fired === 2) return ['label' => 'High (confirmed by 2 independent detection methods)', 'level' => 2];
        return ['label' => 'Standard (single detection method)', 'level' => 1];
    }

public static function check_behavioral_signals($content) {
        $signals = [];

        if (preg_match('/wp_insert_user\s*\(|wp_create_user\s*\(|add_role\s*\(.*administrator|set_role\s*\(\s*[\'"]administrator[\'"]/i', $content)) {
            $signals[] = 'creates or promotes a user account';
        }
        if (preg_match('/file_put_contents\s*\([^)]*\.(php|phtml)[^)]*,/i', $content)) {
            $signals[] = 'writes another PHP file to disk';
        }
        if (preg_match('/\b(curl_exec|curl_init|fsockopen|file_get_contents)\s*\(\s*[\'"]https?:\/\//i', $content)) {
            $signals[] = 'makes an outbound network request';
        }
        if (preg_match('/\bmail\s*\(|wp_mail\s*\(/i', $content) && preg_match('/\$_(GET|POST|REQUEST)/i', $content)) {
            $signals[] = 'sends email using user-supplied input';
        }
        if (preg_match('/chmod\s*\([^)]*0777/i', $content)) {
            $signals[] = 'sets world-writable file permissions';
        }

        if (count($signals) >= 2) {
            return [
                'severity' => 'high',
                'reason'   => 'Behaviorally suspicious: this file combines multiple weak signals with no single exact signature match - ' . implode('; ', $signals),
                'snippet'  => '',
            ];
        }

        return null;
    }

public static function chain_decode_functions() {
        return ['base64_decode', 'gzinflate', 'gzuncompress', 'gzdecode', 'str_rot13', 'convert_uudecode', 'rawurldecode', 'hex2bin', 'openssl_decrypt'];
    }

    public static function chain_sink_functions() {
        return ['eval', 'assert', 'create_function', 'call_user_func', 'call_user_func_array'];
    }

    public static function scan_function_chains($content) {
        $findings = [];
        $decode_fns = implode('|', self::chain_decode_functions());
        $sink_fns = implode('|', self::chain_sink_functions());

if (!preg_match_all('/\$(\w+)\s*=\s*(' . $decode_fns . ')\s*\(/i', $content, $starts, PREG_OFFSET_CAPTURE)) {
            return $findings;
        }

        $window = 400; 
        $seen_chains = [];
        $consumed_as_hop = []; 

        foreach ($starts[1] as $i => $var_match) {
            $var_name = $var_match[0];
            if (in_array($var_name, $consumed_as_hop, true)) continue;

            $start_fn = $starts[2][$i][0];
            $offset = $starts[0][$i][1];
            $look_ahead = substr($content, $offset, $window);

$chain_functions = [$start_fn];
            $current_var = $var_name;
            $search_region = $look_ahead;
            $hops = 0;

            while ($hops < 4) {
                
                if (preg_match('/\$(\w+)\s*=\s*(' . $decode_fns . ')\s*\(\s*\$' . preg_quote($current_var, '/') . '\b/i', $search_region, $hop_match)) {
                    $consumed_as_hop[] = $hop_match[1];
                    $current_var = $hop_match[1];
                    $chain_functions[] = $hop_match[2];
                    $hops++;
                    continue;
                }
                break;
            }

if (preg_match('/\b(' . $sink_fns . ')\s*\(\s*\$' . preg_quote($current_var, '/') . '\b/i', $search_region, $sink_match)) {
                $chain_key = implode('>', $chain_functions) . '>' . $sink_match[1];
                if (in_array($chain_key, $seen_chains, true)) continue; 
                $seen_chains[] = $chain_key;

                $chain_description = implode(' -> ', array_map('strtolower', $chain_functions)) . ' -> ' . strtolower($sink_match[1]) . '()';
                $findings[] = [
                    'severity' => 'critical',
                    'reason'   => "A multi-step decode-and-execute chain was found across several statements ($chain_description) - the payload is decoded through intermediate variables before being executed, a technique used specifically to evade scanners that only check for direct nesting like eval(base64_decode(...))",
                    'snippet'  => self::extract_snippet($content, $offset),
                ];
            }
        }

        return $findings;
    }

    public static function scan_content($content, $is_core = false, $with_feed = false) {
        $findings = [];
        $seen_reasons = [];

        foreach (self::get_rules() as $pattern => $meta) {
            $severity = $meta[0];
            $reason = $meta[1];
            $run_on_core = $meta[2];
            $repairable = isset($meta[3]) ? $meta[3] : false;
            if ($is_core && !$run_on_core) continue;

if (in_array($reason, $seen_reasons, true)) continue;

            if (preg_match($pattern, $content, $m, PREG_OFFSET_CAPTURE)) {
                $offset = $m[0][1];
                $finding = [
                    'severity' => $severity,
                    'reason'   => $reason,
                    'snippet'  => self::extract_snippet($content, $offset),
                ];

if ($repairable && self::is_standalone_statement_context($content, $offset)) {
                    $finding['matched'] = $m[0][0];
                }
                $findings[] = $finding;
                $seen_reasons[] = $reason;
            }
        }

if ($with_feed && class_exists('WPMM_Signature_Feed')) {
            foreach (WPMM_Signature_Feed::match($content, $is_core) as $feed_finding) {
                if (in_array($feed_finding['reason'], $seen_reasons, true)) continue;
                $findings[] = $feed_finding;
                $seen_reasons[] = $feed_finding['reason'];
            }
        }

if (!$is_core && preg_match('/[\'"][A-Za-z0-9+\/=!@%^*_]{250,}[\'"]/', $content, $m, PREG_OFFSET_CAPTURE)) {
            $findings[] = [
                'severity' => 'medium',
                'reason'   => 'A very long encoded-looking block of text was found (possible obfuscated payload)',
                'snippet'  => self::extract_snippet($content, $m[0][1]),
            ];
        }

if (preg_match('/<!--\s*[A-Za-z0-9+\/=]{100,}\s*-->/', $content, $m, PREG_OFFSET_CAPTURE)) {
            $findings[] = [
                'severity' => 'medium',
                'reason'   => 'A long base64-like block was found hidden inside an HTML comment',
                'snippet'  => self::extract_snippet($content, $m[0][1]),
            ];
        }

        $findings = array_merge($findings, self::check_composite_patterns($content));

if (empty($findings)) {
            $behavioral = self::check_behavioral_signals($content);
            if ($behavioral) $findings[] = $behavioral;
        }

        return $findings;
    }

protected static function check_composite_patterns($content) {
        $findings = [];

if (preg_match('/\beth_call\b/i', $content) && preg_match('/\bjsonrpc\b/i', $content)) {
            $offset = stripos($content, 'eth_call');
            $findings[] = [
                'severity' => 'critical',
                'reason'   => 'Blockchain-based command-and-control lookup found ("EtherHiding"-style technique: the malicious server address is fetched from a smart contract call instead of being hardcoded)',
                'snippet'  => self::extract_snippet($content, $offset),
            ];
        }

if (preg_match('/navigator\.userAgent/i', $content)
            && preg_match('/\b(bot|spider|crawler)\b/i', $content)
            && preg_match('/createElement\s*\(\s*[\'"]script[\'"]\s*\)/i', $content)) {
            $offset = stripos($content, 'navigator.userAgent');
            $findings[] = [
                'severity' => 'critical',
                'reason'   => 'Cloaking pattern found: excludes bots/crawlers by user-agent while dynamically injecting a <script> tag for regular visitors',
                'snippet'  => self::extract_snippet($content, $offset),
            ];
        }

if (preg_match('/position\s*:\s*fixed/i', $content)
            && preg_match('/width\s*:\s*100%/i', $content)
            && preg_match('/height\s*:\s*100%/i', $content)
            && preg_match('/z-index\s*:\s*\d{3,}/i', $content)) {
            $offset = stripos($content, 'position');
            $findings[] = [
                'severity' => 'high',
                'reason'   => 'A full-page overlay (fixed position, full width/height, very high z-index) is being injected - often used to mask malicious script loading from the visitor',
                'snippet'  => self::extract_snippet($content, $offset),
            ];
        }

if (preg_match('/parse_str\s*\(\s*\$_SERVER\s*\[\s*[\'"]QUERY_STRING[\'"]\s*\]/i', $content)
            && preg_match('/extract\s*\(/i', $content)) {
            $offset = stripos($content, 'parse_str');
            $findings[] = [
                'severity' => 'high',
                'reason'   => 'Query string is being parsed and then extract()-ed into variables - a known code-injection enabler pattern',
                'snippet'  => self::extract_snippet($content, $offset),
            ];
        }

if (class_exists('WPMM_RulePack')) {
            $rulepack_is_core = isset($is_core) ? $is_core : false;
            $findings = array_merge($findings, WPMM_RulePack::evaluate_rulepack($content, $rulepack_is_core));
        }

        return $findings;
    }

public static function check_suspicious_path($filepath) {
        $basename = basename($filepath);

        if (preg_match('#/wp-content/uploads/.*\.(php\d?|phtml|phar)$#i', $filepath)) {
            return ['high', 'An executable PHP file was found in the uploads folder - normally only media files should be here'];
        }

        if (preg_match('/^(wp2shell|wp2p|nx_up|h2ok_up|wpanel|gbghciv|wp-tmp|wp-feed|wp-y)[_a-z0-9]*/i', $basename)) {
            return ['critical', 'This file/folder name matches a known past-infection pattern'];
        }

        if (preg_match('/^\.[a-z0-9]{4,10}\.php$/i', $basename) || preg_match('/^[a-f0-9]{16,32}\.php$/i', $basename)) {
            return ['high', 'Random/hidden-looking filename - a common pattern for auto-generated backdoor filenames'];
        }

if (preg_match('/\.(jpg|jpeg|png|gif|txt|doc|pdf)\.(php\d?|phtml|phar)$/i', $basename)) {
            return ['high', 'Double file extension found (e.g. "image.jpg.php") - a common trick to disguise an executable file as a harmless one'];
        }

        return null;
    }

protected static function is_standalone_statement_context($content, $offset) {
        $before = rtrim(substr($content, 0, $offset));
        if ($before === '') return true;

        $last_char = substr($before, -1);
        if (in_array($last_char, [';', '{', '}'], true)) return true;

        if (preg_match('/<\?php\s*$/i', $before) || preg_match('/<\?\s*$/', $before)) return true;

        return false;
    }

    public static function extract_snippet($content, $offset, $context = 90) {
        $start = max(0, $offset - $context);
        $len = min(strlen($content) - $start, $context * 2);
        $snippet = substr($content, $start, $len);
        $snippet = preg_replace('/\s+/', ' ', $snippet);
        return trim($snippet);
    }
}
