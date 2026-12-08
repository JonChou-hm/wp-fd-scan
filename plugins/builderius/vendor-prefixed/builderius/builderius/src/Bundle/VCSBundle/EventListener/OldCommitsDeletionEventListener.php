<?php

namespace Builderius\Bundle\VCSBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;

class OldCommitsDeletionEventListener
{
    public function __construct(private BuilderiusCommitFromPostFactory $commitFromPostFactory)
    {
    }

    public function onCommitCreation(PostContainingEvent $event): void
    {
        $commitPost = $event->getPost();
        if ($commitPost) {
            $commit = $this->commitFromPostFactory->createCommit($commitPost);
            if ($commit) {
                $branch = $commit->getBranch();
                $commits = $branch->getCommits();
                $allowedQty = $this->getAllowedCommitsQuantity();
                if (count($commits) > $allowedQty) {
                    $i = 0;
                    foreach ($commits as $commit) {
                        ++$i;
                        if ($i > $allowedQty) {
                            // Commits referenced by a commit group (save_* tag) are
                            // part of a site snapshot — pruning them would corrupt
                            // restorable history. They only become prunable once
                            // their groups are gone (e.g. discarded by a checkout).
                            $tags = wp_get_post_terms(
                                $commit->getId(),
                                \Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy::NAME,
                                ['fields' => 'slugs']
                            );
                            if (!is_wp_error($tags)) {
                                $inGroup = false;
                                foreach ($tags as $tagSlug) {
                                    if (str_starts_with($tagSlug, 'save_')) {
                                        $inGroup = true;
                                        break;
                                    }
                                }
                                if ($inGroup) {
                                    continue;
                                }
                            }
                            wp_delete_post($commit->getId(), true);
                        }
                    }
                }
            }
        }
    }

    private function getAllowedCommitsQuantity(): int
    {
        $option = get_option('builderius_allowed_commits_qty');

        return $option > 25 ? $option : 25;
    }
}