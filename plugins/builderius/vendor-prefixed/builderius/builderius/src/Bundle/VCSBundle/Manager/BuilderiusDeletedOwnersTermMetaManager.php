<?php

namespace Builderius\Bundle\VCSBundle\Manager;

use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;

/**
 * Reads/writes the per-group stash of permanently deleted VCS owners. The stash
 * lives as term meta on the save_* term, so its lifecycle is tied to the group:
 * when a group is discarded (timeline cut on checkout), the stash dies with it.
 *
 * Meta value shape: { "<old owner post ID>": { ...owner attributes... }, ... }
 */
class BuilderiusDeletedOwnersTermMetaManager
{
    const META_KEY = '_builderius_deleted_owners';

    /**
     * @return array<int|string, array> map of old owner ID => attributes
     */
    public function getDeletedOwnersMap(string $tagSlug): array
    {
        $term = get_term_by('slug', $tagSlug, BuilderiusVCSTagTaxonomy::NAME);
        if (!$term || is_wp_error($term)) {
            return [];
        }
        $map = get_term_meta($term->term_id, self::META_KEY, true);

        return is_array($map) ? $map : [];
    }

    public function addDeletedOwner(string $tagSlug, int $ownerId, array $attributes): void
    {
        $term = get_term_by('slug', $tagSlug, BuilderiusVCSTagTaxonomy::NAME);
        if (!$term || is_wp_error($term)) {
            return;
        }
        $map = get_term_meta($term->term_id, self::META_KEY, true);
        if (!is_array($map)) {
            $map = [];
        }
        $map[$ownerId] = $attributes;
        update_term_meta($term->term_id, self::META_KEY, $map);
    }
}
