<?php

namespace Builderius\Bundle\TemplateBundle\Helper;

use Builderius\GraphQL\Language\AST\DocumentNode;
use Builderius\GraphQL\Language\AST\FieldNode;
use Builderius\GraphQL\Language\AST\FragmentDefinitionNode;
use Builderius\GraphQL\Language\AST\FragmentSpreadNode;
use Builderius\GraphQL\Language\AST\InlineFragmentNode;
use Builderius\GraphQL\Language\AST\NodeList;
use Builderius\GraphQL\Language\AST\OperationDefinitionNode;
use Builderius\GraphQL\Language\AST\SelectionSetNode;
use Builderius\GraphQL\Language\Parser;
use Builderius\GraphQL\Language\Printer;

/**
 * Merging two 'graphQLQuery' dataVar configs of the same name into one.
 *
 * Nothing resolves dataVars through this. A render picks one value by name and
 * reconciles nothing, which is what a component render has always done and what
 * a template render did before 1.3.6-beta. This is a one-time operation on
 * CONTENT: the v1.4.7 migration uses it to fold a Global Settings Set's `wp`
 * into the templates and components that should have held it, on sites that
 * collected one before the builder stopped writing it there.
 *
 * Why it is not on the render path. Two queries authored independently have no
 * obligation to be valid as one document, and there is no answer to a conflict
 * between them that is right every time - so the reconciliation has to happen
 * once, over content, where its result can be looked at and edited, rather than
 * on every page view where a refusal silently costs a field.
 *
 * Three rules shape everything here.
 *
 * **The second side wins.** $existing is the side being folded IN and $incoming
 * the side being folded INTO, and wherever one of two nodes has to be kept it is
 * $incoming's: its operation, its directives, its value for a variable both
 * sides declare. For the migration that means the template's own `wp` - the one
 * the builder grew from the user's bindings - outranks the global one.
 *
 * **A merge is either exact or refused.** GraphQL decides what may share a
 * response key: two selections answering to the same key must be the same field
 * with the same arguments, or the document is invalid. So `acf_value(name:
 * "price")` and `acf_value(name: "sku")` under one key are not two halves of one
 * field - they are a conflict, and picking one silently publishes the other's
 * data as missing. A conflict aborts the merge and $incoming stands alone.
 *
 * **Nothing is dropped on the way through.** The merged document carries both
 * sides' fragment definitions and variable definitions, not just the base
 * operation's, and leaves out a fragment nothing spreads rather than failing
 * the document with "Fragment X is never used".
 *
 */
class GraphQLDataVarQueryMerger
{
    /**
     * Merges $existing into $incoming when both are 'graphQLQuery' dataVar configs with
     * the same name. Returns $incoming unchanged for any other type, if either query
     * fails to parse, or if the two cannot be merged into one valid document.
     */
    public function merge(array $existing, array $incoming): array
    {
        if (($existing['type'] ?? null) !== 'graphQLQuery' || ($incoming['type'] ?? null) !== 'graphQLQuery') {
            return $incoming;
        }

        $existingQuery = $existing['value']['query'] ?? '';
        $incomingQuery = $incoming['value']['query'] ?? '';

        if (trim((string) $existingQuery) === '') {
            return $incoming;
        }
        if (trim((string) $incomingQuery) === '') {
            return $existing;
        }

        try {
            $mergedQuery = $this->mergeQueries($existingQuery, $incomingQuery);
        } catch (\Throwable $e) {
            error_log(sprintf(
                '[Builderius] graphQLQuery dataVar "%s" could not be merged into one document, '
                . 'the two queries will be run separately: %s',
                $incoming['name'] ?? '',
                $e->getMessage()
            ));

            return $incoming;
        }

        $merged = $incoming;
        $merged['value']['query'] = $mergedQuery;
        $merged['value']['variables'] = $this->mergeVariables(
            $existing['value']['variables'] ?? null,
            $incoming['value']['variables'] ?? null
        );
        return $merged;
    }

