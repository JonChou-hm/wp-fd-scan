<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace WPBitsBlockStudio\Vendor\Twig\Node\Expression\Binary;

use WPBitsBlockStudio\Vendor\Twig\Compiler;
use WPBitsBlockStudio\Vendor\Twig\Node\CoercesChildrenToStringInterface;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\ReturnBoolInterface;

class NotInBinary extends AbstractBinary implements ReturnBoolInterface, CoercesChildrenToStringInterface
{
    public function compile(Compiler $compiler): void
    {
        $compiler
            ->raw('!CoreExtension::inFilter(')
            ->subcompile($this->getNode('left'))
            ->raw(', ')
            ->subcompile($this->getNode('right'))
            ->raw(')')
        ;
    }

    public function operator(Compiler $compiler): Compiler
    {
        return $compiler->raw('not in');
    }

    public function getStringCoercedChildNames(): array
    {
        return ['left', 'right'];
    }
}
