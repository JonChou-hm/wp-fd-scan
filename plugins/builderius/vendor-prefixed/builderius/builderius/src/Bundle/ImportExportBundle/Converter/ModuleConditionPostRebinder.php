<?php

declare(strict_types=1);

namespace Builderius\Bundle\ImportExportBundle\Converter;

use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;

/**
 * Re-points the post ids inside a module's RENDERING CONDITIONS when a release
 * moves between sites.
 *
 * A template says where it applies through `apply_rules_config`, and
 * [[ApplyRulesConfigRebinder]] carries that binding across a site boundary. But a
 * module can also carry its own `visibilityCondition`, and a `post_id` rule in
 * there is the same kind of value: the id of a page on the SOURCE site, written
 * into the module's settings and compiled into the html the page renders from.
 *
 * Nothing used to move it. On 2026-11-03 the cabinet's "With us since …" badge,
 * a second block on the licence page and the sidebar's sites link all arrived on
 * my.builderius.io pinned to my84's page ids — 4322 and 4323, where production's
 * are 4522 and 28 — so the three of them simply never rendered, and every step of
 * the transfer reported success. A missing block looks like a design decision,
 * which is why it survived a release and a publish before anyone noticed.
 *
 * Post ids do not survive the trip, so the EXPORT writes down a `{type, slug}`
 * reference for every id it finds in a condition (collectReferences) and the
 * IMPORT resolves each slug back to a local id (rebind). An id whose slug finds
 * nothing is LEFT ALONE and reported: a wrong id hides one block, while a guess
 * could reveal a members-only one.
 *
 * Only ids are rebound. A condition on a term (`post_category`, `post_tag`) or a
 * user (`user_id`, `post_author_id`) has the same problem and no slug to travel
 * by; neither is touched here.
 */
final class ModuleConditionPostRebinder
{
    /**
     * Where the import keeps the export's references until the pages exist.
     *
     * On the release post, because the release is a re-extractable artifact: the
     * references have to outlive the import job that carried them in.
     */
    public const RELEASE_META_KEY = '_builderius_post_references';

    /** The module settings that hold a condition tree. */
    public const CONDITION_SETTING_NAMES = ['visibilityCondition'];

    /** The condition rules whose value is a post id. */
    public const POST_RULE_NAMES = ['post_id', 'post_parent'];

    /**
     * Every post id a config's conditions refer to, paired with the reference
     * that lets the destination find it again.
     *
     * @param array<string, mixed> $contentConfig
     * @param callable(int): ?array{type: string, slug: string} $describe
     *        answers with the post's type and slug, or null when it is gone
     * @return array<string, array{type: string, slug: string}> keyed by id, as
     *         strings, because that is what survives json_encode
     */
    public static function collectReferences(array $contentConfig, callable $describe): array
    {
        $references = [];

        foreach (self::postIds($contentConfig) as $postId) {
            $reference = $describe($postId);

            if (is_array($reference) && isset($reference['type'], $reference['slug']) && $reference['slug'] !== '') {
                $references[(string) $postId] = [
                    'type' => (string) $reference['type'],
                    'slug' => (string) $reference['slug'],
                ];
            }
        }

        return $references;
    }

    /**
     * Rewrite every post id in the config's conditions to the local id of the
     * same page.
     *
     * @param array<string, mixed> $contentConfig
     * @param array<string, array{type: string, slug: string}> $references as collectReferences() wrote them
     * @param callable(string, string): ?int $resolve slug + type => local id, or null
     * @return array{config: array<string, mixed>, moved: int, unresolved: array<int, string>}
     */
    public static function rebind(array $contentConfig, array $references, callable $resolve): array
    {
        $unresolved = [];
        $map = [];

        foreach (self::postIds($contentConfig) as $postId) {
            $reference = $references[(string) $postId] ?? null;

            if (!is_array($reference) || !isset($reference['type'], $reference['slug'])) {
                $unresolved[] = sprintf('%d (the export recorded no page for it)', $postId);
                continue;
            }

            $localId = $resolve((string) $reference['slug'], (string) $reference['type']);

            if (!$localId) {
                $unresolved[] = sprintf('%d ("%s" is not on this site)', $postId, $reference['slug']);
                continue;
            }

            if ($localId !== $postId) {
                $map[$postId] = $localId;
            }
        }

        $moved = 0;

        if ($map) {
            $contentConfig = self::applyMap($contentConfig, $map, $moved);
        }

        return ['config' => $contentConfig, 'moved' => $moved, 'unresolved' => $unresolved];
    }

