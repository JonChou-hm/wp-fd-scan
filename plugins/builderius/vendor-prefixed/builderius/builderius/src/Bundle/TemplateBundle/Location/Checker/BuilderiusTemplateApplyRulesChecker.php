<?php

namespace Builderius\Bundle\TemplateBundle\Location\Checker;

use Builderius\Bundle\TemplateBundle\Location\BuilderiusTemplateLocationInterface;
use Builderius\Bundle\TemplateBundle\Location\Registry\BuilderiusTemplateLocationsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class BuilderiusTemplateApplyRulesChecker
{
    /**
     * Operator name -> comparison. `is`/`is_not` were already aliases here;
     * `equal`/`not_equal` join them, for a specific reason.
     *
     * Builderius ships two condition vocabularies. Module rendering conditions
     * say `equal`/`not_equal` (modules_rendering_conditions.yml). Location
     * conditions say `equals`/`not_equals` — every one of them, no exceptions.
     * Anyone moving between the two gets it wrong eventually, and a location
     * rule written with the other family's spelling was stored, read back
     * unchanged, and then matched nothing at all.
     *
     * So: strict on the way in, forgiving on the way out. The builder now
     * refuses to SAVE an operator a condition does not declare, naming the ones
     * it does; but a rule already sitting in someone's database with the other
     * spelling does what its author plainly meant, instead of staying inert.
     */
    const OPERATORS = [
        'is' => '==',
        'is_not' => '!=',
        'equals' => '==',
        'not_equals' => '!=',
        'equal' => '==',
        'not_equal' => '!=',
        'greater_than' => '>',
        'less_than' => '<',
        'greater_equal' => '>=',
        'less_equal' => '<='
    ];

    public function __construct(
        private BuilderiusTemplateLocationsRegistryInterface $locationsRegistry,
        private ExpressionLanguage $expressionLanguage,
        private ConfigVersions $configVersions
    ) {}

    /**
     * @throws \Exception
     */
    public function checkApplyRule(array $applyRuleConfig): bool
    {
        if (empty($applyRuleConfig)) {
            return false;
        }

        if (!$this->configVersions->isSatisfied($applyRuleConfig['version'] ?? null)) {
            return false;
        }

        // Fetch the location from the registry
        $locationName = $applyRuleConfig['location'] ?? null;
        if (!is_string($locationName) || $locationName === '') {
            return false;
        }

        $location = $this->locationsRegistry->getLocation($locationName);
        if (!$location) {
            return false;
        }

        // Generate expression for location and conditions
        $expression = $this->buildExpression($location, $applyRuleConfig['conditions'] ?? []);

        // false = a rule was present but could not be compiled. Fail CLOSED:
        // see buildConditionExpression for why the alternative is worse.
        if ($expression === false || !$expression) {
            return false;
        }

        /*
         * ONE BAD RULE MUST NOT TAKE DOWN THE SITE.
         *
         * Every request evaluates the apply rules of EVERY template, so an
         * expression that throws is not scoped to the template that owns it —
         * it white-screens the whole install, the builder included, leaving no
         * way in to fix the rule that caused it. A rule that cannot be
         * evaluated simply does not match.
         */
        try {
            return (bool)$this->expressionLanguage->evaluate($expression, $this->getExpressionContext());
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf(
                    'Builderius: apply rule for location "%s" could not be evaluated (%s). Expression: %s',
                    $locationName,
                    $e->getMessage(),
                    $expression
                ));
            }

            return false;
        }
    }

    private function getExpressionContext(): array
    {
        global $wp_query;
        return [
            'query' => $wp_query,
            'user' => wp_get_current_user()
        ];
    }

    /**
     * @return string|false Expression, or false when a rule could not be compiled.
     */
    private function buildExpression(BuilderiusTemplateLocationInterface $location, array $conditions): string|false
    {
        $locationExpression = $location->getExpression();

        // Build the (possibly nested) condition expression
        $conditionExpression = $this->buildConditionExpression($location, $conditions);

        // A rule existed but would not compile — do not fall back to the bare
        // location expression, which would apply this template to every URL in
        // the location.
        if ($conditionExpression === false) {
            return false;
        }

        // If there are no conditions, just return the location expression
        if (!$conditionExpression) {
            return $locationExpression;
        }

        // Combine location and condition(s) - wrap location expression in parentheses for proper precedence
        return "(({$locationExpression}) && {$conditionExpression})";
    }

    /**
     * Recursively builds condition expressions (AND/OR structure).
     *
     * Three outcomes, and the distinction matters:
     *   null   - there are no conditions; the location expression alone applies
     *   false  - a condition EXISTS but will not compile
     *   string - the compiled condition
     *
     * Dropping an uncompilable rule and carrying on is the dangerous option: if
     * every rule drops, the caller is handed the bare location expression and
     * the template silently applies to every URL in that location. One field
     * report had a single page template rendering on four unrelated pages that
     * way. An unusable condition means "does not match".
     *
     * @return string|false|null
     */
    private function buildConditionExpression(
        BuilderiusTemplateLocationInterface $location,
        array $conditions
    ): string|false|null {
        $rules = $conditions['rules'] ?? [];
        if (empty($rules)) {
            return null;
        }

        $logic = strtolower($conditions['condition'] ?? 'and');
        $subExprs = [];

        foreach ($rules as $rule) {
            if (isset($rule['rules'])) {
                // Nested condition group
                $expr = $this->buildConditionExpression($location, $rule);
                if ($expr === false) {
                    return false;
                }
                if ($expr) {
                    $subExprs[] = "({$expr})";
                }
            } else {
                // Single rule
                $conditionName = $rule['name'] ?? null;
                $locationCondition = $conditionName !== null ? $location->getCondition($conditionName) : null;
                if (!$locationCondition) {
                    return false;
                }

                $operator = $rule['operator'] ?? '';
                /*
                 * `value` is what the builder writes. `argument` is what the
                 * MCP tool wrote for a long time, and those rules are sitting in
                 * production configs right now: reading only `value` left them
                 * null, which prepareArgument stringified to "" and spliced into
                 * the expression as `split(, ",")` — a SyntaxError on every
                 * request. Read both, so a rule someone already saved does what
                 * they meant.
                 */
                $argument = $rule['value'] ?? $rule['argument'] ?? null;

                // Build the expression - now much simpler
                $expr = $this->buildSingleConditionExpression($locationCondition, $operator, $argument);
                if ($expr === null) {
                    return false;
                }
                $subExprs[] = "({$expr})";
            }
        }

        // Join subexpressions with correct logical operator
        if (empty($subExprs)) {
            return null;
        }
        $joiner = ($logic === 'or') ? ' || ' : ' && ';
        return implode($joiner, $subExprs);
    }

    /**
     * Build a single condition expression - much simpler now
     */
    private function buildSingleConditionExpression($locationCondition, string $operator, $argument): ?string
    {
        // Check if condition has a custom expression for this operator
        $customExpression = $locationCondition->getOperatorExpression($operator);
        if ($customExpression) {
            if (!$this->hasUsableArgument($customExpression, $argument)) {
                return null;
            }

            // Replace argument placeholder in custom expression
            return str_replace('argument', $this->prepareArgument($argument, $operator), $customExpression);
        }

        // Fall back to simple operator mapping for basic conditions
        $simpleOperator = self::OPERATORS[$operator] ?? null;
        if ($simpleOperator) {
            $baseExpression = $locationCondition->getExpression();
            if (!$this->hasUsableArgument($baseExpression, $argument)) {
                return null;
            }

            return str_replace(
                ['operator', 'argument'],
                [$simpleOperator, $this->prepareArgument($argument, $operator)],
                $baseExpression
            );
        }

        // No expression found
        return null;
    }

    /**
     * Does this expression need an argument, and did we get one?
     *
     * An expression template that mentions `argument` has a hole in it, and
     * prepareArgument fills it with `(string)null` — an EMPTY, UNQUOTED token.
     * That is what produced `query.post.ID == )` and `split(, ",")` on a live
     * site: a SyntaxError thrown while evaluating EVERY template on EVERY
     * request, which white-screens the install and the builder with it.
     *
     * Only null is rejected, not the empty string: `''` is is_string(), so it
     * quotes to `== ""` and is a perfectly valid rule someone may have meant.
     * Operators that take no argument (exists, empty and friends) carry
     * expressions with no placeholder, so they never reach this check.
     */
    private function hasUsableArgument(string $expression, $argument): bool
    {
        if (!str_contains($expression, 'argument')) {
            return true;
        }

        return $argument !== null && !is_array($argument) && !is_object($argument);
    }

    /**
     * Quote an argument for the expression, unless it is a number being compared.
     *
     * A numeric comparison has to reach the expression BARE - `... > 10`, not `... > "10"`
     * - so the comparison operators were exempted from quoting altogether. That is right
     *   only while the argument really is a number.
     *
     * `post_meta` and `url_parameter` compare numerically through a helper that takes
     * `key:value` as ONE string: `post_meta_compare_numeric(query.post.ID, argument, ">")`.
     * Unquoted, that compiled to
     *
     *     post_meta_compare_numeric(query.post.ID, matrix_rating:50, ">")
     *
     * which is not valid expression syntax. The SyntaxError was caught upstream and the
     * rule evaluated FALSE, so "post meta rating greater than 50" applied to nothing at
     * all, with no error anywhere - found by the condition matrix in BLDR-422.
     *
     * So the exemption now follows the ARGUMENT rather than the operator's name: a numeric
     * string still goes in bare, and everything else is quoted as it always was.
     */
    private function prepareArgument($argument, string $operator): string
    {
        // Handle boolean values
        if (is_bool($argument)) {
            return $argument ? 'true' : 'false';
        }

        $comparison = in_array($operator, ['greater_than', 'less_than', 'greater_equal', 'less_equal'], true);

        if (is_string($argument)) {
            if ($comparison && is_numeric($argument)) {
                return $argument;
            }

            return '"' . addslashes($argument) . '"';
        }

        return (string)$argument;
    }
}