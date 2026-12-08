<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class ArchiveFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            // Archive Type Detection
            new ExpressionFunction(
                'archive_type_is',
                function ($context, $type) {
                    return sprintf('archive_type_is(%s)', $type);
                },
                function ($context, $type) {
                    try {
                        global $wp_query;
                        switch ($type) {
                            case 'category':
                                return $wp_query->is_category();
                            case 'tag':
                                return $wp_query->is_tag();
                            case 'author':
                                return $wp_query->is_author();
                            case 'date':
                                return $wp_query->is_date();
                            case 'post_type':
                                return $wp_query->is_post_type_archive();
                            case 'taxonomy':
                                return $wp_query->is_tax();
                            default:
                                return false;
                        }
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'get_current_archive_type',
                function ($context) {
                    return 'get_current_archive_type()';
                },
                function ($context) {
                    try {
                        global $wp_query;
                        if ($wp_query->is_category()) return 'category';
                        if ($wp_query->is_tag()) return 'tag';
                        if ($wp_query->is_author()) return 'author';
                        if ($wp_query->is_date()) return 'date';
                        if ($wp_query->is_post_type_archive()) return 'post_type';
                        if ($wp_query->is_tax()) return 'taxonomy';
                        return '';
                    } catch (\Exception $e) {
                        return '';
                    }
                }
            ),

            // Pagination Functions
            new ExpressionFunction(
                'current_page_number',
                function ($context) {
                    return 'current_page_number()';
                },
                function ($context) {
                    try {
                        // WordPress leaves `paged` at 0 on the first page of an
                        // archive, so get_query_var('paged', 1) returns 0, not 1 —
                        // the default only applies when the var is unset. Normalise
                        // it, or "page equals 1" never matches on page one.
                        return max(1, (int)get_query_var('paged'));
                    } catch (\Exception $e) {
                        return 1;
                    }
                }
            ),

            new ExpressionFunction(
                'page_number_between',
                function ($context, $page_number, $range) {
                    return sprintf('page_number_between(%s, %s)', $page_number, $range);
                },
                function ($context, $page_number, $range) {
                    try {
                        [$min, $max] = explode(':', $range, 2);
                        $page = (int)$page_number;
                        return $page >= (int)trim($min) && $page <= (int)trim($max);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'post_count_between',
                function ($context, $count, $range) {
                    return sprintf('post_count_between(%s, %s)', $count, $range);
                },
                function ($context, $count, $range) {
                    try {
                        [$min, $max] = explode(':', $range, 2);
                        $post_count = (int)$count;
                        return $post_count >= (int)trim($min) && $post_count <= (int)trim($max);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'max_pages_between',
                function ($context, $max_pages, $range) {
                    return sprintf('max_pages_between(%s, %s)', $max_pages, $range);
                },
                function ($context, $max_pages, $range) {
                    try {
                        [$min, $max] = explode(':', $range, 2);
                        $pages = (int)$max_pages;
                        return $pages >= (int)trim($min) && $pages <= (int)trim($max);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Post Functions
            new ExpressionFunction(
                'has_term',
                function ($context, $term, $taxonomy, $post) {
                    return sprintf('has_term(%s, %s, %s)', $term, $taxonomy, $post);
                },
                function ($context, $term, $taxonomy, $post = null) {
                    try {
                        return has_term($term, $taxonomy, $post);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'get_post_format',
                function ($context, $post_id = null) {
                    return sprintf('get_post_format(%s)', $post_id ?: 'null');
                },
                function ($context, $post_id = null) {
                    try {
                        $format = get_post_format($post_id);
                        return $format === false ? 'standard' : $format;
                    } catch (\Exception $e) {
                        return 'standard';
                    }
                }
            ),

            // User Meta Functions
            new ExpressionFunction(
                'get_user_meta',
                function ($context, $user_id, $key, $single = true) {
                    return sprintf('get_user_meta(%s, %s, %s)', $user_id, $key, $single ? 'true' : 'false');
                },
                function ($context, $user_id, $key, $single = true) {
                    try {
                        return get_user_meta($user_id, $key, $single);
                    } catch (\Exception $e) {
                        return $single ? '' : [];
                    }
                }
            )
        ];
    }
}