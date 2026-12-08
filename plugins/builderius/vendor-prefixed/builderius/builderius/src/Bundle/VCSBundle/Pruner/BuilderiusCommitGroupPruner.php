<?php

namespace Builderius\Bundle\VCSBundle\Pruner;

use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;

/**
 * Keeps the number of saved commit GROUPS to what the site asked for.
 *
 * A group is one Save: a full site snapshot referencing the current commit of
 * every branch. They accumulate per save and nothing ever removed them, so a
 * working site collects them indefinitely - 221 of them on the staging copy,
 * holding 325 commits and 10.7MB of content_config between them.
 *
 * ONLY THE TERM IS DELETED HERE, never a commit.
 *
 * Commits are shared: the same commit belongs to every group made since the
 * entity last changed, so deleting the commits of the oldest group would tear
 * holes in groups that are still kept. Dropping the term un-references them
 * instead, and {@see \Builderius\Bundle\VCSBundle\EventListener\OldCommitsDeletionEventListener}
 * collects whatever is left over per branch on the next save.
 *
 * That listener is also WHY this exists. It has been in place for a long time
 * and has never once removed anything: it skips any commit carrying a `save_`
 * tag, and the resolver tags every commit it references into a group, so every
 * commit on the site is permanently protected from it. Capping the groups is
 * what finally lets it do its job.
 *
 * Releases are deliberately out of scope for now. Nothing here looks at them,
 * and nothing here deletes a commit, so the worst this can do is shorten the
 * list of restorable save points.
 */
class BuilderiusCommitGroupPruner
{
    const OPTION = 'builderius_allowed_commit_groups_qty';

    /**
     * What a site keeps when nobody has chosen. Roughly one to two busy days:
     * the staging copy produced 56 groups on its heaviest day and 13-31 on an
     * ordinary active one.
     */
    const DEFAULT_LIMIT = 50;

    /**
     * Below this, a save point is gone before anyone could want it back. A
     * single afternoon of edits passes ten groups without trying.
     */
    const MIN_LIMIT = 10;

    /**
     * Not disk - the Commits panel. It asks for every commit's content_config
     * with no limit, and was measured at roughly 410MB of PHP memory against a
     * 512MB fpm limit at around three hundred commits. Allowing more groups
     * than that would be offering a setting whose upper half breaks the panel
     * it governs.
     */
    const MAX_LIMIT = 200;

    /**
     * @return int
     */
    public static function limit(): int
    {
        $stored = get_option(self::OPTION, null);
        if ($stored === null || $stored === '' || !is_numeric($stored)) {
            return self::DEFAULT_LIMIT;
        }

        return max(self::MIN_LIMIT, min(self::MAX_LIMIT, (int) $stored));
    }

    /**
     * How many save groups the site is holding.
     *
     * Deliberately the same scan pruning uses, so the number the settings page
     * reports and the number the pruner acts on can never disagree about what
     * counts as a group.
     */
    public function count(): int
    {
        return count($this->groupsOldestFirst());
    }

    /**
     * Drop the oldest groups beyond the limit.
     *
     * @return string[] the slugs removed, oldest first
     */
    public function prune(): array
    {
        $limit = self::limit();
        $groups = $this->groupsOldestFirst();
        $excess = count($groups) - $limit;
        if ($excess <= 0) {
            return [];
        }

        $removed = [];
        foreach (array_slice($groups, 0, $excess) as $group) {
            // wp_delete_term drops the term_relationships with it, which is the
            // whole point: the commits survive, minus one reference each.
            $result = wp_delete_term($group['term_id'], BuilderiusVCSTagTaxonomy::NAME);
            if ($result === true) {
                $removed[] = $group['slug'];
            }
        }

        return $removed;
    }

    /**
     * Save groups in the order they were made.
     *
     * Ordered by the timestamp inside the slug rather than by term_id: the slug
     * is `save_<unixtime>_<random>` and that time is what the Commits panel
     * shows as the save's date, so pruning removes what a reader would call the
     * oldest. Terms whose slug carries no timestamp are left alone entirely -
     * they were not made by a save and are not ours to collect.
     *
     * @return array<array{term_id:int, slug:string, at:int}>
     */
    private function groupsOldestFirst(): array
    {
        $terms = get_terms([
            'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return [];
        }

        $groups = [];
        foreach ($terms as $term) {
            if (!preg_match('/^save_(\d+)_/', $term->slug, $matches)) {
                continue;
            }
            $groups[] = [
                'term_id' => (int) $term->term_id,
                'slug' => $term->slug,
                'at' => (int) $matches[1],
            ];
        }

        usort($groups, static function (array $a, array $b) {
            return $a['at'] === $b['at'] ? $a['term_id'] <=> $b['term_id'] : $a['at'] <=> $b['at'];
        });

        return $groups;
    }
}
