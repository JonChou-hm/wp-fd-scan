<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Symfony\Bridge\Twig\Test\Traits;

use Builderius\Symfony\Component\DependencyInjection\ServiceLocator;
use Builderius\Symfony\Component\Form\FormRenderer;
use Builderius\Twig\Environment;
use Builderius\Twig\RuntimeLoader\ContainerRuntimeLoader;
trait RuntimeLoaderProvider
{
    /**
     * @return void
     */
    protected function registerTwigRuntimeLoader(Environment $environment, FormRenderer $renderer)
    {
        $environment->addRuntimeLoader(new ContainerRuntimeLoader(new ServiceLocator([FormRenderer::class => static fn() => $renderer])));
    }
}