    /**
     * @param array<string, mixed> $contentConfig
     * @return array<int, int> the distinct post ids, in the order met
     */
    public static function postIds(array $contentConfig): array
    {
        $ids = [];

        foreach (self::conditionValues($contentConfig) as $value) {
            self::collectRuleIds($value, $ids);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Every condition tree in the config.
     *
     * @param array<string, mixed> $contentConfig
     * @return iterable<mixed>
     */
    private static function conditionValues(array $contentConfig): iterable
    {
        $modules = $contentConfig[ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY] ?? null;

        if (!is_array($modules)) {
            return;
        }

        foreach ($modules as $module) {
            if (!is_array($module) || !isset($module['settings']) || !is_array($module['settings'])) {
                continue;
            }

            foreach ($module['settings'] as $setting) {
                if (!is_array($setting) || !isset($setting['name'])) {
                    continue;
                }

                if (in_array($setting['name'], self::CONDITION_SETTING_NAMES, true) && isset($setting['value'])) {
                    yield $setting['value'];
                }
            }
        }
    }

    /**
     * @param mixed $node
     * @param array<int, int> $ids
     */
    private static function collectRuleIds($node, array &$ids): void
    {
        if (!is_array($node)) {
            return;
        }

        if (isset($node['rules']) && is_array($node['rules'])) {
            foreach ($node['rules'] as $child) {
                self::collectRuleIds($child, $ids);
            }

            return;
        }

        if (!isset($node['name'], $node['value']) || !in_array($node['name'], self::POST_RULE_NAMES, true)) {
            return;
        }

        // The builder writes the value as an int, a hand-edited config or an older
        // export can carry the same number as a string, and both compile the same.
        if (is_int($node['value']) || (is_string($node['value']) && ctype_digit($node['value']))) {
            $id = (int) $node['value'];

            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }

    /**
     * @param array<string, mixed> $contentConfig
     * @param array<int, int> $map old id => new id
     * @param int $moved counts the rules rewritten
     * @return array<string, mixed>
     */
    private static function applyMap(array $contentConfig, array $map, int &$moved): array
    {
        $modulesKey = ConfigToHierarchicalConfigConverter::CONFIG_MODULES_KEY;
        $modules = $contentConfig[$modulesKey] ?? null;

        if (!is_array($modules)) {
            return $contentConfig;
        }

        foreach ($modules as $uni => $module) {
            if (!is_array($module) || !isset($module['settings']) || !is_array($module['settings'])) {
                continue;
            }

            foreach ($module['settings'] as $i => $setting) {
                if (!is_array($setting) || !isset($setting['name'], $setting['value'])) {
                    continue;
                }

                if (!in_array($setting['name'], self::CONDITION_SETTING_NAMES, true)) {
                    continue;
                }

                $contentConfig[$modulesKey][$uni]['settings'][$i]['value'] = self::remapNode(
                    $setting['value'],
                    $map,
                    $moved
                );
            }
        }

        return $contentConfig;
    }

    /**
     * @param mixed $node
     * @param array<int, int> $map
     * @return mixed
     */
    private static function remapNode($node, array $map, int &$moved)
    {
        if (!is_array($node)) {
            return $node;
        }

        if (isset($node['rules']) && is_array($node['rules'])) {
            foreach ($node['rules'] as $i => $child) {
                $node['rules'][$i] = self::remapNode($child, $map, $moved);
            }

            return $node;
        }

        if (!isset($node['name'], $node['value']) || !in_array($node['name'], self::POST_RULE_NAMES, true)) {
            return $node;
        }

        $id = is_int($node['value']) || (is_string($node['value']) && ctype_digit($node['value']))
            ? (int) $node['value']
            : 0;

        if ($id > 0 && isset($map[$id])) {
            // Written back as an int whatever it arrived as: that is what the
            // builder's own conditions panel stores, and the compiler interpolates
            // the value unquoted either way.
            $node['value'] = $map[$id];
            $moved++;
        }

        return $node;
    }
}
