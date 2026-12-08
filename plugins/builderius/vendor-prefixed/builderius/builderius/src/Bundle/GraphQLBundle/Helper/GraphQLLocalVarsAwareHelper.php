<?php

namespace Builderius\Bundle\GraphQLBundle\Helper;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\GraphQL\Cache\GraphQLObjectCache;
use Builderius\Symfony\Component\PropertyAccess\PropertyAccess;

class GraphQLLocalVarsAwareHelper
{
    public function __construct(
        protected GraphQLObjectCache $graphqlSubfieldsCache,
        protected ExpressionLanguage $expressionLanguage
    ) {
    }

    public function processArguments(array $args, array $path): array
    {
        if (!empty($args)) {
            $res = $this->graphqlSubfieldsCache->get('results');
            /*
             * NOTHING RESOLVED YET ARRIVES TWO WAYS.
             *
             * GraphQLObjectCache::get() answers `false` for a key that was
             * never set, which is what this used to test for. The executor now
             * seeds 'results' to [] at the start of every execution - one
             * execution, one tree, so two queries sharing a response key stop
             * being the same slot - so before the first field resolves the
             * answer is `[]` rather than `false`.
             *
             * Both mean the same thing here: there is no resolved context to
             * read `{{...}}` against. Testing only for `false` let `[]`
             * through, and resolving an argument against an empty context does
             * not leave it alone - every expression in it evaluates to null and
             * the argument is REPLACED by that. A first field's arguments went
             * from being passed through as written to being passed as empty.
             */
            if (is_array($res) && [] !== $res) {
                array_pop($path);
                if (!empty($path)) {
                    $propertyAccessor = PropertyAccess::createPropertyAccessor();
                    $context = $propertyAccessor->getValue($res, sprintf('[%s]', implode('][', $path)));
                } else {
                    $context = $res;
                }
                $args = GraphQLHelper::array_map_deep($args, [$this, 'processLocalVars'], $context ?? []);
            }
        }

        return $args;
    }

    public function processLocalVars(mixed $value, array $context): mixed
    {
        if (is_string($value)) {
            preg_match_all('/\{\{\{(.*?)}}}/s', $value, $nonEscapedExpressions);
            foreach ($nonEscapedExpressions[1] as $nonEscapedExpression) {
                if (is_string($nonEscapedExpression)) {
                    try {
                        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
                        $resolved = $this->expressionLanguage->evaluate($nonEscapedExpression, $context);
                        restore_error_handler();
                    } catch (\Exception) {
                        $resolved = null;
                    }
                    if (is_array($resolved) || is_object($resolved) || is_resource($resolved)) {
                        $value = $resolved;
                    } else {
                        $value = str_replace(
                            sprintf("{{{%s}}}", $nonEscapedExpression),
                            $resolved,
                            $value
                        );
                        if ((string)$resolved == $value) {
                            $value = $resolved;
                        }
                    }
                }
            }
        }
        if (is_string($value)) {
            preg_match_all('/\{\{(.*?)}}/s', $value, $escapedExpressions);
            foreach ($escapedExpressions[1] as $escapedExpression) {
                if (is_string($escapedExpression)) {
                    try {
                        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
                        $resolved = $this->expressionLanguage->evaluate($escapedExpression, $context);
                        restore_error_handler();
                    } catch (\Throwable) {
                        $resolved = null;
                    }
                    if (is_array($resolved) || is_object($resolved) || is_resource($resolved)) {
                        $value = $resolved;
                    } else {
                        $value = str_replace(
                            sprintf("{{%s}}", $escapedExpression),
                            $resolved,
                            $value
                        );
                        if ((string)$resolved == $value) {
                            $value = $resolved;
                        }
                    }
                }
            }
        }

        return $value;
    }
}