<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace WPBitsBlockStudio\Vendor\Twig\Node\Expression\Filter;

use WPBitsBlockStudio\Vendor\Twig\Attribute\FirstClassTwigCallableReady;
use WPBitsBlockStudio\Vendor\Twig\Compiler;
use WPBitsBlockStudio\Vendor\Twig\Node\EmptyNode;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\ConstantExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\FilterExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Node;
use WPBitsBlockStudio\Vendor\Twig\TwigFilter;

/**
 * @author Fabien Potencier <fabien@symfony.com>
 */
class RawFilter extends FilterExpression
{
    /**
     * @param AbstractExpression $node
     */
    #[FirstClassTwigCallableReady]
    public function __construct(Node $node, TwigFilter|ConstantExpression|null $filter = null, ?Node $arguments = null, int $lineno = 0)
    {
        if (!$node instanceof AbstractExpression) {
            wpbs_vendortrigger_deprecation('twig/twig', '3.15', 'Not passing a "%s" instance to the "node" argument of "%s" is deprecated ("%s" given).', AbstractExpression::class, static::class, $node::class);
        }

        parent::__construct($node, $filter ?: new TwigFilter('raw', null, ['is_safe' => ['all']]), $arguments ?: new EmptyNode(), $lineno ?: $node->getTemplateLine());
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->subcompile($this->getNode('node'));
    }
}
