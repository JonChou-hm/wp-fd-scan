<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\DeliverableBundle\Extraction\BuilderiusExtractionQuarantine;

class BuilderiusComponentsDeleteBeforeDeliverableExtractListener
{
    public function __construct(private BuilderiusExtractionQuarantine $quarantine)
    {
    }

    public function beforeDeliverableExtraction(): void
    {
        // See BuilderiusTemplatesDeleteBeforeDeliverableExtractListener: parked
        // rather than deleted so a failed extraction can be rolled back.
        $this->quarantine->capture(BuilderiusComponentPostType::POST_TYPE);
    }
}
