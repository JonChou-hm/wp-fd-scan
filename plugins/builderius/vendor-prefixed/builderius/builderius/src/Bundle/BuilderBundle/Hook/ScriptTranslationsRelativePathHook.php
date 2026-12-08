<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

/**
 * WordPress finds a script's JSON translations by the md5 of the script's path relative
 * to its plugin, and the committed `languages-js` files were generated when scripts lived
 * at `assets/js/...` in the plugin root. A package's scripts are now built into
 * `assets/<package>/js/...`, so the package folder is cut out again.
 */
class ScriptTranslationsRelativePathHook extends AbstractFilter
{
    private const PACKAGE_ASSETS = '#^assets/builderius(-pro|-studio)?/#';

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $relative = $args[0];
        if (!is_string($relative)) {
            return $relative;
        }

        return preg_replace(self::PACKAGE_ASSETS, 'assets/', $relative);
    }
}
