<?php

namespace Builderius\Bundle\VCSBundle\Factory;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Helper\ContentConfigHelper;
use Builderius\Bundle\VCSBundle\Event\BuilderiusVCSOwnerFromPostCreationEvent;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranch;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchHeadCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;

class BuilderiusBranchFromPostFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusCommitFromPostFactory $commitFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function createBranch(\WP_Post $post): BuilderiusBranchInterface
    {
        $currentUser = apply_filters('builderius_get_current_user', wp_get_current_user());
        $currUserId = $currentUser->ID;
        $baseBranchName = get_post_meta($post->ID, BuilderiusBranch::BASE_BRANCH_NAME_FIELD, true) ? : null;
        $baseCommitName = get_post_meta($post->ID, BuilderiusBranch::BASE_COMMIT_NAME_FIELD, true) ? : null;

        return new BuilderiusBranch([
            BuilderiusBranch::ID_FIELD => $post->ID,
            BuilderiusBranch::OWNER_ID_FIELD => $post->post_parent,
            BuilderiusBranch::AUTHOR_FIELD => get_user_by('ID', $post->post_author),
            BuilderiusBranch::NAME_FIELD => $post->post_name,
            BuilderiusBranch::CREATED_AT_FIELD => $post->post_date,
            BuilderiusBranch::UPDATED_AT_FIELD => $post->post_modified,
            BuilderiusBranch::BASE_BRANCH_NAME_FIELD => $baseBranchName,
            BuilderiusBranch::BASE_BRANCH_FIELD => function () use ($post, $baseBranchName) {
                $baseBranch = $this->cache->get(sprintf('builderius_branch_%s_base_branch', $post->ID));
                if (false === $baseBranch) {
                    $baseBranch = null;
                    if ($baseBranchName) {
                        $branchPosts = $this->wpQuery->query([
                            'name' => $baseBranchName,
                            'post_type' => BuilderiusBranchPostType::POST_TYPE,
                            'post_parent' => $post->post_parent,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => 1,
                            'no_found_rows' => true,
                        ]);
                        if (!empty($branchPosts)) {
                            $branchPost = reset($branchPosts);
                            $baseBranch = $this->createBranch($branchPost);

                        }
                    }
                    $this->cache->set(sprintf('builderius_branch_%s_base_branch', $post->ID), $baseBranch);
                }
                return $baseBranch;
            },
            BuilderiusBranch::BASE_COMMIT_NAME_FIELD => $baseCommitName,
            BuilderiusBranch::BASE_COMMIT_FIELD => function () use ($post, $baseCommitName) {
                $baseCommit = $this->cache->get(sprintf('builderius_branch_%s_base_commit', $post->ID));
                if (false === $baseCommit) {
                    $baseCommit = null;
                    if ($baseCommitName) {
                        $commitPosts = $this->wpQuery->query([
                            'name' => $baseCommitName,
                            'post_type' => BuilderiusCommitPostType::POST_TYPE,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => 1,
                            'no_found_rows' => true,
                        ]);
                        if (!empty($commitPosts)) {
                            $commitPost = reset($commitPosts);
                            $baseCommit = $this->commitFromPostFactory->createCommit($commitPost);

                        }
                    }
                    $this->cache->set(sprintf('builderius_branch_%s_base_commit', $post->ID), $baseCommit);
                }
                return $baseCommit;
            },
            BuilderiusBranch::ACTIVE_COMMIT_NAME_FIELD => function () use ($post) {
                /*
                 * THE BRANCH HEAD, AND IT IS THE SAME HEAD FOR EVERY USER (BLDR-453).
                 *
                 * This used to prefer the current user's entry in the per-user
                 * `active_commit` meta — {"<userId>": "<commitName>"} — and fall back to
                 * the newest commit only for a user with no entry at all. A save writes
                 * the SAVING user's entry and never advances anyone else's, so as soon as
                 * two people had each saved an entity, each of them went on resolving to
                 * their own older commit. `createRelease` and the snapshot manager both
                 * build from this, so publishing replaced another editor's already-live
                 * work with an older commit, silently and with no conflict message.
                 * Reported from a production site with two administrators.
                 *
                 * Returning the newest commit is not a workaround for that. It is what
                 * this closure returned for the six weeks between the per-user meta
                 * appearing (1aa4b35c9, 2026-07-16) and the per-user read being added
                 * (a242118f9, 2026-08-27), and rollback worked for all of them. It still
                 * does: `checkoutCommitGroup` force-deletes every commit newer than the
                 * target, so the target BECOMES the newest commit on the branch. That
                 * deletion is the rollback mechanism, and it predates the pointer.
                 *
                 * Per-user drafts are untouched. Uncommitted work is keyed separately, in
                 * NOT_COMMITTED_CONFIG_FIELD below, per user and per branch. So drafts
                 * stay private and heads are shared, which is the split that was wanted.
                 *
                 * The meta is still written by four resolvers and is now read by nothing.
                 * Removing those writes is deliberately left out of this change, so that
                 * what fixes the data loss is one decision in one place.
                 */
                $commitsPosts = $this->cache->get(sprintf('builderius_branch_%s_commits_posts', $post->ID));
                if (false === $commitsPosts) {
                    $commitsPosts = $this->wpQuery->query([
                        'post_type' => BuilderiusCommitPostType::POST_TYPE,
                        'post_parent' => $post->ID,
                        'post_status' => get_post_stati(),
                        'posts_per_page' => 1,
                        'no_found_rows' => true,
                        'orderby' => 'ID',
                        'order' => 'DESC'
                    ]);
                }
                if (!empty($commitsPosts)) {
                    $activeCommitPost = reset($commitsPosts);
                    return $activeCommitPost->post_name;
                } else {
                    return null;
                }
            },
            BuilderiusBranch::AUTOPUBLISHED_COMMIT_NAME_FIELD =>
                get_post_meta($post->ID, BuilderiusBranch::AUTOPUBLISHED_COMMIT_NAME_FIELD, true),
            BuilderiusBranch::NOT_COMMITTED_CONFIG_FIELD => function () use ($post, $currUserId) {
                $currUserNotCommittedConfig = $this->cache->get(
                    sprintf('builderius_branch_%d_ncc_user_%d', $post->ID, $currUserId)
                );
                if (false === $currUserNotCommittedConfig) {
                    $currUserHeadCommitPost = $this->cache->get(
                        sprintf('builderius_branch_%d_head_commit_post_user_%d', $post->ID, $currUserId)
                    );
                    if (false === $currUserHeadCommitPost) {
                        $currUserHeadCommitPost = $this->getBranchHeadCommitPost($post->ID, $currUserId);
                        $this->cache->set(
                            sprintf('builderius_branch_%d_head_commit_post_user_%d', $post->ID, $currUserId),
                            $currUserHeadCommitPost
                        );
                        if (null === $currUserHeadCommitPost) {
                            return null;
                        }
                    }
                    if (null === $currUserHeadCommitPost) {
                        return null;
                    }
                    $currUserNotCommittedConfig = json_decode(
                        get_post_meta(
                            $currUserHeadCommitPost->ID,
                            BuilderiusBranch::NOT_COMMITTED_CONFIG_FIELD,
                            true
                        ),
                        true
                    );
                    $this->cache->set(
                        sprintf('builderius_branch_%d_ncc_user_%d', $post->ID, $currUserId),
                        $currUserNotCommittedConfig
                    );
                }

                return ContentConfigHelper::formatConfig($currUserNotCommittedConfig);
            },
            BuilderiusBranch::CONTENT_FIELD => function ($contentType = null) use ($post, $currUserId) {
                $currUserNotCommittedContent = $this->cache->get(
                    sprintf('builderius_branch_%d_nccontent_user_%d', $post->ID, $currUserId)
                );
                if (false === $currUserNotCommittedContent) {
                    $currUserHeadCommitPost = $this->cache->get(
                        sprintf('builderius_branch_%d_head_commit_post_user_%d', $post->ID, $currUserId)
                    );
                    if (false === $currUserHeadCommitPost) {
                        $currUserHeadCommitPost = $this->getBranchHeadCommitPost($post->ID, $currUserId);
                        $this->cache->set(
                            sprintf('builderius_branch_%d_head_commit_post_user_%d', $post->ID, $currUserId),
                            $currUserHeadCommitPost
                        );
                        if (null === $currUserHeadCommitPost) {
                            return null;
                        }
                    }
                    if (null === $currUserHeadCommitPost) {
                        return null;
                    }
                    $currUserNotCommittedContent = json_decode($currUserHeadCommitPost->post_content, true);
                    $this->cache->set(
                        sprintf('builderius_branch_%d_nccontent_user_%d', $post->ID, $currUserId),
                        $currUserNotCommittedContent
                    );
                }
                if (null === $contentType) {
                    return $currUserNotCommittedContent;
                } elseif (is_array($currUserNotCommittedContent) && isset($currUserNotCommittedContent[$contentType])) {
                    return $currUserNotCommittedContent[$contentType];
                }
                return null;
            },
            BuilderiusBranch::NCC_BASE_COMMIT_NAME_FIELD => function ()  use ($post, $currUserId) {
                $currUserNccBaseCommit = $this->cache->get(
                    sprintf('builderius_branch_%d_ncc_base_commit_user_%d', $post->ID, $currUserId)
                );
                if (false === $currUserNccBaseCommit) {
                    $currUserHeadCommitPost = $this->cache->get(
                        sprintf('builderius_branch_%d_head_commit_post_user_%d', $post->ID, $currUserId)
                    );
                    if (false === $currUserHeadCommitPost) {
                        $currUserHeadCommitPost = $this->getBranchHeadCommitPost($post->ID, $currUserId);
                        $this->cache->set(
                            sprintf('builderius_branch_%d_head_commit_post_user_%d', $post->ID, $currUserId),
                            $currUserHeadCommitPost
                        );
                        if (null === $currUserHeadCommitPost) {
                            return null;
                        }
                    }
                    if (null === $currUserHeadCommitPost) {
                        return null;
                    }
                    $currUserNccBaseCommit = get_post_meta(
                        $currUserHeadCommitPost->ID,
                        BuilderiusBranch::NCC_BASE_COMMIT_NAME_FIELD,
                        true
                    );
                    $this->cache->set(
                        sprintf('builderius_branch_%d_ncc_base_commit_user_%d', $post->ID, $currUserId),
                        $currUserNccBaseCommit
                    );
                }

                return $currUserNccBaseCommit === "" ? null : $currUserNccBaseCommit;
            },
            BuilderiusBranch::OWNER_FIELD => function () use ($post) {
                $owner = $this->cache->get(sprintf('builderius_branch_%s_owner', $post->post_parent));
                if (false === $owner) {
                    /** @var \WP_Post $ownerPost */
                    $ownerPost = $this->cache->get(
                        sprintf('builderius_branch_%s_owner_post', $post->post_parent)
                    );
                    if (!$ownerPost) {
                        $ownerPost = get_post($post->post_parent);
                        $this->cache->set(
                            sprintf('builderius_branch_%s_owner_post', $post->post_parent),
                            $ownerPost
                        );
                    }
                    if ($ownerPost) {
                        $event = new BuilderiusVCSOwnerFromPostCreationEvent($ownerPost);
                        $this->eventDispatcher->dispatch($event, 'builderius_vcs_owner_from_post_creation');
                        $owner = $event->getOwner();
                        if ($owner instanceof BuilderiusVCSOwnerInterface) {
                            $this->cache->set(sprintf('builderius_branch_%s_owner', $post->post_parent), $owner);
                        }
                    }
                }

                // `$owner` still holds the cache's MISS sentinel — `false` — when
                // the owner post is gone or the event produced nothing, and a
                // branch outliving its entity is ordinary: deleting one does not
                // cascade to its branches, so repeated starter installs leave
                // hundreds behind. Returning the sentinel into a typed getter
                // made that a fatal.
                return $owner instanceof BuilderiusVCSOwnerInterface ? $owner : null;
            },
            BuilderiusBranch::COMMITS_FIELD => function () use ($post) {
                $commits = $this->cache->get(sprintf('builderius_branch_%s_commits', $post->ID));
                if (false === $commits) {
                    $commits = [];
                    $commitsPosts = $this->cache->get(sprintf('builderius_branch_%s_commits_posts', $post->ID));
                    if (false === $commitsPosts) {
                        $commitsPosts = $this->wpQuery->query([
                            'post_type' => BuilderiusCommitPostType::POST_TYPE,
                            'post_parent' => $post->ID,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                            'orderby' => 'ID',
                            'order' => 'DESC'
                        ]);
                        $this->cache->set(
                            sprintf('builderius_branch_%s_commits_posts', $post->ID),
                            $commitsPosts
                        );
                    }
                    /** @var BuilderiusCommitInterface[] $commits */
                    foreach ($commitsPosts as $commitPost) {
                        if (false === $this->cache->get(sprintf('builderius_commit_post_%s', $commitPost->ID))) {
                            $this->cache->set(
                                sprintf('builderius_commit_post_%s', $commitPost->ID),
                                $commitPost
                            );
                        }
                        $commit = $this->commitFromPostFactory->createCommit($commitPost);
                        $this->cache->set(sprintf('builderius_commit_%s', $commitPost->ID), $commit);
                        $commits[$commitPost->post_name] = $commit;
                    }
                    $this->cache->set(sprintf('builderius_branch_%s_commits', $post->ID), $commits);
                }

                return $commits;
            }
        ]);
    }

    private function getBranchHeadCommitPost (int $branchId, int $userId): ?\WP_Post
    {
        $currUserHeadCommitsPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchHeadCommitPostType::POST_TYPE,
            'post_parent' => $branchId,
            'name' => sprintf('branch_%d_user_%d', $branchId, $userId),
            'author' => $userId,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'DESC'
        ]);
        if (empty($currUserHeadCommitsPosts)) {
            return null;
        }

        return reset($currUserHeadCommitsPosts);
    }
}
