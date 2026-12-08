<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

/**
 * One post-meta value, as it should look rather than as it was found.
 *
 * `get_post_meta($id)` with no key returns `key => [raw, raw, ...]`: the values
 * exactly as the row holds them, still serialized. Hand that list straight to
 * `add_post_meta()` and WordPress serializes it AGAIN, so the real array ends
 * up one layer further down on every export/import round trip. That was fixed
 * on both sides with `maybe_unserialize`, and nothing nests any deeper now.
 *
 * It never came back up, though. `maybe_unserialize` undoes exactly one layer,
 * and storing re-applies exactly one, so a value that was already buried stays
 * buried at whatever depth it reached, for good. Found 2026-10-06 in the
 * minimal starter's release zip:
 *
 *     a:1:{i:0;s:335:"a:1:{i:0;s:316:"a:1:{i:0;s:297:"a:2:{s:5:"title";…}";}";}";}
 *
 * — a `slim_seo` value three wrappers deep, carried out of a site whose
 * `wp_postmeta` row is three deep too, round-tripping unchanged and shipping to
 * anyone who installs that starter. Simulating the round trip confirms it: a
 * clean value stays clean, a buried one stays buried at the same depth however
 * many times it goes through.
 *
 * So unwrap all the way down instead of one step. The shape being undone is
 * `serialize([$inner])` applied repeatedly — a one-element list, keyed 0, whose
 * only element is itself a serialized string. Nothing else is touched: a real
 * list of two strings, a map, a scalar, all come back as they went in.
 *
 * The one thing it cannot tell apart is a value somebody genuinely stored as a
 * one-element list holding a string that happens to BE serialized text. That
 * ambiguity is WordPress's own — `maybe_unserialize` has always had it, and the
 * code this replaces had it too — so this is no less safe than what it replaces,
 * only more thorough.
 */
final class PostMetaValueNormalizer
{
    /**
     * Guards against a value crafted to unwrap forever. Real data never comes
     * close: the worst seen in the field is three.
     */
    private const MAX_DEPTH = 32;

    /**
     * @param mixed $value One value as it came out of the row, or out of JSON.
     *
     * @return mixed
     */
    public static function normalize($value)
    {
        $current = maybe_unserialize($value);

        for ($i = 0; $i < self::MAX_DEPTH; $i++) {
            if (!self::isWrapped($current)) {
                return $current;
            }

            $current = maybe_unserialize($current[0]);
        }

        return $current;
    }

    /**
     * A single serialized string in a one-element list — the shape a round trip
     * leaves behind, and the only shape worth undoing.
     *
     * @param mixed $value
     */
    private static function isWrapped($value): bool
    {
        return is_array($value)
            && 1 === count($value)
            && array_key_exists(0, $value)
            && is_string($value[0])
            && is_serialized($value[0]);
    }
}
