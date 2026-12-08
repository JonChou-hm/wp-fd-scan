<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Extraction\BuilderiusExtractionQuarantine;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;

class BuilderiusGlobalSettingsDeleteBeforeDeliverableExtractListener
{
    public function __construct(private BuilderiusExtractionQuarantine $quarantine)
    {
    }

    /**
     * @noinspection PhpUnused
     */
    public function beforeDeliverableExtraction(): void
    {
        // See BuilderiusTemplatesDeleteBeforeDeliverableExtractListener: parked
        // rather than deleted so a failed extraction can be rolled back.
        $this->quarantine->capture(BuilderiusGlobalSettingsSetPostType::POST_TYPE);
    }
}
