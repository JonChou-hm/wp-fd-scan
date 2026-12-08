<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Twig\ExpressionParser;

use Builderius\Twig\Error\SyntaxError;
use Builderius\Twig\Node\Expression\AbstractExpression;
use Builderius\Twig\Parser;
use Builderius\Twig\Token;
interface InfixExpressionParserInterface extends ExpressionParserInterface
{
    /**
     * @throws SyntaxError
     */
    public function parse(Parser $parser, AbstractExpression $left, Token $token): AbstractExpression;
    public function getAssociativity(): InfixAssociativity;
}
