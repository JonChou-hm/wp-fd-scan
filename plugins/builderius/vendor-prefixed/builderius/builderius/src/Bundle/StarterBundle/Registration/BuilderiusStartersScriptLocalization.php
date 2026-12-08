<?php

namespace Builderius\Bundle\StarterBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\StarterBundle\Model\BuilderiusStarter;
use Builderius\Bundle\StarterBundle\Provider\BuilderiusStartersProviderInterface;

class BuilderiusStartersScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'starters';

    public function __construct(private BuilderiusStartersProviderInterface $startersProvider)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $data = [];
        foreach($this->startersProvider->getStarters() as $starter) {
            $data[] = [
                BuilderiusStarter::NAME_FIELD => $starter->getName(),
                BuilderiusStarter::TITLE_FIELD => $starter->getTitle(),
                BuilderiusStarter::THUMBNAIL_URL_FIELD => $starter->getThumbnailUrl(),
                BuilderiusStarter::DESCRIPTION_FIELD => $starter->getDescription(),
                BuilderiusStarter::MODAL_CONTENT_FIELD => $starter->getModalContent(),
                BuilderiusStarter::PUBLISHABLE_FIELD => $starter->isPublishable(),
                BuilderiusStarter::INSTALL_BUTTON_LABEL_FIELD => $starter->getInstallButtonLabel(),
                BuilderiusStarter::WARNING_FIELD => $starter->getWarning()
            ];
        }

        return $data;
    }
}
