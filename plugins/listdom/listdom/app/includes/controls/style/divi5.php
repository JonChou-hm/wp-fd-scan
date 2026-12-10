<?php

/** Divi 5 saved-value adapter for the shared canonical CSS recipes. */
class LSD_Controls_Style_Divi5
{
    private const COMPOUND = ['typography', 'border', 'spacing'];

    /**
     * Check the recipe and its declared leaves before an artifact is written.
     *
     * @param array $recipe
     * @return void
     */
    public static function validate_recipe(array $recipe): void
    {
        // Validate compound leaves and their CSS declarations.
        $type = $recipe['type'] ?? '';
        if (!in_array($type, self::COMPOUND, true) && $type !== 'shadow') return;
        if ($type === 'shadow' && (count($recipe['declarations']) !== 1
            || ($recipe['declarations'][0]['property'] ?? '') !== 'text-shadow'))
            throw new LogicException('Divi 5 shadow codec supports text-shadow only.');
        $shape = $recipe['valueShape'] ?? [];
        $fields = [];
        foreach ($shape as $field)
        {
            if (!is_array($field) || !is_string($field['id'] ?? null) || isset($fields[$field['id']]))
                throw new LogicException('Invalid Divi 5 compound valueShape.');
            $fields[$field['id']] = true;
        }
        if (!$shape)
        {
            $leaves = [
                'typography' => ['family', 'weight', 'style', 'size', 'line_height', 'letter_spacing', 'word_spacing', 'transform', 'decoration'],
                'border' => ['style', 'color', 'top', 'right', 'bottom', 'left', 'radius', 'radius_top_left', 'radius_top_right', 'radius_bottom_right', 'radius_bottom_left'],
                'spacing' => ['top', 'right', 'bottom', 'left'],
            ];
            foreach ($leaves[$type] ?? [] as $leaf) $fields[$leaf] = true;
        }
        foreach ($recipe['declarations'] as $declaration)
        {
            if (!preg_match_all('/\{\{VALUE((?:\.[a-z][a-zA-Z0-9_-]*)*)\}\}/', $declaration['value'], $matches))
                throw new LogicException('Divi 5 compound declaration does not consume a value.');
            foreach ($matches[1] as $path)
            {
                if ($type === 'shadow' && $path === '') continue;
                if ($type === 'spacing' && $path === '' && in_array($declaration['property'], ['padding', 'margin'], true)) continue;
                $leaf = ltrim($path, '.');
                if ($leaf === '' || strpos($leaf, '.') !== false || !isset($fields[$leaf]))
                    throw new LogicException('Unsupported Divi 5 compound value leaf: ' . $leaf . '.');
            }
            $sample = preg_replace('/\{\{VALUE(?:\.[a-z][a-zA-Z0-9_-]*)*\}\}/', '0', $declaration['value']);
            \LSD_Controls_Style::validate($declaration['property'], $sample);
        }
        if ($type !== 'shadow' && !$fields) throw new LogicException('Divi 5 compound recipe has no supported value leaves.');
    }

