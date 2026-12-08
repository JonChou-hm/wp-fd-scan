<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Symfony\Bridge\Twig\Extension;

use Builderius\Twig\Extension\AbstractExtension;
use Builderius\Twig\TwigFilter;
/**
 * @author Jesse Rushlow <jr@rushlow.dev>
 */
final class SerializerExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('serialize', [SerializerRuntime::class, 'serialize'])];
    }
}
