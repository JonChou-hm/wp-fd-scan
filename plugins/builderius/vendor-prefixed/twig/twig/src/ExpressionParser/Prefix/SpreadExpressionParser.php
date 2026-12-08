<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Twig\ExpressionParser\Prefix;

use Builderius\Twig\Error\SyntaxError;
use Builderius\Twig\ExpressionParser\AbstractExpressionParser;
use Builderius\Twig\ExpressionParser\ExpressionParserDescriptionInterface;
use Builderius\Twig\ExpressionParser\PrefixExpressionParserInterface;
use Builderius\Twig\Node\Expression\AbstractExpression;
use Builderius\Twig\Parser;
use Builderius\Twig\Token;
/**
 * Sequences, mappings, and call arguments parse the spread operator themselves; it is invalid anywhere else.
 *
 * @internal
 */
final class SpreadExpressionParser extends AbstractExpressionParser implements PrefixExpressionParserInterface, ExpressionParserDescriptionInterface
{
    public function parse(Parser $parser, Token $token): AbstractExpression
    {
        throw new SyntaxError('The spread operator can only be used on sequence elements, mapping elements, and call arguments.', $token->getLine(), $parser->getStream()->getSourceContext());
    }
    public function getName(): string
    {
        return '...';
    }
    public function getDescription(): string
    {
        return 'Spread operator';
    }
    public function getPrecedence(): int
    {
        return 512;
    }
}
