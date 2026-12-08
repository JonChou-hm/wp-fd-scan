<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\ObjectContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\VCSBundle\Event\BuilderiusCommitContainingEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranch;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchHeadCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Pruner\BuilderiusCommitGroupPruner;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Exception;
use stdClass;
use WP_Error;
use WP_Query;

class BuilderiusRootMutationFieldCreateCommitGroupResolver implements GraphQLFieldResolverInterface
{
    use DiscardsUncompilableCommit;

    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusTemplateContentConfigCheckerInterface $configChecker,
        private BuilderiusCommitFromPostFactory $commitFactory,
        private BuilderiusBranchFromPostFactory $branchFactory,
        private WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $cache,
        private \Builderius\Bundle\VCSBundle\Checker\BuilderiusCommitOwnerConfigConsistencyChecker $ownerConfigConsistencyChecker,
        private \Builderius\Bundle\VCSBundle\Comparator\BuilderiusContentConfigComparator $contentConfigComparator,
        private BuilderiusRootMutationFieldPublishCommitGroupResolver $publishCommitGroupResolver,
        private BuilderiusCommitGroupPruner $commitGroupPruner
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootMutation'];
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function getFieldName(): string
    {
        return 'createCommitGroup';
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $input = $args['input'];
        $serializedCommits = $input['serialized_commits'] ?? '[]';
        $commitInputs = json_decode($serializedCommits, true);
        if (!is_array($commitInputs)) {
            throw new Exception('Invalid serialized_commits JSON.', 400);
        }
        $description = $input[BuilderiusCommit::DESCRIPTION_FIELD] ?? null;
        $autopublish = isset($args['autopublish']) && $args['autopublish'] === true;
        $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;

        $groupTag = 'save_' . time() . '_' . bin2hex(random_bytes(4));
        $commits = [];
        // A commit group is a FULL SITE SNAPSHOT: it must reference the current
        // commit of EVERY entity at the moment of creation, so previewing or
        // checking out the group reconstructs the whole site state. Commits are
        // therefore tagged whether they are newly created (changed configs) or
        // pre-existing (unchanged configs / entities not sent by the builder).
        $tagCommitPostIds = [];
        $processedBranchIds = [];

        // Refuse to write over a branch that moved on somewhere else.
        //
        // Every surface holds its own store, so the same document open in the desktop
        // canvas and in a browser can be saved from a base that is already history —
        // and the save would commit that stale copy, dropping whatever the other
        // surface published. Callers that send base_commit_name get protected; ones
        // that don't (older clients, scripts) behave exactly as before.
        $staleEntities = [];
        $skipBranchIds = [];
        $skippedEntities = [];
        if (empty($input['ignore_stale_base'])) {
            foreach ($commitInputs as $commitInput) {
                $stale = $this->findStaleBase($commitInput);
                if ($stale === null) {
                    continue;
                }
                // Untouched here — the user is not trying to write it, so skipping is
                // both safe and kinder than refusing their actual work. The sweep
                // below still puts the branch's CURRENT commit in the group.
                //
                // Decided by comparing what the surface SENT against the commit it
                // loaded from, not by the `dirty` flag it computes for itself. That
                // flag is derived from a React effect and from a baseline the client
                // resets after every save — including saves where this branch was
                // skipped — so it can report "clean" for an entity the user really
                // did edit, and the edit was then dropped with a success message.
                // The flag remains the fallback for a base commit we cannot resolve
                // (pruned history, or an older client that sends no base at all).
                if (!$this->hasLocalEdit($commitInput)) {
                    $skipBranchIds[] = (int)$commitInput['branch_id'];
                    $skippedEntities[] = $stale;
                    continue;
                }
                $staleEntities[] = $stale;
            }
        }
        if (!empty($staleEntities)) {
            throw new Exception(
                sprintf(
                    /* translators: %s: comma-separated entity titles */
                    __(
                        'Nothing was saved. %s changed somewhere else — another builder tab, window or session — since you opened it here. Reload to pick up the newer version, then reapply your change.',
                        'builderius'
                    ),
                    implode(', ', array_unique($staleEntities))
                ),
                409
            );
        }

        foreach ($commitInputs as $commitInput) {
            if (in_array((int)($commitInput['branch_id'] ?? 0), $skipBranchIds, true)) {
                continue;
            }
            $result = $this->createSingleCommit($commitInput, $description, $currUserId);
            $processedBranchIds[] = (int)($commitInput['branch_id'] ?? 0);

            if ($result instanceof BuilderiusCommitInterface) {
                // Config unchanged — reference the existing active commit in the group
                $commits[] = $result;
                if ($result->getId()) {
                    $tagCommitPostIds[] = $result->getId();
                }
                continue;
            }

            // New commit was created
            $commit = $result['commit'];
            $postId = $result['post_id'];
            $commits[] = $commit;
            $tagCommitPostIds[] = $postId;

        }

        // Sweep every OTHER VCS branch (entities not open in the builder) and
        // reference its current commit so the group captures the complete site.
        $allBranchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        foreach ($allBranchPosts as $branchPost) {
            if (in_array((int)$branchPost->ID, $processedBranchIds, true)) {
                continue;
            }
            $ownerPost = get_post($branchPost->post_parent);
            if (!$ownerPost || $ownerPost->post_status === 'trash') {
                continue;
            }
            $branch = $this->branchFactory->createBranch($branchPost);
            $activeCommit = $branch->getActiveCommit();
            if ($activeCommit && $activeCommit->getId()) {
                $commits[] = $activeCommit;
                $tagCommitPostIds[] = $activeCommit->getId();
            }
        }

        // Tag every referenced commit with the group tag (append — a commit may
        // belong to several groups over its lifetime).
        $tagCommitPostIds = array_values(array_unique(array_map('intval', $tagCommitPostIds)));
        // Saving twice with nothing changed in between used to mint a second group
        // holding exactly the same commits, and every Publish click added another —
        // the history filled with indistinguishable entries. If the newest group
        // already describes this state, that IS this save.
        $existingTag = empty($tagCommitPostIds) ? null : $this->findGroupWithSameCommits($tagCommitPostIds);
        if ($existingTag !== null) {
            $groupTag = $existingTag;
        } elseif (!empty($tagCommitPostIds)) {
            // The group title is stored on the term — commits are shared between
            // groups, so their excerpts can't hold a per-group title.
            wp_insert_term($groupTag, BuilderiusVCSTagTaxonomy::NAME, [
                'description' => $description ?? '',
            ]);
            foreach (array_unique($tagCommitPostIds) as $postId) {
                wp_set_post_terms($postId, [$groupTag], BuilderiusVCSTagTaxonomy::NAME, true);
            }

            // A NEW group was added, so this is the moment the count can have
            // gone over. Reusing an existing tag above is not - that save added
            // nothing to prune, and pruning there would quietly shorten the
            // history for a save that changed nothing.
            $this->commitGroupPruner->prune();
        }

        // Publishing means publishing the GROUP. Dispatching autopublish per commit
        // inside the loop above skipped every entity whose config was unchanged —
        // which, right after a save, is all of them.
        if ($autopublish && !empty($tagCommitPostIds)) {
            $this->publishCommitGroupResolver->publishGroup($groupTag);
            foreach ($commits as $commit) {
                $commit->setAutopublished(true);
            }
        }

        return [
            'commits' => $commits,
            'group_tag' => $groupTag,
            // Branches whose incoming config was NOT written because they had
            // moved on elsewhere and this surface had no local edit to lose.
            // The group still references their current commit, so nothing about
            // it looks unusual — without saying so here, a caller cannot tell
            // that its copy is now behind, and would go on believing it saved.
            'skipped_branch_ids' => array_values(array_unique($skipBranchIds)),
            'skipped_entities' => array_values(array_unique($skippedEntities)),
        ];
    }

