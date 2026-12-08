<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Builderius\Twig\ExpressionParser\Infix;

use Builderius\Twig\Error\SyntaxError;
use Builderius\Twig\ExpressionParser\AbstractExpressionParser;
use Builderius\Twig\ExpressionParser\ExpressionParserDescriptionInterface;
use Builderius\Twig\ExpressionParser\InfixAssociativity;
use Builderius\Twig\ExpressionParser\InfixExpressionParserInterface;
use Builderius\Twig\Lexer;
use Builderius\Twig\Node\Expression\AbstractExpression;
use Builderius\Twig\Node\Expression\ArrayExpression;
use Builderius\Twig\Node\Expression\ConstantExpression;
use Builderius\Twig\Node\Expression\GetAttrExpression;
use Builderius\Twig\Node\Expression\MacroReferenceExpression;
use Builderius\Twig\Node\Expression\NameExpression;
use Builderius\Twig\Node\Expression\Variable\MacroVariable;
use Builderius\Twig\Parser;
use Builderius\Twig\Template;
use Builderius\Twig\Token;
/**
 * @internal
 */
final class DotExpressionParser extends AbstractExpressionParser implements InfixExpressionParserInterface, ExpressionParserDescriptionInterface
{
    use ArgumentsTrait;
    public function parse(Parser $parser, AbstractExpression $expr, Token $token): AbstractExpression
    {
        $nullSafe = '?.' === $token->getValue();
        $stream = $parser->getStream();
        $token = $stream->getCurrent();
        $lineno = $token->getLine();
        $arguments = new ArrayExpression([], $lineno);
        $type = Template::ANY_CALL;
        if ($stream->nextIf(Token::OPERATOR_TYPE, '(')) {
            $attribute = $parser->parseExpression();
            $stream->expect(Token::PUNCTUATION_TYPE, ')');
        } else {
            $token = $stream->next();
            if ($token->test(Token::NAME_TYPE) || $token->test(Token::NUMBER_TYPE) || $token->test(Token::OPERATOR_TYPE) && preg_match(Lexer::REGEX_NAME, $token->getValue())) {
                $attribute = new ConstantExpression($token->getValue(), $token->getLine());
            } else {
                throw new SyntaxError(\sprintf('Expected name or number, got value "%s" of type "%s".', $token->getValue(), $token->toEnglish()), $token->getLine(), $stream->getSourceContext());
            }
        }
        $isMacroTarget = $expr instanceof NameExpression && (null !== $parser->getImportedSymbol('template', $expr->getAttribute('name')) || '_self' === $expr->getAttribute('name'));
        if ($stream->test(Token::OPERATOR_TYPE, '(')) {
            $type = Template::METHOD_CALL;
            $arguments = $this->parseCallableArguments($parser, $token->getLine(), preserveNames: $isMacroTarget);
        }
        if ($isMacroTarget) {
            $name = $attribute instanceof ConstantExpression ? (string) $attribute->getAttribute('value') : $attribute;
            $node = new MacroReferenceExpression(new MacroVariable($expr->getAttribute('name'), $expr->getTemplateLine()), $name, $arguments, $expr->getTemplateLine());
            $node->setHasCallParentheses(Template::METHOD_CALL === $type);
            return $node;
        }
        return new GetAttrExpression($expr, $attribute, $arguments, $type, $lineno, $nullSafe);
    }
    public function getName(): string
    {
        return '.';
    }
    public function getAliases(): array
    {
        return ['?.'];
    }
    public function getDescription(): string
    {
        return 'Get an attribute on a variable';
    }
    public function getPrecedence(): int
    {
        return 512;
    }
    public function getAssociativity(): InfixAssociativity
    {
        return InfixAssociativity::Left;
    }
}
