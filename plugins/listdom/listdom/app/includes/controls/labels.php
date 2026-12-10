<?php

class LSD_Controls_Labels
{
    /**
     * Use the text domain of the native editor that displays a control.
     *
     * @param string $builder
     * @return string
     */
    public static function domain(string $builder): string
    {
        switch ($builder)
        {
            case 'elementor': return 'listdom-elementor';
            case 'bricks': return 'listdom-bricks';
            case 'divi4':
            case 'divi5': return 'listdom-divi';
            default: return 'listdom';
        }
    }

    /**
     * Translate a label at the native editor display boundary.
     *
     * @param array $label
     * @return string
     */
    public static function text(array $label): string
    {
        // Translate the base label.
        $text = (string) ($label['text'] ?? '');
        $domain = (string) ($label['domain'] ?? 'listdom');
        if (!empty($label['escapeHtml']) && function_exists('esc_html__')) $text = esc_html__($text, $domain);
        elseif (!empty($label['escapeAttr']) && function_exists('esc_attr__')) $text = esc_attr__($text, $domain);
        elseif (function_exists('__')) $text = __($text, $domain);
        if (empty($label['format'])) return $text;

        // Insert translated format parts.
        $args = [];
        foreach ($label['format'] as $part)
        {
            $value = self::text(['domain' => $domain, 'escapeHtml' => !empty($label['escapeHtml']),
                'escapeAttr' => !empty($label['escapeAttr'])] + $part);
            $args[] = ($part['tag'] ?? '') === 'strong' ? '<strong>' . $value . '</strong>' : $value;
        }

        return vsprintf($text, $args);
    }

    /**
     * Translate choice labels without changing saved option values.
     *
     * @param array $options
     * @param string $domain
     * @param bool $escapeHtml
     * @return array
     */
    public static function options(array $options, string $domain, bool $escapeHtml = false): array
    {
        $translated = [];
        foreach ($options as $value => $label)
        {
            $base = ['domain' => $domain];
            if ($escapeHtml) $base['escapeHtml'] = true;
            $translated[$value] = self::text(is_array($label) ? array_merge($base, $label) : ['text' => $label] + $base);
        }
        return $translated;
    }

    /**
     * Translate visible native field overrides while retaining their machine keys.
     *
     * @param array $field
     * @param string $domain
     * @param bool $escapeHtml
     * @return array
     */
    public static function field(array $field, string $domain, bool $escapeHtml = false): array
    {
        // Translate visible field text.
        foreach (['label', 'description', 'placeholder', 'title'] as $key)
        {
            if (!is_string($field[$key] ?? null) || $field[$key] === '') continue;
            $label = ['text' => $field[$key], 'domain' => $domain];
            if ($key === 'placeholder') $label['escapeAttr'] = true;
            elseif ($escapeHtml) $label['escapeHtml'] = true;
            $field[$key] = self::text($label);
        }
        // Translate nested fields and choices.
        if (isset($field['fields']) && is_array($field['fields']))
        {
            foreach ($field['fields'] as $key => $part)
                if (is_array($part)) $field['fields'][$key] = self::field($part, $domain, $escapeHtml);
        }
        if (isset($field['options']) && is_array($field['options']))
        {
            foreach ($field['options'] as $key => $option)
            {
                if (is_string($option)) $field['options'][$key] = self::text(['text' => $option, 'domain' => $domain, 'escapeHtml' => $escapeHtml]);
                elseif (is_array($option)) $field['options'][$key] = self::field($option, $domain, $escapeHtml);
            }
        }

        return $field;
    }
}
