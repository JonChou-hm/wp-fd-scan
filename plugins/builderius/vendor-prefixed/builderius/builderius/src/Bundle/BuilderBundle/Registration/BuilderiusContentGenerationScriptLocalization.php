<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusContentGeneration;

/**
 * Hands the builder the content-generation marker it booted against.
 *
 * The JS side captures this ONCE at load and never refreshes it, so a window
 * that booted before an extraction keeps reporting the old value for as long as
 * it stays open — which is exactly what lets its peers recognise it as stale.
 */
class BuilderiusContentGenerationScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'contentGeneration';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        return BuilderiusContentGeneration::get();
    }
}
