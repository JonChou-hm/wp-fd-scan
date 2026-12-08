<?php

namespace Plainwork\UiWordPress;

class Html
{
    public static function allowedTags(): array
    {
        $all = [
            'class' => [],
            'title' => [],
            'style' => [],
            'data-pw-id' => [],
            'data-pw-home' => [],
            'data-pw-prd' => [],
            'data-pw-ver' => [],
            'data-pw-lic' => [],
            'data-pw-debug' => [],
            'id' => [],

        // vue
            'v-effect' => [],
            'v-if' => [],
            'v-else' => [],
            'v-else-if' => [],
            'v-for' => [],
            'v-model' => [],
            'v-bind' => [],
            'v-on' => [],
            '@click' => [],
            '@submit' => [],
            '@change' => [],
        ];

        $allInput = $all + [
            'type' => [],
            'form' => [],
            'value' => [],
            'name' => [],
            'checked' => [],
            'required' => [],
            'disabled' => [],
            'readonly' => [],
            'placeholder' => [],
            'aria-invalid' => [],
            'size' => [],
        ];

        return [
            'html' => ['xmlns' => []],
            'doctype' => [],
            'head' => [],
            'link' => ['rel' => [], 'type' => [], 'href' => []],
            'meta' => ['http-equiv' => [], 'content' => [], 'name' => []],
            'title' => [],
            'body' => [],
            'details' => $all,
            'summary' => $all,

            'a' => $all + ['href' => [], 'target' => []],
            'del' => $all,
            'div' => $all + ['data-pw-path-param-name' => [], 'data-pw-layout-param-name' => []],
            'span' => $all,
            'caption' => $all,
            'fieldset' => [],
            'table' => $all + ['border' => []],
            'thead' => $all,
            'tbody' => $all,
            'tfoot' => $all,
            'img' => $all + ['src' => [], 'srcset' => [], 'height' => [], 'width' => [], 'loading' => [], 'decoding' => []],
            'b' => $all,
            'br' => [],
            'dl' => $all,
            'dt' => $all,
            'dd' => $all,
            'tr' => $all,
            'td' => $all + ['colspan' => [], 'rowspan' => []],
            'th' => $all + ['colspan' => [], 'rowspan' => [], 'scope' => []],
            'h1' => $all,
            'h2' => $all,
            'h3' => $all,
            'h4' => $all,
            'small' => [],
            'strong' => $all,
            'em' => $all,
            'mark' => $all,
            'i' => $all,
            'p' => [],
            'svg' => ['viewbox' => [], 'fill' => [], 'xmlns' => []],
            'path' => ['fill-rule' => [], 'clip-rule' => [], 'd' => [], 'fill' => []],
            'form' => $all + ['method' => [], 'class' => [], 'enctype' => []],
            'label' => $all + ['for' => [], 'class' => []],
            'input' => $allInput + ['min' => [], 'max' => [], 'step' => []],
            'select' => $allInput,
            'textarea' => $allInput + ['cols' => [], 'rows' => []],
            'option' => ['selected' => [], 'value' => []],
            'button' => ['class' => [], 'name' => [], 'value' => []],
            'ol' => $all,
            'ul' => $all,
            'li' => $all,
        ];
    }
}