    /**
     * Has this branch moved past the commit the caller was working from?
     *
     * Returns the entity's title when it has, null when it has not — including when
     * the caller sent no base at all (nothing to check), when the branch has no
     * commits yet, and when the incoming config already matches what is there now,
     * which is a no-op rather than a conflict.
     */
    /**
     * Did THIS surface actually change the entity it is submitting?
     *
     * Answered by comparing the incoming config against the commit the surface
     * loaded from (`base_commit_name`) — the only comparison that distinguishes
     * "the user edited this here" from "this copy is simply older than the
     * branch". The client cannot be trusted to answer it: its flag lags writes
     * by a render, and its baseline is reset after every save, including ones
     * where the server skipped the entity.
     *
     * Falls back to the client's flag when the base commit cannot be resolved,
     * which is the best available answer for pruned history or an older client.
     */
    private function hasLocalEdit(array $commitInput): bool
    {
        $base = $commitInput['base_commit_name'] ?? '';
        if ($base === '' || empty($commitInput['branch_id'])) {
            return !empty($commitInput['dirty']);
        }
        $branchPost = get_post((int)$commitInput['branch_id']);
        if (!$branchPost) {
            return !empty($commitInput['dirty']);
        }
        $branch = $this->branchFactory->createBranch($branchPost);
        $baseCommit = $branch ? $branch->getCommit($base) : null;
        if (!$baseCommit) {
            return !empty($commitInput['dirty']);
        }
        $serialized = $commitInput[BuilderiusCommit::SERIALIZED_CONTENT_CONFIG_GRAPHQL] ?? null;
        $config = $serialized !== null ? json_decode($serialized, true) : null;
        $baseConfig = $baseCommit->getContentConfig();
        if (!is_array($config) || !is_array($baseConfig)) {
            return !empty($commitInput['dirty']);
        }

        return !$this->contentConfigComparator->equals($config, $baseConfig);
    }

