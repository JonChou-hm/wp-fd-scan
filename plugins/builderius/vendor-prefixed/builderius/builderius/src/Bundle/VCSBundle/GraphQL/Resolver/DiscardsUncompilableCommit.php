<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Exception;
use WP_Post;

/**
 * A commit that could not be compiled must not survive, and must not be left pointed at.
 *
 * COMPILATION HAPPENS AFTER THE INSERT. `CommitContentGenerationEventListener` turns the
 * content config into the rendered template on `builderius_commit_created`, and the listeners
 * on that event need the post to exist, so the write cannot simply be deferred until
 * compilation has succeeded. What is left is to undo it: destroy the commit that compiled to
 * nothing. A failed commit then leaves the branch exactly as it was, which is what every
 * caller already assumes when it sees an error.
 *
 * DELETING THE COMMIT IS THE WHOLE UNDO (BLDR-457). This also used to put the branch's
 * per-user `active_commit` pointer back, because the pointer had already been moved onto the
 * commit being destroyed. Since BLDR-453 the branch head is the newest commit on the branch,
 * so removing the commit restores the previous head by itself -- and for every user, not just
 * the one who made the failed commit, which is what the pointer restore could do.
 *
 * WHY THIS IS A TRAIT. `createCommit` had this and `createCommitGroup` did not, and
 * createCommitGroup is the mutation the builder's Save actually calls — so the protection
 * existed on the path almost nobody takes and was missing from the path everybody takes.
 * Measured on the dev site before this change: one SvgCode module carrying `onclick`
 * returned the error AND moved the branch onto a commit whose deliverable was empty, and the
 * page answered `<div class="builderiusContent"></div>` with the heading gone — precisely
 * BLDR-363's report, still reproducing. Two copies of a guard is how that happened; one is
 * harder to half-apply.
 */
trait DiscardsUncompilableCommit
{
    /**
     * Run compilation for a freshly inserted commit, and undo the insert if it fails.
     *
     * @throws Exception
     */
    private function compileOrDiscard(WP_Post $post): void
    {
        try {
            $this->eventDispatcher->dispatch(
                new \Builderius\Bundle\TemplateBundle\Event\PostContainingEvent($post),
                'builderius_commit_created'
            );

            // A listener that swallows its own failure is just as damaging as one that
            // throws, so the outcome is checked rather than trusted: a config that compiles
            // to nothing never becomes the active commit.
            if ($this->compilesToNothing($post)) {
                throw new Exception(
                    'The commit was created but compiled to no content, so it was discarded'
                    . ' and the branch left unchanged.',
                    400
                );
            }
        } catch (\Throwable $e) {
            wp_delete_post($post->ID, true);
            $this->cache->delete(sprintf('builderius_branch_%s_commits_posts', $post->post_parent));
            $this->cache->delete(sprintf('builderius_branch_%s_commits', $post->post_parent));

            throw $e instanceof Exception ? $e : new Exception($e->getMessage(), 400);
        }
    }

    /**
     * Whether the commit holds a config that should have compiled, and did not.
     *
     * Only a config carrying a template technology is compiled at all — the listener skips
     * anything else — so only that case can be said to have failed. Judging the rest by the
     * same rule would reject commits that were never meant to produce content.
     */
    private function compilesToNothing(WP_Post $post): bool
    {
        $contentConfig = get_post_meta($post->ID, BuilderiusCommit::CONTENT_CONFIG_FIELD, true);
        if (!is_string($contentConfig) || $contentConfig === '') {
            return false;
        }
        $decoded = json_decode($contentConfig, true);
        if (!isset($decoded['template']['technology'])) {
            return false;
        }

        $fresh = get_post($post->ID);

        return !$fresh || trim((string) $fresh->post_content) === '';
    }

}