    private function mergeQueries(string $queryA, string $queryB): string
    {
        $documentA = Parser::parse($queryA);
        $documentB = Parser::parse($queryB);

        $operationA = $this->singleOperation($documentA);
        $operationB = $this->singleOperation($documentB);

        // A query and a mutation are not two halves of one document. Folding one
        // side's selections into the other's operation would select its fields
        // under the wrong root type - silently, since both print fine.
        if ($operationA->operation !== $operationB->operation) {
            throw new \RuntimeException(sprintf(
                'a %s cannot be merged into a %s',
                $operationA->operation,
                $operationB->operation
            ));
        }

        // The template's operation is the one kept - its name and its directives,
        // like everything else a merge has to choose between.
        $operationB->selectionSet = $this->mergeSelectionSets($operationA->selectionSet, $operationB->selectionSet);
        $operationB->variableDefinitions = $this->mergeVariableDefinitions(
            $operationA->variableDefinitions,
            $operationB->variableDefinitions
        );

        $fragments = $this->mergeFragments($documentA, $documentB);
        $definitions = array_merge(
            [$operationB],
            array_values($this->reachableFragments($operationB->selectionSet, $fragments))
        );

        return Printer::doPrint(new DocumentNode(['definitions' => NodeList::create($definitions)]));
    }

    /**
     * A dataVar query is executed without an operation name, so it may hold exactly one
     * operation. Anything else could not have run on its own either.
     */
    private function singleOperation(DocumentNode $document): OperationDefinitionNode
    {
        $operations = [];
        foreach ($document->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode) {
                $operations[] = $definition;
            }
        }

        if (count($operations) !== 1) {
            throw new \RuntimeException(sprintf(
                'a query with %d operations cannot be merged',
                count($operations)
            ));
        }