    private function findStaleBase(array $commitInput): ?string
    {
        $base = $commitInput['base_commit_name'] ?? '';
        if ($base === '' || empty($commitInput['branch_id'])) {
            return null;
        }
        $branchPost = get_post((int)$commitInput['branch_id']);
        if (!$branchPost) {
            return null;
        }
        $branch = $this->branchFactory->createBranch($branchPost);
        $activeCommit = $branch ? $branch->getActiveCommit() : null;
        if (!$activeCommit || $activeCommit->getName() === $base) {
            return null;
        }
        $serialized = $commitInput[BuilderiusCommit::SERIALIZED_CONTENT_CONFIG_GRAPHQL] ?? null;
        $config = $serialized !== null ? json_decode($serialized, true) : null;
        $activeConfig = $activeCommit->getContentConfig();
        if (is_array($config) && is_array($activeConfig)
            && $this->contentConfigComparator->equals($config, $activeConfig)) {
            return null;
        }
        // This string is shown to the user, who has never heard of a branch —
        // they see templates and components. Name the document; fall back to the
        // post that owns the branch, and only then to a generic phrase. "Branch
        // 3016 changed somewhere else" is not something anyone can act on.
        $owner = $branch->getOwner();
        if ($owner) {
            return $owner->getTitle() ?: $owner->getName();
        }
        $ownerPost = get_post($branchPost->post_parent);
        if ($ownerPost && $ownerPost->post_title !== '') {
            return $ownerPost->post_title;
        }

        return __('One of your templates', 'builderius');
    }

    /**
     * The newest group, if it holds exactly this set of commits and nothing else.
     * Only the newest is considered: an older identical group would mean the user
     * navigated back through history, and reusing it would rewrite the past.
     */
    private function findGroupWithSameCommits(array $commitPostIds): ?string
    {
        $terms = get_terms([
            'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return null;
        }
        $newestTag = null;
        $newestAt = -1;
        foreach ($terms as $term) {
            if (preg_match('/^save_(\d+)_/', $term->slug, $m) && (int)$m[1] > $newestAt) {
                $newestAt = (int)$m[1];
                $newestTag = $term->slug;
            }
        }
        if ($newestTag === null) {
            return null;
        }
        $posts = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'fields' => 'ids',
            'tax_query' => [
                [
                    'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => [$newestTag],
                    'operator' => 'IN',
                ]
            ]
        ]);
        $existing = array_map('intval', is_array($posts) ? $posts : []);
        sort($existing);
        $incoming = $commitPostIds;
        sort($incoming);

