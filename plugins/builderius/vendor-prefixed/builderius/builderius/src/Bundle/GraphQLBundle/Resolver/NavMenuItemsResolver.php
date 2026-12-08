<?php

namespace Builderius\Bundle\GraphQLBundle\Resolver;

use Builderius\GraphQL\Type\Definition\ResolveInfo;

class NavMenuItemsResolver extends AbstractLocalVarsAwareResolver
{
    protected string $fieldName = 'items';
    protected array $typeNames = ['NavMenu'];

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        try {
            $items = wp_get_nav_menu_items($objectValue->term_id);
            if (empty($items)) {
                return [];
            }

            // Apply WordPress core menu logic
            $items = $this->applyCoreMenuLogic($items);

            $final = [];
            foreach ($items as $item) {
                if ($item->menu_item_parent == "0") {
                    $final[] = $this->processItem($item, $items, $objectValue);
                }
            }

            return $final;
        } catch (\Exception) {
            return [];
        }
    }

    private function applyCoreMenuLogic(array $items): array
    {
        $queriedObject = get_queried_object();
        $queriedObjectId = null;
        $queriedObjectPostType = null;
        
        if ($queriedObject) {
            // Handle different object types
            if (isset($queriedObject->ID)) {
                // Post objects have ID
                $queriedObjectId = $queriedObject->ID;
                $queriedObjectPostType = $queriedObject->post_type ?? null;
            } elseif (isset($queriedObject->term_id)) {
                // Term objects have term_id
                $queriedObjectId = $queriedObject->term_id;
            } elseif (isset($queriedObject->id)) {
                // User objects have id (lowercase)
                $queriedObjectId = $queriedObject->id;
            }
        }

        $isFrontPage = is_front_page();
        $isHomePage = is_home();
        $currentUrl = home_url(add_query_arg(null, null));

        foreach ($items as $item) {
            $item->classes = is_array($item->classes) ? $item->classes : [];
            $item->current = false;

            // Front Page
            if ($isFrontPage && (int) $item->object_id === (int) get_option('page_on_front')) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Blog Page (Posts Page)
            if ($isHomePage && (int) $item->object_id === (int) get_option('page_for_posts')) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Singular Posts/Pages
            if (
                is_singular() &&
                $item->object_id == $queriedObjectId &&
                $item->object == $queriedObjectPostType
            ) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Post Type Archives
            if (is_post_type_archive() && $item->type === 'post_type_archive' && $item->object === get_post_type()) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Taxonomy Archives
            if (
                (is_tax() || is_category() || is_tag()) &&
                $item->object_id == $queriedObjectId &&
                $item->object === get_queried_object()->taxonomy
            ) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Date Archives
            if (is_date() && $item->type === 'custom' && $this->isDateArchiveMatch($item->url)) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Search Results
            if (is_search() && $this->isSearchResultsMatch($item->url)) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Custom Links
            if ($item->type === 'custom' && trailingslashit($item->url) === trailingslashit($currentUrl)) {
                $item->classes[] = 'current-menu-item';
                $item->current = true;
            }

            // Add parent/ancestor classes
            $item->current_item_parent = false;
            $item->current_item_ancestor = false;

            foreach ($items as $potentialChild) {
                if ($potentialChild->menu_item_parent == $item->db_id) {
                    $item->classes[] = 'menu-item-has-children';

                    if ($potentialChild->current) {
                        $item->classes[] = 'current-menu-parent';
                        $item->current_item_parent = true;
                    }

                    if ($this->isAncestor($potentialChild, $items)) {
                        $item->classes[] = 'current-menu-ancestor';
                        $item->current_item_ancestor = true;
                    }
                }
            }

            // Convert classes array to a space-separated string
            $item->classes = trim(implode(' ', array_unique($item->classes)));
        }

        return $items;
    }

    private function isAncestor($item, array $items): bool
    {
        foreach ($items as $potentialAncestor) {
            if ($potentialAncestor->db_id === $item->menu_item_parent && $potentialAncestor->current) {
                return true;
            }

            if ($potentialAncestor->db_id === $item->menu_item_parent) {
                return $this->isAncestor($potentialAncestor, $items);
            }
        }

        return false;
    }

    private function processItem($item, array $items, $objectValue)
    {
        $item->children = [];
        $item->nav_menu = $objectValue;

        foreach ($items as $child) {
            if ($child->menu_item_parent == $item->db_id) {
                $child->parent = $item;
                $item->children[] = $this->processItem($child, $items, $objectValue);
            }
        }

        return $item;
    }

    private function isDateArchiveMatch(string $itemUrl): bool
    {
        global $wp_query;

        $dateQuery = $wp_query->query_vars['date_query'] ?? [];
        if (empty($dateQuery)) {
            return false;
        }

        $year = $dateQuery[0]['year'] ?? null;
        $month = $dateQuery[0]['month'] ?? null;
        $day = $dateQuery[0]['day'] ?? null;

        $expectedUrl = home_url('/');
        if ($year) {
            $expectedUrl .= $year . '/';
        }
        if ($month) {
            $expectedUrl .= str_pad($month, 2, '0', STR_PAD_LEFT) . '/';
        }
        if ($day) {
            $expectedUrl .= str_pad($day, 2, '0', STR_PAD_LEFT) . '/';
        }

        return trailingslashit($itemUrl) === trailingslashit($expectedUrl);
    }

    private function isSearchResultsMatch(string $itemUrl): bool
    {
        $searchQuery = get_search_query();
        $expectedUrl = home_url('?s=' . urlencode($searchQuery));

        return trailingslashit($itemUrl) === trailingslashit($expectedUrl);
    }
}
