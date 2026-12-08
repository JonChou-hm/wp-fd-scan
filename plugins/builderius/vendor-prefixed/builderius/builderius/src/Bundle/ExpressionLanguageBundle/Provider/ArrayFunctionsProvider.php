<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Bundle\ExpressionLanguageBundle\SafeCallable;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;
use Builderius\Symfony\Component\PropertyAccess\PropertyAccess;

class ArrayFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            new ExpressionFunction(
                'includes',
                function ($context, $el, $arr) {
                    return sprintf('includes(%s, %s)', $el, $arr);
                },
                function ($context, $el, $arr) {
                    try {
                        if (is_array($arr) || is_object($arr)) {
                            return in_array($el, (array)$arr);
                        } else {
                            return str_contains($arr, $el);
                        }
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),
            new ExpressionFunction(
                'sum',
                function ($context, $arr) {
                    return sprintf('sum(%s)', $arr);
                },
                function ($context, $arr) {
                    try {
                        if (is_array($arr) || is_object($arr)) {
                            return array_sum((array)$arr);
                        } else {
                            return strlen((string)$arr);
                        }
                    } catch (\Exception $e) {
                        return 0;
                    }
                }
            ),
            /*
             * The first N of a list (BLDR-286).
             *
             * The counterpart of `limit_words` for arrays, and deliberately the same
             * shape: cast the count, slice, and hand back a NEW array. A built-in
             * variable like `wp.recent_posts` is one query shared by every tag on the
             * page, so the count cannot live in the query -- two modules asking for
             * different numbers would fight over one node. It lives here instead, which
             * is also why the author's count arrives as a tag argument.
             *
             * `$count < 1` answers an empty list rather than PHP's negative-length
             * slice, so this and its JS twin cannot disagree about what the page says.
             */
            new ExpressionFunction(
                'limit',
                function ($context, $arr, $count, $offset = 0) {
                    return sprintf('limit(%s, %s, %s)', $arr, $count, $offset);
                },
                function ($context, $arr, $count, $offset = 0) {
                    if (!is_array($arr)) {
                        return $arr;
                    }

                    $count = (int) $count ?: 0;
                    $offset = (int) $offset ?: 0;

                    if ($count < 1) {
                        return [];
                    }

                    return array_slice($arr, $offset, $count);
                }
            ),
            new ExpressionFunction(
                'count',
                function ($context, $arr) {
                    return sprintf('count(%s)', $arr);
                },
                function ($context, $arr) {
                    try {
                        if (is_array($arr) || is_object($arr)) {
                            return count((array)$arr);
                        } else {
                            return strlen((string)$arr);
                        }
                    } catch (\Exception $e) {
                        return 0;
                    }
                }
            ),
            new ExpressionFunction(
                'findIndex',
                function () {
                    return sprintf(
                        'findIndex(%s)',
                        implode(', ', func_get_args())
                    );
                },
                function ($context, $array, SafeCallable $callback) {
                    foreach ($array as $key => $value) {
                        $result = $callback->call($value, $key);
                        if (true === $result) {
                            return $key;
                        }
                    }

                    return -1;
                }
            ),
            new ExpressionFunction(
                'split',
                function ($context, $val, $char) {
                    return sprintf('split(%s, %s)', $val, $char);
                },
                function ($context, $val, $char) {
                    try {
                        // Convert value to string if it's numeric
                        $val = is_numeric($val) ? strval($val) : $val;
                        return explode($char, $val);
                    } catch (\Exception $e) {
                        return [];
                    }
                }
            ),
            new ExpressionFunction(
                'joinKeys',
                function ($context, $variables, $joinOperator) {
                    return sprintf('join(%s, %s)', $variables, $joinOperator);
                },
                function ($context, $variables, $joinOperator) {
                    if (!$joinOperator) {
                        throw new \Exception('missing joinOperator');
                    }
                    if (is_array($variables) && !empty($variables)) {
                        return implode($joinOperator, array_keys($variables));
                    } else {
                        return null;
                    }
                }
            ),
            new ExpressionFunction(
                'joinValues',
                function ($context, $variables, $joinOperator) {
                    return sprintf('joinValues(%s, %s)', $variables, $joinOperator);
                },
                function ($context, $variables, $joinOperator) {
                    if (!$joinOperator) {
                        throw new \Exception('missing joinOperator');
                    }
                    if (is_array($variables) && !empty($variables)) {
                        return implode($joinOperator, $variables);
                    } else {
                        return null;
                    }
                }
            ),
            new ExpressionFunction(
                'merge',
                function ($context, ...$arrays) {
                    return sprintf('merge(%s, %s)', ...$arrays);
                },
                function ($context, ...$arrays) {
                    $final = [];
                    foreach ($arrays as $k => $value) {
                        if ($k === 0) {
                            $final = $value;
                        } else {
                            if (!is_array($value) && !$value instanceof \stdClass) {
                                // A null or scalar row has nothing to contribute over the
                                // defaults — repeatable settings do carry null rows. The
                                // result was already right; iterating null just warned.
                                continue;
                            }
                            foreach ($value as $i => $v) {
                                if (is_array($final)) {
                                    $final[$i] = $v;
                                } elseif($final instanceof \stdClass) {
                                    $final->$i = $v;
                                }
                            }
                        }
                    }
                    return $final;
                }
            ),
            new ExpressionFunction(
                'foreach',
                function () {
                    return sprintf(
                        'foreach(%s)',
                        implode(', ', func_get_args())
                    );
                },
                function ($context, $array, SafeCallable $callback, $keepKeys = true) {
                    $newArray = [];
                    // A query that matched nothing answers null, and nothing is
                    // worth a warning in the middle of a render - the result is
                    // the same empty list either way.
                    foreach ($array ?? [] as $key => $value) {
                        if (true === $keepKeys) {
                            $newArray[$key] = $callback->call($value, $key);
                        } else {
                            $newArray[] = $callback->call($value, $key);
                        }
                    }

                    return $newArray;
                }
            ),
            new ExpressionFunction(
                'filter',
                function () {
                    return sprintf(
                        'filter(%s)',
                        implode(', ', func_get_args())
                    );
                },
                function ($context, $array, SafeCallable $callback) {
                    $newArray = [];
                    // An object, not only an array: a decoded answer is one,
                    // and `foreach` now hands back a keyed set as one too.
                    // Typed `array` here meant a TypeError instead of a filter.
                    foreach ((array) ($array ?? []) as $key => $value) {
                        $result = $callback->call($value, $key);
                        if (true === $result) {
                            $newArray[] = $value;
                        }
                    }

                    return $newArray;
                }
            ),
            /*
             * sort / rsort / usort.
             *
             * Named after PHP's, and deliberately NOT PHP's: those sort in
             * place and answer `true`, which is useless in an expression,
             * where the value of the call IS the result. These take an array
             * and give back a sorted one, leaving the original alone - a data
             * variable that a template sorted for display must not come out
             * reordered for everything else that reads it.
             *
             * Keys are dropped, as PHP's are: these answer a list, and the
             * caller asked for an order.
             */
            new ExpressionFunction(
                'sort',
                function ($context, $array) {
                    return sprintf('sort(%s)', $array);
                },
                function ($context, $array) {
                    $array = self::toList($array);
                    sort($array);

                    return $array;
                }
            ),
            new ExpressionFunction(
                'rsort',
                function ($context, $array) {
                    return sprintf('rsort(%s)', $array);
                },
                function ($context, $array) {
                    $array = self::toList($array);
                    rsort($array);

                    return $array;
                }
            ),
            new ExpressionFunction(
                'usort',
                function () {
                    return sprintf(
                        'usort(%s)',
                        implode(', ', func_get_args())
                    );
                },
                function ($context, $array, SafeCallable $callback) {
                    $array = self::toList($array);

                    /*
                     * The comparison is reduced to -1/0/1 rather than handed
                     * to PHP as it comes. An author writes the natural thing -
                     * `b.sites.count - a.sites.count` - and that is a float
                     * whenever either side is; PHP casts a float return to
                     * int, so every difference smaller than 1 collapses to
                     * "equal" and the order silently goes wrong for exactly
                     * the values that are hardest to notice.
                     */
                    usort($array, static function ($a, $b) use ($callback) {
                        $result = $callback->call($a, $b);

                        if (is_bool($result)) {
                            return $result ? 1 : -1;
                        }

                        return $result <=> 0;
                    });

                    return $array;
                }
            ),
            new ExpressionFunction(
                'push',
                function ($context, $array, $element) {
                    return sprintf('push(%s, %s)', $array, $element);
                },
                function ($context, $array, $element) {
                    if (is_array($element)) {
                        if (array_keys($element) !== range(0, count($element) - 1)) {
                            $element = (object)$element;
                        }
                    }
                    $array[] = $element;

                    return $array;
                }
            ),
            new ExpressionFunction(
                'unshift',
                function ($context, $array, $element) {
                    return sprintf('unshift(%s, %s)', $array, $element);
                },
                function ($context, $array, $element) {
                    if (is_array($element)) {
                        if (array_keys($element) !== range(0, count($element) - 1)) {
                            $element = (object)$element;
                        }
                    }
                    array_unshift($array, $element);

                    return $array;
                }
            ),
            new ExpressionFunction(
                'set',
                function ($context, $array, $offset, $value) {
                    return sprintf('set(%s, %s, %s)', $array, $offset, $value);
                },
                function ($context, $array, $offset, $value) {
                    if (is_array($value)) {
                        if (array_keys($value) !== range(0, count($value) - 1)) {
                            $value = (object)$value;
                        }
                    }
                    $propertyAccessor = PropertyAccess::createPropertyAccessor();
                    $propertyAccessor->setValue($array, $offset, $value);

                    return $array;
                }
            ),
            new ExpressionFunction(
                'unset',
                function ($context, $array, $offset) {
                    return sprintf('unset(%s, %s)', $array, $offset);
                },
                function ($context, $array, $offset) {
                    $path = explode('.', str_replace('..', '.', str_replace('[', '.', str_replace(']', '', $offset))));
                    $temp = & $array;

                    foreach($path as $key) {
                        if (is_object($temp)) {
                            if (property_exists($temp, $key)) {
                                if (!($key == end($path))) $temp = &$temp->$key;
                            } else {
                                return false;
                            }
                        } else {
                            if (isset($temp[$key])) {
                                if (!($key == end($path))) $temp = &$temp[$key];
                            } else {
                                return false;
                            }
                        }
                    }
                    if (is_array($temp)) {
                        unset($temp[end($path)]);
                    } else {
                        unset($temp->{end($path)});
                    }

                    return $array;
                }
            ),
            new ExpressionFunction(
                'serialize',
                function ($context, $array) {
                    return sprintf('serialize(%s)', $array);
                },
                function ($context, $array) {
                    if (is_array($array) || is_object($array)) {
                        return json_encode($array, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
                    }

                    return $array;
                }
            ),
            new ExpressionFunction(
                'unserialize',
                function ($context, $string) {
                    return sprintf('unserialize(%s)', $string);
                },
                function ($context, $string) {
                    $array = json_decode($string);
                    if ($array === null && json_last_error() !== JSON_ERROR_NONE) {
                        return [];
                    }

                    return $array;
                }
            ),
            new ExpressionFunction(
                'isset',
                function ($context, $array, $key) {
                    return sprintf('isset(%s, %s)', $array, $key);
                },
                function ($context, $array, $key) {
                    try {
                        $array = (array)$array;

                        return array_key_exists($key, $array);
                    } catch (\Exception $e) {
                        return false;
                    }

                }
            ),
            new ExpressionFunction(
                'addElement',
                function ($context, $array, $key, $value) {
                    return sprintf('addElement(%s, %s, %s)', $array, $key, $value);
                },
                function ($context, $array, $key, $value) {
                    $array[$key] = $value;

                    return $array;
                }
            ),
            new ExpressionFunction(
                'group_by',
                function ($context, $array, $key) {
                    return sprintf('group_by(%s, %s)', $array, $key);
                },
                function ($context, $array, $key) {
                    $result = [];

                    foreach($array as $val) {
                        if(array_key_exists($key, $val)){
                            $result[$val[$key]][] = $val;
                        }else{
                            $result[""][] = $val;
                        }
                    }

                    return $result;
                }
            ),
            new ExpressionFunction(
                'array_intersect',
                function ($context, $arr1, $arr2) {
                    return sprintf('array_intersect(%s, %s)', $arr1, $arr2);
                },
                function ($context, $arr1, $arr2) {
                    try {
                        // Convert both to arrays if they aren't already
                        $array1 = is_array($arr1) ? $arr1 : [];
                        $array2 = is_array($arr2) ? $arr2 : [];
                        
                        // Convert all values to strings for consistent comparison
                        $stringArray1 = array_map('strval', $array1);
                        $stringArray2 = array_map('strval', $array2);
                        
                        // Find intersection
                        return array_values(array_intersect($stringArray1, $stringArray2));
                    } catch (\Exception $e) {
                        return [];
                    }
                }
            )
        ];
    }

    /**
     * Whatever a data variable handed us, as a plain list.
     *
     * A GraphQL answer arrives decoded, so a list is already an array while an
     * object is stdClass and a query that matched nothing is null. None of
     * those is worth stopping the page for: null sorts to an empty list, an
     * object sorts its values, and a scalar is a list of one - which is what
     * sorting one thing means. Keys are dropped either way, as PHP's own sort
     * drops them.
     */
    private static function toList($array): array
    {
        if (null === $array) {
            return [];
        }

        if (is_object($array)) {
            $array = (array) $array;
        }

        return array_values((array) $array);
    }
}