        return $operations[0];
    }

    /**
     * Fragment definitions from both documents, keyed by name. Two fragments of the same
     * name must be the same fragment - keeping one would change what the other side's
     * spreads select.
     *
     * @return array<string, FragmentDefinitionNode>
     */
    private function mergeFragments(DocumentNode ...$documents): array
    {
        $fragments = [];
        foreach ($documents as $document) {
            foreach ($document->definitions as $definition) {
                if (!$definition instanceof FragmentDefinitionNode) {
                    continue;
                }
                $name = $definition->name->value;
                if (isset($fragments[$name]) && !$this->sameNode($fragments[$name], $definition)) {
                    throw new \RuntimeException(sprintf('fragment "%s" is defined differently on each side', $name));
                }
                $fragments[$name] = $definition;
            }
        }

        return $fragments;
    }

    /**
     * Variable definitions from both operations. A name declared on both sides must be
     * declared identically, for the same reason fragments must be.
     */
    private function mergeVariableDefinitions(?NodeList $a, ?NodeList $b): NodeList
    {
        $byName = [];
        foreach ([$a, $b] as $list) {
            foreach ($list ?? [] as $definition) {
                $name = $definition->variable->name->value;
                if (isset($byName[$name]) && !$this->sameNode($byName[$name], $definition)) {
                    throw new \RuntimeException(sprintf('variable "$%s" is declared differently on each side', $name));
                }
                $byName[$name] = $definition;
            }
        }

        return NodeList::create(array_values($byName));
    }

    /**
     * $a is the global side, $b the template's. Where one of two nodes has to be
     * kept, the template's is kept: it is the more specific of the two, and it is
     * the one whose author is looking at the page being rendered.
     */
    private function mergeSelectionSets(SelectionSetNode $a, SelectionSetNode $b): SelectionSetNode
    {
        $byKey = [];
        $orderedKeys = [];

        $record = function ($selection, bool $fromTemplate) use (&$byKey, &$orderedKeys): void {
            $key = $this->selectionKey($selection);

            if (!isset($byKey[$key])) {
                $byKey[$key] = $selection;
                $orderedKeys[] = $key;
                return;
            }

            $existing = $byKey[$key];

            // Same response key: GraphQL requires the same field with the same
            // arguments, so anything else is a conflict rather than something to
            // merge. Checked for both sides' own selections too - a query that
            // already contradicts itself must not be printed back out with one of
            // the two silently removed.
            if ($existing instanceof FieldNode && $selection instanceof FieldNode) {
                if ($existing->name->value !== $selection->name->value
                    || $this->argumentsSignature($existing) !== $this->argumentsSignature($selection)) {
                    throw new \RuntimeException(sprintf(
                        'field "%s" is selected with different arguments on each side',
                        $key
                    ));
                }

                // The arguments match by the check above, but the rest of the node
                // does not have to: directives are carried by whichever node is
                // kept, and that is the template's.
                $kept = $fromTemplate ? $selection : $existing;
                $other = $fromTemplate ? $existing : $selection;

                if ($kept->selectionSet !== null && $other->selectionSet !== null) {
                    $kept->selectionSet = $fromTemplate
                        ? $this->mergeSelectionSets($other->selectionSet, $kept->selectionSet)
                        : $this->mergeSelectionSets($kept->selectionSet, $other->selectionSet);
                } elseif ($kept->selectionSet === null && $other->selectionSet !== null) {
                    $kept->selectionSet = $other->selectionSet;
                }

                $byKey[$key] = $kept;

                return;
            }

            // Two identical fragment spreads, or two identical inline fragments:
            // keep the one already recorded. Differing ones get distinct keys and
            // never land here.
            if ($this->sameNode($existing, $selection)) {
                return;
            }

            throw new \RuntimeException(sprintf('selection "%s" differs between the two queries', $key));
        };

        foreach ($a->selections as $selection) {
            $record($selection, false);
        }
        foreach ($b->selections as $selection) {
            $record($selection, true);
        }

        return new SelectionSetNode([
            'selections' => NodeList::create(array_map(static fn ($key) => $byKey[$key], $orderedKeys)),
        ]);
    }

    /**
     * The key a selection answers to in the response - which is what decides whether two
     * selections have to be reconciled at all.
     */
    private function selectionKey($selection): string
    {
        if ($selection instanceof FieldNode) {
            return $selection->alias->value ?? $selection->name->value;
        }

        if ($selection instanceof FragmentSpreadNode) {
            return '...' . $selection->name->value;
        }

        if ($selection instanceof InlineFragmentNode) {
            // No response key of its own: two inline fragments only collapse when
            // they are the same fragment, so the printed form is the identity.
            return '... inline ' . Printer::doPrint($selection);
        }

        return spl_object_hash($selection);
    }

    /** A field's arguments in a form two fields can be compared by, order included. */
    private function argumentsSignature(FieldNode $field): string
    {
        $arguments = [];
        foreach ($field->arguments ?? [] as $argument) {
            $arguments[$argument->name->value] = Printer::doPrint($argument->value);
        }
        ksort($arguments);

        return json_encode($arguments);
    }

    private function sameNode($a, $b): bool
    {
        return Printer::doPrint($a) === Printer::doPrint($b);
    }

    /**
     * Variable VALUES from both sides. These are the dataVar config's own
     * 'variables', not the operation's declarations: keeping one side's
     * declarations without its values would leave them unbound at execution.
     * The incoming side wins a name declared by both.
     *
     * @return array<string, mixed>|string|null in the shape the incoming config used
     */
    private function mergeVariables(mixed $existing, mixed $incoming): mixed
    {
        $decode = static function (mixed $variables): ?array {
            if ($variables === null) {
                return null;
            }
            if (is_string($variables)) {
                $decoded = json_decode($variables, true);
                return is_array($decoded) ? $decoded : null;
            }
            return is_array($variables) ? $variables : null;
        };

        $existingValues = $decode($existing);
        $incomingValues = $decode($incoming);

        if ($existingValues === null) {
            return $incoming;
        }
        if ($incomingValues === null) {
            // The incoming side declared none, so the merged shape follows the
            // existing one - which the merged operation's declarations need.
            return $existing;
        }

        $merged = array_merge($existingValues, $incomingValues);

        return is_string($incoming) ? json_encode($merged) : $merged;
    }

    /**
     * Only the fragments something in the merged operation actually spreads.
     *
     * A fragment nothing reaches is a validation error - "Fragment X is never
     * used" - and that fails the whole document, which costs the dataVar every
     * value in it. One side can easily carry a fragment its own selections no
     * longer spread; that was its own problem until the merge made it the
     * other side's too.
     *
     * @param array<string, FragmentDefinitionNode> $fragments
     * @return array<string, FragmentDefinitionNode>
     */
    private function reachableFragments(SelectionSetNode $selectionSet, array $fragments): array
    {
        $reached = [];

        $walk = function (SelectionSetNode $set) use (&$walk, &$reached, $fragments): void {
            foreach ($set->selections as $selection) {
                if ($selection instanceof FragmentSpreadNode) {
                    $name = $selection->name->value;
                    if (isset($reached[$name]) || !isset($fragments[$name])) {
                        continue;
                    }
                    $reached[$name] = $fragments[$name];
                    $walk($fragments[$name]->selectionSet);
                    continue;
                }
                if ($selection->selectionSet !== null) {
                    $walk($selection->selectionSet);
                }
            }
        };
        $walk($selectionSet);

        return $reached;
    }
}
