<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace WPBitsBlockStudio\Vendor\Twig\ExpressionParser;

use WPBitsBlockStudio\Vendor\Twig\Error\SyntaxError;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression;
use WPBitsBlockStudio\Vendor\Twig\Parser;
use WPBitsBlockStudio\Vendor\Twig\Token;

interface InfixExpressionParserInterface extends ExpressionParserInterface
{
    /**
     * @throws SyntaxError
     */
    public function parse(Parser $parser, AbstractExpression $left, Token $token): AbstractExpression;

    public function getAssociativity(): InfixAssociativity;
}
