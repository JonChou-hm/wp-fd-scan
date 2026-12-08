<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitGroupFromTermFactory;
use Builderius\Bundle\VCSBundle\Model\BuilderiusDeletedOwnersAwareCommitGroupInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use WP_Query;

class BuilderiusRootQueryFieldCommitGroupsResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private WP_Query $wpQuery,
        private BuilderiusCommitFromPostFactory $commitFactory,
        private BuilderiusRuntimeObjectCache $cache,
        private BuilderiusCommitGroupFromTermFactory $commitGroupFromTermFactory,
        private \Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory $branchFactory
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootQuery'];
    }

    public function getFieldName(): string
    {
        return 'commitGroups';
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * The newest `$limit` group tags, or null for all of them.
     *
     * The timestamp is IN the slug — a group is `save_<unix>_<hex>` — so the
     * newest ones can be picked from the term list alone, before a single
     * commit is loaded. That ordering is what makes limiting worth doing: the
     * cost here is per COMMIT, and every group holds one commit per entity.
     *
     * Terms are cheap; commits are not. A site with a year of history has a few
     * hundred terms and tens of thousands of commits behind them.
     */
    private function newestGroupTags(?int $limit): ?array
    {
        if ($limit === null || $limit <= 0) {
            return null;
        }

        // hide_empty must stay FALSE. It filters on the term's cached count,
        // and this taxonomy's counts are not maintained — commits live under
        // non-public post statuses, which WordPress does not count. Asking to
        // hide empty terms therefore hid every group and the listing came back
        // empty in half a second, which looks like success.
        $terms = get_terms([
            'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
            'hide_empty' => false,
            'fields' => 'slugs',
        ]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return null;
        }

        $saves = [];
        foreach ($terms as $slug) {
            if (!str_starts_with((string) $slug, 'save_')) {
                continue;
            }
            $saves[(string) $slug] = (int) (explode('_', (string) $slug)[1] ?? 0);
        }
        if ($saves === []) {
            return [];
        }

        arsort($saves);

        return array_slice(array_keys($saves), 0, $limit);
    }

    /**
     * The groups themselves, with nothing loaded behind them.
     *
     * A group's identity is entirely in its term: the tag is the slug, the save
     * moment is encoded in it, and the title is the term description. None of
     * that needs a commit, which is the whole reason this path exists — listing
     * a history should cost the terms and nothing more.
     */
    private function listGroupsShallow(?array $selectedTags): array
    {
        $terms = get_terms([
            'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }

        $result = [];
        foreach ($terms as $term) {
            $slug = (string) $term->slug;
            if (!str_starts_with($slug, 'save_')) {
                continue;
            }
            if ($selectedTags !== null && !in_array($slug, $selectedTags, true)) {
                continue;
            }
            $ts = (int) (explode('_', $slug)[1] ?? 0);
            $result[] = [
                'tag' => $slug,
                'created_at' => $ts > 0 ? get_date_from_gmt(gmdate('Y-m-d H:i:s', $ts)) : null,
                'author' => null,
                'description' => $term->description !== '' ? $term->description : null,
                'entities' => [],
            ];
        }

        usort($result, fn($a, $b) => strtotime((string) $b['created_at']) - strtotime((string) $a['created_at']));

        return $result;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        /*
         * WITHOUT A LIMIT THIS LOADS THE ENTIRE HISTORY.
         *
         * Every commit carrying a save tag was fetched and turned into a commit
         * object, for every group it belongs to — and because a group is a full
         * site snapshot, an unchanged document's commit belongs to every group
         * made since. The work is therefore quadratic in the site's history
         * while the caller usually wants the last handful of saves.
         *
         * `limit` is optional so nothing that asked for everything changes, but
         * a caller that only wants recent saves can now say so and pay for
         * those alone.
         */
        $limit = isset($args['limit']) ? (int) $args['limit'] : null;
        $selectedTags = $this->newestGroupTags($limit);

        // One named group beats any window.
        if (!empty($args['tag'])) {
            $selectedTags = [(string) $args['tag']];
        }
        if ($selectedTags === []) {
            return [];
        }

        /*
         * NOTHING BEHIND THE GROUPS WAS ASKED FOR, SO DO NOT BUILD IT.
         *
         * `entities` and `author` are the only fields here that need commits,
         * and everything below this point exists to produce them: a commit
         * object per entity per group, each with its owner, its terms and its
         * change classification. A caller listing the history wants tags and
         * titles, and used to pay for all of that to get them.
         */
        $selection = $info->getFieldSelection(1);
        if (empty($selection['entities']) && empty($selection['author'])) {
            return $this->listGroupsShallow($selectedTags);
        }

        $taxQuery = $selectedTags === null
            ? [['taxonomy' => BuilderiusVCSTagTaxonomy::NAME, 'operator' => 'EXISTS']]
            : [[
                'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
                'field' => 'slug',
                'terms' => $selectedTags,
            ]];

        // Commits carrying one of the tags we are reporting on.
        $taggedCommits = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'orderby' => 'date',
            'order' => 'DESC',
            'tax_query' => $taxQuery,
        ]);

        // Group by save_* tag. A commit was CHANGED in the group whose tag is its
        // EARLIEST save_* tag (new commits get exactly one tag at creation; later
        // full-snapshot groups only re-reference them).
        $grouped = [];
        $commitEarliestTagTs = [];

        foreach ($taggedCommits as $commitPost) {
            $terms = wp_get_post_terms($commitPost->ID, BuilderiusVCSTagTaxonomy::NAME, ['fields' => 'slugs']);
            if (is_wp_error($terms)) continue;

            $earliestTs = null;
            foreach ($terms as $term) {
                if (str_starts_with($term, 'save_')) {
                    // The earliest-tag timestamp below is computed from ALL of
                    // this commit's tags, including ones outside the window, so
                    // "changed in this group" stays correct when limiting.
                    $ts = (int)(explode('_', $term)[1] ?? 0);
                    if ($ts > 0 && ($earliestTs === null || $ts < $earliestTs)) {
                        $earliestTs = $ts;
                    }
                    if ($selectedTags !== null && !in_array($term, $selectedTags, true)) {
                        continue;
                    }
                    if (!isset($grouped[$term])) {
                        $grouped[$term] = [];
                    }
                    // NO break — a group is a full site snapshot, so unchanged
                    // commits are shared between groups and belong to each of them.
                    $grouped[$term][] = $commitPost;
                }
            }
            $commitEarliestTagTs[$commitPost->ID] = $earliestTs;
        }

        // All currently existing (non-trashed) VCS owners — used to detect entities
        // CREATED AFTER a group (present now, absent from the snapshot).
        $currentOwners = [];
        $allBranchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        foreach ($allBranchPosts as $branchPost) {
            $ownerPost = get_post($branchPost->post_parent);
            if ($ownerPost && $ownerPost->post_status !== 'trash') {
                $currentOwners[$ownerPost->ID] = [
                    'owner_id' => $ownerPost->ID,
                    'owner_title' => $ownerPost->post_title,
                    'entity_type' => $this->resolveEntityType($ownerPost),
                ];
            }
        }

        $result = [];

        foreach ($grouped as $tag => $tagCommitPosts) {
            $firstCommit = $tagCommitPosts[0];
            $author = get_userdata($firstCommit->post_author);
            $groupTs = (int)(explode('_', $tag)[1] ?? 0);
            $commitGroup = $this->commitGroupFromTermFactory->createCommitGroup($tag);

            // The extraction-created initial group is the BASELINE: every commit
            // was created together with it, so the date-window rule would flag
            // ALL entities as "updated" — permanently, since commit timestamps
            // never move. Nothing was changed *in* the baseline; suppress the
            // classification (deleted / created_after drift still applies).
            $term = get_term_by('slug', $tag, BuilderiusVCSTagTaxonomy::NAME);
            $isInitialGroup = $term
                && get_term_meta($term->term_id, '_builderius_initial_commit_group', true) === '1';

            $entities = [];
            $ownerIdsInGroup = [];
            foreach ($tagCommitPosts as $cp) {
                $branchPost = get_post($cp->post_parent);
                $ownerPost = $branchPost ? get_post($branchPost->post_parent) : null;
                $commit = $this->commitFactory->createCommit($cp);
                $isDeleted = $ownerPost && $ownerPost->post_status === 'trash';
                // Changed here = this group is the commit's first tag AND the commit
                // was created at the group's save moment. The second check filters
                // pre-existing untagged commits (legacy autopublish saves) that got
                // their first tag from a later full-snapshot sweep.
                $commitTs = (int)get_post_time('U', true, $cp);
                $isChangedHere = !$isInitialGroup
                    && $groupTs > 0
                    && ($commitEarliestTagTs[$cp->ID] ?? null) === $groupTs
                    && abs($commitTs - $groupTs) < 300;
                if ($ownerPost) {
                    $ownerIdsInGroup[] = $ownerPost->ID;
                }

                // Owner post permanently deleted — resolve identity from the group's
                // deleted-owners stash (the entity is restorable on checkout).
                if (!$ownerPost && $branchPost && $commitGroup instanceof BuilderiusDeletedOwnersAwareCommitGroupInterface) {
                    $deletedOwner = $commitGroup->getDeletedOwner((int)$branchPost->post_parent);
                    if ($deletedOwner) {
                        $entities[] = [
                            'owner_id' => (int)$branchPost->post_parent,
                            'owner_title' => $deletedOwner->getTitle(),
                            // The stash keeps the slug — the frontend needs it to
                            // render deleted COMPONENTS' instances during preview
                            // (componentsData is keyed by component name).
                            'owner_name' => $deletedOwner->getName(),
                            'entity_type' => $deletedOwner->getEntityType(),
                            'commit' => $commit,
                            'deleted' => true,
                            'change_type' => 'deleted',
                        ];
                        continue;
                    }
                }

                // Live content moved past this snapshot: the group references an
                // OLDER commit than the branch's current active one, so restoring
                // the group would revert this entity. Without this class, such
                // entities read as "unchanged" and old groups misleadingly claim
                // "restoring changes nothing".
                $isReverted = false;
                if (!$isDeleted && !$isChangedHere && $ownerPost && $branchPost) {
                    $branch = $this->branchFactory->createBranch($branchPost);
                    $activeCommit = $branch ? $branch->getActiveCommit() : null;
                    $isReverted = $activeCommit && (int)$activeCommit->getId() !== (int)$cp->ID;
                }

                $entities[] = [
                    'owner_id' => $ownerPost ? $ownerPost->ID : null,
                    'owner_title' => $ownerPost ? $ownerPost->post_title : 'Unknown',
                    'owner_name' => $ownerPost ? $ownerPost->post_name : null,
                    'entity_type' => $ownerPost ? $this->resolveEntityType($ownerPost) : 'unknown',
                    'commit' => $commit,
                    'deleted' => $isDeleted,
                    'change_type' => $isDeleted
                        ? 'deleted'
                        : ($isChangedHere ? 'updated' : ($isReverted ? 'reverted' : 'unchanged')),
                ];
            }

            // Entities that exist NOW but have no commit in this snapshot were
            // created after it — restoring the group would remove them.
            foreach ($currentOwners as $ownerId => $ownerData) {
                if (!in_array($ownerId, $ownerIdsInGroup, true)) {
                    $entities[] = $ownerData + [
                        'commit' => null,
                        'deleted' => false,
                        'change_type' => 'created_after',
                    ];
                }
            }

            // The group's save moment is encoded in the tag (save_{utc-ts}_{rand});
            // commit dates can't be used since older shared commits are included.
            $tagParts = explode('_', $tag);
            $tagTs = isset($tagParts[1]) ? (int)$tagParts[1] : 0;
            $createdAt = $tagTs > 0
                ? get_date_from_gmt(gmdate('Y-m-d H:i:s', $tagTs))
                : $firstCommit->post_date;

            // The group title lives on the term (per-group); commit excerpts are a
            // legacy fallback for groups created before shared commits existed.
            $termObj = get_term_by('slug', $tag, BuilderiusVCSTagTaxonomy::NAME);
            $termDescription = ($termObj && !is_wp_error($termObj) && $termObj->description !== '')
                ? $termObj->description
                : null;

            $result[] = [
                'tag' => $tag,
                'created_at' => $createdAt,
                'author' => $author ?: null,
                'description' => $termDescription ?: ($firstCommit->post_excerpt ?: null),
                'entities' => $entities,
            ];
        }

        usort($result, fn($a, $b) => strtotime($b['created_at']) - strtotime($a['created_at']));

        return $result;
    }

    /**
     * Semantic entity type, matching what the release-creation flow (vcs_owners /
     * entity factories) exposes: templates resolve to their type-taxonomy term
     * ('page', 'post', ...; 'regular'/'hook' collapse to 'template'), components
     * to 'component', global settings sets to 'global_settings_set'.
     */
    private function resolveEntityType(\WP_Post $ownerPost): string
    {
        switch ($ownerPost->post_type) {
            case BuilderiusComponentPostType::POST_TYPE:
                return 'component';
            case BuilderiusGlobalSettingsSetPostType::POST_TYPE:
                return 'global_settings_set';
            case 'builderius_template':
                $typeTerms = get_the_terms($ownerPost->ID, BuilderiusTemplateTypeTaxonomy::NAME);
                $typeTerm = (!empty($typeTerms) && !is_wp_error($typeTerms)) ? reset($typeTerms)->slug : null;
                return ($typeTerm === null || in_array($typeTerm, ['regular', 'hook'], true)) ? 'template' : $typeTerm;
            default:
                return get_post_meta($ownerPost->ID, 'entity_type', true) ?: $ownerPost->post_type;
        }
    }
}
