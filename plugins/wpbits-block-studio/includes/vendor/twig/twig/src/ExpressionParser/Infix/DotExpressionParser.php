<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace WPBitsBlockStudio\Vendor\Twig\ExpressionParser\Infix;

use WPBitsBlockStudio\Vendor\Twig\Error\SyntaxError;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\AbstractExpressionParser;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\ExpressionParserDescriptionInterface;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\InfixAssociativity;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\InfixExpressionParserInterface;
use WPBitsBlockStudio\Vendor\Twig\Lexer;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\ArrayExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\ConstantExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\GetAttrExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\MacroReferenceExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\NameExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\Variable\TemplateVariable;
use WPBitsBlockStudio\Vendor\Twig\Parser;
use WPBitsBlockStudio\Vendor\Twig\Template;
use WPBitsBlockStudio\Vendor\Twig\Token;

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
            if (
                $token->test(Token::NAME_TYPE)
                || $token->test(Token::NUMBER_TYPE)
                || ($token->test(Token::OPERATOR_TYPE) && preg_match(Lexer::REGEX_NAME, $token->getValue()))
            ) {
                $attribute = new ConstantExpression($token->getValue(), $token->getLine());
            } else {
                throw new SyntaxError(\sprintf('Expected name or number, got value "%s" of type "%s".', $token->getValue(), $token->toEnglish()), $token->getLine(), $stream->getSourceContext());
            }
        }

        if ($stream->test(Token::OPERATOR_TYPE, '(')) {
            $type = Template::METHOD_CALL;
            $arguments = $this->parseCallableArguments($parser, $token->getLine());
        }

        if (
            $expr instanceof NameExpression
            && $attribute instanceof ConstantExpression
            && \is_string($name = $attribute->getAttribute('value'))
            && preg_match('#^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$#D', $name)
            && (
                null !== $parser->getImportedSymbol('template', $expr->getAttribute('name'))
                || '_self' === $expr->getAttribute('name')
            )
        ) {
            return new MacroReferenceExpression(new TemplateVariable($expr->getAttribute('name'), $expr->getTemplateLine()), 'macro_'.$name, $arguments, $expr->getTemplateLine());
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
