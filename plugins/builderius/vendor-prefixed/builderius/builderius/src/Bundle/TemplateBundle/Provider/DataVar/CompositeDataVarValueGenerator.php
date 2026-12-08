<?php

namespace Builderius\Bundle\TemplateBundle\Provider\DataVar;

class CompositeDataVarValueGenerator implements DataVarValueGeneratorInterface
{
    /**
     * @var DataVarValueGeneratorInterface[]
     */
    private array $generators = [];

    /**
     * Names currently being resolved, so a dependency that leads back to one of
     * them is not followed again.
     *
     * @var array<string, true>
     */
    private array $resolving = [];

    public function addGenerator(DataVarValueGeneratorInterface $generator): static
    {
        $this->generators[$generator->getType()] = $generator;

        return $this;
    }

    public function getType(): string
    {
        return true;
    }

    public function getDependsOnDataVars(array $dataVarConfig): array
    {
        return [];
    }

    /**
     * Resolves one dataVar, and whatever it depends on, once each.
     *
     * Two guards, and they are not the same guard. A dataVar that has already
     * been resolved is not resolved again - tested with array_key_exists rather
     * than isset, because a query that failed resolves to NULL and isset() reads
     * that as "not resolved yet". Every dependent then re-ran it: a query that
     * cannot execute got executed once per reference, each one failing and
     * logging, when the first answer was already final.
     *
     * And a dataVar is not followed into itself. The dependency graph comes from
     * the [[...]] references inside the queries, which nothing validates as
     * acyclic, so `a` referencing `b` referencing `a` recursed until the request
     * ran out of memory. A name already being resolved is left as it is; the
     * reference to it substitutes empty, which is what any unresolvable
     * reference does.
     */
    public function generateValue(string $dataVarName, array $dataVarsConfigs, array $dataVarsValues): array
    {
        if (array_key_exists($dataVarName, $dataVarsValues)) {
            return $dataVarsValues;
        }
        if (isset($this->resolving[$dataVarName])) {
            error_log(sprintf(
                '[Builderius] data variable "%s" depends on itself, directly or through another; '
                . 'the reference back to it resolves empty',
                $dataVarName
            ));

            return $dataVarsValues;
        }
        if (isset($dataVarsConfigs[$dataVarName])) {
            $dataVarConfig = $dataVarsConfigs[$dataVarName];
            $dataVarType = $dataVarConfig['type'];
            if (isset($this->generators[$dataVarType])) {
                $generator = $this->generators[$dataVarType];
                $this->resolving[$dataVarName] = true;
                try {
                    $dependsOnDataVars = $generator->getDependsOnDataVars($dataVarConfig);
                    if (!empty($dependsOnDataVars)) {
                        foreach ($dependsOnDataVars as $dependsOnDataVarName) {
                            $dataVarsValues = $this->generateValue(
                                $dependsOnDataVarName,
                                $dataVarsConfigs,
                                $dataVarsValues
                            );
                        }
                    }
                    $dataVarsValues = $generator->generateValue(
                        $dataVarName,
                        $dataVarsConfigs,
                        $dataVarsValues
                    );
                } finally {
                    unset($this->resolving[$dataVarName]);
                }
            } else {
                $dataVarsValues[$dataVarConfig['name']] = $dataVarConfig['value'];
            }
        }

        return $dataVarsValues;
    }
}