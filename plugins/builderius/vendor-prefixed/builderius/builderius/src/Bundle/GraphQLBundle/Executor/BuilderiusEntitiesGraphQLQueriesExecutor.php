<?php

namespace Builderius\Bundle\GraphQLBundle\Executor;

use Builderius\Bundle\GraphQLBundle\Event\GraphQLQueryBeforeExecutionEvent;
use Builderius\Bundle\GraphQLBundle\Event\GraphQLQueryExecutedEvent;
use Builderius\Bundle\GraphQLBundle\Provider\Directive\GraphQLDirectivesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Resolver\DefaultFieldResolver;
use Builderius\GraphQL\Cache\GraphQLObjectCache;
use Builderius\GraphQL\GraphQL;
use Builderius\GraphQL\Type\Schema;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;

class BuilderiusEntitiesGraphQLQueriesExecutor implements BuilderiusEntitiesGraphQLQueriesExecutorInterface
{
    public function __construct(
        private GraphQLTypesProviderInterface $graphqlTypesProvider,
        private GraphQLDirectivesProviderInterface $graphqlDirectivesProvider,
        private GraphQLObjectCache $graphqlSubfieldsCache,
        private EventDispatcher $eventDispatcher
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(array $queries): array
    {
        $rootQuery = $this->graphqlTypesProvider->getType('BuilderiusRootQuery');
        $rootMutation = $this->graphqlTypesProvider->getType('BuilderiusRootMutation');
        $this->graphqlSubfieldsCache->flush();

        $schema = new Schema([
            'query' => $rootQuery,
            'mutation' => $rootMutation,
            'directives' => $this->graphqlDirectivesProvider->getDirectives()
        ]);
        $results = [];
        foreach ($queries as $queryConfig) {
            $query = $queryConfig['query'];
            if (!str_starts_with($query, 'mutation')) {
                $event = new GraphQLQueryBeforeExecutionEvent($queryConfig['query']);
                $this->eventDispatcher->dispatch($event, 'builderius_graphql_query_before_execution');
                $query = $event->getQuery();
            }
            $result = GraphQL::executeQuery(
                $schema,
                $query,
                null,
                null,
                $queryConfig['variables'] ?? null,
                null,
                [DefaultFieldResolver::class, 'resolve'],
                null,
                $this->graphqlSubfieldsCache,
                $this->eventDispatcher
            );
            $event = new GraphQLQueryExecutedEvent($queryConfig['query'], $result);
            $this->eventDispatcher->dispatch($event, 'builderius_graphql_query_executed');
            $result = $event->getResult();
            $errorMessages = [];
            foreach ($result->errors as $error) {
                $errorMessages[] = self::readableMessage($error);
            }
            $results[$queryConfig['name']] = ['data' => $result->data, 'errors' => $errorMessages];
        }

        return $results;
    }

    /**
     * The message an author can act on, not the wrapper around it.
     *
     * A validation failure arrives here as a GraphQL error wrapping the exception that was
     * thrown, and for Respect's group wrapper `getMessage()` is the useless form:
     *
     *     These rules must pass for "<svg xmlns=... onclick="alert(1)">...</svg>"
     *
     * — the offending markup echoed back, with no word about WHICH attribute or element was
     * refused. `getFullMessage()` carries the nested reasons that say it:
     *
     *     - This SVG cannot be saved: "onclick on <svg> is not allowed"
     *     - This SVG cannot be saved: "<script> is removed"
     *
     * `ConfigCheckingHook` and the three import handlers already reach for it. This executor
     * did not, and it is the path the builder's Save takes — so the one surface where an
     * author meets the failure most often was the one surface that hid the reason
     * (BLDR-363, whose report asks for the module and setting to be named).
     *
     * The validation exception is the GraphQL error's `previous`; the error itself never has
     * `getFullMessage`, so both are checked.
     */
    private static function readableMessage(\Throwable $error): string
    {
        foreach ([$error, $error->getPrevious()] as $candidate) {
            if ($candidate && method_exists($candidate, 'getFullMessage')) {
                $full = trim((string) $candidate->getFullMessage());

                if ('' !== $full) {
                    return $full;
                }
            }
        }

        return $error->getMessage();
    }
}