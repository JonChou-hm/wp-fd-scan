<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class LoadPluginTextDomainHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args): void
    {
        $locale = determine_locale();
        $transient_key = 'builderius_textdomain_' . $locale;

        if (!get_transient($transient_key)) {
            load_plugin_textdomain( 'builderius', false, plugin_basename( dirname(__DIR__, 3) . '/Resources/languages' ) );
            set_transient($transient_key, true, DAY_IN_SECONDS); // Cache for a day
        }
    }
}