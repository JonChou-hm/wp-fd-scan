<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

if (!defined('ABSPATH')) {
    exit;
}

final class AuditableContent
{
    public const ROLE_PRIMARY = 'primary';
    public const ROLE_SUPPORTING = 'supporting';
    public const ROLE_TECHNICAL = 'technical';

    public const PRIMARY_WEIGHT = 100;
    public const SUPPORTING_WEIGHT = 30;
    public const TECHNICAL_WEIGHT = 0;

    /**
     * Internal, builder and system post types that must never enter content audits.
     *
     * The legacy filter is preserved. Site owners can still explicitly remove an
     * item through the filter, but the admin setting cannot accidentally allow a
     * known technical record into GEO/AI visibility analysis.
     *
     * @return string[]
     */
    public static function blockedPostTypes(): array
    {
        $types = [
            'saswp',
            'saswp_reviews',
            'saswp-collections',
            'saswp-schema',
            'saswp_schema',
            'elementor_library',
            'e-landing-page',
            'vc_settings_preset',
            'vc_grid_item',
            'vc4_templates',
            'templatera',
            'wp_block',
            'wp_template',
            'wp_template_part',
            'wp_global_styles',
            'wp_navigation',
            'acf-field',
            'acf-field-group',
            'wpcf7_contact_form',
            'shop_order',
            'shop_order_refund',
            'shop_coupon',
            'product_variation',
            'revision',
            'nav_menu_item',
            'custom_css',
            'customize_changeset',
            'oembed_cache',
            'user_request',
        ];

        // Keep the earlier GEO-specific hook for backward compatibility, then
        // expose one shared hook for every audit module.
        $filtered = apply_filters('aist_geo_audit_blocked_post_types', $types);
        if (!is_array($filtered)) {
            $filtered = $types;
        }
        $filtered = apply_filters('aist_auditable_content_blocked_post_types', $filtered);
        if (!is_array($filtered)) {
            return $types;
        }

        return self::normalizeTypes($filtered);
    }

    /**
     * Public content types that provide trust/evidence but must not determine the
     * site's main topic, industry or priority content opportunities.
     *
     * @return string[]
     */
    public static function supportingPostTypes(): array
    {
        $types = [
            'dt_testimonials',
            'dt_testimonial',
            'testimonial',
            'testimonials',
            'jetpack-testimonial',
            'wpm-testimonial',
            'avada_testimonial',
            'the7_testimonial',
        ];

        $filtered = apply_filters('aist_auditable_content_supporting_post_types', $types);
        if (!is_array($filtered)) {
            return $types;
        }

        return self::normalizeTypes($filtered);
    }

    public static function roleForPostType(string $type): string
    {
        $type = trim($type);
        if ($type === '') {
            return self::ROLE_TECHNICAL;
        }

        if ($type === 'home') {
            $role = self::ROLE_PRIMARY;
        } elseif (in_array($type, self::blockedPostTypes(), true)) {
            $role = self::ROLE_TECHNICAL;
        } elseif (in_array($type, self::supportingPostTypes(), true)) {
            $role = self::ROLE_SUPPORTING;
        } else {
            $role = self::ROLE_PRIMARY;
        }

        $filtered = apply_filters('aist_auditable_content_role', $role, $type);
        if (!is_string($filtered) || !in_array($filtered, self::roles(), true)) {
            return $role;
        }

        return $filtered;
    }

    /**
     * Resolve a role from a stored audit item. New reports contain content_role;
     * older reports are classified from the post type for backward compatibility.
      * @param array<mixed> $item
*/
    public static function roleForItem(array $item): string
    {
        $stored = trim((string)($item['content_role'] ?? ''));
        if (in_array($stored, self::roles(), true)) {
            return $stored;
        }

        return self::roleForPostType((string)($item['type'] ?? $item['post_type'] ?? ''));
    }

    public static function weightForRole(string $role): int
    {
        $weight = match ($role) {
            self::ROLE_PRIMARY => self::PRIMARY_WEIGHT,
            self::ROLE_SUPPORTING => self::SUPPORTING_WEIGHT,
            default => self::TECHNICAL_WEIGHT,
        };

        $filtered = apply_filters('aist_auditable_content_weight', $weight, $role);
        if (!is_numeric($filtered)) {
            return $weight;
        }

        return max(0, min(100, (int)$filtered));
    }

    public static function weightForPostType(string $type): int
    {
        return self::weightForRole(self::roleForPostType($type));
    }

    /**
     * @param array<mixed> $item
     */
    public static function weightForItem(array $item): int
    {
        if (isset($item['content_weight']) && is_numeric($item['content_weight'])) {
            return max(0, min(100, (int)$item['content_weight']));
        }

        return self::weightForRole(self::roleForItem($item));
    }

    /**
     * @param array<mixed> $item
     */
    public static function isPrimaryItem(array $item): bool
    {
        return self::roleForItem($item) === self::ROLE_PRIMARY;
    }

    /**
     * @param array<mixed> $item
     */
    public static function isSupportingItem(array $item): bool
    {
        return self::roleForItem($item) === self::ROLE_SUPPORTING;
    }

    public static function isPostTypeAuditable(string $type, bool $excludeInternal = true): bool
    {
        $type = trim($type);
        if ($type === '') {
            return false;
        }

        // Known technical records are hard-blocked. The parameter is retained for
        // API compatibility and for future heuristic exclusions, but it must not
        // make builder presets, orders or system records auditable.
        if (self::roleForPostType($type) === self::ROLE_TECHNICAL) {
            return false;
        }

        $alwaysPublic = in_array($type, ['post', 'page', 'product'], true);
        $object = function_exists('get_post_type_object') ? get_post_type_object($type) : null;
        if (is_object($object)) {
            if (!$object->public) {
                return false;
            }
            if (!$object->publicly_queryable && !$alwaysPublic) {
                return false;
            }
            if ($object->exclude_from_search && !$alwaysPublic) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string[] $types
     * @return string[]
     */
    public static function filterPostTypes(array $types, bool $excludeInternal = true): array
    {
        $filtered = [];
        foreach ($types as $type) {
            $type = (string)$type;
            if (self::isPostTypeAuditable($type, $excludeInternal)) {
                $filtered[] = $type;
            }
        }

        return array_values(array_unique($filtered));
    }

    public static function isPostAuditable(\WP_Post $post, bool $excludeInternal = true): bool
    {
        return self::isPostTypeAuditable($post->post_type, $excludeInternal);
    }

    /** @return string[] */
    private static function roles(): array
    {
        return [self::ROLE_PRIMARY, self::ROLE_SUPPORTING, self::ROLE_TECHNICAL];
    }

    /**
     * @param mixed[] $types
     * @return string[]
     */
    private static function normalizeTypes(array $types): array
    {
        $normalized = [];
        foreach ($types as $type) {
            $type = trim((string)$type);
            if ($type !== '') {
                $normalized[] = $type;
            }
        }

        return array_values(array_unique($normalized));
    }
}
