<?php
if (!defined('ABSPATH')) exit;

class WPMM_FuzzyHash {

    const OPTION_SIGNATURES = 'wpmm_fuzzy_signatures';

const TARGET_CHUNKS = 64;
    const MIN_BLOCKSIZE = 3;

    const BASE64_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

public static function hash($content) {
        $length = strlen($content);
        if ($length < 16) {

return '';
        }

        $blocksize = self::initial_blocksize($length);

do {
            $sig1 = self::piecewise_hash($content, $blocksize);
            $sig2 = self::piecewise_hash($content, $blocksize * 2);
            if (strlen($sig1) >= self::TARGET_CHUNKS / 2 || $blocksize <= self::MIN_BLOCKSIZE) {
                break;
            }
            $blocksize = max(self::MIN_BLOCKSIZE, (int) ($blocksize / 2));
        } while (true);

        return $blocksize . ':' . $sig1 . ':' . $sig2;
    }

    protected static function initial_blocksize($length) {
        $blocksize = self::MIN_BLOCKSIZE;
        while ($blocksize * self::TARGET_CHUNKS < $length) {
            $blocksize *= 2;
        }
        return $blocksize;
    }

protected static function piecewise_hash($content, $blocksize) {
        $signature = '';
        $chunk_hash = 0x28021967; 
        $rolling = ['h1' => 0, 'h2' => 0, 'h3' => 0, 'window' => [], 'w_size' => 7];

        $length = strlen($content);
        for ($i = 0; $i < $length; $i++) {
            $byte = ord($content[$i]);

$chunk_hash = (($chunk_hash ^ $byte) * 0x01000193) & 0xFFFFFFFF;

self::roll_hash($rolling, $byte);

if (($rolling['h1'] % $blocksize) === ($blocksize - 1)) {
                $signature .= self::BASE64_ALPHABET[$chunk_hash & 0x3F];
                $chunk_hash = 0x28021967;
            }
        }
        
        if ($length > 0) {
            $signature .= self::BASE64_ALPHABET[$chunk_hash & 0x3F];
        }

        return $signature;
    }

protected static function roll_hash(&$state, $byte) {
        $window_size = $state['w_size'];
        $state['window'][] = $byte;
        if (count($state['window']) > $window_size) {
            array_shift($state['window']);
        }

$h = 0;
        foreach ($state['window'] as $b) {
            $h = (($h << 5) + $h + $b) & 0xFFFFFFFF;
        }
        $state['h1'] = $h;
    }

public static function compare($hash1, $hash2) {
        if (!$hash1 || !$hash2) return 0;

        $p1 = explode(':', $hash1);
        $p2 = explode(':', $hash2);
        if (count($p1) !== 3 || count($p2) !== 3) return 0;

        [$bs1, $s1a, $s1b] = $p1;
        [$bs2, $s2a, $s2b] = $p2;
        $bs1 = (int) $bs1;
        $bs2 = (int) $bs2;

        if ($bs1 === $bs2) {
            return self::score_signature_pair($s1a, $s2a);
        }
        if ($bs1 === $bs2 * 2) {
            return self::score_signature_pair($s1a, $s2b);
        }
        if ($bs2 === $bs1 * 2) {
            return self::score_signature_pair($s1b, $s2a);
        }
        
        return 0;
    }

    protected static function score_signature_pair($a, $b) {

if (strlen($a) < 7 || strlen($b) < 7) return 0;

        $distance = levenshtein($a, $b);
        $max_len = max(strlen($a), strlen($b));
        if ($max_len === 0) return 0;

        $similarity = (1 - ($distance / $max_len)) * 100;
        return max(0, (int) round($similarity));
    }

public static function get_signatures() {
        return get_option(self::OPTION_SIGNATURES, []);
    }

    public static function add_signature($family, $hash, $threshold = 60, $notes = '') {
        $signatures = self::get_signatures();
        $signatures[] = [
            'family'    => sanitize_text_field($family),
            'hash'      => sanitize_text_field($hash),
            'threshold' => max(1, min(100, (int) $threshold)),
            'notes'     => sanitize_text_field($notes),
            'added_at'  => current_time('mysql', true),
        ];
        update_option(self::OPTION_SIGNATURES, $signatures);
    }