    /**
     * Normalize the actual Divi font, border and spacing field values.
     *
     * @param array $recipe
     * @param mixed $raw
     * @return array
     */
    public static function normalize(array $recipe, $raw): array
    {
        if (!is_array($raw)) return [];
        $type = $recipe['type'];
        if ($type === 'dimension' && !empty($recipe['valueShape']))
        {
            if (is_array($raw['padding'] ?? null)) return $raw['padding'];
            if (is_array($raw['radius'] ?? null))
            {
                $radius = $raw['radius'];
                $value = [];
                foreach (['top' => 'topLeft', 'right' => 'topRight',
                    'bottom' => 'bottomRight', 'left' => 'bottomLeft'] as $side => $corner)
                    if (isset($radius[$corner])) $value[$side] = $radius[$corner];
                return $value;
            }
            return $raw;
        }
        if ($type === 'typography')
        {
            $value = $raw;
            foreach (['lineHeight' => 'line_height', 'letterSpacing' => 'letter_spacing',
                'wordSpacing' => 'word_spacing', 'capitalization' => 'transform'] as $native => $canonical)
                if (array_key_exists($native, $raw)) $value[$canonical] = $raw[$native];
            if (($raw['weight'] ?? '') === 'variable')
                $value['weight'] = $raw['weightFineTune'] ?? '400';
            if (isset($raw['style']) && is_array($raw['style']))
            {
                $styles = $raw['style'];
                $value['style'] = in_array('italic', $styles, true) ? 'italic' : 'normal';
                $lines = [];
                foreach (['underline' => 'underline', 'overline' => 'overline', 'strikethrough' => 'line-through'] as $native => $css)
                    if (in_array($native, $styles, true)) $lines[] = $css;
                $value['decoration'] = $lines ? implode(' ', $lines) : 'none';
            }
            return $value;
        }
        if ($type === 'border' || ($type === 'spacing' && self::border_recipe($recipe)))
        {
            $value = $raw;
            $styles = $raw['styles'] ?? [];
            if (is_array($styles))
            {
                $all = is_array($styles['all'] ?? null) ? $styles['all'] : [];
                if (array_key_exists('style', $all)) $value['style'] = $all['style'];
                if (array_key_exists('color', $all)) $value['color'] = $all['color'];
                if (strpos($recipe['declarations'][0]['property'], 'radius') === false)
                {
                    if (array_key_exists('width', $all)) foreach (['top', 'right', 'bottom', 'left'] as $side) $value[$side] = $all['width'];
                    foreach (['top', 'right', 'bottom', 'left'] as $side)
                        if (is_array($styles[$side] ?? null) && array_key_exists('width', $styles[$side])) $value[$side] = $styles[$side]['width'];
                }
            }
            if (isset($raw['radius']) && is_array($raw['radius']))
            {
                $radii = $raw['radius'];
                foreach (['topLeft' => 'radius_top_left', 'topRight' => 'radius_top_right',
                    'bottomRight' => 'radius_bottom_right', 'bottomLeft' => 'radius_bottom_left'] as $native => $canonical)
                    if (array_key_exists($native, $radii)) $value[$canonical] = $radii[$native];
                // Radius-only controls use the canonical four-side names.
                if ($type === 'spacing') foreach (['top' => 'topLeft', 'right' => 'topRight',
                    'bottom' => 'bottomRight', 'left' => 'bottomLeft'] as $canonical => $native)
                    if (array_key_exists($native, $radii)) $value[$canonical] = $radii[$native];
            }
            return $value;
        }
        if ($type === 'spacing')
        {
            $property = $recipe['declarations'][0]['property'];
            $group = strpos($property, 'margin') === 0 ? 'margin' : 'padding';
            $value = is_array($raw[$group] ?? null) ? $raw[$group] : $raw;
            if (!empty($value['linked']))
            {
                $linked = null;
                foreach (['top', 'right', 'bottom', 'left'] as $side)
                {
                    if (isset($value[$side]) && $value[$side] !== '')
                    {
                        $linked = $value[$side];
                        break;
                    }
                }
                if ($linked !== null) foreach (['top', 'right', 'bottom', 'left'] as $side)
                    if (!isset($value[$side]) || $value[$side] === '') $value[$side] = $linked;
            }
            return $value;
        }
        return $raw;
    }

