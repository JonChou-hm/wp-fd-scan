<?php

namespace Builderius\Bundle\FormBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class AdminFormSubmissionsIndexScriptTranslationsLoadHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        wp_set_script_translations( 'builderius-admin-form-submissions-index', 'builderius', dirname(__DIR__, 3) . '/Resources/languages-js' );
    }
}