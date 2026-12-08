<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use WPBitsBlockStudio\Vendor\Twig\Environment;
use WPBitsBlockStudio\Vendor\Twig\Extension\StringLoaderExtension;
use WPBitsBlockStudio\Vendor\Twig\TemplateWrapper;

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_template_from_string(Environment $env, $template, ?string $name = null): TemplateWrapper
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return StringLoaderExtension::templateFromString($env, $template, $name);
}
