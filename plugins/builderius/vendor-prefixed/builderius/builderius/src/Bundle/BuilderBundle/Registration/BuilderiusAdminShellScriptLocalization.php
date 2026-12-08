<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bootstrap\BuilderiusPlugins;

/**
 * What every Builderius admin page needs to know about the running edition: its tier and name
 * (Community, Website, Professional, Studio), so the top bar can offer an upgrade below Studio and
 * the pages can describe Studio features as included or available.
 */
class BuilderiusAdminShellScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'adminShell';

    const PRICING_URL = 'https://builderius.io/pricing';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $header = defined('BUILDERIUS_LOADED') ? BuilderiusPlugins::header(BUILDERIUS_LOADED) : null;

        return [
            'edition' => $header['edition'] ?? 'community',
            'name' => $header['name'] ?? 'Builderius Community',
            'rank' => $header['rank'] ?? 1,
            'pricingUrl' => self::PRICING_URL,
        ];
    }
}
