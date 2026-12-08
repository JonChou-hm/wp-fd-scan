<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class StandardFunctionsProvider implements ExpressionFunctionProviderInterface
{
    private static function fromPhp (
        string $phpFunctionName,
        ?string $expressionFunctionName = null,
        mixed $returnOnError = null): ExpressionFunction
    {
        if (null === $returnOnError) {
            return ExpressionFunction::fromPhp($phpFunctionName, $expressionFunctionName);
        } else {
            try {
                return ExpressionFunction::fromPhp($phpFunctionName, $expressionFunctionName);
            } catch (\Exception) {
                return $returnOnError;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            self::fromPhp('ceil', null, 0),
            self::fromPhp('floor', null, 0),
            self::fromPhp('mb_strtolower', 'lower', ''),
            self::fromPhp('mb_strtoupper', 'upper', ''),
            self::fromPhp('sprintf', null, ''),
            self::fromPhp('round', null, 0),
            self::fromPhp('max', null, 0),
            self::fromPhp('min', null, 0),
            self::fromPhp('date', null, 0),
            self::fromPhp('strtotime', null, 0),
            self::fromPhp('number_format', null, 0),
            self::fromPhp('is_null', null, 0),
            self::fromPhp('is_float', null, 0),
            self::fromPhp('is_int', null, 0),
            self::fromPhp('floatval', null, 0),
            self::fromPhp('intval', null, 0),
            new ExpressionFunction(
                'pluck',
                function ($context, $array, $column, $indexKey = null) {
                    return sprintf('pluck(%s, %s, %s)', $array, $column, $indexKey);
                },
                /*
                 * `array_column` with a cast rather than bound straight to it:
                 * it refuses an object outright, and an object is what a
                 * decoded answer can be and what `foreach` returns for a keyed
                 * set. The cast makes the keyed set a list of its values, which
                 * is what plucking a column from it means. Elements that are
                 * objects array_column reads by itself.
                 */
                function ($context, $array, $column, $indexKey = null) {
                    if (null === $array || is_scalar($array)) {
                        return [];
                    }

                    return array_column(array_values((array) $array), $column, $indexKey);
                }
            ),
            new ExpressionFunction(
                'is_email',
                function ($context, $email) {
                    return sprintf('is_email(%s)', $email);
                },
                function ($context, $email) {
                    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
                }
            ),
            new ExpressionFunction(
                'isEmail',
                function ($context, $email) {
                    return sprintf('isEmail(%s)', $email);
                },
                function ($context, $email) {
                    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
                }
            ),
            new ExpressionFunction(
                'is_url',
                function ($context, $url) {
                    return sprintf('is_url(%s)', $url);
                },
                function ($context, $url) {
                    return (bool)filter_var($url, FILTER_VALIDATE_URL);
                }
            ),
            self::fromPhp('is_numeric', null, 0),
            new ExpressionFunction(
                'is_json',
                function ($context, $var) {
                    return sprintf('is_json(%s)', $var);
                },
                function ($context, $var) {
                    /*
                     * Only a string can be JSON here. Everything else arrives
                     * already decoded - a data variable's answer is an array or
                     * an object by the time an expression sees it - so asking
                     * whether one of those "is JSON" is asking the wrong
                     * question, and answering true would let a caller hand it
                     * to a decoder that cannot read it.
                     */
                    if (!is_string($var)) {
                        return false;
                    }

                    json_decode($var);

                    return JSON_ERROR_NONE === json_last_error();
                }
            ),
            new ExpressionFunction(
                'is_empty',
                function ($context, $var) {
                    return sprintf('is_empty(%s)', $var);
                },
                function ($context, $var) {
                    // Handle ArrayObject instances (used to make arrays truthy like in JavaScript)
                    if ($var instanceof \ArrayObject) {
                        return $var->count() === 0;
                    }
                    return empty($var);
                }
            ),
            new ExpressionFunction(
                'sanitize_graphql_alias',
                function ($context, $var) {
                    return sprintf('sanitize_graphql_alias(%s)', $var);
                },
                function ($context, $var) {
                    return strtolower(preg_replace('/\W+/', '_', $var, -1));
                }
            ),
            new ExpressionFunction(
                'match',
                function ($context, $regex, $string) {
                    return sprintf('match(%s, %s)', $regex, $string);
                },
                function ($context, $regex, $string) {
                    $possibleModifiers = ['m', 'i', 'A', 'u', 's'];
                    try {
                        $modifiers = substr(strrchr($regex, '/'), 1);
                        if (empty($modifiers)) {
                            preg_match($regex, $string, $matches);
                            if (!empty($matches)) {
                                return true;
                            } else {
                                return false;
                            }
                        } else {
                            $global = false;
                            $modifiersArr = str_split($modifiers);
                            $filteredModifiers = [];
                            foreach ($modifiersArr as $modifier) {
                                if ('g' === $modifier) {
                                    $global = true;
                                } elseif('y' === $modifier) {
                                    $filteredModifiers[] = 'A';
                                } elseif (in_array($modifier, $possibleModifiers)) {
                                    $filteredModifiers[] = $modifier;
                                }
                            }
                            $filteredModifiers = implode('', $filteredModifiers);
                            $regex = str_replace('/' . $modifiers, '/' . $filteredModifiers, $regex);
                            if (!$global) {
                                preg_match($regex, $string, $matches);
                                if (!empty($matches)) {
                                    return true;
                                } else {
                                    return false;
                                }
                            } else {
                                preg_match_all($regex, $string, $matches);
                                if (!empty($matches)) {
                                    foreach ($matches as $match) {
                                        if (!empty($match)) {
                                            return true;
                                        }
                                    }

                                }
                                return false;
                            }
                        }
                    } catch (\Exception) {
                        return false;
                    }
                }
            ),
        ];
    }
}