        return $existing === $incoming ? $newestTag : null;
    }

    /**
     * Creates a single commit for one branch. Returns the existing commit if config is unchanged,
     * or an array with 'commit' and 'post_id' if a new commit was created.
     *
     * @throws Exception
     */
    private function createSingleCommit(array $commitInput, ?string $description, int $currUserId): BuilderiusCommitInterface|array
    {
        // Validate and parse config
        if (!array_key_exists(BuilderiusCommit::SERIALIZED_CONTENT_CONFIG_GRAPHQL, $commitInput)) {
            throw new Exception('Missing required parameter "serialized_content_config".', 400);
        }
        $config = json_decode($commitInput[BuilderiusCommit::SERIALIZED_CONTENT_CONFIG_GRAPHQL], true);
        if ($config === null) {
            throw new Exception('Content Config is not valid.', 400);
        }
        try {
            $this->configChecker->check($config);
        } catch (Exception $e) {
            throw new Exception(sprintf('Content Config is not valid. %s', $e->getMessage()), 400);
        }
        $event = new ConfigContainingEvent($config);
        $this->eventDispatcher->dispatch($event, 'builderius_commit_content_config_before_save');
        $config = $event->getConfig();

        // Validate branch
        if (!isset($commitInput['branch_id'])) {
            throw new Exception('Missing required parameter "branch_id".', 400);
        }
        $parent = get_post((int)$commitInput['branch_id']);
        if (empty($parent)) {
            throw new Exception('Invalid branch ID.', 400);
        }
        $this->ownerConfigConsistencyChecker->check($config, $parent);

        // Check if config matches active commit (skip if unchanged). Semantic
        // comparison — volatile metadata (template.id, version stamp, assoc
        // key order) must not force phantom commits for unchanged entities.
        $branch = $this->branchFactory->createBranch($parent);
        $activeCommit = $branch->getActiveCommit();
        if ($activeCommit) {
            $activeCommitConfig = $activeCommit->getContentConfig();
            if (is_array($activeCommitConfig)
                && $this->contentConfigComparator->equals($config, $activeCommitConfig)) {
                return $activeCommit;
            }
        }

        // Prepare the post
        $preparedPost = new stdClass;
        $preparedPost->post_parent = $parent->ID;
        $preparedPost->{BuilderiusCommit::CONTENT_CONFIG_FIELD} = $config ?
            json_encode($config, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) : null;
        $preparedPost->post_name = bin2hex(random_bytes(10));
        if ($description !== null) {
            $preparedPost->post_excerpt = $description;
        }
        $preparedPost->post_type = BuilderiusCommitPostType::POST_TYPE;
        $preparedPost->post_status = 'draft';
        $preparedPost->post_author = $currUserId;

        $time = current_time('mysql');
        $preparedPost->post_date = $time;
        $preparedPost->post_date_gmt = get_gmt_from_date($time);

        $objectEvent = new ObjectContainingEvent($preparedPost);
        $this->eventDispatcher->dispatch($objectEvent, 'builderius_commit_before_create');
        if ($objectEvent->getError() && is_wp_error($objectEvent->getError())) {
            throw new Exception($objectEvent->getError()->get_error_message(), 400);
        }
        $preparedPost = $objectEvent->getObject();

        // Insert the commit post
        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);
        if (is_wp_error($postId)) {
            /** @var WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new Exception($postId->get_error_message(), 500);
            } else {
                throw new Exception($postId->get_error_message(), 400);
            }
        }

        $post = get_post($postId);

        // Store content_config in post meta
        if (property_exists($preparedPost, BuilderiusCommit::CONTENT_CONFIG_FIELD)) {
            update_post_meta(
                $postId,
                BuilderiusCommit::CONTENT_CONFIG_FIELD,
                wp_slash($preparedPost->{BuilderiusCommit::CONTENT_CONFIG_FIELD})
            );
        }

        // Delete old branch head commit for this user
        $currUserHeadCommitsPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchHeadCommitPostType::POST_TYPE,
            'post_parent' => $post->post_parent,
            'name' => sprintf('branch_%d_user_%d', $post->post_parent, $currUserId),
            'author' => $currUserId,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'DESC'
        ]);
        if (!empty($currUserHeadCommitsPosts)) {
            $branchHeadCommitPost = reset($currUserHeadCommitsPosts);
            wp_delete_post($branchHeadCommitPost->ID, true);
        }

        // Update branch active_commit_name per user

        // Clear caches
        $this->cache->delete(sprintf('builderius_branch_%s_commits_posts', $post->post_parent));
        $this->cache->delete(sprintf('builderius_branch_%s_commits', $post->post_parent));

        /*
         * Compile, and undo the whole insert if it cannot be compiled (BLDR-363).
         *
         * `createCommit` has had this since the same defect was found on that path; this
         * resolver is the one the builder's Save calls and it dispatched the event bare, so
         * a rejected SvgCode value returned an error AND left the branch pointing at a
         * commit whose deliverable was empty. The page then served an empty
         * `.builderiusContent` with the rest of the document gone.
         *
         * Deleting the commit is the whole undo since BLDR-457: the branch head is the
         * newest commit on the branch, so removing this one restores the previous head.
         */
        $this->compileOrDiscard($post);

        $commit = $this->commitFactory->createCommit($post);

        return [
            'commit' => $commit,
            'post_id' => $postId,
        ];
    }
}
