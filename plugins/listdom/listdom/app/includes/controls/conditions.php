<?php

class LSD_Controls_Conditions
{
    /**
     * List controls referenced by a condition.
     *
     * @param array $rule Condition rule.
     * @return array
     */
    public static function dependencies(array $rule): array
    {
        if (isset($rule['control'])) return [(string) $rule['control']];

        $dependencies = [];
        foreach (['all', 'any'] as $group)
        {
            if (!isset($rule[$group])) continue;
            foreach ($rule[$group] as $child) $dependencies = array_merge($dependencies, self::dependencies($child));
        }
        if (isset($rule['not'])) $dependencies = array_merge($dependencies, self::dependencies($rule['not']));

        return array_values(array_unique($dependencies));
    }

    /**
     * Validate canonical control settings.
     *
     * @param array $rule Condition rule.
     * @param array $ids Known control IDs.
     * @return void
     */
    public static function validate(array $rule, array $ids): void
    {
        // Validate a direct control rule before nested groups.
        if (count(array_intersect(['control', 'not', 'all', 'any'], array_keys($rule))) !== 1)
            throw new InvalidArgumentException('Condition must contain one rule.');
        if (isset($rule['control']))
        {
            if (!in_array($rule['control'], $ids, true)) throw new InvalidArgumentException('Condition references a missing control.');
            if (!in_array($rule['operator'] ?? 'eq', ['eq', 'neq', 'in', 'not_in', 'truthy'], true)) throw new InvalidArgumentException('Invalid condition operator.');
            if (($rule['operator'] ?? 'eq') !== 'truthy' && !array_key_exists('value', $rule)) throw new InvalidArgumentException('Condition value is missing.');
            if (in_array($rule['operator'] ?? 'eq', ['in', 'not_in'], true) && !is_array($rule['value'])) throw new InvalidArgumentException('Condition set must be an array.');
            return;
        }

        // Validate negation or every child in a compound rule.
        if (isset($rule['not']))
        {
            if (!is_array($rule['not'])) throw new InvalidArgumentException('Invalid negated condition.');
            self::validate($rule['not'], $ids);
            return;
        }

        foreach (['all', 'any'] as $group)
        {
            if (!isset($rule[$group])) continue;
            if (!is_array($rule[$group]) || !$rule[$group]) throw new InvalidArgumentException('Condition group is empty.');
            foreach ($rule[$group] as $child)
            {
                if (!is_array($child)) throw new InvalidArgumentException('Invalid condition child.');
                self::validate($child, $ids);
            }
            return;
        }

        throw new InvalidArgumentException('Invalid condition rule.');
    }

    /**
     * Check a condition against saved settings.
     *
     * @param array $rule Condition rule.
     * @param array $values Saved values.
     * @return bool
     */
    public static function matches(array $rule, array $values): bool
    {
        // Compare direct control values first.
        if (isset($rule['control']))
        {
            $actual = $values[$rule['control']] ?? null;
            if (is_array($actual) && array_key_exists('value', $actual)) $actual = $actual['value'];
            $expected = $rule['value'] ?? null;

            switch ($rule['operator'] ?? 'eq')
            {
                case 'eq': return $actual === $expected;
                case 'neq': return $actual !== $expected;
                case 'in': return in_array($actual, $expected, true);
                case 'not_in': return !in_array($actual, $expected, true);
                case 'truthy': return (bool) $actual;
            }
        }

        // Evaluate nested rules recursively.
        if (isset($rule['not'])) return !self::matches($rule['not'], $values);
        if (isset($rule['all']))
        {
            foreach ($rule['all'] as $child) if (!self::matches($child, $values)) return false;
            return true;
        }
        if (isset($rule['any']))
        {
            foreach ($rule['any'] as $child) if (self::matches($child, $values)) return true;
            return false;
        }

        return false;
    }

    /**
     * Reject circular control conditions.
     *
     * @param array $controls Canonical controls.
     * @return void
     */
    public static function assert_acyclic(array $controls): void
    {
        $edges = [];
        foreach ($controls as $control)
        {
            $edges[$control['id']] = isset($control['condition']) ? self::dependencies($control['condition']) : [];
        }

        $visiting = [];
        $visited = [];
        foreach (array_keys($edges) as $id) self::visit($id, $edges, $visiting, $visited);
    }

    /**
     * Check one condition dependency for cycles.
     *
     * @param string $id Identifier.
     * @param array $edges Control dependency graph.
     * @param array $visiting Current graph traversal.
     * @param array $visited Checked graph nodes.
     * @return void
     */
    private static function visit(string $id, array $edges, array &$visiting, array &$visited): void
    {
        if (isset($visited[$id])) return;
        if (isset($visiting[$id])) throw new InvalidArgumentException('Circular control dependency at ' . $id . '.');
        $visiting[$id] = true;
        foreach ($edges[$id] as $dependency) self::visit($dependency, $edges, $visiting, $visited);
        unset($visiting[$id]);
        $visited[$id] = true;
    }
}
