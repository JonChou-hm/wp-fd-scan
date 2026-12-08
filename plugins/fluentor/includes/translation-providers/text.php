<?php

/**
 * Text parsing, segmentation, placeholders, and validation
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Parse multi-line settings values.
 *
 * @param string $value Value.
 * @return array
 */
function fluentor_parse_multiline_entries($value)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $value);
    $lines = array_values(array_filter(array_map('trim', $lines)));
    return $lines;
}


/**
 * Parse glossary lines formatted as source=target.
 *
 * @param string $value Raw value.
 * @return array
 */
function fluentor_parse_glossary_entries($value)
{
    $entries = [];
    foreach (fluentor_parse_multiline_entries($value) as $line) {
        $parts = array_map('trim', explode('=', $line, 2));
        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            $entries[$parts[0]] = $parts[1];
        }
    }
    return $entries;
}


/**
 * Return whether a field key is safely translatable.
 *
 * @param string $key Key.
 * @param mixed  $value Value.
 * @return bool
 */
function fluentor_is_probably_translatable_key($key, $value)
{
    if (!is_string($value) || trim($value) === '') {
        return false;
    }

    $normalized_key = strtolower((string) $key);
    $skip_patterns = [
        '/(^|_)id$/',
        '/(^|_)url$/',
        '/(^|_)link$/',
        '/(^|_)href$/',
        '/css/',
        '/class/',
        '/selector/',
        '/shortcode/',
        '/api/',
        '/token/',
        '/nonce/',
        '/image/',
        '/icon/',
        '/gallery/',
        '/width/',
        '/height/',
        '/padding/',
        '/margin/',
        '/color/',
        '/typography/',
        '/align/',
        '/animation/',
        '/duration/',
        '/delay/',
        '/condition/',
        '/template/',
    ];

    foreach ($skip_patterns as $pattern) {
        if (preg_match($pattern, $normalized_key)) {
            return false;
        }
    }

    if (
        preg_match('/html$/', $normalized_key)
        && fluentor_is_probably_code_like_translation_value($value)
        && !fluentor_html_value_has_translatable_text_segments($value)
    ) {
        return false;
    }

    $allow_patterns = [
        '/title/',
        '/heading/',
        '/subheading/',
        '/caption/',
        '/description/',
        '/text/',
        '/editor/',
        '/content/',
        '/button/',
        '/label/',
        '/message/',
        '/placeholder/',
        '/alt$/',
        '/tabs?/',
        '/accordion/',
        '/testimonial/',
        '/cta/',
        '/html$/',
    ];

    foreach ($allow_patterns as $pattern) {
        if (preg_match($pattern, $normalized_key)) {
            return true;
        }
    }

    if (preg_match('#https?://#i', $value)) {
        return false;
    }

    if (preg_match('/^[A-Za-z0-9_-]+$/', trim($value)) && strpos($value, ' ') === false) {
        return false;
    }

    return (bool) preg_match('/[[:alpha:]]{2,}/u', $value);
}


/**
 * Return whether a translation candidate looks like code/script content.
 *
 * @param string $value Raw value.
 * @return bool
 */
function fluentor_is_probably_code_like_translation_value($value)
{
    $value = (string) $value;
    if ($value === '') {
        return false;
    }

    if (preg_match('/<script\b|<\/script>|<style\b|<\/style>/iu', $value)) {
        return true;
    }

    $matches = 0;
    $patterns = [
        '/\b(function|const|let|var)\s+[A-Za-z_$][A-Za-z0-9_$]*/u',
        '/\b(document|window)\./u',
        '/\bquerySelector(All)?\s*\(/u',
        '/\baddEventListener\s*\(/u',
        '/\bMutationObserver\b/u',
        '/=>/u',
        '/\breturn\s+[A-Za-z_$\[\(\{]/u',
        '/[.#][A-Za-z0-9_-]+\s*\{/u',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $value)) {
            $matches++;
        }
    }

    return $matches >= 2;
}


/**
 * Return whether an HTML value still contains translatable text outside raw code blocks.
 *
 * @param string $value Raw HTML value.
 * @return bool
 */
