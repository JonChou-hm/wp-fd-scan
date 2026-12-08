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

use WPBitsBlockStudio\Vendor\Twig\Attribute\FirstClassTwigCallableReady;
use WPBitsBlockStudio\Vendor\Twig\Error\SyntaxError;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\AbstractExpressionParser;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\ExpressionParserDescriptionInterface;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\InfixAssociativity;
use WPBitsBlockStudio\Vendor\Twig\ExpressionParser\InfixExpressionParserInterface;
use WPBitsBlockStudio\Vendor\Twig\Node\EmptyNode;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\AbstractExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\MacroReferenceExpression;
use WPBitsBlockStudio\Vendor\Twig\Node\Expression\NameExpression;
use WPBitsBlockStudio\Vendor\Twig\Parser;
use WPBitsBlockStudio\Vendor\Twig\Token;

/**
 * @internal
 */
final class FunctionExpressionParser extends AbstractExpressionParser implements InfixExpressionParserInterface, ExpressionParserDescriptionInterface
{
    use ArgumentsTrait;

    private $readyNodes = [];

    public function parse(Parser $parser, AbstractExpression $expr, Token $token): AbstractExpression
    {
        $line = $token->getLine();
        if (!$expr instanceof NameExpression) {
            throw new SyntaxError('Function name must be an identifier.', $line, $parser->getStream()->getSourceContext());
        }

        $name = $expr->getAttribute('name');

        if (null !== $alias = $parser->getImportedSymbol('function', $name)) {
            return new MacroReferenceExpression($alias['node']->getNode('var'), $alias['name'], $this->parseCallableArguments($parser, $line, false), $line);
        }

        $args = $this->parseNamedArguments($parser, false);

        $function = $parser->getFunction($name, $line);

        if ($function->getParserCallable()) {
            $fakeNode = new EmptyNode($line);
            $fakeNode->setSourceContext($parser->getStream()->getSourceContext());

            $node = ($function->getParserCallable())($parser, $fakeNode, $args, $line);
            // remember the original function name so the sandbox can enforce
            // the `allowedFunctions` allow-list even though the parser callable
            // returned a specialized node (e.g. `parent`, `block`, `attribute`).
            $node->setAttribute('sandboxed_function_name', $name);

            return $node;
        }

        if (!isset($this->readyNodes[$class = $function->getNodeClass()])) {
            $this->readyNodes[$class] = (bool) (new \ReflectionClass($class))->getConstructor()->getAttributes(FirstClassTwigCallableReady::class);
        }

        if (!$ready = $this->readyNodes[$class]) {
            wpbs_vendortrigger_deprecation('twig/twig', '3.12', 'Twig node "%s" is not marked as ready for passing a "TwigFunction" in the constructor instead of its name; please update your code and then add #[FirstClassTwigCallableReady] attribute to the constructor.', $class);
        }

        return new $class($ready ? $function : $function->getName(), $args, $line);
    }

    public function getName(): string
    {
        return '(';
    }

    public function getDescription(): string
    {
        return 'Twig function call';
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
