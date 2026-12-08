<?php

namespace Builderius\Bundle\VCSBundle\EventListener;

use Builderius\Bundle\VCSBundle\Manager\BuilderiusOrphanedVCSGarbageCollector;

/**
 * Collects the VCS debris an extraction leaves behind.
 *
 * Timing is the whole reason this is a separate listener rather than more work
 * inside BuilderiusInitialCommitGroupOnDeliverableExtractedListener. That one
 * runs on `builderius_deliverable_extracted`, and at that moment the replaced
 * entities have only been PARKED on the quarantine post type — their rows are
 * still in wp_posts, so their branches do not look orphaned yet and a collector
 * there would find nothing.
 *
 * They are destroyed by BuilderiusExtractionQuarantine::commit(), which the
 * resolver calls after the extraction events have all been dispatched. This
 * listener hangs on the signal fired straight after that, when the site is
 * finally in its end state: the old entities gone, every pre-existing `save_*`
 * group dropped, and the new baseline group written.
 */
class BuilderiusCollectOrphanedVCSOnExtractionCommittedListener
{
    public function __construct(private BuilderiusOrphanedVCSGarbageCollector $collector)
    {
    }

    public function onExtractionCommitted(): void
    {
        $this->collector->collect();
    }
}
