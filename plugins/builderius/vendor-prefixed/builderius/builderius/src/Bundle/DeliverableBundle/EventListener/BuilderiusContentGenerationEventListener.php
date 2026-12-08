<?php

namespace Builderius\Bundle\DeliverableBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusContentGeneration;

/**
 * Bumps the content-generation marker once an extraction has actually
 * succeeded. See BuilderiusContentGeneration for what the marker is for.
 *
 * Hung on `builderius_deliverable_extracted` rather than on the release-specific
 * event so it covers a starter install too — both go through the same
 * extraction path. The resolver dispatches it only after the quarantine has
 * committed, so a rolled-back extraction leaves the marker alone and open
 * windows stay in sync with each other.
 */
class BuilderiusContentGenerationEventListener
{
    public function onDeliverableExtracted(): void
    {
        BuilderiusContentGeneration::bump();
    }
}
