<?php

namespace Builderius\Bundle\VCSBundle\Comparator;

/**
 * Semantic equality for commit content configs — decides whether a Save must
 * create a new commit or can reference the existing one.
 *
 * A raw json_encode comparison produces PHANTOM COMMITS for unchanged
 * entities, because configs carry volatile metadata that differs without any
 * content change:
 *  - `template.id`: the owner's post ID at serialization time — changes on
 *    every extraction / restore recreation;
 *  - `version`: the plugin version stamp — differs between configs written by
 *    different plugin sets (e.g. extraction-converted configs) or versions;
 *  - associative key ORDER: values are routinely rebuilt (clone helpers,
 *    version converters) which may reorder object keys without meaning.
 *
 * Normalization strips the volatile fields and recursively sorts ASSOCIATIVE
 * keys; LIST order is preserved — it is semantically significant (settings
 * arrays, index orders). Stored configs are never modified — only the
 * comparison view is normalized.
 */
class BuilderiusContentConfigComparator
{
    public function equals(array $a, array $b): bool
    {
        $na = $this->normalize($a);
        $nb = $this->normalize($b);

        return json_encode($na, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE)
            === json_encode($nb, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    }

    private function normalize(array $config): array
    {
        unset($config['version']);
        if (isset($config['template']) && is_array($config['template'])) {
            unset($config['template']['id']);
        }
        $this->ksortRecursive($config);

        return $config;
    }

    private function ksortRecursive(array &$arr): void
    {
        if (!array_is_list($arr)) {
            ksort($arr);
        }
        foreach ($arr as &$value) {
            if (is_array($value)) {
                $this->ksortRecursive($value);
            }
        }
        unset($value);
    }
}
