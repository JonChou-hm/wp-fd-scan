<?php

/** Complete CSS declarations and their native inner-element selectors. */
class LSD_Controls_Style_Recipe
{
    /**
     * Resolve a complete CSS recipe for a builder target.
     *
     * @param array $control
     * @param array $targets
     * @param string $builder
     * @return array
     */
    public static function for_control(array $control, array $targets, string $builder): array
    {
        // Keep the block editor's compound value shape separate from native builder codecs.
        if ($builder === 'block' && isset($control['nativeFormat']['block']['valueShape']))
            $control['valueShape'] = $control['nativeFormat']['block']['valueShape'];

        $name = $control['id'];
        if (empty($control['target'])) throw new LogicException('Style control has no semantic target: ' . $name . '.');
        $selectors = LSD_Controls_Style::selectors($targets, $control['target'], $builder);
        $css = $control['cssByBuilder'][$builder] ?? ($control['css'] ?? null);
        if (!is_array($css)) throw new LogicException('Style control has no complete CSS recipe: ' . $name . '.');

        if (isset($css['variants']))
        {
            if (!is_array($css['variants']) || array_diff(array_keys($css['variants']), array_keys($control['options'] ?? [])))
                throw new InvalidArgumentException('Invalid CSS choice variants for ' . $name . '.');
            $declarations = reset($css['variants']);
            foreach ($css['variants'] as $variant)
            {
                if (!is_array($variant) || !$variant) throw new InvalidArgumentException('Empty CSS choice variant for ' . $name . '.');
                foreach ($variant as $declaration)
                {
                    if (!is_string($declaration['property'] ?? null) || !is_string($declaration['value'] ?? null))
                        throw new InvalidArgumentException('Invalid CSS choice declaration for ' . $name . '.');
                    LSD_Controls_Style::validate($declaration['property'], $declaration['value']);
                }
            }
        }
        elseif (isset($css['property'])) $declarations = [['property' => $css['property'], 'value' => $css['value'] ?? '{{VALUE}}']];
        else $declarations = $css['declarations'] ?? null;
        if (!is_array($declarations) || !$declarations) throw new LogicException('Style control has no complete CSS recipe: ' . $name . '.');

        // Validate every declaration before a builder can use the recipe.
        $uses_value = false;
        foreach ($declarations as $declaration)
        {
            if (!is_array($declaration) || !is_string($declaration['property'] ?? null) || !is_string($declaration['value'] ?? null))
                throw new InvalidArgumentException('Invalid CSS declaration for ' . $name . '.');
            LSD_Controls_Style::property($declaration['property']);

            if (preg_match_all('/\{\{VALUE((?:\.[a-z][a-zA-Z0-9_-]*)*)\}\}/', $declaration['value'], $paths))
            {
                $uses_value = true;
                foreach ($paths[1] as $path)
                {
                    $shape = $control['valueShape'] ?? null;
                    if ($path === '' && $shape !== null)
                        throw new InvalidArgumentException('Structured CSS recipe needs a named value leaf: ' . $name . '.');
                    if ($shape === null) continue;
                    foreach (array_filter(explode('.', $path)) as $part)
                    {
                        if (!is_array($shape)) throw new InvalidArgumentException('CSS recipe value path crosses a scalar field: ' . $name . '.');
                        $field = null;
                        foreach ($shape as $candidate) if ($candidate['id'] === $part) { $field = $candidate; break; }
                        if ($field === null) throw new InvalidArgumentException('Unknown CSS recipe value leaf: ' . $name . '/' . $part . '.');
                        $shape = $field['valueShape'] ?? null;
                    }
                }
            }
            $sample = preg_replace('/\{\{VALUE(?:\.[a-z][a-zA-Z0-9_-]*)*\}\}/', 'value', $declaration['value']);
            if (strpos($sample, '{{') !== false) throw new InvalidArgumentException('Unknown CSS recipe placeholder: ' . $name . '.');
            LSD_Controls_Style::validate($declaration['property'], $sample);
        }
        if (!$uses_value && $control['type'] !== 'switch' && !isset($css['variants']))
            throw new InvalidArgumentException('CSS recipe must consume the control value: ' . $name . '.');

        $recipe = [
            'target' => $control['target'],
            'type' => $control['type'],
            'selectors' => $selectors,
            'declarations' => $declarations,
            'states' => $control['states'] ?? ['normal'],
            'devices' => $control['responsive'] ?? ['desktop'],
        ];
        if (isset($control['valueShape'])) $recipe['partial'] = true;
        if (isset($control['valueShape'])) $recipe['valueShape'] = $control['valueShape'];
        if (isset($css['variants'])) $recipe['variants'] = $css['variants'];
        return $recipe;
    }

