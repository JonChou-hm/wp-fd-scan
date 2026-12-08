<?php

namespace Builderius\Bundle\ComponentBundle\Helper;

use Builderius\Bundle\CategoryBundle\Factory\BuilderiusCategoryFromTermFactory;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategory;
use Builderius\Bundle\CategoryBundle\Model\BuilderiusCategoryInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentCategoryTaxonomy;

/**
 * Component categories (taxonomy builderius_component_category).
 *
 * Built-in (site_header, site_footer) and Custom always exist and are never deleted:
 * - Built-in belongs to the site header and footer only (always theirs, nobody else's);
 * - Custom is where a component without any other category is (it is never combined with
 *   another category).
 * Any other category exists while it has components: one left without any is deleted at the
 * end of the request (recordRemoved + pruneRecorded, hooked in on set_object_terms,
 * deleted_term_relationships and shutdown).
 */
class ComponentCategoryHelper
{
    const GROUP = 'component';
    const BUILT_IN = 'built-in';
    const CUSTOM = 'custom';
    const BUILT_IN_COMPONENTS = ['site_header', 'site_footer'];
    /** Release (DSM) and History attributes: category name => label, so a category re-created
     *  from them keeps its label. */
    const LABELS_ATTRIBUTE = 'category_labels';

    /** @var array<int, true> term_taxonomy ids that lost a component in this request */
    private static array $removed = [];

    /** The categories every site has: name => [label, sort order]. */
    const DEFAULT_TERMS = [
        self::BUILT_IN => ['Built-in', 1],
        self::CUSTOM => ['Custom', 1000],
    ];

    /** Built-in and Custom: they cannot be deleted or renamed away. */
    public static function isProtected(string $name): bool
    {
        return array_key_exists($name, self::DEFAULT_TERMS);
    }

    /** The category a component starts in: Built-in for the site header and footer. */
    public static function defaultFor(string $componentName): string
    {
        return in_array(ComponentNameHelper::sanitizeComponentName($componentName), self::BUILT_IN_COMPONENTS, true)
            ? self::BUILT_IN
            : self::CUSTOM;
    }

    /** Creates Built-in and Custom when missing (idempotent). */
    public static function ensureDefaultTerms(): void
    {
        foreach (self::DEFAULT_TERMS as $name => [$label, $sortOrder]) {
            if (get_term_by('slug', $name, BuilderiusComponentCategoryTaxonomy::NAME)) {
                continue;
            }
            $result = wp_insert_term($name, BuilderiusComponentCategoryTaxonomy::NAME, ['slug' => $name]);
            if (is_wp_error($result)) {
                continue;
            }
            add_term_meta($result['term_id'], BuilderiusCategory::LABEL_FIELD, $label, true);
            add_term_meta($result['term_id'], BuilderiusCategory::SORT_ORDER_FIELD, $sortOrder, true);
            add_term_meta($result['term_id'], BuilderiusCategory::DEFAULT_FIELD, self::CUSTOM === $name, true);
        }
    }

    /**
     * Puts a component in these categories. Each entry is a category name (term slug), a label
     * (case-insensitive) or ['name' => …, 'label' => …]; one that matches no category creates
     * it (that label; the name made from it). Then:
     * - Built-in only for the site header and footer, and always for them;
     * - Custom only when nothing else is left (an empty list: Custom, or Built-in).
     *
     * @param array<string|array{name?: string, label?: string}> $entries
     * @return string[] the categories it is in now
     */
    public static function setCategories(int $postId, array $entries, ?string $componentName = null): array
    {
        self::ensureDefaultTerms();
        $componentName = ComponentNameHelper::sanitizeComponentName($componentName ?? (string)get_post_field('post_name', $postId));
        $names = array_values(array_diff(self::resolve($entries), [self::BUILT_IN, self::CUSTOM]));
        if (in_array($componentName, self::BUILT_IN_COMPONENTS, true)) {
            array_unshift($names, self::BUILT_IN);
        }
        if (empty($names)) {
            $names = [self::CUSTOM];
        }
        wp_set_object_terms($postId, $names, BuilderiusComponentCategoryTaxonomy::NAME);

        return $names;
    }

    /**
     * The category names (term slugs) for these entries (see setCategories), creating the
     * ones that do not exist yet.
     *
     * @param array<string|array{name?: string, label?: string}> $entries
     * @return string[]
     */
    public static function resolve(array $entries): array
    {
        $names = [];
        foreach ($entries as $entry) {
            $name = is_array($entry) ? trim((string)($entry['name'] ?? '')) : '';
            $label = is_array($entry) ? trim((string)($entry['label'] ?? '')) : trim((string)$entry);
            $term = self::find('' !== $name ? $name : $label, '' !== $name ? null : $label);
            if (!$term && '' !== $name) {
                $term = self::find($name, $label);
            }
            if (!$term) {
                $term = self::create('' !== $label ? $label : ucwords(str_replace('-', ' ', $name)), $name);
            }
            if ($term && !in_array($term->slug, $names, true)) {
                $names[] = $term->slug;
            }
        }

        return $names;
    }