    /**
     * Format only present, valid leaves, retaining recipe declaration order.
     *
     * @param array $recipe
     * @param mixed $raw
     * @param bool $important
     * @return string
     */
    public static function declarations(array $recipe, $raw, bool $important = false): string
    {
        // Normalize native values before resolving recipe leaves.
        $type = $recipe['type'];
        if ($type === 'shadow')
        {
            if (!is_string($raw)) return '';
            $raw = trim($raw);
            $length = '-?(?:0|[0-9]+(?:\.[0-9]+)?)(?:px|em|rem|vw|vh)?';
            $blur = '(?:0|[0-9]+(?:\.[0-9]+)?)(?:px|em|rem|vw|vh)?';
            $color = '(?:#[a-f0-9]{3,8}|[a-z-]+|rgba?\([0-9.,%\s]+\)|hsla?\([0-9.,%\s]+\)|var\(--[a-z0-9_-]+\))';
            if (!preg_match('/^(?:none|' . $length . '\s+' . $length . '(?:\s+' . $blur . ')?(?:\s+' . $color . ')?)$/i', $raw)) return '';
            $value = $raw;
        }
        else $value = self::normalize($recipe, $raw);
        if ($value === []) return '';

        // Emit only complete and valid declarations.
        $css = '';
        foreach ($recipe['declarations'] as $declaration)
        {
            if ($type === 'spacing' && in_array($declaration['property'], ['padding', 'margin'], true)
                && $declaration['value'] === '{{VALUE}}' && is_array($value))
            {
                foreach (['top', 'right', 'bottom', 'left'] as $side)
                {
                    $property = $declaration['property'] . '-' . $side;
                    $item = self::leaf($property, $value[$side] ?? null);
                    if ($item !== '') $css .= $property . ': ' . $item . ($important ? ' !important' : '') . ';';
                }
                continue;
            }

            $missing = false;
            $resolved = preg_replace_callback('/\{\{VALUE((?:\.[a-z][a-zA-Z0-9_-]*)*)\}\}/',
                static function (array $match) use ($value, $declaration, &$missing): string
                {
                    $leaf = ltrim($match[1], '.');
                    $item = $leaf === '' ? $value : ($value[$leaf] ?? null);
                    if ($item === null || $item === '' || $item === false) { $missing = true; return ''; }
                    $formatted = LSD_Controls_Style_Divi5::leaf($declaration['property'], $item);
                    if ($formatted === '') $missing = true;
                    return $formatted;
                }, $declaration['value']);
            if ($missing) continue;
            if ($important && strpos($resolved, '!important') === false) $resolved .= ' !important';
            try { \LSD_Controls_Style::validate($declaration['property'], $resolved); }
            catch (\InvalidArgumentException $error) { continue; }
            $css .= $declaration['property'] . ': ' . $resolved . ';';
        }

        return $css;
    }

    /**
     * Build the native border recipe.
     *
     * @param array $recipe Canonical CSS recipe.
     * @return bool
     */
    private static function border_recipe(array $recipe): bool
    {
        return strpos($recipe['declarations'][0]['property'] ?? '', 'border-') === 0;
    }

    /**
     * Reject invalid CSS leaves without discarding valid siblings.
     *
     * @param string $property
     * @param mixed $value
     * @return string
     */
    private static function leaf(string $property, $value): string
    {
        if (is_array($value))
        {
            if (!array_key_exists('value', $value) || !is_scalar($value['value']) || !is_string($value['unit'] ?? '')) return '';
            $value = (string) $value['value'] . $value['unit'];
        }
        if (!is_scalar($value)) return '';
        $value = trim((string) $value);
        if ($value === '') return '';
        if ($property === 'font-family') return preg_match('/^[a-z0-9 _,\'"-]+$/i', $value) || preg_match('/^var\(--[a-z0-9_-]+\)$/i', $value) ? $value : '';
        if ($property === 'font-weight') return in_array($value, ['normal', 'bold', 'bolder', 'lighter'], true)
            || (ctype_digit($value) && (int) $value >= 1 && (int) $value <= 1000) ? $value : '';
        if ($property === 'font-style') return in_array($value, ['normal', 'italic', 'oblique'], true) ? $value : '';
        if ($property === 'text-transform') return in_array($value, ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? $value : '';
        if ($property === 'text-decoration') return preg_match('/^(?:none|underline|overline|line-through)(?: (?:underline|overline|line-through))*$/', $value) ? $value : '';
        if ($property === 'border-style') return in_array($value, ['none', 'solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset'], true) ? $value : '';
        if ($property === 'border-color') return \LSDPACDIV\Divi5\ModuleServices::format_style_value($value, 'color');
        if ($property === 'line-height' && preg_match('/^-?(?:0|[0-9]+(?:\.[0-9]+)?)$/', $value)) return $value;
        if (preg_match('/^(?:padding|margin|border-(?:top|right|bottom|left)-(?:width|radius)|border-(?:top|bottom)-(?:left|right)-radius|border-radius|font-size|line-height|letter-spacing|word-spacing)/', $property))
        {
            if (!preg_match('/^-?(?:0|[0-9]+(?:\.[0-9]+)?)(?:px|em|rem|%|vw|vh|vmin|vmax|dvw|dvh|ch|ex|pt|pc|cm|mm|in|q)?$/i', $value)) return '';
            if (preg_match('/^(?:padding|border-|font-size)/', $property) && (float) $value < 0) return '';
            return preg_match('/^-?(?:0|[0-9]+(?:\.[0-9]+)?)$/', $value) && (float) $value !== 0.0 ? $value . 'px' : $value;
        }
        return $value;
    }
}
