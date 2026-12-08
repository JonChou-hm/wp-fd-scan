<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Extraction\BuilderiusExtractionQuarantine;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;

class BuilderiusTemplatesDeleteBeforeDeliverableExtractListener
{
    public function __construct(private BuilderiusExtractionQuarantine $quarantine)
    {
    }

    public function beforeDeliverableExtraction(): void
    {
        // Moved aside rather than deleted. The rebuild that follows still sees
        // no existing templates, but if it fails these are restored instead of
        // being lost — deleting first made every failure unrecoverable.
        $this->quarantine->capture(BuilderiusTemplatePostType::POST_TYPE);
    }
}
