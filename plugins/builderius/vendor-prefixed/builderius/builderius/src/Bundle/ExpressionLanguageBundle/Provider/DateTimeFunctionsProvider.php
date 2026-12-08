<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class DateTimeFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            // Date Function
            new ExpressionFunction(
                'date',
                function ($context, $format, $timestamp = null) {
                    return $timestamp ? sprintf('date(%s, %s)', $format, $timestamp) : sprintf('date(%s)', $format);
                },
                function ($context, $format, $timestamp = null) {
                    try {
                        return $timestamp ? date($format, $timestamp) : date($format);
                    } catch (\Exception $e) {
                        return '';
                    }
                }
            ),

            // Time Function
            new ExpressionFunction(
                'time',
                function ($context) {
                    return 'time()';
                },
                function ($context) {
                    try {
                        return time();
                    } catch (\Exception $e) {
                        return 0;
                    }
                }
            ),

            // Mktime Function
            new ExpressionFunction(
                'mktime',
                function ($context, $hour, $minute = 0, $second = 0, $month = null, $day = null, $year = null) {
                    return sprintf('mktime(%s, %s, %s, %s, %s, %s)', 
                        $hour, $minute, $second, 
                        $month ?: 'null', $day ?: 'null', $year ?: 'null'
                    );
                },
                function ($context, $hour, $minute = 0, $second = 0, $month = null, $day = null, $year = null) {
                    try {
                        if ($month === null || $day === null || $year === null) {
                            return mktime($hour, $minute, $second);
                        }
                        return mktime($hour, $minute, $second, $month, $day, $year);
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            // Date Diff Function
            new ExpressionFunction(
                'date_diff',
                function ($context, $date1, $date2) {
                    return sprintf('date_diff(%s, %s)', $date1, $date2);
                },
                function ($context, $date1, $date2) {
                    try {
                        $datetime1 = new \DateTime($date1);
                        $datetime2 = new \DateTime($date2);
                        $interval = $datetime1->diff($datetime2);
                        return $interval->days;
                    } catch (\Exception $e) {
                        return 0;
                    }
                }
            ),

            // Date Format Function
            new ExpressionFunction(
                'date_format',
                function ($context, $date, $format) {
                    return sprintf('date_format(%s, %s)', $date, $format);
                },
                function ($context, $date, $format) {
                    try {
                        $datetime = new \DateTime($date);
                        return $datetime->format($format);
                    } catch (\Exception $e) {
                        return '';
                    }
                }
            ),

            // WordPress Current Time Function
            new ExpressionFunction(
                'current_time',
                function ($context, $type = 'mysql', $gmt = 0) {
                    return sprintf('current_time(%s, %s)', $type, $gmt);
                },
                function ($context, $type = 'mysql', $gmt = 0) {
                    try {
                        if (function_exists('current_time')) {
                            return current_time($type, $gmt);
                        }
                        return $type === 'timestamp' ? time() : date('Y-m-d H:i:s');
                    } catch (\Exception $e) {
                        return $type === 'timestamp' ? time() : date('Y-m-d H:i:s');
                    }
                }
            )
        ];
    }
}