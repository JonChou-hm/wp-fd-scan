<?php

namespace Builderius\Bundle\VCSBundle\EventListener;

use Builderius\Bundle\VCSBundle\Context\BuilderiusCheckoutContext;
use Builderius\Bundle\VCSBundle\Manager\BuilderiusFullSnapshotCommitGroupManager;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;

/**
 * A newly created template/component gets an initial commit that belongs to NO
 * commit group — until the next Save, no restore point contains the entity at
 * all, and restoring anything would hard-delete it irrecoverably. This listener
 * closes that gap: on entity creation it creates a fresh FULL SNAPSHOT group
 * ("Created \"{title}\"") that includes the new entity's initial commit.
 *
 * A new group (not appending to the latest existing one) is deliberate: groups
 * are what-the-user-saved snapshots, and retroactively injecting a later-born
 * entity would make restoring them stop reproducing what was saved.
 *
 * Runs at priority -100 so the branch/initial-commit listeners have finished.
 * When one request creates several entities (a first template creation also
 * creates the default components), only the FIRST creates a group — the rest
 * append their commits to it, so one user action stays one snapshot.
 */
class BuilderiusCommitGroupOnEntityCreationListener
{
    private static ?string $requestGroupTag = null;

    // Deliverable extraction (release apply / starter install) creates every
    // entity through the same mutations that dispatch the creation events —
    // but extraction manages its own single initial group at the end
    // (BuilderiusInitialCommitGroupOnDeliverableExtractedListener), so
    // per-entity groups during it are garbage (mid-extraction partial
    // snapshots that would only be purged again). Track the extraction window
    // and skip.
    private static bool $extractionActive = false;

    public function onDeliverableExtractionStart(): void
    {
        self::$extractionActive = true;
    }

    public function onDeliverableExtractionEnd(): void
    {
        self::$extractionActive = false;
    }

    public function __construct(
        private BuilderiusFullSnapshotCommitGroupManager $groupManager,
        private \WP_Query $wpQuery
    ) {
    }

    // No event type hint: builderius_template_created carries a
    // PostContainingEvent while builderius_component_created carries the pro
    // plugin's ComponentCreatedEvent — both expose getPost().
    public function onEntityCreation(object $event): void
    {
        // Checkout recreations and deliverable extractions manage their own
        // groups — never spawn creation groups inside them.
        if (BuilderiusCheckoutContext::isActive() || self::$extractionActive) {
            return;
        }
        $post = method_exists($event, 'getPost') ? $event->getPost() : null;
        if (!$post) {
            return;
        }

        if (self::$requestGroupTag !== null) {
            $branchPosts = $this->wpQuery->query([
                'post_type' => BuilderiusBranchPostType::POST_TYPE,
                'post_parent' => $post->ID,
                'post_status' => get_post_stati(),
                'posts_per_page' => 1,
                'no_found_rows' => true,
            ]);
            if (!empty($branchPosts)) {
                $this->groupManager->addBranchCommitToGroup(
                    (int)reset($branchPosts)->ID,
                    self::$requestGroupTag
                );
            }
            return;
        }

        $title = $post->post_title ?: $post->post_name;
        $tag = $this->groupManager->createGroup(
            sprintf(__('Created "%s"', 'builderius'), $title)
        );
        if ($tag !== null) {
            self::$requestGroupTag = $tag;
        }
    }

    /**
     * Mirror of creation: a UI deletion also gets a full-snapshot group of the
     * site AS IT IS AFTER the deletion — without it there is no restore point
     * representing "right after X was deleted" (every older group still
     * references the entity and restoring any of them brings it back). The
     * sweep runs after wp_delete_post, so the deleted entity's detached branch
     * is excluded automatically (its owner post is gone). Unlike creation there
     * is no per-request coalescing: each deletion is its own snapshot.
     */
    public function onEntityDeletion(object $event): void
    {
        // Checkout deletes created-after entities itself — those must not
        // spawn groups (the checkout target group already defines the state).
        // Extraction's pre-delete cleanup is likewise its own concern.
        if (BuilderiusCheckoutContext::isActive() || self::$extractionActive) {
            return;
        }
        $post = method_exists($event, 'getPost') ? $event->getPost() : null;
        if (!$post) {
            return;
        }
        $title = $post->post_title ?: $post->post_name;
        $this->groupManager->createGroup(
            sprintf(__('Deleted "%s"', 'builderius'), $title)
        );
    }
}
