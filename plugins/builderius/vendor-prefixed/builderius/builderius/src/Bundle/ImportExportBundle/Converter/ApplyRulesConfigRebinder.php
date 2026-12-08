<?php

declare(strict_types=1);

namespace Builderius\Bundle\ImportExportBundle\Converter;

/**
 * Re-points a template's page binding when a release moves between sites.
 *
 * A template's `apply_rules_config` says WHERE it applies, and the page binding is
 * one value inside that — `post_id`, historically also `page_with_id` or
 * `blog_post_with_id`. Everything around it is the template's own logic:
 * `user_logged_in` is what keeps a cabinet page private, and a password-reset page
 * is typically `[post_id AND logged out] OR [post_id AND url_parameter action:rp]`.
 *
 * Post IDs do not survive the trip to another site, so the export substitutes a
 * `{type, slug}` reference and the import resolves it back. Both halves used to do
 * that by BUILDING A FRESH CONFIG from the resolved id — one OR group, one AND
 * group, a lone `post_id` rule — which quietly discarded every other rule. On
 * 2026-11-03 that shipped seven members-only pages to production with no
 * `user_logged_in` guard at all, and the password-reset path gone, while every
 * step of the transfer reported success.
 *
 * So the binding is rewritten IN PLACE and a fresh config is generated only when
 * there is genuinely nothing to preserve. Four call sites shared the broken
 * version; they share this one instead.
 */
final class ApplyRulesConfigRebinder
{
    /** The rule names that carry a template's page binding, including legacy spellings. */
    public const BINDING_RULE_NAMES = ['post_id', 'page_with_id', 'blog_post_with_id'];

    /**
     * Point an existing config at a different post, keeping every other rule.
     *
     * Every binding rule in the tree moves to the same post, because resolution
     * answers with exactly one target.
     *
     * @param array<string, mixed> $applyRules the config as it stands
     * @return array<string, mixed>
     */
    public static function rebind(array $applyRules, string $postType, int $postId): array
    {
        $rules = $applyRules['conditions']['rules'] ?? null;

        if (is_array($rules) && $rules) {
            $rebound = 0;
            $rules = self::remapBindingRules($rules, $postType, $postId, $rebound);

            if ($rebound > 0) {
                $applyRules['location'] = self::locationForPostType($postType);
                $applyRules['conditions']['rules'] = $rules;

                return $applyRules;
            }
        }

        $generated = self::generate($postType, $postId);
        if (isset($applyRules['version'])) {
            $generated['version'] = $applyRules['version'];
        }
        if (isset($applyRules['reference'])) {
            $generated['reference'] = $applyRules['reference'];
        }

        return $generated;
    }

    /**
     * A config binding a template to one post and nothing else.
     *
     * Only for a template that has no conditions to preserve — anything else
     * should go through rebind().
     *
     * @return array<string, mixed>
     */
    public static function generate(string $postType, int $postId): array
    {
        $location = self::locationForPostType($postType);
        $andRules = [];

        // CPTs require a post_type condition alongside post_id
        if ($location === 'custom_posts') {
            $andRules[] = [
                'name' => 'post_type',
                'operator' => 'equals',
                'value' => $postType,
            ];
        }

        $andRules[] = [
            'name' => 'post_id',
            'operator' => 'equals',
            'value' => $postId,
        ];

        return [
            'location' => $location,
            'conditions' => [
                'condition' => 'or',
                'rules' => [
                    [
                        'condition' => 'and',
                        'rules' => $andRules,
                    ],
                ],
            ],
        ];
    }

    public static function locationForPostType(string $postType): string
    {
        if ($postType === 'page') {
            return 'pages';
        }

        if ($postType === 'post') {
            return 'blog_posts';
        }

        return 'custom_posts';
    }

    /**
     * Walk the condition tree and re-point every binding rule at the new post.
     *
     * @param array<int, array> $rules
     * @param int $rebound counts the bindings rewritten, so the caller can tell
     *                     "nothing to preserve" from "preserved everything"
     * @return array<int, array>
     */
    private static function remapBindingRules(array $rules, string $postType, int $postId, int &$rebound): array
    {
        foreach ($rules as $i => $rule) {
            if (isset($rule['rules']) && is_array($rule['rules'])) {
                $rules[$i]['rules'] = self::remapBindingRules($rule['rules'], $postType, $postId, $rebound);
                continue;
            }

            if (!isset($rule['name'])) {
                continue;
            }

            if (in_array($rule['name'], self::BINDING_RULE_NAMES, true)) {
                $rules[$i]['value'] = $postId;
                $rebound++;
                continue;
            }

            // A custom post type binding carries its type beside the id; it moves too.
            if ($rule['name'] === 'post_type') {
                $rules[$i]['value'] = $postType;
            }
        }

        return $rules;
    }
}
