<?php

/** Validate scoped CSS and render saved canonical styles. */
class LSD_Controls_Style
{
    private const PROPERTIES = [
        'color', 'fill', 'background', 'background-color', 'background-image', 'background-position', 'background-repeat', 'background-size',
        'accent-color', 'border', 'border-color', 'border-bottom-color', 'border-bottom-style', 'border-radius',
        'border-width', 'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
        'border-style', 'border-top-left-radius', 'border-top-right-radius',
        'border-bottom-right-radius', 'border-bottom-left-radius',
        'box-shadow', 'text-shadow', 'font-family', 'font-size', 'font-weight',
        'font-style', 'line-height', 'letter-spacing', 'word-spacing', 'text-transform', 'text-align', 'text-decoration',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'padding-inline-end',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'margin-inline-start', 'margin-inline-end',
        'width', 'height', 'min-width', 'max-width', 'min-height', 'max-height',
        'gap', 'row-gap', 'column-gap', 'grid-template-columns', 'display', 'opacity', 'object-fit', 'aspect-ratio', 'box-sizing',
        'justify-content', 'align-items', 'flex-direction', 'flex-wrap', 'flex-shrink', 'direction', 'top', 'transform',
        'transition', 'animation', 'filter', 'overflow', 'z-index', 'outline', 'outline-offset',
        'outline-color', 'outline-style', 'outline-width',
    ];

    /**
     * Validate canonical control settings.
     *
     * @param string $property CSS property.
     * @param string $value Saved value.
     * @return void
     */
    public static function validate(string $property, string $value): void
    {
        self::property($property);

        if ($value === '' || preg_match('/[;{}<>\\x00-\\x1f]/', $value) || preg_match('/(?:expression\s*\(|url\s*\(\s*[\'\"]?\s*javascript:)/i', $value))
            throw new InvalidArgumentException('Unsafe CSS value.');
    }

    /**
     * Read the CSS property for a control.
     *
     * @param string $property CSS property.
     * @return void
     */
    public static function property(string $property): void
    {
        if (!in_array($property, self::PROPERTIES, true) && !preg_match('/^--lsd-[a-z0-9-]+$/', $property))
            throw new InvalidArgumentException('Unsupported CSS property: ' . $property);
    }

    /**
     * Return selectors for a semantic target.
     *
     * @param array $targets Semantic selectors.
     * @param string $target Semantic target key.
     * @param string $builder Builder ID.
     * @return array
     */
    public static function selectors(array $targets, string $target, string $builder): array
    {
        $visited = [];
        while (true)
        {
            if (!isset($targets[$target])) throw new InvalidArgumentException('Unknown semantic style target: ' . $target);
            if (isset($visited[$target])) throw new LogicException('Cyclic semantic style target reference: ' . $target . '.');
            $visited[$target] = true;
            if (!isset($targets[$target]['ref'])) break;
            $target = $targets[$target]['ref'];
        }
        if (empty($targets[$target][$builder])) throw new LogicException('No style target mapping for ' . $builder . '/' . $target . '.');
        foreach ($targets[$target][$builder] as $selector) self::selector($selector);
        return $targets[$target][$builder];
    }

    /**
     * Check every comma branch before it reaches a native editor or CSS renderer.
     *
     * @param string $selector
     * @return void
     */
    public static function selector(string $selector): void
    {
        if ($selector === '' || trim($selector) !== $selector) throw new InvalidArgumentException('Empty or padded CSS selector.');
        $stripped = preg_replace('/\{\{(?:WRAPPER|SELECTOR|STATE)\}\}/', '', $selector);
        if (strpos($stripped, '{{') !== false || strpos($stripped, '}}') !== false
            || preg_match('/[;{}\x00-\x1f]|\$[A-Za-z_]/', $stripped))
            throw new InvalidArgumentException('Unsupported CSS selector structure.');
        foreach (self::branches($selector) as $branch)
        {
            $branch = trim($branch);
            if (!preg_match('/^(?:\{\{(?:WRAPPER|SELECTOR)\}\}|[.#][a-zA-Z_])/', $branch))
                throw new InvalidArgumentException('CSS selector branch lacks a scoped root.');
        }
    }