    /**
     * Format each declaration for a native style field.
     *
     * @param array $recipe
     * @return array
     */
    public static function declarations(array $recipe): array
    {
        $lines = [];
        foreach ($recipe['declarations'] as $declaration) $lines[] = $declaration['property'] . ': ' . $declaration['value'] . ';';

        return $lines;
    }

    /**
     * Render scalar or named structured values against a verified inner target.
     *
     * @param array $recipe
     * @param mixed $value
     * @param string $wrapper
     * @param ?string $state
     * @return string
     */
    public static function render(array $recipe, $value, string $wrapper, ?string $state = null): string
    {
        if (!preg_match('/^[.#][a-zA-Z0-9_.#-]+$/', $wrapper))
            throw new InvalidArgumentException('CSS recipe needs a safe wrapper selector.');
        $state = $state ?? ($recipe['states'][0] ?? 'normal');
        $states = ['normal' => '', 'hover' => ':hover', 'focus' => ':focus', 'active' => ':active', 'disabled' => ':disabled', 'invalid' => ':invalid', 'success' => '.success', 'error' => '.error'];
        if (!array_key_exists($state, $states) || !in_array($state, $recipe['states'] ?? ['normal'], true))
            throw new InvalidArgumentException('CSS recipe does not support state: ' . $state . '.');
        $body = '';

        $declarations = isset($recipe['variants']) ? ($recipe['variants'][$value] ?? []) : $recipe['declarations'];
        foreach ($declarations as $declaration)
        {
            // A compound editor saves only the leaves the user changed.
            if (!empty($recipe['partial']) && is_array($value) && preg_match_all('/\{\{VALUE((?:\.[a-z][a-zA-Z0-9_-]*)*)\}\}/', $declaration['value'], $parts))
            {
                $missing = false;
                foreach ($parts[1] as $path)
                {
                    $item = $value;
                    foreach (array_filter(explode('.', $path)) as $part)
                    {
                        if (!is_array($item) || !array_key_exists($part, $item)) { $missing = true; break; }
                        $item = $item[$part];
                    }
                    if ($missing || $item === '') { $missing = true; break; }
                }
                if ($missing) continue;
            }
            $resolved = preg_replace_callback('/\{\{VALUE((?:\.[a-z][a-zA-Z0-9_-]*)*)\}\}/', static function (array $match) use ($value): string
            {
                $item = $value;
                foreach (array_filter(explode('.', $match[1])) as $part)
                {
                    if (!is_array($item) || !array_key_exists($part, $item)) throw new InvalidArgumentException('CSS recipe value is missing ' . $part . '.');
                    $item = $item[$part];
                }
                if (!is_scalar($item)) throw new InvalidArgumentException('CSS recipe needs scalar leaf values.');
                return trim((string) $item);
            }, $declaration['value']);
            LSD_Controls_Style::validate($declaration['property'], $resolved);
            $body .= $declaration['property'] . ':' . $resolved . ';';
        }
        if ($body === '') return '';
        $css = '';

        // Apply the complete declaration set to each verified inner target.
        foreach ($recipe['selectors'] as $selector)
        {
            if (count($recipe['states'] ?? ['normal']) > 1 && strpos($selector, '{{STATE}}') === false)
                throw new LogicException('Multi-state CSS recipes need an explicit state selector.');
            LSD_Controls_Style::selector($selector);
            $branches = [];
            foreach (LSD_Controls_Style::branches($selector) as $branch)
            {
                $branch = trim($branch);
                // Divi 5 stores inner selectors without a wrapper token. Scope them
                // when the shared PHP renderer emits CSS for a specific module.
                if (strpos($branch, '{{WRAPPER}}') === false && strpos($branch, '{{SELECTOR}}') === false)
                    $branch = $wrapper . ' ' . $branch;
                $branches[] = str_replace(['{{WRAPPER}}', '{{SELECTOR}}', '{{STATE}}'], [$wrapper, $wrapper, $states[$state]], $branch);
            }
            $selector = implode(', ', $branches);
            if (preg_match('/[{};\x00-\x1f]/', $selector)) throw new InvalidArgumentException('Unsafe CSS recipe selector.');
            $css .= $selector . '{' . $body . '}';
        }

        return $css;
    }
}