    /** The category with this name (term slug), or else with this label (case-insensitive). */
    public static function find(string $name, ?string $label = null): ?\WP_Term
    {
        if ('' !== $name) {
            // exactly the name: get_term_by sanitizes, so "Cards" (a label) would match `cards`
            $term = get_term_by('slug', $name, BuilderiusComponentCategoryTaxonomy::NAME);
            if ($term instanceof \WP_Term && $term->slug === $name) {
                return $term;
            }
        }
        $label = $label ?? $name;
        if ('' === trim($label)) {
            return null;
        }
        $terms = get_terms(['taxonomy' => BuilderiusComponentCategoryTaxonomy::NAME, 'hide_empty' => false]);
        foreach (is_array($terms) ? $terms : [] as $term) {
            if (0 === strcasecmp(self::labelOf($term), trim($label))) {
                return $term;
            }
        }

        return null;
    }

    /** A new category with this label (its name from the label, or $name; unique). */
    public static function create(string $label, string $name = ''): ?\WP_Term
    {
        $label = trim($label);
        $base = sanitize_title('' !== $name ? $name : $label);
        if ('' === $label || '' === $base) {
            return null;
        }
        $slug = $base;
        for ($i = 2; get_term_by('slug', $slug, BuilderiusComponentCategoryTaxonomy::NAME); $i++) {
            $slug = $base . '-' . $i;
        }
        $result = wp_insert_term($slug, BuilderiusComponentCategoryTaxonomy::NAME, ['slug' => $slug]);
        if (is_wp_error($result)) {
            return null;
        }
        add_term_meta($result['term_id'], BuilderiusCategory::LABEL_FIELD, $label, true);
        add_term_meta($result['term_id'], BuilderiusCategory::SORT_ORDER_FIELD, 100, true);
        add_term_meta($result['term_id'], BuilderiusCategory::DEFAULT_FIELD, false, true);
        $term = get_term((int)$result['term_id'], BuilderiusComponentCategoryTaxonomy::NAME);

        return $term instanceof \WP_Term ? $term : null;
    }

    public static function labelOf(\WP_Term $term): string
    {
        $label = get_term_meta($term->term_id, BuilderiusCategory::LABEL_FIELD, true);

        return is_string($label) && '' !== $label ? $label : $term->name;
    }

    /** @return array<string, string> the component's categories: name => label */
    public static function getCategoryLabels(int $postId): array
    {
        $terms = get_the_terms($postId, BuilderiusComponentCategoryTaxonomy::NAME);
        $labels = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            $labels[$term->slug] = self::labelOf($term);
        }

        return $labels;
    }

    /**
     * Entries for setCategories from stored names and their labels (release and History
     * attributes; older ones have no labels).
     *
     * @param string[] $names
     * @param array<string, string> $labels
     */
    public static function entries(array $names, array $labels = []): array
    {
        return array_map(static fn($name) => ['name' => (string)$name, 'label' => (string)($labels[$name] ?? '')], array_values($names));
    }

    /** Remembers categories that lost a component (term_taxonomy ids of this taxonomy). */
    public static function recordRemoved(array $termTaxonomyIds): void
    {
        foreach ($termTaxonomyIds as $id) {
            self::$removed[(int)$id] = true;
        }
    }

    /**
     * Deletes the categories recorded by recordRemoved that have no component left (in any
     * status, the trash too: a component restored from the trash keeps its categories).
     * Built-in and Custom are never deleted.
     *
     * @return string[] the names of the deleted categories
     */
    public static function pruneRecorded(): array
    {
        global $wpdb;
        $ids = array_keys(self::$removed);
        self::$removed = [];
        $deleted = [];
        foreach ($ids as $ttId) {
            $term = get_term_by('term_taxonomy_id', $ttId, BuilderiusComponentCategoryTaxonomy::NAME);
            if (!$term instanceof \WP_Term || self::isProtected($term->slug)) {
                continue;
            }
            $count = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d",
                $ttId
            ));
            if (0 === $count && !is_wp_error(wp_delete_term($term->term_id, BuilderiusComponentCategoryTaxonomy::NAME))) {
                $deleted[] = $term->slug;
            }
        }
        // what wp_delete_term itself removed is gone already
        self::$removed = [];

        return $deleted;
    }

    /** @return string[] the component's category names (term slugs) */
    public static function getCategoryNames(int $postId): array
    {
        $terms = get_the_terms($postId, BuilderiusComponentCategoryTaxonomy::NAME);

        return is_array($terms) ? array_values(array_map(static fn(\WP_Term $t) => $t->slug, $terms)) : [];
    }

    /**
     * The component's categories, sorted. One that has none yet (a site the categories
     * migration has not run on) is in its default one: Built-in or Custom.
     *
     * @return BuilderiusCategoryInterface[]
     */
    public static function getCategories(int $postId): array
    {
        $terms = get_the_terms($postId, BuilderiusComponentCategoryTaxonomy::NAME);
        if (!is_array($terms) || empty($terms)) {
            $default = self::defaultFor((string)get_post_field('post_name', $postId));
            $term = get_term_by('slug', $default, BuilderiusComponentCategoryTaxonomy::NAME);
            if (!$term) {
                self::ensureDefaultTerms();
                $term = get_term_by('slug', $default, BuilderiusComponentCategoryTaxonomy::NAME);
            }
            $terms = $term ? [$term] : [];
        }
        $categories = array_map(static function (\WP_Term $term) {
            $category = BuilderiusCategoryFromTermFactory::createCategory($term);
            $category->setGroups([self::GROUP]);
            if (self::isProtected($term->slug)) {
                $category->setEditable(false);
            }

            return $category;
        }, $terms);
        usort($categories, static fn($a, $b) => $a->getSortOrder() <=> $b->getSortOrder());

        return array_values($categories);
    }
}
