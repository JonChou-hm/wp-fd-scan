<?php

namespace Builderius\Bundle\ComponentBundle\Twig;

/**
 * Hands a component's rendering condition to the loop when its answer depends
 * on the row.
 *
 * A Collection renders by Mustache, not by Twig. The rows arrive as JSON in
 * `data-content`, the children sit in a `<template>`, and
 * DataContentModulesFinalHtmlRenderingEventListener clones that template once
 * per row and fills in the `{{ field }}` placeholders - all of it on the FINAL
 * html, after Twig has finished. So a component property connected to a row
 * field is still the literal string `{{ field }}` for the whole Twig pass.
 *
 * A rendering condition is decided DURING that pass, once, before the first row
 * exists: the compiled component carries
 *
 *     [% if builderius_visibility_condition("(compare_dynamic_data(
 *         \"[^builderius_data_var_escaped('props.text')|raw^]\", \"\", \"is_not_empty\"
 *     ))") == true %]<div class="box">…</div>[% endif %]
 *
 * and by the time that runs, the token has resolved to `{{ text }}`. The
 * condition therefore asks whether the string `{{ text }}` is empty. It is not,
 * so the answer is yes for every row - including the blank ones. Measured on a
 * two-row fixture where the second row's field is empty: both boxes rendered,
 * the second one holding an empty paragraph.
 *
 * There is no answering it at Twig time, because there is no row yet. So the
 * guard is moved to where the rows are: `data-condition`, the attribute
 * MustacheTemplateRenderingHelper turns into a conditional partial
 * (`{{> <expression> ? "<partial>" : ""}}`), evaluated per row against the row's
 * own context by the same expression language. That is the mechanism Builderius
 * already uses for a plain module inside a Collection - LoopElementConditionsBuilder
 * writes the attribute, and ActionsForModSettings deletes the Twig-time
 * `visibilityCondition` from a module that moves into a loop. A module inside a
 * COMPONENT had no way to reach it: a component is authored once and may be
 * placed inside a loop or outside it, so the decision cannot be made when the
 * condition is written. It can be made here, where the instance's properties
 * are known.
 *
 * The expression produced is byte-for-byte what the loop-conditions builder
 * produces for the same rule - `formatArgument()` in shouldModRenderCheckFn.js
 * strips the braces off a `{{ ... }}` value and leaves everything else quoted -
 * so this adds no new shape for the engine to understand.
 *
 * WHAT IS LEFT ALONE. A condition whose values all resolved to real data is
 * already correct and is not touched. A condition this cannot read in full - a
 * placeholder that is not a whole argument, a guarded body that is not a single
 * element (a nested component, say), an unbalanced guard - keeps its Twig form,
 * which is what happens today. So every case this does not improve, it does not
 * change either.
 */
final class LoopAwareComponentConditions
{
    private const GUARD = '[% if builderius_component_visibility_condition(';
    private const IF_OPEN = '[% if ';
    private const ENDIF = '[% endif %]';

    /**
     * The guard's opening tag, with the condition as its last quoted argument.
     *
     * `head` is greedy on purpose: the properties argument before the condition
     * is JSON on the legacy path and can itself contain `,"`, so the condition
     * is found by taking the LAST one rather than the first.
     */
    private const OPENING = '~^\[% if builderius_component_visibility_condition\('
        . '(?P<head>.*),\s*"(?P<cond>(?:\\\\"|[^"])*)"\) == true %\]~s';

    /** A whole argument that is nothing but one Mustache placeholder. */
    private const QUOTED_PLACEHOLDER = '~"\{\{\{?\s*([A-Za-z_][\w.]*)\s*\}?\}\}"~';

    public static function defer(string $html): string
    {
        if (!str_contains($html, self::GUARD)) {
            return $html;
        }

        $offset = 0;

        while (false !== ($start = strpos($html, self::GUARD, $offset))) {
            $rewritten = self::rewriteOne($html, $start);

            if (null === $rewritten) {
                // Leave this guard as it is and carry on past it, so one guard
                // nobody can read does not stop the next one being deferred.
                $offset = $start + strlen(self::GUARD);
                continue;
            }

            [$html, $offset] = $rewritten;
        }

        return $html;
    }

    /**
     * @return array{0: string, 1: int}|null the new html and where to look next
     */
    private static function rewriteOne(string $html, int $start): ?array
    {
        $tagEnd = strpos($html, ') == true %]', $start);
        if (false === $tagEnd) {
            return null;
        }
        $tagEnd += strlen(') == true %]');

        if (!preg_match(self::OPENING, substr($html, $start, $tagEnd - $start), $guard)) {
            return null;
        }

        $expression = self::rowExpression($guard['cond']);
        if (null === $expression) {
            return null;
        }

        $bodyEnd = self::matchingEndif($html, $tagEnd);
        if (null === $bodyEnd) {
            return null;
        }

        $body = self::withCondition(substr($html, $tagEnd, $bodyEnd - $tagEnd), $expression);
        if (null === $body) {
            return null;
        }

        return [
            substr($html, 0, $start) . $body . substr($html, $bodyEnd + strlen(self::ENDIF)),
            // Carry on from where this guard WAS, not from past the body it
            // guarded: a conditioned element can hold another one, and jumping
            // over the body left every nested guard behind. The guard here is
            // gone now, so the next search cannot find it again.
            $start
        ];
    }

    /**
     * The condition as an expression over the ROW, or null if it does not need
     * deferring or cannot be read.
     */
    private static function rowExpression(string $condition): ?string
    {
        // Twig delivered the condition as a double-quoted string, so its own
        // quotes arrive escaped.
        $condition = str_replace('\\"', '"', $condition);

        if (!str_contains($condition, '{{')) {
            // Every value resolved. The Twig-time answer is the right one.
            return null;
        }

        $expression = preg_replace(self::QUOTED_PLACEHOLDER, '$1', $condition);

        if (null === $expression || str_contains($expression, '{{')) {
            // A placeholder that is not a whole argument - inside a longer
            // string, or with something this does not recognise around it.
            // Rather than guess at what the author meant, leave it.
            return null;
        }

        return $expression;
    }

    /**
     * Put the expression on the guarded element.
     *
     * The body is one module's output, so one element - but not always: a
     * conditioned Component module is a `builderius_component_html_content`
     * call, with no tag of its own to carry the attribute. Those keep the Twig
     * guard.
     */
    private static function withCondition(string $body, string $expression): ?string
    {
        if (!preg_match('~^(\s*)<([a-zA-Z][\w:-]*)~', $body, $open)) {
            return null;
        }

        $attribute = sprintf(' data-condition="%s"', htmlspecialchars($expression, ENT_QUOTES));
        $insertAt = strlen($open[0]);

        return substr($body, 0, $insertAt) . $attribute . substr($body, $insertAt);
    }

    /**
     * The `[% endif %]` that closes the guard, counting the ones in between.
     *
     * A conditioned module can hold another conditioned module, and taking the
     * first `[% endif %]` would cut the body in half.
     */
    private static function matchingEndif(string $html, int $from): ?int
    {
        $depth = 1;
        $at = $from;

        while (true) {
            $nextIf = strpos($html, self::IF_OPEN, $at);
            $nextEndif = strpos($html, self::ENDIF, $at);

            if (false === $nextEndif) {
                return null;
            }

            if (false !== $nextIf && $nextIf < $nextEndif) {
                $depth++;
                $at = $nextIf + strlen(self::IF_OPEN);
                continue;
            }

            $depth--;
            if (0 === $depth) {
                return $nextEndif;
            }
            $at = $nextEndif + strlen(self::ENDIF);
        }
    }
}