    public static function remove_signature($index) {
        $signatures = self::get_signatures();
        if (isset($signatures[$index])) {
            unset($signatures[$index]);
            update_option(self::OPTION_SIGNATURES, array_values($signatures));
        }
    }

protected static function behavioral_marker_functions() {
        return [
            'eval', 'assert', 'system', 'exec', 'shell_exec', 'passthru', 'popen', 'proc_open',
            'base64_decode', 'gzinflate', 'gzuncompress', 'str_rot13', 'hex2bin', 'convert_uuencode',
            'call_user_func', 'call_user_func_array', 'create_function',
            'file_put_contents', 'fwrite', 'fopen', 'unlink', 'chmod', 'rename', 'copy',
            'curl_exec', 'fsockopen', 'stream_socket_client', 'wp_remote_get', 'wp_remote_post',
            'move_uploaded_file', 'include', 'include_once', 'require', 'require_once',
        ];
    }

    public static function compute_behavioral_fingerprint($content) {
        $markers = self::behavioral_marker_functions();
        $pattern = '/\b(' . implode('|', array_map('preg_quote', $markers)) . ')\s*\(/i';

        if (!preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            return null; 
        }

$sequence = array_map(function ($m) { return strtolower($m[0]); }, $matches[1]);

        return [
            'sequence' => $sequence,
            'sequence_hash' => hash('sha256', implode('|', $sequence)),
            'marker_count' => count($sequence),
        ];
    }

public static function compare_behavioral_fingerprints($fp1, $fp2) {
        if (!$fp1 || !$fp2 || empty($fp1['sequence']) || empty($fp2['sequence'])) return 0;
        if ($fp1['sequence_hash'] === $fp2['sequence_hash']) return 100;

        $seq1 = $fp1['sequence'];
        $seq2 = $fp2['sequence'];
        $len1 = count($seq1);
        $len2 = count($seq2);

$dp = array_fill(0, $len1 + 1, array_fill(0, $len2 + 1, 0));
        for ($i = 1; $i <= $len1; $i++) {
            for ($j = 1; $j <= $len2; $j++) {
                if ($seq1[$i - 1] === $seq2[$j - 1]) {
                    $dp[$i][$j] = $dp[$i - 1][$j - 1] + 1;
                } else {
                    $dp[$i][$j] = max($dp[$i - 1][$j], $dp[$i][$j - 1]);
                }
            }
        }
        $lcs_length = $dp[$len1][$len2];
        $longer = max($len1, $len2);
        return $longer > 0 ? (int) round(($lcs_length / $longer) * 100) : 0;
    }

    public static function match_against_known_families($content) {
        $file_hash = self::hash($content);
        if (!$file_hash) return null;

        $best = null;
        foreach (self::get_signatures() as $sig) {
            $similarity = self::compare($file_hash, $sig['hash']);
            if ($similarity >= $sig['threshold'] && ($best === null || $similarity > $best['similarity'])) {
                $best = ['family' => $sig['family'], 'similarity' => $similarity, 'notes' => $sig['notes']];
            }
        }
        return $best;
    }

    public static function init() {
        add_action('admin_post_wpmm_add_fuzzy_signature', [__CLASS__, 'handle_add_signature']);
        add_action('admin_post_wpmm_remove_fuzzy_signature', [__CLASS__, 'handle_remove_signature']);
        add_action('admin_post_wpmm_compute_fuzzy_hash', [__CLASS__, 'handle_compute_hash']);
    }

    public static function handle_add_signature() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_add_fuzzy_signature');

        $family = isset($_POST['family']) ? sanitize_text_field(wp_unslash($_POST['family'])) : '';
        $hash = isset($_POST['hash']) ? sanitize_text_field(wp_unslash($_POST['hash'])) : '';
        $threshold = isset($_POST['threshold']) ? (int) $_POST['threshold'] : 60;
        $notes = isset($_POST['notes']) ? sanitize_text_field(wp_unslash($_POST['notes'])) : '';

        if ($family && $hash) {
            self::add_signature($family, $hash, $threshold, $notes);
        }
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=secrets&subtab=fuzzy-hash&added=1'));
        exit;
    }

    public static function handle_remove_signature() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_remove_fuzzy_signature');
        $index = isset($_POST['index']) ? (int) $_POST['index'] : -1;
        if ($index >= 0) self::remove_signature($index);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=secrets&subtab=fuzzy-hash'));
        exit;
    }

public static function handle_compute_hash() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_compute_fuzzy_hash');

        $content = isset($_POST['sample_content']) ? sanitize_textarea_field(wp_unslash($_POST['sample_content'])) : '';
        $hash = $content ? self::hash($content) : '';

        set_transient('wpmm_last_computed_fuzzy_hash', $hash, 300);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=secrets&subtab=fuzzy-hash&computed=1'));
        exit;
    }
}
