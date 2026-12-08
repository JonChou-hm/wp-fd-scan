<?php
/**
 * Sanitizer Class
 *
 * @package RuxoSEO\Security
 * @since 16.1.0
 */

namespace RuxoSEO\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sanitizer class
 *
 * Provides XSS prevention and output escaping
 */
class Sanitizer
{

    /**
     * Sanitize error message
     *
     * Removes sensitive information from error messages
     *
     * @param string $message Error message
     * @return string Sanitized message
     */
    public function sanitize_error($message)
    {
        // Remove API keys (sk-...)
        $message = preg_replace('/sk-[a-zA-Z0-9]{20,}/', 'sk-***', $message);

        // Remove file paths
        $message = preg_replace('/[A-Za-z]:\\\\[^<>"|?*\n]+/', '[PATH]', $message);
        $message = preg_replace('/\/[^\s<>"|?*\n]+\/[^\s<>"|?*\n]+/', '[PATH]', $message);

        // Remove email addresses
        $message = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[EMAIL]', $message);

        // Remove IP addresses
        $message = preg_replace('/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', '[IP]', $message);

        // Sanitize for output
        return sanitize_text_field($message);
    }

    /**
     * Escape output for different contexts
     *
     * @param string $text Text to escape
     * @param string $context Context (html, attr, url, js)
     * @return string Escaped text
     */
    public function escape_output($text, $context = 'html')
    {
        switch ($context) {
            case 'attr':
                return esc_attr($text);

            case 'url':
                return esc_url($text);

            case 'js':
                return esc_js($text);

            case 'textarea':
                return esc_textarea($text);

            case 'html':
            default:
                return esc_html($text);
        }
    }

    /**
     * Sanitize HTML content
     *
     * @param string $html HTML content
     * @param array $allowed_tags Allowed HTML tags (optional)
     * @return string Sanitized HTML
     */
    public function sanitize_html($html, $allowed_tags = null)
    {
        if ($allowed_tags === null) {
            // Use WordPress default allowed tags for posts
            return wp_kses_post($html);
        }

        return wp_kses($html, $allowed_tags);
    }

    /**
     * Sanitize array recursively
     *
     * @param array $array Array to sanitize
     * @param string $type Sanitization type (text, email, url, int)
     * @return array Sanitized array
     */
    public function sanitize_array($array, $type = 'text')
    {
        $sanitized = [];

        foreach ($array as $key => $value) {
            $key = sanitize_key($key);

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize_array($value, $type);
            } else {
                $sanitized[$key] = $this->sanitize_value($value, $type);
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize single value based on type
     *
     * @param mixed $value Value to sanitize
     * @param string $type Sanitization type
     * @return mixed Sanitized value
     */
    public function sanitize_value($value, $type = 'text')
    {
        switch ($type) {
            case 'email':
                return sanitize_email($value);

            case 'url':
                return esc_url_raw($value);

            case 'int':
                return intval($value);

            case 'float':
                return floatval($value);

            case 'bool':
                return (bool) $value;

            case 'key':
                return sanitize_key($value);

            case 'slug':
                return sanitize_title($value);

            case 'html':
                return wp_kses_post($value);

            case 'text':
            default:
                return sanitize_text_field($value);
        }
    }

    /**
     * Validate and sanitize JSON
     *
     * @param string $json JSON string
     * @return array|false Decoded array or false on failure
     */
    public function sanitize_json($json)
    {
        $data = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        // Recursively sanitize
        return $this->sanitize_array($data);
    }

    /**
     * Strip dangerous HTML tags
     *
     * @param string $html HTML content
     * @return string Cleaned HTML
     */
    public function strip_dangerous_tags($html)
    {
        $dangerous_tags = [
            'script',
            'iframe',
            'object',
            'embed',
            'applet',
            'meta',
            'link',
            'style',
            'form',
            'input',
            'button',
        ];

        foreach ($dangerous_tags as $tag) {
            $html = preg_replace('/<' . $tag . '[^>]*>.*?<\/' . $tag . '>/is', '', $html);
            $html = preg_replace('/<' . $tag . '[^>]*\/?>/is', '', $html);
        }

        return $html;
    }

    /**
     * Sanitize SQL LIKE query
     *
     * @param string $query Query string
     * @return string Sanitized query
     */
    public function sanitize_like_query($query)
    {
        global $wpdb;
        return '%' . $wpdb->esc_like($query) . '%';
    }

    /**
     * Sanitize text field
     *
     * @param string $text Text to sanitize
     * @return string Sanitized text
     */
    public function sanitize_text($text)
    {
        return sanitize_text_field($text);
    }

    /**
     * Sanitize textarea field
     *
     * @param string $text Text to sanitize
     * @return string Sanitized text
     */
    public function sanitize_textarea($text)
    {
        return sanitize_textarea_field($text);
    }

    public function sanitize_for_prompt($text, $max_len = 3000)
    {
        if (empty($text)) {
            return '';
        }

        // 1. Remove ASCII control characters (0-31 except tab/newline, and 127)
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);

        // 2. Prevent delimiter jailbreaks: Strip containment markers (like triple quotes/ticks and XML tags)
        $text = str_replace(['"""', "'''", '```', '`'], ' ', $text);
        $text = preg_replace('/<\/?(?:user_input|system|instruction|prompt|context|assistant|developer)[^>]*>/i', ' ', $text);

        // 3. Remove common prompt injection phrases (multilingual, case-insensitive)
        $injection_patterns = [
            // English
            '/ignore\s+(?:the\s+)?(?:above|previous)?\s*instructions/i',
            '/ignore\s+(?:all\s+)?(?:previous)?\s*rules/i',
            '/forget\s+(?:the\s+)?(?:above|previous)?\s*instructions/i',
            '/forget\s+(?:all\s+)?(?:previous)?\s*rules/i',
            '/system\s+(?:override|bypass)/i',
            '/override\s+system/i',
            '/you\s+must\s+now/i',
            '/do\s+not\s+(?:follow|use)\s+(?:any\s+)?instructions/i',
            '/developer\s+mode/i',
            '/jailbreak/i',
            '/assistant\s+override/i',
            
            // Romanian
            '/ignor[aă]\s+(?:toate\s+)?(?:instruc[țt]iunile|regulile)(?:\s+anterioare)?/ui',
            '/uit[aă]\s+(?:toate\s+)?(?:instruc[țt]iunile|regulile)(?:\s+anterioare)?/ui',
            '/suprascrie\s+(?:sistemul|instruc[țt]iunile)/ui',
            '/ignora\s+regulile/i',
            '/uita\s+regulile/i',

            // Spanish / Portuguese
            '/ignora\s+(?:las|as)\s+instru(?:cciones|ções)/ui',
            '/olvida\s+las\s+instrucciones/i',
            '/esquece\s+as\s+instruções/ui',

            // French
            '/ignorez\s+(?:les\s+)?instructions/i',
            '/oubliez\s+(?:les\s+)?instructions/i',

            // German
            '/ignoriere\s+(?:die\s+)?anweisungen/i',
            '/vergiss\s+(?:die\s+)?anweisungen/i',

            // Italian
            '/ignora\s+(?:le\s+)?istruzioni/i',
            '/dimentica\s+(?:le\s+)?istruzioni/i'
        ];

        foreach ($injection_patterns as $pattern) {
            $text = preg_replace($pattern, '[REDACTED]', $text);
        }

        // 4. Truncate text to limit length
        if (mb_strlen($text) > $max_len) {
            $text = mb_substr($text, 0, $max_len) . '... [TRUNCATED]';
        }

        return $text;
    }
}
