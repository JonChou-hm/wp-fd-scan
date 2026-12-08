<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class WpFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            new ExpressionFunction(
                'has_term',
                function ($context, $term = '', $taxonomy = '', $post = null) {
                    return sprintf('has_term(%s, %s, %s)', $term, $taxonomy, $post);
                },
                function ($context, $term = '', $taxonomy = '', $post = null) {
                    return has_term($term, $taxonomy, $post);
                }
            ),
            new ExpressionFunction(
                'metadata_exists',
                function ($context, $meta_type, $object_id, $meta_key) {
                    return sprintf('metadata_exists(%s, %s, %s)', $meta_type, $object_id, $meta_key);
                },
                function ($context, $meta_type, $object_id, $meta_key) {
                    return metadata_exists($meta_type, $object_id, $meta_key);
                }
            ),
            new ExpressionFunction(
                'has_post_thumbnail',
                function ($context, $post = null) {
                    return sprintf('has_post_thumbnail(%s)', $post ?: 'null');
                },
                function ($context, $post = null) {
                    return has_post_thumbnail($post);
                }
            ),
            new ExpressionFunction(
                'get_search_query',
                function ($context, $escaped = true) {
                    return sprintf('get_search_query(%s)', $escaped ? 'true' : 'false');
                },
                function ($context, $escaped = true) {
                    return get_search_query($escaped);
                }
            ),
            new ExpressionFunction(
                'get_query_var',
                function ($context, $var, $default = '') {
                    return sprintf('get_query_var(%s, %s)', $var, $default);
                },
                function ($context, $var, $default = '') {
                    return get_query_var($var, $default);
                }
            ),
            new ExpressionFunction(
                'get_queried_object_id',
                function ($context) {
                    return 'get_queried_object_id()';
                },
                function ($context) {
                    return get_queried_object_id();
                }
            ),
            new ExpressionFunction(
                'get_post_meta',
                function ($context, $post_id, $key = '', $single = false) {
                    return sprintf('get_post_meta(%s, %s, %s)', $post_id, $key, $single ? 'true' : 'false');
                },
                function ($context, $post_id, $key = '', $single = false) {
                    return get_post_meta($post_id, $key, $single);
                }
            ),
            new ExpressionFunction(
                'is_user_logged_in',
                function ($context) {
                    return 'is_user_logged_in()';
                },
                function ($context) {
                    return is_user_logged_in();
                }
            ),
            new ExpressionFunction(
                'user_can',
                function ($context, $user, $capability, ...$args) {
                    return sprintf('user_can(%s, %s)', $user, $capability);
                },
                function ($context, $user, $capability, ...$args) {
                    return user_can($user, $capability, ...$args);
                }
            ),
            new ExpressionFunction(
                'wp_is_mobile',
                function ($context) {
                    return 'wp_is_mobile()';
                },
                function ($context) {
                    $mb = wp_is_mobile();

                    return $mb;
                }
            ),
            new ExpressionFunction(
                'get_locale',
                function ($context) {
                    return 'get_locale()';
                },
                function ($context) {
                    return get_locale();
                }
            ),
            new ExpressionFunction(
                'get_post_format',
                function ($context, $post = null) {
                    return sprintf('get_post_format(%s)', $post ?: 'null');
                },
                function ($context, $post = null) {
                    $format = get_post_format($post);
                    return $format === false ? 'standard' : $format;
                }
            ),
        ];
    }
}