<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class ExtendedConditionsFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            // User Functions
            new ExpressionFunction(
                'user_has_role',
                function ($context, $user, $role) {
                    return sprintf('user_has_role(%s, %s)', $user, $role);
                },
                function ($context, $user, $role) {
                    try {
                        return in_array($role, (array) $user->roles);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'user_meta_exists',
                function ($context, $user_id, $meta_key) {
                    return sprintf('user_meta_exists(%s, %s)', $user_id, $meta_key);
                },
                function ($context, $user_id, $meta_key) {
                    try {
                        $meta = get_user_meta($user_id, $meta_key, true);
                        return !empty($meta);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'user_meta_empty',
                function ($context, $user_id, $argument) {
                    return sprintf('user_meta_empty(%s, %s)', $user_id, $argument);
                },
                function ($context, $user_id, $argument) {
                    try {
                        $meta = get_user_meta($user_id, $argument, true);
                        return empty($meta);
                    } catch (\Exception $e) {
                        return true;
                    }
                }
            ),

            new ExpressionFunction(
                'user_meta_equals',
                function ($context, $user_id, $argument) {
                    return sprintf('user_meta_equals(%s, %s)', $user_id, $argument);
                },
                function ($context, $user_id, $argument) {
                    try {
                        [$key, $value] = explode(':', $argument, 2);
                        $meta = get_user_meta($user_id, trim($key), true);
                        return $meta === trim($value);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'user_meta_contains',
                function ($context, $user_id, $argument) {
                    return sprintf('user_meta_contains(%s, %s)', $user_id, $argument);
                },
                function ($context, $user_id, $argument) {
                    try {
                        [$key, $value] = explode(':', $argument, 2);
                        $meta = get_user_meta($user_id, trim($key), true);
                        return str_contains((string)$meta, trim($value));
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Time Functions
            new ExpressionFunction(
                'time_between',
                function ($context, $time, $range) {
                    return sprintf('time_between(%s, %s)', $time, $range);
                },
                function ($context, $time, $range) {
                    try {
                        // Support both : and - as separators
                        $separator = strpos($range, '-') !== false ? '-' : ':';
                        [$start, $end] = explode($separator, $range, 2);
                        $current = strtotime($time);
                        $start_time = strtotime(trim($start));
                        $end_time = strtotime(trim($end));
                        return $current >= $start_time && $current <= $end_time;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'date_between',
                function ($context, $date, $range) {
                    return sprintf('date_between(%s, %s)', $date, $range);
                },
                function ($context, $date, $range) {
                    try {
                        [$start, $end] = explode(':', $range, 2);
                        $current = strtotime($date);
                        $start_time = strtotime(trim($start));
                        $end_time = strtotime(trim($end));

                        /*
                         * THE END DAY IS PART OF THE RANGE (BLDR-461).
                         *
                         * `strtotime('2020-03-04')` is midnight at the START of that day,
                         * so comparing against it dropped everything published later on
                         * the final day of any range: "between 2020-01-01 and 2020-03-04"
                         * excluded a post timed 10:00 on the 4th.
                         *
                         * The picker already read it the other way --
                         * `Filter\PostDateFilter`'s between arm compares on Y-m-d and says
                         * in a comment that the end date includes its whole day -- so the
                         * builder offered a post the front end then refused to apply the
                         * template to.
                         *
                         * Only `date_between` does this. `time_between` above compares
                         * clock times, where there is no day to extend to the end of.
                         */
                        if ($end_time && $end_time === strtotime('today', $end_time)) {
                            $end_time = strtotime('+1 day -1 second', $end_time);
                        }

                        return $current >= $start_time && $current <= $end_time;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // URL Parameter Functions
            new ExpressionFunction(
                'url_param_exists',
                function ($context, $param_name) {
                    return sprintf('url_param_exists(%s)', $param_name);
                },
                function ($context, $param_name) {
                    try {
                        // Use $_GET directly for better compatibility with unregistered query vars
                        $query_var = get_query_var($param_name);
                        if (!empty($query_var)) {
                            return true;
                        }
                        // Fallback to direct $_GET access if query var is not registered
                        return isset($_GET[$param_name]) && !empty($_GET[$param_name]);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            /*
             * `in_array` for a URL parameter, with the same $_GET fallback as its siblings.
             *
             * The condition's in_array operator was written inline as
             * `get_query_var(...) in split(...)`, and get_query_var only knows REGISTERED
             * public query vars. So `utm`, like every parameter a marketing link carries,
             * read as empty and the rule matched nothing - while the other seven operators,
             * which go through these helpers, saw it perfectly well (BLDR-422).
             */
            new ExpressionFunction(
                'url_param_in_array',
                function ($context, $argument) {
                    return sprintf('url_param_in_array(%s)', $argument);
                },
                function ($context, $argument) {
                    try {
                        [$param, $values] = explode(':', $argument, 2);
                        $param_name = trim($param);

                        $query_var = get_query_var($param_name);
                        $actual = $query_var !== '' && $query_var !== null
                            ? (string) $query_var
                            : (isset($_GET[$param_name]) ? sanitize_text_field($_GET[$param_name]) : '');

                        if ($actual === '') {
                            return false;
                        }

                        $allowed = array_map('trim', explode(',', $values));

                        return in_array($actual, $allowed, true);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'url_param_equals',
                function ($context, $argument) {
                    return sprintf('url_param_equals(%s)', $argument);
                },
                function ($context, $argument) {
                    try {
                        [$param, $value] = explode(':', $argument, 2);
                        $param_name = trim($param);
                        $expected_value = trim($value);
                        
                        // Try get_query_var first
                        $query_var = get_query_var($param_name);
                        if ($query_var !== '') {
                            return $query_var === $expected_value;
                        }
                        
                        // Fallback to direct $_GET access
                        $get_value = isset($_GET[$param_name]) ? sanitize_text_field($_GET[$param_name]) : '';
                        return $get_value === $expected_value;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'url_param_contains',
                function ($context, $argument) {
                    return sprintf('url_param_contains(%s)', $argument);
                },
                function ($context, $argument) {
                    try {
                        [$param, $value] = explode(':', $argument, 2);
                        $param_name = trim($param);
                        $search_value = trim($value);
                        
                        // Try get_query_var first
                        $query_var = get_query_var($param_name);
                        if ($query_var !== '') {
                            return str_contains((string)$query_var, $search_value);
                        }
                        
                        // Fallback to direct $_GET access
                        $get_value = isset($_GET[$param_name]) ? sanitize_text_field($_GET[$param_name]) : '';
                        return str_contains($get_value, $search_value);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'url_param_compare_numeric',
                function ($context, $argument, $operator) {
                    return sprintf('url_param_compare_numeric(%s, %s)', $argument, $operator);
                },
                function ($context, $argument, $operator) {
                    try {
                        [$param, $value] = explode(':', $argument, 2);
                        $param_name = trim($param);
                        $compare_value = (float)trim($value);
                        
                        // Try get_query_var first
                        $query_var = get_query_var($param_name);
                        $param_value = 0.0;
                        if ($query_var !== '') {
                            $param_value = (float)$query_var;
                        } else {
                            // Fallback to direct $_GET access
                            $get_value = isset($_GET[$param_name]) ? sanitize_text_field($_GET[$param_name]) : '0';
                            $param_value = (float)$get_value;
                        }

                        switch ($operator) {
                            case '>': return $param_value > $compare_value;
                            case '<': return $param_value < $compare_value;
                            case '>=': return $param_value >= $compare_value;
                            case '<=': return $param_value <= $compare_value;
                            case '==': return $param_value == $compare_value;
                            default: return false;
                        }
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Cookie Functions
            new ExpressionFunction(
                'cookie_exists',
                function ($context, $cookie_name) {
                    return sprintf('cookie_exists(%s)', $cookie_name);
                },
                function ($context, $cookie_name) {
                    try {
                        return isset($_COOKIE[$cookie_name]);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'cookie_empty',
                function ($context, $cookie_name) {
                    return sprintf('cookie_empty(%s)', $cookie_name);
                },
                function ($context, $cookie_name) {
                    try {
                        return empty($_COOKIE[$cookie_name]);
                    } catch (\Exception $e) {
                        return true;
                    }
                }
            ),

            new ExpressionFunction(
                'cookie_equals',
                function ($context, $argument) {
                    return sprintf('cookie_equals(%s)', $argument);
                },
                function ($context, $argument) {
                    try {
                        [$cookie, $value] = explode(':', $argument, 2);
                        return $_COOKIE[trim($cookie)] === trim($value);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'cookie_contains',
                function ($context, $argument) {
                    return sprintf('cookie_contains(%s)', $argument);
                },
                function ($context, $argument) {
                    try {
                        [$cookie, $value] = explode(':', $argument, 2);
                        $cookie_value = $_COOKIE[trim($cookie)] ?? '';
                        return str_contains($cookie_value, trim($value));
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Post Meta Functions
            new ExpressionFunction(
                'post_meta_exists',
                function ($context, $post_id, $meta_key) {
                    return sprintf('post_meta_exists(%s, %s)', $post_id, $meta_key);
                },
                function ($context, $post_id, $meta_key) {
                    try {
                        $meta = get_post_meta($post_id, $meta_key, true);
                        return !empty($meta);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'post_meta_empty',
                function ($context, $post_id, $meta_key) {
                    return sprintf('post_meta_empty(%s, %s)', $post_id, $meta_key);
                },
                function ($context, $post_id, $meta_key) {
                    try {
                        $meta = get_post_meta($post_id, $meta_key, true);
                        return empty($meta);
                    } catch (\Exception $e) {
                        return true;
                    }
                }
            ),

            new ExpressionFunction(
                'post_meta_equals',
                function ($context, $post_id, $argument) {
                    return sprintf('post_meta_equals(%s, %s)', $post_id, $argument);
                },
                function ($context, $post_id, $argument) {
                    try {
                        [$key, $value] = explode(':', $argument, 2);
                        $meta = get_post_meta($post_id, trim($key), true);
                        return $meta === trim($value);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'post_meta_contains',
                function ($context, $post_id, $argument) {
                    return sprintf('post_meta_contains(%s, %s)', $post_id, $argument);
                },
                function ($context, $post_id, $argument) {
                    try {
                        [$key, $value] = explode(':', $argument, 2);
                        $meta = get_post_meta($post_id, trim($key), true);
                        return str_contains((string)$meta, trim($value));
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'post_meta_compare_numeric',
                function ($context, $post_id, $argument, $operator) {
                    return sprintf('post_meta_compare_numeric(%s, %s, %s)', $post_id, $argument, $operator);
                },
                function ($context, $post_id, $argument, $operator) {
                    try {
                        [$key, $value] = explode(':', $argument, 2);
                        $meta = (float)get_post_meta($post_id, trim($key), true);
                        $compare_value = (float)trim($value);

                        switch ($operator) {
                            case '>': return $meta > $compare_value;
                            case '<': return $meta < $compare_value;
                            case '>=': return $meta >= $compare_value;
                            case '<=': return $meta <= $compare_value;
                            case '==': return $meta == $compare_value;
                            default: return false;
                        }
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'word_count_between',
                function ($context, $content, $range) {
                    return sprintf('word_count_between(%s, %s)', $content, $range);
                },
                function ($context, $content, $range) {
                    try {
                        [$min, $max] = explode(':', $range, 2);
                        $word_count = WpConditionsFunctionsProvider::unicodeWordCount(strip_tags($content));
                        return $word_count >= (int)trim($min) && $word_count <= (int)trim($max);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Page Functions
            new ExpressionFunction(
                'page_has_ancestor',
                function ($context, $page_id, $ancestor_id) {
                    return sprintf('page_has_ancestor(%s, %s)', $page_id, $ancestor_id);
                },
                function ($context, $page_id, $ancestor_id) {
                    try {
                        $ancestors = get_post_ancestors($page_id);
                        return in_array((int)$ancestor_id, $ancestors);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            /**
             * Hand the decision to PHP (BLDR-396).
             *
             * The request was for "a custom PHP condition or a filter hook that allows us
             * to return true or false programmatically", explicitly in preference to
             * "requesting tons of niche conditions" — a hierarchical CPT needing
             * parent-vs-child, a HappyFiles category, and whatever the next integration
             * needs. One escape hatch answers all of them.
             *
             * The author types a key; the filter is `builderius_template_condition_<key>`.
             * A key rather than a whole hook name so the namespace stays ours: a config
             * cannot name `pre_option_siteurl` and have a template condition start
             * answering for it.
             *
             * Defaults to FALSE, so a filter nobody has implemented does not apply a
             * template. Failing open here would mean a typo'd key silently matching
             * everywhere, which is the opposite of what a location rule is for.
             *
             * The filter receives the queried object id and the current post, because a
             * condition that cannot see what is being rendered can only answer global
             * questions — and the parent/child case in the report is precisely a question
             * about the current object.
             */
            new ExpressionFunction(
                'template_condition_filter',
                function ($context, $key) {
                    return sprintf('template_condition_filter(%s)', $key);
                },
                function ($context, $key) {
                    try {
                        $key = is_string($key) ? trim($key) : '';

                        // Letters, digits, underscore and hyphen only. The key reaches a
                        // hook name, and a hook name assembled from unchecked config is
                        // how a condition ends up firing someone else's filter.
                        if ('' === $key || !preg_match('/^[A-Za-z0-9_-]+\z/', $key)) {
                            return false;
                        }

                        $postId = function_exists('get_queried_object_id')
                            ? get_queried_object_id()
                            : 0;

                        return (bool) apply_filters(
                            'builderius_template_condition_' . $key,
                            false,
                            $postId,
                            $GLOBALS['post'] ?? null
                        );
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            /**
             * Does the current post sit under a parent? (BLDR-396's concrete case.)
             *
             * `post_parent` is 0 for a top-level post and the parent's id otherwise, so
             * this is a existence test rather than a comparison. Guarded against a
             * missing post because the condition is offered on entire_site, where there
             * may be no singular object at all.
             */
            new ExpressionFunction(
                'post_has_parent',
                function ($context, $post_id) {
                    return sprintf('post_has_parent(%s)', $post_id);
                },
                function ($context, $post_id) {
                    try {
                        $post = get_post($post_id);

                        return $post && (int) $post->post_parent > 0;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Taxonomy Functions
            new ExpressionFunction(
                'post_has_any_category',
                function ($context, $post_id, $category_list) {
                    return sprintf('post_has_any_category(%s, %s)', $post_id, $category_list);
                },
                function ($context, $post_id, $category_list) {
                    try {
                        $categories = explode(',', $category_list);
                        foreach ($categories as $category) {
                            if (has_term(trim($category), 'category', $post_id)) {
                                return true;
                            }
                        }
                        return false;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'post_has_any_term',
                function ($context, $post_id, $term_list) {
                    return sprintf('post_has_any_term(%s, %s)', $post_id, $term_list);
                },
                function ($context, $post_id, $term_list) {
                    try {
                        // The taxonomy is not passed in: the term ids come from a
                        // picker that already spans every public taxonomy, so it is
                        // resolved per term here. That keeps one condition working
                        // for ANY registered taxonomy, which is the whole point —
                        // post_has_any_category and post_has_any_tag each hardcode
                        // theirs and so cannot answer for a custom one.
                        foreach (explode(',', (string)$term_list) as $termRef) {
                            $termRef = trim($termRef);
                            if ($termRef === '') {
                                continue;
                            }
                            $term = is_numeric($termRef)
                                ? get_term((int)$termRef)
                                : null;
                            if (!$term || is_wp_error($term)) {
                                continue;
                            }
                            if (has_term((int)$term->term_id, $term->taxonomy, $post_id)) {
                                return true;
                            }
                        }

                        return false;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            /**
             * Does the post carry EVERY one of these terms? (BLDR-367's "has all of".)
             *
             * The any-of sibling above answers "at least one", which cannot express
             * "an Event that is both a Conference AND in Berlin" -- the case the ticket
             * describes, where two taxonomies narrow one object together.
             *
             * Resolves each term's taxonomy from the term itself, exactly as
             * post_has_any_term does, so one operator works for every registered
             * taxonomy rather than needing one per taxonomy.
             *
             * An empty list returns FALSE, not true. The vacuous-truth reading is correct
             * in logic and wrong here: a rule whose terms were all deleted would start
             * matching every post on the site, silently, which is the worst direction for
             * a template condition to fail in.
             */
            new ExpressionFunction(
                'post_has_all_terms',
                function ($context, $post_id, $term_list) {
                    return sprintf('post_has_all_terms(%s, %s)', $post_id, $term_list);
                },
                function ($context, $post_id, $term_list) {
                    try {
                        $refs = array_filter(
                            array_map('trim', explode(',', (string) $term_list)),
                            static fn ($ref) => '' !== $ref
                        );

                        if ([] === $refs) {
                            return false;
                        }

                        foreach ($refs as $termRef) {
                            $term = is_numeric($termRef) ? get_term((int) $termRef) : null;

                            if (!$term || is_wp_error($term)) {
                                // A term that no longer exists cannot be carried, so the
                                // "all" test fails rather than skipping it — skipping
                                // would quietly widen the rule as terms are deleted.
                                return false;
                            }

                            if (!has_term((int) $term->term_id, $term->taxonomy, $post_id)) {
                                return false;
                            }
                        }

                        return true;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            /**
             * The same "all of" test, but a term's CHILDREN count as that term (BLDR-367's
             * "include descendants").
             *
             * Hierarchical taxonomies are the reason: a template targeted at Europe should
             * apply to a post filed under Europe > Germany > Berlin, and with the plain
             * operators it does not. Only hierarchical taxonomies expand — `get_term_children`
             * answers nothing for a flat one, so a tag behaves exactly as before.
             *
             * Same two decisions as the plain operators: an empty list is false, and a term
             * that no longer exists fails rather than being skipped.
             */
            new ExpressionFunction(
                'post_has_all_terms_with_children',
                function ($context, $post_id, $term_list) {
                    return sprintf('post_has_all_terms_with_children(%s, %s)', $post_id, $term_list);
                },
                function ($context, $post_id, $term_list) {
                    return self::everyTermCarried($post_id, $term_list, true);
                }
            ),

            /** "Has any of", with a term's children counting as that term (BLDR-367). */
            new ExpressionFunction(
                'post_has_any_term_with_children',
                function ($context, $post_id, $term_list) {
                    return sprintf('post_has_any_term_with_children(%s, %s)', $post_id, $term_list);
                },
                function ($context, $post_id, $term_list) {
                    return self::anyTermCarried($post_id, $term_list, true);
                }
            ),

            /** "Has term", with its children counting as it (BLDR-367). One term, not a list. */
            new ExpressionFunction(
                'post_has_term_with_children',
                function ($context, $post_id, $term) {
                    return sprintf('post_has_term_with_children(%s, %s)', $post_id, $term);
                },
                function ($context, $post_id, $term) {
                    return self::anyTermCarried($post_id, $term, true);
                }
            ),

            /**
             * Does the post carry NO terms in this taxonomy? (BLDR-367's "has no terms".)
             *
             * The report left "has no terms" ambiguous — none in a named taxonomy, or none
             * at all? Both are useful and they are not the same question, so both exist:
             * this one takes a taxonomy, and `post_has_no_terms` below takes nothing.
             *
             * A taxonomy that is not registered returns FALSE, not true. The literal reading
             * is "it certainly has no terms in a taxonomy that does not exist", and acting on
             * it would mean a rule naming a deleted taxonomy quietly matched every post —
             * the same failure direction the empty term list is guarded against.
             */
            new ExpressionFunction(
                'post_has_no_terms_in',
                function ($context, $post_id, $taxonomy) {
                    return sprintf('post_has_no_terms_in(%s, %s)', $post_id, $taxonomy);
                },
                function ($context, $post_id, $taxonomy) {
                    try {
                        $taxonomy = trim((string) $taxonomy);

                        if ('' === $taxonomy || !taxonomy_exists($taxonomy)) {
                            return false;
                        }

                        $terms = wp_get_object_terms((int) $post_id, $taxonomy, ['fields' => 'ids']);

                        return !is_wp_error($terms) && [] === $terms;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            /**
             * Does the post carry no terms in ANY taxonomy registered for its post type?
             *
             * The other half of the ambiguity above. Builderius's own taxonomies are left out
             * of the count: they describe entities in the builder, not the author's content,
             * and a post carrying one of those is still "untagged" as far as a template rule
             * is concerned.
             *
             * A post type with no taxonomies at all answers TRUE. It genuinely has no terms,
             * and unlike the guards above this cannot widen a rule by accident: the author
             * asked for posts without terms and every post of that type is one.
             */
            new ExpressionFunction(
                'post_has_no_terms',
                function ($context, $post_id) {
                    return sprintf('post_has_no_terms(%s)', $post_id);
                },
                function ($context, $post_id) {
                    try {
                        $postType = get_post_type((int) $post_id);

                        if (!$postType) {
                            return false;
                        }

                        foreach (get_object_taxonomies($postType) as $taxonomy) {
                            if (str_contains($taxonomy, 'builderius')) {
                                continue;
                            }

                            $terms = wp_get_object_terms((int) $post_id, $taxonomy, ['fields' => 'ids']);

                            if (!is_wp_error($terms) && [] !== $terms) {
                                return false;
                            }
                        }

                        return true;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'post_has_any_tag',
                function ($context, $post_id, $tag_list) {
                    return sprintf('post_has_any_tag(%s, %s)', $post_id, $tag_list);
                },
                function ($context, $post_id, $tag_list) {
                    try {
                        $tags = explode(',', $tag_list);
                        foreach ($tags as $tag) {
                            if (has_term(trim($tag), 'post_tag', $post_id)) {
                                return true;
                            }
                        }
                        return false;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Archive Functions
            new ExpressionFunction(
                'date_archive_type_is',
                function ($context, $type) {
                    return sprintf('date_archive_type_is(%s)', $type);
                },
                function ($context, $type) {
                    try {
                        global $wp_query;
                        switch ($type) {
                            case 'year': return $wp_query->is_year();
                            case 'month': return $wp_query->is_month();
                            case 'day': return $wp_query->is_day();
                            default: return false;
                        }
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // ACF Functions
            new ExpressionFunction(
                'acf_field_exists',
                function ($context, $field_name, $post_id) {
                    return sprintf('acf_field_exists(%s, %s)', $field_name, $post_id);
                },
                function ($context, $field_name, $post_id) {
                    try {
                        if (!function_exists('get_field')) return false;
                        $field = get_field($field_name, $post_id);
                        return !empty($field);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'acf_field_empty',
                function ($context, $field_name, $post_id) {
                    return sprintf('acf_field_empty(%s, %s)', $field_name, $post_id);
                },
                function ($context, $field_name, $post_id) {
                    try {
                        if (!function_exists('get_field')) return true;
                        $field = get_field($field_name, $post_id);
                        return empty($field);
                    } catch (\Exception $e) {
                        return true;
                    }
                }
            ),

            new ExpressionFunction(
                'acf_field_equals',
                function ($context, $argument, $post_id) {
                    return sprintf('acf_field_equals(%s, %s)', $argument, $post_id);
                },
                function ($context, $argument, $post_id) {
                    try {
                        if (!function_exists('get_field')) return false;
                        [$field_name, $value] = explode(':', $argument, 2);
                        $field = get_field(trim($field_name), $post_id);
                        return $field === trim($value);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'acf_field_contains',
                function ($context, $argument, $post_id) {
                    return sprintf('acf_field_contains(%s, %s)', $argument, $post_id);
                },
                function ($context, $argument, $post_id) {
                    try {
                        if (!function_exists('get_field')) return false;
                        [$field_name, $value] = explode(':', $argument, 2);
                        $field = get_field(trim($field_name), $post_id);
                        return str_contains((string)$field, trim($value));
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'acf_field_count_compare',
                function ($context, $argument, $post_id, $operator) {
                    return sprintf('acf_field_count_compare(%s, %s, %s)', $argument, $post_id, $operator);
                },
                function ($context, $argument, $post_id, $operator) {
                    try {
                        if (!function_exists('get_field')) return false;
                        [$field_name, $count] = explode(':', $argument, 2);
                        $field = get_field(trim($field_name), $post_id);
                        $field_count = is_array($field) ? count($field) : (is_string($field) ? strlen($field) : 0);
                        $compare_count = (int)trim($count);

                        switch ($operator) {
                            case '>': return $field_count > $compare_count;
                            case '<': return $field_count < $compare_count;
                            case '>=': return $field_count >= $compare_count;
                            case '<=': return $field_count <= $compare_count;
                            case '==': return $field_count == $compare_count;
                            default: return false;
                        }
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // WooCommerce Functions
            new ExpressionFunction(
                'product_price_between',
                function ($context, $product_id, $range) {
                    return sprintf('product_price_between(%s, %s)', $product_id, $range);
                },
                function ($context, $product_id, $range) {
                    try {
                        if (!function_exists('wc_get_product')) return false;
                        [$min, $max] = explode(':', $range, 2);
                        $product = wc_get_product($product_id);
                        if (!$product) return false;

                        $price = (float)$product->get_price();
                        return $price >= (float)trim($min) && $price <= (float)trim($max);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // WordPress Core Helper Functions
            new ExpressionFunction(
                'wp_timezone_string',
                function ($context) {
                    return 'wp_timezone_string()';
                },
                function ($context) {
                    try {
                        // First try to get the timezone string
                        $timezone = get_option('timezone_string');
                        
                        // If timezone string is empty, WordPress is using UTC offset
                        if (empty($timezone)) {
                            // Get the UTC offset
                            $offset = get_option('gmt_offset', 0);
                            
                            // If offset is 0, return UTC
                            if ($offset == 0) {
                                return 'UTC';
                            }
                            
                            // Try to determine timezone from offset
                            // This is not perfect as multiple timezones can have the same offset
                            // but it's better than returning "+00:00"
                            $offset_seconds = $offset * 3600;
                            $timezone_identifiers = timezone_identifiers_list();
                            
                            foreach ($timezone_identifiers as $tz) {
                                try {
                                    $tz_obj = new \DateTimeZone($tz);
                                    $dt = new \DateTime('now', $tz_obj);
                                    if ($dt->getOffset() == $offset_seconds) {
                                        // Prefer UTC for zero offset
                                        if ($offset == 0 && strpos($tz, 'UTC') !== false) {
                                            return $tz;
                                        }
                                        // Prefer major timezones
                                        if (strpos($tz, '/') !== false && !strpos($tz, 'Etc/')) {
                                            return $tz;
                                        }
                                    }
                                } catch (\Exception $e) {
                                    continue;
                                }
                            }
                            
                            // If we couldn't find a matching timezone, use wp_timezone_string()
                            if (function_exists('wp_timezone_string')) {
                                return wp_timezone_string();
                            }
                            
                            // Last resort - return UTC offset format
                            return sprintf('UTC%+d', $offset);
                        }
                        
                        return $timezone;
                    } catch (\Exception $e) {
                        return 'UTC';
                    }
                }
            ),

            new ExpressionFunction(
                'wp_get_referer',
                function ($context) {
                    return 'wp_get_referer()';
                },
                function ($context) {
                    try {
                        return wp_get_referer() ?: '';
                    } catch (\Exception $e) {
                        return '';
                    }
                }
            ),

            new ExpressionFunction(
                'user_timezone_string',
                function ($context) {
                    return 'user_timezone_string()';
                },
                function ($context) {
                    try {
                        // Check if timezone was sent in request headers
                        if (!empty($_SERVER['HTTP_X_USER_TIMEZONE'])) {
                            $timezone = $_SERVER['HTTP_X_USER_TIMEZONE'];
                            // Validate timezone
                            if (in_array($timezone, timezone_identifiers_list())) {
                                return $timezone;
                            }
                        }
                        
                        // Check if timezone was sent as a cookie
                        if (!empty($_COOKIE['user_timezone'])) {
                            $timezone = $_COOKIE['user_timezone'];
                            // Validate timezone
                            if (in_array($timezone, timezone_identifiers_list())) {
                                return $timezone;
                            }
                        }
                        
                        // Check if timezone offset was sent (in minutes from UTC)
                        if (!empty($_COOKIE['user_timezone_offset'])) {
                            $offset_minutes = intval($_COOKIE['user_timezone_offset']);
                            // Convert minutes to hours
                            $offset_hours = -($offset_minutes / 60); // Negative because JS sends opposite sign
                            
                            // Try to find a matching timezone for this offset
                            $offset_seconds = $offset_hours * 3600;
                            $timezone_identifiers = timezone_identifiers_list();
                            
                            foreach ($timezone_identifiers as $tz) {
                                try {
                                    $tz_obj = new \DateTimeZone($tz);
                                    $dt = new \DateTime('now', $tz_obj);
                                    if ($dt->getOffset() == $offset_seconds) {
                                        // Prefer major timezones
                                        if (strpos($tz, '/') !== false && !strpos($tz, 'Etc/')) {
                                            return $tz;
                                        }
                                    }
                                } catch (\Exception $e) {
                                    continue;
                                }
                            }
                            
                            // If no exact match found, return UTC offset format
                            $hours = floor(abs($offset_hours));
                            $minutes = abs($offset_hours * 60) % 60;
                            return sprintf('UTC%+d:%02d', $offset_hours < 0 ? -$hours : $hours, $minutes);
                        }
                        
                        // No user timezone information available
                        return '';
                    } catch (\Exception $e) {
                        return '';
                    }
                }
            ),
            
            /*
             * The request's own headers, as FUNCTIONS rather than superglobals.
             *
             * `$_SERVER["HTTP_USER_AGENT"]` is PHP syntax and a SyntaxError to the
             * expression language - "Unexpected character \"$\"". The `user_agent` and
             * `request_method` conditions were written that way, so every one of their
             * operators threw while compiling and the rule evaluated FALSE: both conditions
             * were offered in the UI and could never match anything, with nothing logged
             * (BLDR-422). These two accessors are what `get_visitor_ip` already does for the
             * address, and the conditions now go through them.
             */
            new ExpressionFunction(
                'get_user_agent',
                function () {
                    return 'get_user_agent()';
                },
                function ($context) {
                    return (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
                }
            ),

            new ExpressionFunction(
                'get_request_method',
                function () {
                    return 'get_request_method()';
                },
                function ($context) {
                    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
                }
            ),

            // IP Address Functions
            new ExpressionFunction(
                'get_visitor_ip',
                function () {
                    return 'get_visitor_ip()';
                },
                function ($context) {
                    try {
                        // Check for IP from share internet
                        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
                            $ip = $_SERVER['HTTP_CLIENT_IP'];
                        }
                        // Check for IP from proxy
                        elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                            // Can contain multiple IPs, get the first one
                            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                            $ip = trim($ips[0]);
                        }
                        // Check for IP from remote address
                        else {
                            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
                        }
                        
                        // Validate IP address
                        if (filter_var($ip, FILTER_VALIDATE_IP)) {
                            return $ip;
                        }
                        
                        return '';
                    } catch (\Exception $e) {
                        return '';
                    }
                }
            ),
            
            new ExpressionFunction(
                'ip_in_range',
                function ($context, $ip, $range) {
                    return sprintf('ip_in_range(%s, %s)', $ip, $range);
                },
                function ($context, $ip, $range) {
                    try {
                        // Detect IP version
                        $isIPv6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
                        
                        // Handle CIDR notation (e.g., 192.168.1.0/24 or 2001:db8::/32)
                        if (strpos($range, '/') !== false) {
                            list($subnet, $bits) = explode('/', $range);
                            $subnet = trim($subnet);
                            $bits = (int)trim($bits);
                            
                            if ($isIPv6) {
                                // IPv6 CIDR check
                                $subnet_bin = inet_pton($subnet);
                                $ip_bin = inet_pton($ip);
                                
                                if ($subnet_bin === false || $ip_bin === false) {
                                    return false;
                                }
                                
                                $mask = str_repeat('f', $bits >> 2);
                                switch ($bits & 3) {
                                    case 1: $mask .= '8'; break;
                                    case 2: $mask .= 'c'; break;
                                    case 3: $mask .= 'e'; break;
                                }
                                $mask = str_pad($mask, 32, '0');
                                $mask = pack('H*', $mask);
                                
                                return ($ip_bin & $mask) === ($subnet_bin & $mask);
                            } else {
                                // IPv4 CIDR check
                                $ip_long = ip2long($ip);
                                $subnet_long = ip2long($subnet);
                                
                                if ($ip_long === false || $subnet_long === false) {
                                    return false;
                                }
                                
                                $mask = -1 << (32 - $bits);
                                $subnet_long &= $mask;
                                return ($ip_long & $mask) == $subnet_long;
                            }
                        }
                        
                        // Handle range notation (e.g., 192.168.1.1-192.168.1.255 or 2001:db8::1-2001:db8::ffff)
                        if (strpos($range, '-') !== false) {
                            list($start, $end) = explode('-', $range);
                            $start = trim($start);
                            $end = trim($end);
                            
                            if ($isIPv6) {
                                // IPv6 range check
                                $start_bin = inet_pton($start);
                                $end_bin = inet_pton($end);
                                $ip_bin = inet_pton($ip);
                                
                                if ($start_bin === false || $end_bin === false || $ip_bin === false) {
                                    return false;
                                }
                                
                                return $ip_bin >= $start_bin && $ip_bin <= $end_bin;
                            } else {
                                // IPv4 range check
                                $ip_long = ip2long($ip);
                                $start_long = ip2long($start);
                                $end_long = ip2long($end);
                                
                                if ($ip_long === false || $start_long === false || $end_long === false) {
                                    return false;
                                }
                                
                                return $ip_long >= $start_long && $ip_long <= $end_long;
                            }
                        }
                        
                        // Single IP comparison
                        return $ip === $range;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),
            
            new ExpressionFunction(
                'ip_to_long',
                function ($context, $ip) {
                    return sprintf('ip_to_long(%s)', $ip);
                },
                function ($context, $ip) {
                    $long = ip2long($ip);
                    return $long !== false ? $long : 0;
                }
            )
        ];
    }

    /**
     * The term references in a stored rule's value, as ints, with blanks dropped.
     *
     * The builder writes a comma-separated list; a single-term operator writes one id.
     * Both arrive here as a string.
     *
     * @return list<int>|null null when the list is empty — the callers below turn that into
     *                        false rather than into "nothing to check, so true"
     */
    private static function termReferences($term_list): ?array
    {
        $refs = array_filter(
            array_map('trim', explode(',', (string) $term_list)),
            static fn ($ref) => '' !== $ref
        );

        if ([] === $refs) {
            return null;
        }

        return array_values(array_map('intval', $refs));
    }

    /**
     * A term and, for a hierarchical taxonomy, everything beneath it.
     *
     * `get_term_children` answers an empty array for a flat taxonomy, so the hierarchical
     * check is not strictly needed — it is here so that a tag never pays for a lookup that
     * cannot return anything.
     *
     * @return list<int>
     */
    private static function termWithDescendants(int $termId, string $taxonomy): array
    {
        $ids = [$termId];

        if (!is_taxonomy_hierarchical($taxonomy)) {
            return $ids;
        }

        $children = get_term_children($termId, $taxonomy);

        if (is_wp_error($children) || !is_array($children)) {
            return $ids;
        }

        foreach ($children as $child) {
            $ids[] = (int) $child;
        }

        return $ids;
    }

    /** Does the post carry this term — or, with $withChildren, anything beneath it? */
    private static function carriesTerm(int $postId, int $termId, bool $withChildren): bool
    {
        $term = get_term($termId);

        if (!$term || is_wp_error($term)) {
            // A term that no longer exists cannot be carried. Reported as "not carried", so
            // an "all of" fails and an "any of" moves on — never silently skipped, which
            // would widen the rule as terms are deleted.
            return false;
        }

        $taxonomy = (string) $term->taxonomy;
        $ids = $withChildren
            ? self::termWithDescendants((int) $term->term_id, $taxonomy)
            : [(int) $term->term_id];

        return has_term($ids, $taxonomy, $postId);
    }

    /** Every listed term carried; an empty list is false. */
    private static function everyTermCarried($post_id, $term_list, bool $withChildren): bool
    {
        try {
            $refs = self::termReferences($term_list);

            if (null === $refs) {
                return false;
            }

            foreach ($refs as $termId) {
                if (!self::carriesTerm((int) $post_id, $termId, $withChildren)) {
                    return false;
                }
            }

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /** At least one listed term carried; an empty list is false. */
    private static function anyTermCarried($post_id, $term_list, bool $withChildren): bool
    {
        try {
            $refs = self::termReferences($term_list);

            if (null === $refs) {
                return false;
            }

            foreach ($refs as $termId) {
                if (self::carriesTerm((int) $post_id, $termId, $withChildren)) {
                    return true;
                }
            }

            return false;
        } catch (\Exception $e) {
            return false;
        }
    }
}
