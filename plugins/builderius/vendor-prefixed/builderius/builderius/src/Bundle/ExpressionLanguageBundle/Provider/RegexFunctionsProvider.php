<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Provider;

use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class RegexFunctionsProvider implements ExpressionFunctionProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getFunctions(): array
    {
        return [
            // Regex Match Function
            new ExpressionFunction(
                'match',
                function ($context, $pattern, $subject) {
                    return sprintf('preg_match(%s, %s)', $pattern, $subject);
                },
                function ($context, $pattern, $subject) {
                    try {
                        // Ensure the pattern has delimiters
                        $pattern = (string)$pattern;
                        if (!preg_match('/^[\/\#\~\!]/', $pattern)) {
                            $pattern = '/' . str_replace('/', '\/', $pattern) . '/';
                        }
                        return @preg_match($pattern, (string)$subject) === 1;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'preg_match',
                function ($context, $pattern, $subject) {
                    return sprintf('preg_match(%s, %s)', $pattern, $subject);
                },
                function ($context, $pattern, $subject) {
                    try {
                        return @preg_match($pattern, (string)$subject) === 1;
                    } catch (\Exception $e) {
                        return false;
                    }
                }
            ),

            new ExpressionFunction(
                'preg_match_all',
                function ($context, $pattern, $subject) {
                    return sprintf('preg_match_all(%s, %s)', $pattern, $subject);
                },
                function ($context, $pattern, $subject) {
                    try {
                        $matches = [];
                        $count = @preg_match_all($pattern, (string)$subject, $matches);
                        return $count !== false ? $count : 0;
                    } catch (\Exception $e) {
                        return 0;
                    }
                }
            ),

            new ExpressionFunction(
                'preg_replace',
                function ($context, $pattern, $replacement, $subject) {
                    return sprintf('preg_replace(%s, %s, %s)', $pattern, $replacement, $subject);
                },
                function ($context, $pattern, $replacement, $subject) {
                    try {
                        $result = @preg_replace($pattern, $replacement, (string)$subject);
                        return $result !== null ? $result : $subject;
                    } catch (\Exception $e) {
                        return $subject;
                    }
                }
            )
        ];
    }
}