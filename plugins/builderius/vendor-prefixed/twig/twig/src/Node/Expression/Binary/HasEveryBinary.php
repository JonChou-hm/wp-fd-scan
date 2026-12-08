<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Twig\Node\Expression\Binary;

use Builderius\Twig\Compiler;
use Builderius\Twig\Node\Expression\ReturnBoolInterface;
class HasEveryBinary extends AbstractBinary implements ReturnBoolInterface
{
    public function compile(Compiler $compiler): void
    {
        $compiler->raw('CoreExtension::arrayEvery($this->env, ')->subcompile($this->getNode('left'))->raw(', ')->subcompile($this->getNode('right'))->raw(', $this->env->hasExtension(\Builderius\Twig\Extension\SandboxExtension::class) && $this->env->getExtension(\Builderius\Twig\Extension\SandboxExtension::class)->getChecker()->isSandboxed($this->source))');
    }
    public function operator(Compiler $compiler): Compiler
    {
        return $compiler->raw('');
    }
}
