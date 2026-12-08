<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\TemplateBundle\Location\BuilderiusTemplateLocation;
use Builderius\Bundle\TemplateBundle\Location\BuilderiusTemplateLocationInterface;
use Builderius\Bundle\TemplateBundle\Location\Registry\BuilderiusTemplateLocationsRegistryInterface;

class BuilderiusTemplatePossibleLocationsScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'locations';

    public function __construct(
        private BuilderiusTemplateLocationsRegistryInterface $templateLocationsRegistry
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $data = [];
        foreach ($this->templateLocationsRegistry->getLocations() as $location) {
            $data[] = $this->convertLocation($location);
        }

        return $data;
    }

    protected function convertLocation(BuilderiusTemplateLocationInterface $location): array
    {
        $name = $location->getName();
        if ($name === 'front_page') {
            if ('page' === get_option('show_on_front') && get_option('page_on_front')) {
                return [
                    BuilderiusTemplateLocation::NAME_FIELD => $name,
                    BuilderiusTemplateLocation::LABEL_FIELD => $location->getLabel(),
                    'enabled' => true,
                    BuilderiusTemplateLocation::SORT_ORDER_FIELD => $location->getSortOrder(),
                    BuilderiusTemplateLocation::VALID_WITHOUT_CONDITIONS_FIELD => $location->isValidWithoutConditions()
                ];
            } else {
                return [
                    BuilderiusTemplateLocation::NAME_FIELD => $name,
                    BuilderiusTemplateLocation::LABEL_FIELD => $location->getLabel(),
                    'enabled' => false,
                    'link' => 'No front page! Set it now.',
                    'href' => admin_url('options-reading.php'),
                    BuilderiusTemplateLocation::SORT_ORDER_FIELD => $location->getSortOrder(),
                    BuilderiusTemplateLocation::VALID_WITHOUT_CONDITIONS_FIELD => $location->isValidWithoutConditions()

                ];
            }
        }
        if ($name === 'home') {
            if ('posts' === get_option('show_on_front') || get_option('page_for_posts')) {
                return [
                    BuilderiusTemplateLocation::NAME_FIELD => $name,
                    BuilderiusTemplateLocation::LABEL_FIELD => $location->getLabel(),
                    'enabled' => true,
                    BuilderiusTemplateLocation::SORT_ORDER_FIELD => $location->getSortOrder(),
                    BuilderiusTemplateLocation::VALID_WITHOUT_CONDITIONS_FIELD => $location->isValidWithoutConditions()
                ];
            } else {
                return [
                    BuilderiusTemplateLocation::NAME_FIELD => $name,
                    BuilderiusTemplateLocation::LABEL_FIELD => $location->getLabel(),
                    'enabled' => false,
                    'link' => 'No blog index! Set it now.',
                    'href' => admin_url('options-reading.php'),
                    BuilderiusTemplateLocation::SORT_ORDER_FIELD => $location->getSortOrder(),
                    BuilderiusTemplateLocation::VALID_WITHOUT_CONDITIONS_FIELD => $location->isValidWithoutConditions()
                ];
            }
        }

        return [
            BuilderiusTemplateLocation::NAME_FIELD => $name,
            BuilderiusTemplateLocation::LABEL_FIELD => $location->getLabel(),
            'enabled' => true,
            BuilderiusTemplateLocation::SORT_ORDER_FIELD => $location->getSortOrder(),
            BuilderiusTemplateLocation::VALID_WITHOUT_CONDITIONS_FIELD => $location->isValidWithoutConditions()
        ];
    }
}
