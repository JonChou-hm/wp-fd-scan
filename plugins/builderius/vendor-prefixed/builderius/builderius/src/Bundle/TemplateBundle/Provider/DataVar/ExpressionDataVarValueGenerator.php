<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Builderius\Symfony\Component\ExpressionLanguage\Lexer;
use Builderius\Symfony\Component\ExpressionLanguage\Token;

class ExpressionDataVarValueGenerator implements DataVarValueGeneratorInterface
{
    public function __construct(
        private ExpressionLanguage $expressionLanguage,
        private Lexer $lexer,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getType(): string
    {
        return 'expression';
    }

    public function getDependsOnDataVars(array $dataVarConfig): array
    {
        if ($dataVarConfig['name'] === 'no_cache') {
            $dependsOnDataVars = false;
        } else {
            $dependsOnDataVars = $this->cache->get(sprintf('%s_depends_on_data_vars', $dataVarConfig['name']));
        }
        if (false === $dependsOnDataVars) {
            $expression = $dataVarConfig['value'];
            try {
                $tokensStream = $this->lexer->tokenize($expression);
            } catch (\Exception|\Error) {
                // A malformed expression is a typo in the builder, not a reason to fatal on
                // the frontend. generateValue() already turns an unevaluatable expression
                // into null; dependency detection runs before its try, so it has to fail
                // the same way rather than take the render down.
                return [];
            }
            $dependsOnDataVars = [];
            $prev = null;
            do {
                if (isset($current)) {
                    $prev = $current;
                }
                /** @var Token $current */
                $current = $tokensStream->current;
                if($current->type === 'string') {
                    $subTokensStream = $this->lexer->tokenize($current->value);
                    $internalExpression = false;
                    // Test for the end BEFORE advancing. A string literal that tokenizes to
                    // nothing — "" or " ", and `first ~ " " ~ last` is the most ordinary data
                    // var there is — starts already at EOF, and next() throws there. Nothing
                    // up the chain catches it: the composite generator calls this outside its
                    // try, so the whole render died on a space.
                    while (!$subTokensStream->isEOF()) {
                        if ($subTokensStream->current->type === 'punctuation' || $subTokensStream->current->type === 'operator') {
                            $internalExpression = true;
                            break;
                        }

                        $subTokensStream->next();
                    }
                    if ($internalExpression === true) {
                        $subDependsOnDataVars = $this->getDependsOnDataVars([
                            'name' => 'no_cache',
                            'type' => 'expression',
                            'value' => $current->value
                        ]);
                        foreach ($subDependsOnDataVars as $subDep) {
                            if (!in_array($subDep, $dependsOnDataVars)) {
                                $dependsOnDataVars[] = $subDep;
                            }
                        }
                    }
                }
                $tokensStream->next();
                $next = $tokensStream->current;
                if ($current->type === 'name' && $next->value !== '(' && (!$prev || ($prev->type !== 'punctuation' || in_array($prev->value, ['[', '(', ',', ':', ' '])))) {
                    if (!in_array($current->value, $dependsOnDataVars)) {
                        $dependsOnDataVars[] = $current->value;
                    }
                }
            } while (!$tokensStream->isEOF());
            if ($dataVarConfig['name'] !== 'no_cache') {
                $this->cache->set(sprintf('%s_depends_on_data_vars', $dataVarConfig['name']), $dependsOnDataVars);
            }
        }

        return $dependsOnDataVars;
    }

    public function generateValue(string $dataVarName, array $dataVarsConfigs, array $dataVarsValues): array
    {
        $dataVarConfig = $dataVarsConfigs[$dataVarName];
        $context = $dataVarsValues;
        foreach ($this->getDependsOnDataVars($dataVarConfig) as $dependsOnDataVarName) {
            if (isset($dataVarsValues[$dependsOnDataVarName])) {
                $context[$dependsOnDataVarName] = $dataVarsValues[$dependsOnDataVarName];
            } else {
                $dataVarsValues[$dependsOnDataVarName] = null;
            }
        }
        try {
            $value = $this->expressionLanguage->evaluate($dataVarConfig['value'], $context);
            $dataVarsValues[$dataVarName] = $value;
        } catch (\Exception|\Error) {
            $dataVarsValues[$dataVarName] = null;
        }

        return $dataVarsValues;
    }
}