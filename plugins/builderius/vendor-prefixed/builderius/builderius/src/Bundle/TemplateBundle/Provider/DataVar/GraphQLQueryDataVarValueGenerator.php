<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

use Builderius\Bundle\GraphQLBundle\Event\GraphQLQueryBeforeExecutionEvent;
use Builderius\Bundle\GraphQLBundle\Event\GraphQLQueryExecutedEvent;
use Builderius\Bundle\GraphQLBundle\Provider\Directive\GraphQLDirectivesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Resolver\DefaultFieldResolver;
use Builderius\Bundle\GraphQLBundle\Type\RootTypeInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\GraphQL\Cache\GraphQLObjectCache;
use Builderius\GraphQL\GraphQL;
use Builderius\GraphQL\Type\Definition\Type;
use Builderius\GraphQL\Type\Schema;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class GraphQLQueryDataVarValueGenerator implements DataVarValueGeneratorInterface
{
    public function __construct(
        private GraphQLTypesProviderInterface $graphqlTypesProvider,
        private GraphQLDirectivesProviderInterface $graphqlDirectivesProvider,
        private BuilderiusRuntimeObjectCache $runtimeCache,
        private GraphQLObjectCache $graphqlSubfieldsCache,
        private ExpressionLanguage $expressionLanguage,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function getType(): string
    {
        return 'graphQLQuery';
    }

    public function getDependsOnDataVars(array $dataVarConfig): array
    {
        if(isset($dataVarConfig['value']) && is_object($dataVarConfig['value'])) {
            $dataVarConfig['value'] = (array)$dataVarConfig['value'];
        }
        $dependsOnDataVars = $this->runtimeCache->get(sprintf('%s_depends_on_data_vars', $dataVarConfig['name']));
        if (false === $dependsOnDataVars) {
            $dependsOnDataVars = [];
            $query = $dataVarConfig['value']['query'];
            if (str_contains($query, '"[[') && str_contains($query, ']]"')) {
                preg_match_all('/"\[\[\[(.*?)]]]"/s', $query, $nonEscapedDataVars);
                $nonEscapedDataVarsNames = array_unique($nonEscapedDataVars[1]);
                foreach ($nonEscapedDataVarsNames as $nonEscapedDataVarName) {
                    $varName = explode('.', explode('[', $nonEscapedDataVarName)[0])[0];
                    if (!in_array($varName, $dependsOnDataVars) && !empty($varName)) {
                        $dependsOnDataVars[] = $varName;
                    }
                }

                preg_match_all('/"\[\[(.*?)]]"/s', $query, $escapedDataVars);
                $escapedDataVarsNames = array_unique($escapedDataVars[1]);
                foreach ($escapedDataVarsNames as $escapedDataVarName) {
                    $varName = explode('.', explode('[', $escapedDataVarName)[0])[0];
                    if (!in_array($varName, $dependsOnDataVars) && !empty($varName)) {
                        $dependsOnDataVars[] = $varName;
                    }
                }
            }
            if ($dataVarConfig['value']['variables'] !== null) {
                $variables = is_string($dataVarConfig['value']['variables']) ?
                    json_decode($dataVarConfig['value']['variables'], true) : $dataVarConfig['value']['variables'];
                foreach ($variables as $variableValue) {
                    if (str_contains($variableValue, '[[') && str_contains($variableValue, ']]')) {
                        $dependsOnDataVarPath = str_replace('[[', '', str_replace(']]', '', str_replace('[[[', '', str_replace(']]]', '', $variableValue))));
                        $dependsOnDataVars[] = explode('.', explode('[', $dependsOnDataVarPath)[0])[0];
                    }
                }
            }
            $this->runtimeCache->set(sprintf('%s_depends_on_data_vars', $dataVarConfig['name']), $dependsOnDataVars);
        }

        return $dependsOnDataVars;
    }

    public function generateValue(string $dataVarName, array $dataVarsConfigs, array $dataVarsValues): array
    {
        $dataVarConfig = $dataVarsConfigs[$dataVarName];
        $rootType = $this->runtimeCache->get("graphql_root_type");
        if (false === $rootType) {
            $rootTypes = array_filter(
                $this->graphqlTypesProvider->getTypes(),
                function (Type $type) {
                    if ($type instanceof RootTypeInterface) {
                        return true;
                    }
                    return false;
                }
            );
            if (empty($rootTypes)) {
                $dataVarsValues[$dataVarName] = null;
            }
            /** @var RootTypeInterface|Type $rootType */
            $rootType = reset($rootTypes);
            $this->runtimeCache->set("graphql_root_type", $rootType);
        }
        $schema = new Schema([
            'query' => $rootType,
            'directives' => $this->graphqlDirectivesProvider->getDirectives()
        ]);
        $rootData = null;
        if ($rootDataProvider = $rootType->getRootDataProvider() ) {
            $rootData = $rootDataProvider->getRootData();
        }
        if(isset($dataVarConfig['value']) && is_object($dataVarConfig['value'])) {
            $dataVarConfig['value'] = (array)$dataVarConfig['value'];
        }
        $dataVarsValues[$dataVarName] = $this->executeDataVarQuery(
            $schema,
            $rootData,
            $dataVarConfig['value']['query'],
            $this->resolveVariables($dataVarConfig['value']['variables'], $dataVarsValues),
            $dataVarsValues,
            $dataVarName
        );

        return $dataVarsValues;
    }

    /**
     * Substitutes the [[...]] / [[[...]]] dataVar references in a query with the values
     * resolved for this render.
     *
     * Split out of generateValue() because it has to run per candidate query: the
     * merged query and the unmerged fallback carry their own placeholders, and the
     * substituted text is what gets executed and logged.
     */
    private function resolveDataVarPlaceholders(string $query, array $dataVarsValues): string
    {
        if (!str_contains($query, '"[[') || !str_contains($query, ']]"')) {
            return $query;
        }

        preg_match_all('/"\[\[\[(.*?)]]]"/s', $query, $nonEscapedDataVars);
        $nonEscapedDataVarsPaths = array_unique($nonEscapedDataVars[1]);
        foreach ($nonEscapedDataVarsPaths as $nonEscapedDataVarPath) {
            try {
                $dataVarValue = $this->expressionLanguage->evaluate($nonEscapedDataVarPath, $dataVarsValues);
                if (!is_string($dataVarValue)) {
                    $query = str_replace(sprintf('"[[[%s]]]"', $nonEscapedDataVarPath), $dataVarValue, $query);
                } else {
                    $query = str_replace(sprintf('[[[%s]]]', $nonEscapedDataVarPath), $dataVarValue, $query);
                }
            } catch (\Exception|\Error) {
                $query = str_replace(sprintf('"[[[%s]]]"', $nonEscapedDataVarPath), '""', $query);
            }
        }

        preg_match_all('/"\[\[(.*?)]]"/s', $query, $escapedDataVars);
        $escapedDataVarsPaths = array_unique($escapedDataVars[1]);
        foreach ($escapedDataVarsPaths as $escapedDataVarPath) {
            try {
                $dataVarValue = $this->expressionLanguage->evaluate($escapedDataVarPath, $dataVarsValues);
                if (!is_string($dataVarValue)) {
                    $query = str_replace(sprintf('"[[%s]]"', $escapedDataVarPath), $dataVarValue, $query);
                } else {
                    $query = str_replace(sprintf('[[%s]]', $escapedDataVarPath), $dataVarValue, $query);
                }
            } catch (\Exception|\Error) {
                $query = str_replace(sprintf('"[[%s]]"', $escapedDataVarPath), '""', $query);
            }
        }

        return $query;
    }

    /**
     * Runs the query, or returns null if it did not run.
     *
     * Null covers both shapes of failure: a thrown one - graphql-php raises a
     * TypeError rather than a reported error for an unknown field carrying a list
     * argument, straight past every error-collecting path - and a document that
     * validated away, which comes back with errors and no data at all. Partial
     * data is data: a resolver that returned nothing is not a broken document.
     */
    private function executeDataVarQuery(
        Schema $schema,
        mixed $rootData,
        string $rawQuery,
        ?array $variables,
        array $dataVarsValues,
        string $dataVarName
    ): ?array {
        $query = $this->resolveDataVarPlaceholders($rawQuery, $dataVarsValues);

        try {
            $event = new GraphQLQueryBeforeExecutionEvent($query);
            $this->eventDispatcher->dispatch($event, 'builderius_graphql_query_before_execution');
            $query = $event->getQuery();
            $graphqlResponse = GraphQL::executeQuery(
                $schema,
                $query,
                $rootData,
                null,
                $variables,
                null,
                [DefaultFieldResolver::class, 'resolve'],
                null,
                $this->graphqlSubfieldsCache,
                $this->eventDispatcher
            );
            $event = new GraphQLQueryExecutedEvent($query, $graphqlResponse);
            $this->eventDispatcher->dispatch($event, 'builderius_graphql_query_executed');
            $graphqlResponse = $event->getResult();

            if ($graphqlResponse->data === null && !empty($graphqlResponse->errors)) {
                error_log(sprintf(
                    '[Builderius] GraphQL query "%s" returned no data: %s | Query: %s',
                    $dataVarName,
                    $graphqlResponse->errors[0]->getMessage(),
                    $query
                ));

                return null;
            }

            // A field that failed on its own does not fail the document - see the
            // note on this method for why partial data is kept - but it must not
            // fail silently either. The symptom of one nulled field is a blank
            // where a value should be, on a page that is otherwise correct and in
            // a log that says nothing at all: the badge on my.builderius.io's
            // licence page was empty for months because a name collision made one
            // subfield unresolvable, and the only record of it was this array,
            // which nothing read.
            if (!empty($graphqlResponse->errors)) {
                // ONE line, and no copy of the query.
                //
                // This fires on an ordinary page view, so it has to cost almost
                // nothing to write. Logging per error with the query appended
                // turned eight failures into 852 physical log lines - eight
                // copies of the same hundred-line document - on a site whose
                // debug.log was already 80MB. The dataVar's name and the
                // response path locate the field exactly; the query itself is in
                // the entity's config, where it can be read without a log.
                //
                // The whole-response branch above still prints the query,
                // because there the query is the thing that failed and that case
                // is rare.
                $failures = [];
                foreach ($graphqlResponse->errors as $error) {
                    $path = $error->path === null ? '(unknown)' : implode('.', $error->path);
                    $failures[] = $path . ': ' . $error->getMessage();
                }
                $shown = array_slice($failures, 0, 10);
                $extra = count($failures) - count($shown);
                error_log(sprintf(
                    '[Builderius] GraphQL query "%s" resolved no value for %d field(s): %s%s',
                    $dataVarName,
                    count($failures),
                    implode(' | ', $shown),
                    $extra > 0 ? sprintf(' | (+%d more)', $extra) : ''
                ));
            }

            return $graphqlResponse->data;
        } catch (\Exception|\Error $e) {
            error_log(sprintf(
                '[Builderius] GraphQL query "%s" failed: %s in %s:%d | Query: %s',
                $dataVarName,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                $query
            ));

            return null;
        }
    }

    /** Resolves the [[...]] references a dataVar config's own variables may carry. */
    private function resolveVariables(mixed $variables, array $dataVarsValues): ?array
    {
        if ($variables === null) {
            return null;
        }

        $variables = is_string($variables) ? json_decode($variables, true) : $variables;
        if (!is_array($variables)) {
            return null;
        }

        foreach ($variables as $variableName => $variableValue) {
            if (is_string($variableValue) && str_contains($variableValue, '[[') && str_contains($variableValue, ']]')) {
                $valuePath = str_replace('[[', '', str_replace(']]', '', str_replace('[[[', '', str_replace(']]]', '', $variableValue))));
                try {
                    $variables[$variableName] = $this->expressionLanguage->evaluate($valuePath, $dataVarsValues);
                } catch (\Exception|\Error) {
                    $variables[$variableName] = '';
                }
            }
        }

        return $variables;
    }
}
