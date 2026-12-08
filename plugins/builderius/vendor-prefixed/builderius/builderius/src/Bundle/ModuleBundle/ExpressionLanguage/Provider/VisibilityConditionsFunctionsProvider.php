<?php

namespace Builderius\Bundle\ModuleBundle\ExpressionLanguage\Provider;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Bundle\ModuleBundle\Event\DynamicDataConditionEvaluationEvent;
use Builderius\Bundle\ModuleBundle\RenderingCondition\BuilderiusModuleRenderingConditionsProviderInterface;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionFunctionProviderInterface;

class VisibilityConditionsFunctionsProvider implements ExpressionFunctionProviderInterface
{
    public function __construct(
        private ExpressionLanguage $expressionLanguage,
        private BuilderiusModuleRenderingConditionsProviderInterface $moduleRenderingConditionsProvider,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new ExpressionFunction(
                'processVisibilityCondition',
                function ($context, $condConfig) {
                    return sprintf('processVisibilityCondition(%s)', $condConfig);
                },
                function ($context, $condConfig) {
                    try {
                        if (in_array($condConfig, [null, ''])) {
                            return 'true == true';
                        } elseif (is_string($condConfig)) {
                            return $condConfig;
                        } elseif (self::isGroup($condConfig)) {
                            return $this->processGroup(
                                $condConfig['rules'],
                                $condConfig['condition'] ?? 'and'
                            );
                        }
                    } catch (\Exception) {
                        return 'true == true';
                    }

                    return 'true == true';
                }
            ),
            new ExpressionFunction(
                'compare_dynamic_data',
                function ($context, $value1, $value2, $operator) {
                    return sprintf('compare_dynamic_data(%s, %s, %s)', $value1, $value2, $operator);
                },
                function ($context, $value1, $value2, $operator) {
                    try {
                        $data = [];
                        $data['a'] = $this->processValue($value1);
                        $data['b'] = $this->processValue($value2);
                        
                        
                        $finalExpression = 'a ' . $operator . ' b';
                        
                        // String operations
                        if ('contains' === $operator) {
                            $finalExpression = 'includes(b, a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('does_not_contain' === $operator || 'not_contains' === $operator) {
                            $finalExpression = '!includes(b, a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('starts_with' === $operator) {
                            $finalExpression = 'str_starts_with(a, b)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('ends_with' === $operator) {
                            $finalExpression = 'str_ends_with(a, b)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        }
                        // Empty/null checks
                        else if ('is_empty' === $operator) {
                            $finalExpression = 'is_empty(a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('is_not_empty' === $operator) {
                            $finalExpression = '!is_empty(a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('is_null' === $operator) {
                            $finalExpression = 'is_null(a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('is_not_null' === $operator) {
                            $finalExpression = '!is_null(a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        }
                        // Boolean checks
                        else if ('is_true' === $operator) {
                            return 'true' === $data['a'] || true === $data['a'];
                        } else if ('is_not_true' === $operator) {
                            return 'true' !== $data['a'] && true !== $data['a'];
                        } else if ('is_false' === $operator) {
                            return 'false' === $data['a'] || false === $data['a'];
                        } else if ('is_not_false' === $operator) {
                            return 'false' !== $data['a'] && false !== $data['a'];
                        }
                        // Array operations
                        else if ('in' === $operator) {
                            $finalExpression = 'includes(b, a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        } else if ('not_in' === $operator) {
                            $finalExpression = '!includes(b, a)';
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        }
                        // Basic comparisons
                        else if ('==' === $operator || 'equal' === $operator || 'equals' === $operator) {
                            return $data['a'] == $data['b'];
                        } else if ('!=' === $operator || 'not_equal' === $operator || 'not_equals' === $operator) {
                            return $data['a'] != $data['b'];
                        } else if ('<' === $operator || 'less' === $operator || 'before' === $operator) {
                            return $data['a'] < $data['b'];
                        } else if ('<=' === $operator || 'less_or_equal' === $operator) {
                            return $data['a'] <= $data['b'];
                        } else if ('>' === $operator || 'greater' === $operator || 'after' === $operator) {
                            return $data['a'] > $data['b'];
                        } else if ('>=' === $operator || 'greater_or_equal' === $operator) {
                            return $data['a'] >= $data['b'];
                        }
                        // Custom operators
                        else if ('between' === $operator) {
                            // For between operator, value2 should contain a range
                            if (is_string($data['b']) && str_contains($data['b'], ':')) {
                                return $this->expressionLanguage->evaluate('date_between(a, b)', $data);
                            } else if (is_string($data['b']) && str_contains($data['b'], '-')) {
                                return $this->expressionLanguage->evaluate('time_between(a, b)', $data);
                            }
                            return false;
                        }
                        // Default: try to evaluate as expression
                        else {
                            return $this->expressionLanguage->evaluate($finalExpression, $data);
                        }
                    } catch (\Exception) {
                        return false;
                    }
                }
            )
        ];
    }

    /**
     * @param string $value
     * @return string
     */
    private function processValue($value)
    {
        if ($value === null) {
            return null;
        }
        if ($value === '__NULL__') {
            return null;
        }
        if ($value === "''" || $value === "\"\"") {
            return "";
        }
        // If value is not a string (e.g., array or object), return as-is
        if (!is_string($value)) {
            return $value;
        }
        if (
            str_contains($value, 'builderius_data_var') ||
            str_contains($value, 'builderius_data_var_escaped') ||
            str_contains($value, 'builderius_component_data_var') ||
            str_contains($value, 'builderius_component_data_var_escaped')
        ) {
            $value = str_replace('[^', '', str_replace('|raw^]', '', $value));
            preg_match_all('/builderius_data_var\(\'(.*?)\'\)/s', $value, $nonEscapedDataVars);
            $nonEscapedDataVarsNames = array_unique($nonEscapedDataVars[1]);
            foreach ($nonEscapedDataVarsNames as $nonEscapedDataVarName) {
                $event = new DynamicDataConditionEvaluationEvent('builderius_data_var', [$nonEscapedDataVarName]);
                $this->eventDispatcher->dispatch($event, 'builderius_dynamic_data_condition_evaluation');
                $dataVarValue = $event->getValue();
                if ($value === sprintf("builderius_data_var('%s')", $nonEscapedDataVarName)) {
                    $value = $dataVarValue;
                } else {
                    $value = str_replace(
                        sprintf("builderius_data_var('%s')", $nonEscapedDataVarName),
                        $dataVarValue,
                        $value
                    );
                }
            }

            preg_match_all('/builderius_data_var_escaped\(\'(.*?)\'\)/s', $value, $escapedDataVars);
            $escapedDataVarsNames = array_unique($escapedDataVars[1]);
            foreach ($escapedDataVarsNames as $escapedDataVarName) {
                $event = new DynamicDataConditionEvaluationEvent('builderius_data_var_escaped', [$escapedDataVarName]);
                $this->eventDispatcher->dispatch($event, 'builderius_dynamic_data_condition_evaluation');
                $dataVarValue = $event->getValue();
                if ($value === sprintf("builderius_data_var_escaped('%s')", $escapedDataVarName)) {
                    $value = $dataVarValue;
                } else {
                    $value = str_replace(
                        sprintf("builderius_data_var_escaped('%s')", $escapedDataVarName),
                        $dataVarValue,
                        $value
                    );
                }
            }

            preg_match_all('/builderius_component_data_var\(\'(.*?)\'\)/s', $value, $nonEscapedTpDataVars);
            $nonEscapedTpDataVarsNames = array_unique($nonEscapedTpDataVars[1]);
            foreach ($nonEscapedTpDataVarsNames as $nonEscapedTpDataVarName) {
                $args = explode("', '", ltrim(rtrim($nonEscapedTpDataVarName, "'"), "'"));
                $event = new DynamicDataConditionEvaluationEvent('builderius_component_data_var', $args);
                $this->eventDispatcher->dispatch($event, 'builderius_dynamic_data_condition_evaluation');
                $dataVarValue = $event->getValue();
                if ($value === sprintf("builderius_component_data_var('%s','%s','%s')", $args[0], $args[1], $args[2])) {
                    $value = $dataVarValue;
                } else {
                    $value = str_replace(
                        sprintf("builderius_component_data_var('%s','%s','%s')", $args[0], $args[1], $args[2]),
                        $dataVarValue,
                        $value
                    );
                }
            }

            preg_match_all('/builderius_component_data_var_escaped\(\'(.*?)\'\)/s', $value, $escapedTpDataVars);
            $escapedTpDataVarsNames = array_unique($escapedTpDataVars[1]);
            foreach ($escapedTpDataVarsNames as $escapedTpDataVarName) {
                $args = explode("', '", ltrim(rtrim($escapedTpDataVarName, "'"), "'"));
                $event = new DynamicDataConditionEvaluationEvent('builderius_component_data_var_escaped', $args);
                $this->eventDispatcher->dispatch($event, 'builderius_dynamic_data_condition_evaluation');
                $dataVarValue = $event->getValue();
                if ($value === sprintf("builderius_component_data_var_escaped('%s','%s','%s')", $args[0], $args[1], $args[2])) {
                    $value = $dataVarValue;
                } else {
                    $value = str_replace(
                        sprintf("builderius_component_data_var_escaped('%s','%s','%s')", $args[0], $args[1], $args[2]),
                        $dataVarValue,
                        $value
                    );
                }
            }
        }

        if (is_string($value)) {
            return str_replace('"', '\\\\"', (string)$value);
        } else {
            return $value;
        }
    }

    /**
     * A node that holds other rules rather than being one.
     *
     * The builder's own panel writes `type: 'group'` on every such node, and
     * this used to insist on it. Nothing else does: the canvas evaluates a
     * condition tree by looking for `rules`, and so does every other reader of
     * this setting. A tree written by anything but that panel - the authoring
     * abilities, an import, a hand-edited config - therefore rendered PERFECTLY
     * in the builder and was ignored on the published page, where the whole
     * condition fell back to "true == true" and the module was always shown.
     * Two modules whose conditions contradict each other both appeared, which
     * is how it was noticed.
     *
     * A leaf rule carries `name`/`operator`/`value` and no `rules`, so there is
     * nothing ambiguous about reading the key that is actually there.
     */
    private static function isGroup($node): bool
    {
        return is_array($node) && isset($node['rules']) && is_array($node['rules']);
    }

    private function processGroup(array $rulesConfigs, string $conjunction): bool|string
    {
        $subRulesResults = [];
        foreach ($rulesConfigs as $ruleConfig) {
            if (self::isGroup($ruleConfig)) {
                $subRulesResults[] = $this->processGroup(
                    $ruleConfig['rules'],
                    $ruleConfig['condition'] ?? 'and'
                );
            } else {
                $subRulesResults[] = '(' . $this->processSingle($ruleConfig) . ')';
            }
        }
        if (count($subRulesResults) > 1) {
            return '(' . implode(' '. $conjunction . ' ', $subRulesResults) . ')';
        } else {
            return reset($subRulesResults);
        }
    }

    private function processSingle(array $ruleConfig): bool|string
    {
        $name = $ruleConfig['name'];
        if (str_contains($name, '.')) {
            $name = explode('.', $ruleConfig['name'])[1];
        }
        if ($name) {
            $renderCond = $this->moduleRenderingConditionsProvider->getRenderingCondition($name);
            if ($renderCond) {
                $operator = $ruleConfig['operator'] ?? null;
                $operatorExpressions = $renderCond->getOperatorExpressions();

                if ($operator && !empty($operatorExpressions)) {
                    $expression = $operatorExpressions[$operator] ?? $renderCond->getExpression();
                } else {
                    $expression = $renderCond->getExpression();
                }

                try {
                    if (is_bool($ruleConfig['value'])) {
                        $ruleConfig['value'] = $ruleConfig['value'] === true ? 'true' : 'false';
                    }
                    if ($ruleConfig['name'] === 'dynamic_data') {
                        if (!isset($ruleConfig['value']['a1'])) {
                            $ruleConfig['value']['a1'] = null;
                        }
                        if (!isset($ruleConfig['value']['b1'])) {
                            $ruleConfig['value']['b1'] = null;
                        }
                        if ($ruleConfig['value']['a1'] === null) {
                            $ruleConfig['value']['a1'] = '__NULL__';
                        }
                        if ($ruleConfig['value']['b1'] === null) {
                            $ruleConfig['value']['b1'] = '__NULL__';
                        }
                    }
                    $evalConfig = $ruleConfig;
                    if (isset($evalConfig['operator'])) {
                        $operatorMap = [
                            'equal' => '==',
                            'not_equal' => '!=',
                            'less' => '<',
                            'greater' => '>',
                            'less_or_equal' => '<=',
                            'greater_or_equal' => '>=',
                        ];
                        if (isset($operatorMap[$evalConfig['operator']])) {
                            $evalConfig['operator'] = $operatorMap[$evalConfig['operator']];
                        }
                    }

                    return $this->expressionLanguage->evaluate($expression, $evalConfig);
                } catch (\Exception) {
                    return 'true === true';
                }
            }
        }

        return 'true === true';
    }
}