<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class WpConditionsFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * Unicode-aware replacement for str_word_count() — native str_word_count()
     * treats letters outside a-z/A-Z (e.g. é, â, ü) as word boundaries, which
     * undercounts non-ASCII text.
     */
    public static function unicodeWordCount(string $string, int $format = 0, ?string $charlist = null): int|array
    {
        $extra = ($charlist !== null && $charlist !== '') ? preg_quote($charlist, '/') : '';
        preg_match_all('/[\p{L}\p{N}' . $extra . ']+/u', $string, $matches, PREG_OFFSET_CAPTURE);

        if ($format === 1) {
            return array_column($matches[0], 0);
        }
        if ($format === 2) {
            $result = [];
            foreach ($matches[0] as [$word, $byteOffset]) {
                $result[mb_strlen(substr($string, 0, $byteOffset))] = $word;
            }
            return $result;
        }
        return count($matches[0]);
    }

    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            // Post Meta Functions
            new ExpressionFunction(
                'get_post_meta',
                function ($context, $post_id, $key, $single = true) {
                    return sprintf('get_post_meta(%s, %s, %s)', $post_id, $key, $single);
                },
                function ($context, $post_id, $key, $single = true) {
                    try {
                        return get_post_meta($post_id, $key, $single);
                    } catch (\Throwable $e) {
                        return $single ? '' : [];
                    }
                }
            ),

            // String Helper Functions
            new ExpressionFunction(
                'str_contains',
                function ($context, $haystack, $needle) {
                    return sprintf('(strpos(%s, %s) !== false)', $haystack, $needle);
                },
                function ($context, $haystack, $needle) {
                    try {
                        return str_contains((string)$haystack, (string)$needle);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'str_starts_with',
                function ($context, $haystack, $needle) {
                    return sprintf('(strpos(%s, %s) === 0)', $haystack, $needle);
                },
                function ($context, $haystack, $needle) {
                    try {
                        return str_starts_with((string)$haystack, (string)$needle);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'str_ends_with',
                function ($context, $haystack, $needle) {
                    return sprintf('(substr(%s, -strlen(%s)) === %s)', $haystack, $needle, $needle);
                },
                function ($context, $haystack, $needle) {
                    try {
                        return str_ends_with((string)$haystack, (string)$needle);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // WordPress Post Functions
            new ExpressionFunction(
                'has_post_thumbnail',
                function ($context, $post_id = null) {
                    return sprintf('has_post_thumbnail(%s)', $post_id ?: 'null');
                },
                function ($context, $post_id = null) {
                    try {
                        return has_post_thumbnail($post_id);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // User Functions
            new ExpressionFunction(
                'is_user_logged_in',
                function ($context) {
                    return 'is_user_logged_in()';
                },
                function ($context) {
                    try {
                        return is_user_logged_in();
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'user_can',
                function ($context, $user, $capability) {
                    return sprintf('user_can(%s, %s)', $user, $capability);
                },
                function ($context, $user, $capability) {
                    try {
                        return user_can($user, $capability);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'get_userdata',
                function ($context, $user_id) {
                    return sprintf('get_userdata(%s)', $user_id);
                },
                function ($context, $user_id) {
                    try {
                        return get_userdata($user_id);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'count_user_posts',
                function ($context, $user_id, $post_type = 'post') {
                    return sprintf('count_user_posts(%s, %s)', $user_id, $post_type);
                },
                function ($context, $user_id, $post_type = 'post') {
                    try {
                        return count_user_posts($user_id, $post_type);
                    } catch (\Throwable $e) {
                        return 0;
                    }
                }
            ),

            // WordPress Query Functions
            new ExpressionFunction(
                'get_queried_object',
                function ($context) {
                    return 'get_queried_object()';
                },
                function ($context) {
                    try {
                        return get_queried_object();
                    } catch (\Throwable $e) {
                        return null;
                    }
                }
            ),

            new ExpressionFunction(
                'get_query_var',
                function ($context, $var, $default = '') {
                    return sprintf('get_query_var(%s, %s)', $var, $default);
                },
                function ($context, $var, $default = '') {
                    try {
                        return get_query_var($var, $default);
                    } catch (\Throwable $e) {
                        return $default;
                    }
                }
            ),

            new ExpressionFunction(
                'get_search_query',
                function ($context, $escaped = true) {
                    return sprintf('get_search_query(%s)', $escaped ? 'true' : 'false');
                },
                function ($context, $escaped = true) {
                    try {
                        return get_search_query($escaped);
                    } catch (\Throwable $e) {
                        return '';
                    }
                }
            ),

            // WordPress Hierarchy Functions
            new ExpressionFunction(
                'get_post_ancestors',
                function ($context, $post_id) {
                    return sprintf('get_post_ancestors(%s)', $post_id);
                },
                function ($context, $post_id) {
                    try {
                        return get_post_ancestors($post_id);
                    } catch (\Throwable $e) {
                        return [];
                    }
                }
            ),

            new ExpressionFunction(
                'get_children',
                function ($context, $args) {
                    return sprintf('get_children(%s)', $args);
                },
                function ($context, $args) {
                    try {
                        return get_children($args);
                    } catch (\Throwable $e) {
                        return [];
                    }
                }
            ),

            new ExpressionFunction(
                'get_ancestors',
                function ($context, $object_id, $object_type, $resource_type = '') {
                    return sprintf('get_ancestors(%s, %s, %s)', $object_id, $object_type, $resource_type);
                },
                function ($context, $object_id, $object_type, $resource_type = '') {
                    try {
                        return get_ancestors($object_id, $object_type, $resource_type);
                    } catch (\Throwable $e) {
                        return [];
                    }
                }
            ),

            // WordPress Category/Tag Functions
            new ExpressionFunction(
                'get_the_category',
                function ($context, $post_id = false) {
                    return sprintf('get_the_category(%s)', $post_id ?: 'false');
                },
                function ($context, $post_id = false) {
                    try {
                        return get_the_category($post_id);
                    } catch (\Throwable $e) {
                        return [];
                    }
                }
            ),

            new ExpressionFunction(
                'get_the_tags',
                function ($context, $post_id = false) {
                    return sprintf('get_the_tags(%s)', $post_id ?: 'false');
                },
                function ($context, $post_id = false) {
                    try {
                        return get_the_tags($post_id) ?: [];
                    } catch (\Throwable $e) {
                        return [];
                    }
                }
            ),

            // WordPress Option Functions
            new ExpressionFunction(
                'get_option',
                function ($context, $option, $default = false) {
                    return sprintf('get_option(%s, %s)', $option, $default === false ? 'false' : $default);
                },
                function ($context, $option, $default = false) {
                    try {
                        return get_option($option, $default);
                    } catch (\Throwable $e) {
                        return $default;
                    }
                }
            ),

            // WordPress Mobile Detection
            new ExpressionFunction(
                'wp_is_mobile',
                function ($context) {
                    return 'wp_is_mobile()';
                },
                function ($context) {
                    try {
                        return wp_is_mobile();
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // WordPress Locale Functions
            new ExpressionFunction(
                'get_locale',
                function ($context) {
                    return 'get_locale()';
                },
                function ($context) {
                    try {
                        return get_locale();
                    } catch (\Throwable $e) {
                        return 'en_US';
                    }
                }
            ),

            // PHP String/Array Helper Functions
            new ExpressionFunction(
                'str_word_count',
                function ($context, $string, $format = 0, $charlist = null) {
                    return sprintf(
                        '\Builderius\Bundle\ExpressionLanguageBundle\Provider\WpConditionsFunctionsProvider::unicodeWordCount(%s, %s, %s)',
                        $string, $format, $charlist ?? 'null'
                    );
                },
                function ($context, $string, $format = 0, $charlist = null) {
                    try {
                        return self::unicodeWordCount(strip_tags((string)$string), (int)$format, $charlist);
                    } catch (\Throwable $e) {
                        return 0;
                    }
                }
            ),

            new ExpressionFunction(
                'strip_tags',
                function ($context, $string, $allowed_tags = null) {
                    return sprintf('strip_tags(%s)', $string);
                },
                function ($context, $string, $allowed_tags = null) {
                    try {
                        return strip_tags((string)$string, $allowed_tags);
                    } catch (\Throwable $e) {
                        return (string)$string;
                    }
                }
            ),

            new ExpressionFunction(
                'in_array',
                function ($context, $needle, $haystack, $strict = false) {
                    return sprintf('in_array(%s, %s, %s)', $needle, $haystack, $strict ? 'true' : 'false');
                },
                function ($context, $needle, $haystack, $strict = false) {
                    try {
                        return in_array($needle, (array)$haystack, $strict);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // Date/Time Functions
            new ExpressionFunction(
                'strtotime',
                function ($context, $datetime, $baseTimestamp = null) {
                    return sprintf('strtotime(%s)', $datetime);
                },
                function ($context, $datetime, $baseTimestamp = null) {
                    try {
                        return $baseTimestamp ? strtotime($datetime, $baseTimestamp) : strtotime($datetime);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // ACF Functions (with function_exists check)
            new ExpressionFunction(
                'get_field',
                function ($context, $selector, $post_id = false, $format_value = true) {
                    return sprintf('get_field(%s, %s, %s)', $selector, $post_id ?: 'false', $format_value ? 'true' : 'false');
                },
                function ($context, $selector, $post_id = false, $format_value = true) {
                    try {
                        if (function_exists('get_field')) {
                            return get_field($selector, $post_id, $format_value);
                        }
                        return false;
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'function_exists',
                function ($context, $function_name) {
                    return sprintf('function_exists(%s)', $function_name);
                },
                function ($context, $function_name) {
                    try {
                        return function_exists($function_name);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // Polylang Functions
            new ExpressionFunction(
                'pll_current_language',
                function ($context, $field = 'slug') {
                    return sprintf('pll_current_language(%s)', $field);
                },
                function ($context, $field = 'slug') {
                    try {
                        if (function_exists('pll_current_language')) {
                            return pll_current_language($field);
                        }
                        return false;
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // PHP Type Checking Functions
            new ExpressionFunction(
                'empty',
                function ($context, $var) {
                    return sprintf('empty(%s)', $var);
                },
                function ($context, $var) {
                    try {
                        return empty($var);
                    } catch (\Throwable $e) {
                        return true;
                    }
                }
            ),

            new ExpressionFunction(
                'isset',
                function ($context, $var) {
                    return sprintf('isset(%s)', $var);
                },
                function ($context, $var) {
                    try {
                        return isset($var);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // Math Functions for Conditions
            new ExpressionFunction(
                'intval',
                function ($context, $var, $base = 10) {
                    return sprintf('intval(%s, %s)', $var, $base);
                },
                function ($context, $var, $base = 10) {
                    try {
                        return intval($var, $base);
                    } catch (\Throwable $e) {
                        return 0;
                    }
                }
            ),

            // Array Key Checking
            new ExpressionFunction(
                'array_key_exists',
                function ($context, $key, $array) {
                    return sprintf('array_key_exists(%s, %s)', $key, $array);
                },
                function ($context, $key, $array) {
                    try {
                        return array_key_exists($key, (array)$array);
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            ),

            // Multibyte String Functions
            new ExpressionFunction(
                'mb_strlen',
                function ($context, $string, $encoding = 'UTF-8') {
                    return sprintf('mb_strlen(%s, %s)', $string, $encoding);
                },
                function ($context, $string, $encoding = 'UTF-8') {
                    try {
                        return mb_strlen((string)$string, $encoding);
                    } catch (\Throwable $e) {
                        return strlen((string)$string);
                    }
                }
            ),

            new ExpressionFunction(
                'mb_substr',
                function ($context, $string, $start, $length = null, $encoding = 'UTF-8') {
                    return sprintf('mb_substr(%s, %s, %s, %s)', $string, $start, $length ?: 'null', $encoding);
                },
                function ($context, $string, $start, $length = null, $encoding = 'UTF-8') {
                    try {
                        return mb_substr((string)$string, $start, $length, $encoding);
                    } catch (\Throwable $e) {
                        return substr((string)$string, $start, $length);
                    }
                }
            ),
        ];
    }
}
