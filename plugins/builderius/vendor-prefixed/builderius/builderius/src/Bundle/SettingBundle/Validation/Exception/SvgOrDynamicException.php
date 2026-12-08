<?php

namespace Builderius\Bundle\SettingBundle\Validation\Exception;

use Builderius\Respect\Validation\Exceptions\ValidationException;

final class SvgOrDynamicException extends ValidationException
{
    /**
     * {@inheritDoc}
     *
     * Names the attribute or element rather than printing the SVG back. The
     * inherited message was "{{name}} is not valid SVG", where {{name}} is the
     * whole icon — true, and of no use to anyone trying to fix it.
     */
    protected $defaultTemplates = [
        self::MODE_DEFAULT => [
            self::STANDARD => 'This SVG cannot be saved: {{removed}}'
        ]
    ];
}
