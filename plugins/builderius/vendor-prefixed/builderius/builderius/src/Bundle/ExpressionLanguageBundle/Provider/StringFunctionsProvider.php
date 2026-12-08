<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class StringFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            new ExpressionFunction(
                'limit_characters',
                function ($context, $string, $length, $suffix = null, $offset = 0) {
                    return sprintf('limit_characters(%s, %s, %s, %s)', $string, $length, $suffix, $offset);
                },
                function ($context, $string, $length, $suffix = null, $offset = 0) {
                    try {
                        $string = (string) $string;
                        $length = (int) $length ?: 0;
                        $offset = (int) $offset ?: 0;
                        $suffix = (string) $suffix;

                        // Handle invalid offset
                        if ($offset >= mb_strlen($string)) {
                            return '';
                        }

                        // Extract the slice from offset with the specified length
                        $sliced = mb_substr($string, $offset, $length);

                        // Check if content was shortened (either by offset or by length limit)
                        $wasShortened = $offset > 0 || ($offset + $length) < mb_strlen($string);

                        // Add suffix if content was shortened and suffix is provided
                        if ($wasShortened && $suffix !== '') {
                            return $sliced . $suffix;
                        }

                        return $sliced;

                    } catch (\Throwable) {
                        return $string;
                    }
                }
            ),
            new ExpressionFunction(
                'limit_words',
                function ($context, $string, $length, $suffix = null, $offset = 0) {
                    return sprintf('limit_words(%s, %s, %s, %s)', $string, $length, $suffix, $offset);
                },
                function ($context, $string, $length, $suffix = null, $offset = 0) {
                    try {
                        $string = (string) $string;
                        $length = (int) $length ?: 0;
                        $offset = (int) $offset ?: 0;
                        $suffix = (string) $suffix;

                        // Split string into words
                        $words = preg_split('/\s+/', trim($string), -1, PREG_SPLIT_NO_EMPTY);

                        // Handle invalid offset
                        if ($offset >= count($words)) {
                            return '';
                        }

                        // Extract the slice from offset with the specified length
                        $slicedWords = array_slice($words, $offset, $length);
                        $sliced = implode(' ', $slicedWords);

                        // Check if content was shortened (either by offset or by length limit)
                        $wasShortened = $offset > 0 || ($offset + $length) < count($words);

                        // Add suffix if content was shortened and suffix is provided
                        if ($wasShortened && $suffix !== '') {
                            return $sliced . $suffix;
                        }

                        return $sliced;

                    } catch (\Throwable) {
                        return $string;
                    }
                }
            ),
            new ExpressionFunction(
                'str_contains',
                function ($context, $haystack, $needle) {
                    return sprintf('str_contains(%s, %s)', $haystack, $needle);
                },
                function ($context, $haystack, $needle) {
                    try {
                        return str_contains((string)$haystack, (string)$needle);
                    } catch (\Throwable) {
                        return false;
                    }
                }
            ),
            new ExpressionFunction(
                'str_starts_with',
                function ($context, $haystack, $needle) {
                    return sprintf('str_starts_with(%s, %s)', $haystack, $needle);
                },
                function ($context, $haystack, $needle) {
                    try {
                        return str_starts_with((string)$haystack, (string)$needle);
                    } catch (\Throwable) {
                        return false;
                    }
                }
            ),
            new ExpressionFunction(
                'str_ends_with',
                function ($context, $haystack, $needle) {
                    return sprintf('str_ends_with(%s, %s)', $haystack, $needle);
                },
                function ($context, $haystack, $needle) {
                    try {
                        return str_ends_with((string)$haystack, (string)$needle);
                    } catch (\Throwable) {
                        return false;
                    }
                }
            )
        ];
    }
}