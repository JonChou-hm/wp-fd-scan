<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\ReleaseBundle\GraphQL\Resolver\BuilderiusRootMutationFieldPublishReleaseResolver;
use Builderius\Bundle\ReleaseBundle\Manager\BuilderiusAutoReleaseSubModulesManager;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Bundle\VCSBundle\Manager\BuilderiusFullSnapshotCommitGroupManager;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Exception;
use WP_Query;

/**
 * Publish a whole commit group — the unit users actually work in.
 *
 * A commit group is a full-site snapshot: one commit per entity, changed or not.
 * The builder presents it as a single "commit" covering global settings, every
 * template and every component, so publishing has to mean "make Live equal this
 * snapshot" and nothing less.
 *
 * What it replaced published individual commits instead: `autopublishCommit` for
 * the active entity and global only. Everything else in the group stayed behind on
 * whatever version happened to be live, with no way for the user to see it —
 * entities could sit unpublished across dozens of saves.
 *
 * The auto release is rebuilt from the group rather than patched: after this runs,
 * Live is exactly the group, so no entity can silently lag and nothing that is not
 * in the snapshot survives. Tagged releases are untouched — those are snapshots of
 * their own.
 */
class BuilderiusRootMutationFieldPublishCommitGroupResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private WP_Query $wpQuery,
        private BuilderiusCommitFromPostFactory $commitFactory,
        private BuilderiusAutoReleaseSubModulesManager $autoReleaseManager,
        private BuilderiusRootMutationFieldPublishReleaseResolver $releasePublishMutation,
        private EventDispatcherInterface $eventDispatcher,
        private BuilderiusFullSnapshotCommitGroupManager $groupManager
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
        return 'publishCommitGroup';
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $tag = $args['input']['tag'] ?? null;
        if (!$tag) {
            // No tag means "publish what is on the site right now", the same thing the
            // builder's Publish button means. Snapshot every branch's active commit
            // into a group first — otherwise commits made since the last group (an
            // agent editing through abilities, say) would be published under a group
            // that predates them, and silently not go live at all.
            $tag = $this->groupManager->createGroup(__('Published', 'builderius'), null, true);
        }
        if (!$tag) {
            throw new Exception('There is nothing to publish.', 400);
        }

        return $this->publishGroup($tag);
    }

    /**
     * Make Live equal to one commit group. Also the entry point for
     * createCommitGroup's `autopublish` argument, so there is exactly one
     * implementation of what publishing means.
     */
    public function publishGroup(string $tag): array
    {
        $term = get_term_by('slug', $tag, BuilderiusVCSTagTaxonomy::NAME);
        if (!$term) {
            throw new Exception(sprintf('Commit group "%s" does not exist.', $tag), 400);
        }

        $commitPosts = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'tax_query' => [
                [
                    'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => [$tag],
                    'operator' => 'IN',
                ]
            ]
        ]);
        if (empty($commitPosts)) {
            throw new Exception(sprintf('Commit group "%s" holds no commits.', $tag), 400);
        }

        $releasePost = $this->autoReleaseManager->ensureAutoReleasePost();
        $this->autoReleaseManager->deleteAllSubModules($releasePost);

        $published = [];
        foreach ($commitPosts as $commitPost) {
            $commit = $this->commitFactory->createCommit($commitPost);
            if (!$commit) {
                continue;
            }
            if ($this->autoReleaseManager->writeSubModuleForCommit($releasePost, $commit)) {
                $this->autoReleaseManager->markCommitAutopublished($commit);
                $published[] = $commit;
            }
        }

        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_prod_css_assets');
        // And the JS. Only the CSS event was sent, so publishing from the builder
        // rewrote every stylesheet and left the external JS snippet files alone.
        // A NEW snippet still appeared, because the front end regenerates when a
        // file it wants is missing - but an EDITED one has a file already, so the
        // old code went on being served indefinitely. The listeners for this live
        // in PRO; dispatching an event nobody listens to is a no-op, which is
        // what makes it safe to send from here.
        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_prod_js_assets');

        $releasePost = get_post($releasePost->ID);
        if (!in_array($releasePost->post_status, ['publish', 'future'])) {
            $this->releasePublishMutation->process(['id' => $releasePost->ID]);
        }

        // Moves the page cache's generation on and drops it. It used to hang off
        // builderius_commit_autopublish; publishing no longer goes through that
        // event, so without this the front end could keep serving the old release.
        //
        // LAST, and after the release is published. Dispatched before that call,
        // as it was, it left two windows: the sub-modules above are deleted and
        // rewritten one at a time, so a visitor can render a half-published site,
        // and the release itself might not be `publish` yet. Both now land on the
        // previous generation, which nothing will read again.
        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_commit_group_published');

        return [
            'group_tag' => $tag,
            'published_count' => count($published),
            'commits' => $published,
        ];
    }

}
