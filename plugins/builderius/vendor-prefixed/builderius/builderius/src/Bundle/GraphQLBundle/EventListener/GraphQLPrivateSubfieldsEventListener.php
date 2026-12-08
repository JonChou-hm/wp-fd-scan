<?php

namespace Builderius\Bundle\GraphQLBundle\EventListener;

use Builderius\Bundle\GraphQLBundle\Event\GraphQLSubfieldsResolvedEvent;
use Builderius\GraphQL\Language\AST\ArgumentNode;
use Builderius\GraphQL\Language\AST\DirectiveNode;
use Builderius\GraphQL\Language\AST\FieldNode;
use Builderius\GraphQL\Language\AST\NodeList;

class GraphQLPrivateSubfieldsEventListener
{
    public function onSubfieldsResolved(GraphQLSubfieldsResolvedEvent $event): void
    {
        $fields = $event->getFieldNodes();
        $results = $event->getResults();
        foreach ($fields as $fieldNodes) {
            /** @var FieldNode $fieldNode */
            foreach ($fieldNodes as $fieldNode) {
                $name = null !== $fieldNode->alias ? $fieldNode->alias->value : $fieldNode->name->value;
                $isPrivate = $this->isPrivate($fieldNode->arguments, $fieldNode->directives);
                if ($isPrivate) {
                    unset($results[$name]);
                }
            }
        }
        $event->setResults($results);
    }

    private function isPrivate(NodeList $arguments, NodeList $directives): bool
    {
        $isPrivate = false;
        /** @var ArgumentNode $argument */
        foreach ($arguments as $argument) {
            if ($argument->name->value === 'private' && $argument->value->value) {
                $isPrivate = true;
                break;
            }
        }
        /** @var DirectiveNode $directive */
        foreach ($directives as $directive) {
            if ($directive->name->value === 'private') {
                $isPrivate = true;
                break;
            }
        }

        return $isPrivate;
    }
}