function fluentor_html_value_has_translatable_text_segments($value)
{
    foreach (fluentor_split_html_segments((string) $value) as $segment) {
        if (fluentor_is_raw_translation_segment($segment)) {
            continue;
        }

        $segment = trim(wp_strip_all_tags((string) $segment));
        if ($segment === '') {
            continue;
        }

        if (fluentor_is_probably_code_like_translation_value($segment)) {
            continue;
        }

        if (preg_match('/[[:alpha:]]{2,}/u', $segment)) {
            return true;
        }
    }

    return false;
}


/**
 * Split HTML into text and tag segments so markup is preserved.
 *
 * @param string $html HTML/text.
 * @return array
 */
function fluentor_split_html_segments($html)
{
    $parts = preg_split('/(<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>|<[^>]+>)/isu', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    return is_array($parts) ? $parts : [$html];
}


/**
 * Return whether an HTML segment should be preserved as raw.
 *
 * @param string $segment Segment content.
 * @return bool
 */
function fluentor_is_raw_translation_segment($segment)
{
    $segment = (string) $segment;
    if ($segment === '') {
        return true;
    }

    return (bool) preg_match('/^<[^>]+>$/u', $segment)
        || (bool) preg_match('/^<script\b[^>]*>.*<\/script>$/isu', $segment)
        || (bool) preg_match('/^<style\b[^>]*>.*<\/style>$/isu', $segment);
}


/**
 * Return size thresholds used to keep translation requests predictable.
 *
 * @return array
 */
function fluentor_get_translation_size_thresholds()
{
    return [
        'segment_weight' => 1400,
        'large_job_pairs' => 6,
        'large_job_chars' => 18000,
        'large_job_items' => 120,
        'oversized_item_chars' => 1800,
        'max_llm_item_chars' => 1200,
    ];
}


/**
 * Split one large text segment into smaller translatable parts.
 *
 * @param string $text Text segment.
 * @param int    $max_weight Maximum segment weight.
 * @return array
 */
function fluentor_segment_text_for_translation($text, $max_weight = 1400)
{
    $text = (string) $text;
    if ($text === '') {
        return [''];
    }

    if (strlen($text) <= $max_weight) {
        return [$text];
    }

    $chunks = preg_split('/(\n\s*\n+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $chunks = is_array($chunks) ? $chunks : [$text];
    $segments = [];
    $current = '';

    foreach ($chunks as $chunk) {
        if ($chunk === '') {
            continue;
        }

        if ($current !== '' && (strlen($current) + strlen($chunk)) > $max_weight) {
            $segments[] = $current;
            $current = '';
        }

        if (strlen($chunk) > $max_weight) {
            if ($current !== '') {
                $segments[] = $current;
                $current = '';
            }

            $sentence_chunks = preg_split('/(?<=[\.\!\?\:\;])(\s+)/u', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE);
            $sentence_chunks = is_array($sentence_chunks) ? $sentence_chunks : [$chunk];
            $sentence_buffer = '';

            foreach ($sentence_chunks as $sentence_chunk) {
                if ($sentence_chunk === '') {
                    continue;
                }

                if ($sentence_buffer !== '' && (strlen($sentence_buffer) + strlen($sentence_chunk)) > $max_weight) {
                    $segments[] = $sentence_buffer;
                    $sentence_buffer = '';
                }

                if (strlen($sentence_chunk) > $max_weight) {
                    if ($sentence_buffer !== '') {
                        $segments[] = $sentence_buffer;
                        $sentence_buffer = '';
                    }

                    $word_chunks = preg_split('/(\s+)/u', $sentence_chunk, -1, PREG_SPLIT_DELIM_CAPTURE);
                    $word_chunks = is_array($word_chunks) ? $word_chunks : [$sentence_chunk];
                    $word_buffer = '';

                    foreach ($word_chunks as $word_chunk) {
                        if ($word_chunk === '') {
                            continue;
                        }

                        if ($word_buffer !== '' && (strlen($word_buffer) + strlen($word_chunk)) > $max_weight) {
                            $segments[] = $word_buffer;
                            $word_buffer = '';
                        }

                        if (strlen($word_chunk) > $max_weight) {
                            $raw_parts = [];
                            if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                                $offset = 0;
                                $word_length = mb_strlen($word_chunk, 'UTF-8');
                                while ($offset < $word_length) {
                                    $raw_parts[] = mb_substr($word_chunk, $offset, $max_weight, 'UTF-8');
                                    $offset += $max_weight;
                                }
                            } else {
                                $raw_parts = str_split($word_chunk, $max_weight);
                            }

                            foreach ($raw_parts as $raw_part) {
                                if ($raw_part !== '') {
                                    $segments[] = $raw_part;
                                }
                            }
                            continue;
                        }

                        $word_buffer .= $word_chunk;
                    }

                    if ($word_buffer !== '') {
                        $segments[] = $word_buffer;
                    }

                    continue;
                }

                $sentence_buffer .= $sentence_chunk;
            }

            if ($sentence_buffer !== '') {
                $segments[] = $sentence_buffer;
            }

            continue;
        }

        $current .= $chunk;
    }

    if ($current !== '') {
        $segments[] = $current;
    }

    return !empty($segments) ? $segments : [$text];
}


/**
 * Replace protected fragments with placeholders.
 *
 * @param string $text Text.
 * @param array  $config Provider config.
 * @return array
 */
function fluentor_prepare_text_for_translation($text, array $config)
{
    $placeholders = [];
    $index = 0;

    $patterns = [
        '/\\[\\[[^\\]]+\\]\\]/u',
        '/\\[[^\\]]+\\]/u',
        '/\\{\\{[^}]+\\}\\}/u',
        '/\\{[^}]+\\}/u',
        '/%\\d*\\$?[sdfox]/u',
        '/https?:\\/\\/[^\\s"\']+/u',
        // Protect bare ampersands (not part of an HTML/XML entity) so DeepL's
        // tag_handling=html mode does not reject them as invalid XML. The token
        // round-trip in fluentor_restore_translated_text() restores the original
        // "&" exactly. Added last so ampersands inside already-tokenized URLs,
        // shortcodes, and placeholders are never double-tokenized.
        '/(&(?!(?:#[0-9]+|#x[0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]*);))/u',
    ];

    $prepared = (string) $text;
    foreach ($patterns as $pattern) {
        $prepared = preg_replace_callback($pattern, static function ($matches) use (&$placeholders, &$index) {
            $token = '__ETP_TOKEN_' . $index++ . '__';
            $placeholders[$token] = $matches[0];
            return $token;
        }, $prepared);
    }

    foreach ($config['no_translate_terms'] as $term) {
        if ($term === '') {
            continue;
        }
        $token = '__ETP_TERM_' . $index++ . '__';
        $placeholders[$token] = $term;
        $prepared = str_replace($term, $token, $prepared);
    }

    foreach ($config['glossary_entries'] as $source => $target) {
        if ($source === '') {
            continue;
        }
        $token = '__ETP_GLOSSARY_' . $index++ . '__';
        $placeholders[$token] = $target;
        $prepared = str_replace($source, $token, $prepared);
    }

    return [
        'text' => $prepared,
        'placeholders' => $placeholders,
    ];
}


/**
 * Restore protected placeholders after translation.
 *
 * @param string $text Text.
 * @param array  $placeholders Placeholders.
 * @return string
 */
function fluentor_restore_translated_text($text, array $placeholders)
{
    return strtr((string) $text, $placeholders);
}


/**
 * Return placeholder validation details for one translated part.
 *
 * @param string $translated Raw translated text.
 * @param string $restored Restored text after placeholder substitution.
 * @param array  $placeholders Placeholder map.
 * @return array
 */
function fluentor_validate_translated_placeholders($translated, $restored, array $placeholders)
{
    $missing_placeholders = [];

    foreach ($placeholders as $token => $original_value) {
        if (
            strpos((string) $restored, (string) $token) !== false
            || (
                strpos((string) $translated, (string) $token) === false
                && strpos((string) $restored, (string) $original_value) === false
            )
        ) {
            $missing_placeholders[] = (string) $token;
        }
    }

    return [
        'is_valid' => empty($missing_placeholders),
        'missing_placeholders' => $missing_placeholders,
    ];
}
