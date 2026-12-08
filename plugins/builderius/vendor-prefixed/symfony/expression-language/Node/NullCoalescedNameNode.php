<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Symfony\Component\ExpressionLanguage\Node;

use Builderius\Symfony\Component\ExpressionLanguage\Compiler;
/**
 * @author Adam Kiss <hello@adamkiss.com>
 *
 * @internal
 */
class NullCoalescedNameNode extends Node
{
    public function __construct(string $name)
    {
        parent::__construct([], ['name' => $name]);
    }
    public function compile(Compiler $compiler): void
    {
        $compiler->raw('$' . $this->attributes['name'] . ' ?? null');
    }
    public function evaluate(array $functions, array $values): mixed
    {
        return null;
    }
    public function toArray(): array
    {
        return [$this->attributes['name'] . ' ?? null'];
    }
}