    /**
     * Split selector lists without splitting :is(), :not(), or attribute values.
     *
     * @param string $selector
     * @return array
     */
    public static function branches(string $selector): array
    {
        // Track quotes and nesting while splitting selector branches.
        $branches = [];
        $start = 0;
        $depth = 0;
        $quote = '';
        $length = strlen($selector);
        for ($index = 0; $index < $length; $index++)
        {
            $character = $selector[$index];
            if ($quote !== '')
            {
                if ($character === $quote && ($index === 0 || $selector[$index - 1] !== '\\')) $quote = '';
                continue;
            }
            if ($character === '"' || $character === "'") { $quote = $character; continue; }
            if ($character === '(' || $character === '[') { $depth++; continue; }
            if ($character === ')' || $character === ']') { $depth--; continue; }
            if ($character === ',' && $depth === 0)
            {
                $branches[] = substr($selector, $start, $index - $start);
                $start = $index + 1;
            }
        }
        $branches[] = substr($selector, $start);

        return $branches;
    }

    /** Render compiled canonical style entries using decoded saved values. */
    public static function render(LSD_Controls_Registry $registry, string $widget, string $builder, array $entries, array $values, string $wrapper, array $breakpoints = [], bool $static_only = false): string
    {
        // Generate CSS only for active styles with saved values.
        $css = '';
        foreach ($entries as $entry)
        {
            $id = $entry['canonicalId'];
            $control = LSD_Controls_Mapping::native_control($registry->control($widget, $id), $entry['mapping']);
            if ($entry['recipe'] === null) continue;
            if ($static_only && empty($control['nativeEquivalents'][$builder]['preserveCss'])
                && !array_filter($entry['recipe']['declarations'], static function (array $declaration): bool
                {
                    return strpos($declaration['value'], '{{VALUE') === false;
                })) continue;
            if (isset($control['condition']) && !LSD_Controls_Conditions::matches($control['condition'], $values)) continue;
            $value = $values[$id];
            $recipe = $entry['recipe'];
            $legacy_recipe = null;
            if (isset($entry['mapping']['legacyCss']))
            {
                $legacy_control = $control;
                $legacy_control['css'] = $entry['mapping']['legacyCss'];
                unset($legacy_control['cssByBuilder']);
                $legacy_recipe = LSD_Controls_Style_Recipe::for_control($legacy_control, $registry->targets(), $builder);
            }
            if ($control['type'] === 'switch' && $value['value'] === false) continue;
            if (($value['presence'] === 'explicit' || ($static_only && $value['presence'] === 'unset'))
                && $value['value'] !== '' && $value['value'] !== null)
            {
                try
                {
                    $css .= self::css_for_value(($value['origin'] ?? '') === 'legacy' && $legacy_recipe !== null
                        ? $legacy_recipe : $recipe, $value['value'], $wrapper);
                }
                catch (\Throwable $error)
                {
                    // Keep valid responsive values when the desktop value is invalid.
                }
            }

            // Render explicit breakpoint values.
            foreach (['tablet', 'phone'] as $device)
            {
                $responsive = $value['devices'][$device] ?? null;
                if ($responsive === null || $responsive['presence'] !== 'explicit' || $responsive['value'] === '') continue;
                if (!isset($breakpoints[$device]) || !is_int($breakpoints[$device]) || $breakpoints[$device] <= 0)
                    continue;

                try
                {
                    $rule = self::css_for_value(($responsive['origin'] ?? '') === 'legacy' && $legacy_recipe !== null
                        ? $legacy_recipe : $recipe, $responsive['value'], $wrapper);
                }
                catch (\Throwable $error) { continue; }
                if ($rule !== '') $css .= '@media(max-width:' . $breakpoints[$device] . 'px){' . $rule . '}';
            }
        }

        return $css;
    }

    /** Render a scalar or native state object through one scoped recipe. */
    private static function css_for_value(array $recipe, $value, string $wrapper): string
    {
        $states = $recipe['states'] ?? ['normal'];
        if ($recipe['type'] === 'dimension' && is_array($value) && isset($value['size']) && is_numeric($value['size']))
            $value = (string) $value['size'] . ($value['unit'] ?? 'px');
        if (is_array($value) && !isset($recipe['valueShape']) && isset($value['desktop']) && is_array($value['desktop']))
            $value = $value['desktop'];
        if (is_array($value) && !isset($recipe['valueShape']) && array_intersect(array_keys($value), $states))
        {
            $css = '';
            foreach ($states as $state)
            {
                $item = $value[$state] ?? null;
                if ($item === null || $item === '' || ($recipe['type'] === 'switch' && $item === false)) continue;
                $css .= LSD_Controls_Style_Recipe::render($recipe, $item, $wrapper, $state);
            }
            return $css;
        }
        if ($recipe['type'] === 'switch' && $value === false) return '';
        return LSD_Controls_Style_Recipe::render($recipe, $value, $wrapper);
    }

}
