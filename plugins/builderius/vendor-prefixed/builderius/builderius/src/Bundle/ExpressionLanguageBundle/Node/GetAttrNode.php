<?php

namespace Builderius\Bundle\ExpressionLanguageBundle\Node;

use Builderius\Symfony\Component\ExpressionLanguage\Compiler;
use Builderius\Symfony\Component\ExpressionLanguage\Node\ArrayNode;
use Builderius\Symfony\Component\ExpressionLanguage\Node\Node;
use Builderius\Symfony\Component\PropertyAccess\Exception\NoSuchPropertyException;
use Builderius\Symfony\Component\PropertyAccess\Exception\UninitializedPropertyException;
use Builderius\Symfony\Component\PropertyAccess\PropertyAccess;

class GetAttrNode extends Node
{
    const PROPERTY_CALL = 1;
    const METHOD_CALL = 2;
    const ARRAY_CALL = 3;

    public function __construct(Node $node, Node $attribute, ArrayNode $arguments, int $type)
    {
        parent::__construct(['node' => $node, 'attribute' => $attribute, 'arguments' => $arguments], ['type' => $type]);
    }

    public function compile(Compiler $compiler): void
    {
        switch ($this->attributes['type']) {
            case self::PROPERTY_CALL:
                $compiler->compile($this->nodes['node'])->raw('->')->raw($this->nodes['attribute']->attributes['value']);
                break;
            case self::METHOD_CALL:
                $compiler->compile($this->nodes['node'])->raw('->')->raw($this->nodes['attribute']->attributes['value'])->raw('(')->compile($this->nodes['arguments'])->raw(')');
                break;
            case self::ARRAY_CALL:
                $compiler->compile($this->nodes['node'])->raw('[')->compile($this->nodes['attribute'])->raw(']');
                break;
        }
    }

    public function evaluate(array $functions, array $values): mixed
    {
        switch ($this->attributes['type']) {
            case self::PROPERTY_CALL:
                $obj = (object)$this->nodes['node']->evaluate($functions, $values);
                if (!\is_object($obj)) {
                    throw new \RuntimeException('Unable to get a property on a non-object.');
                }
                $property = $this->nodes['attribute']->attributes['value'];

                return self::readProperty($obj, $property);
            case self::METHOD_CALL:
                $obj = (object)$this->nodes['node']->evaluate($functions, $values);
                if (!\is_object($obj)) {
                    throw new \RuntimeException('Unable to get a property on a non-object.');
                }
                if (!\is_callable($toCall = [$obj, $this->nodes['attribute']->attributes['value']])) {
                    throw new \RuntimeException(\sprintf('Unable to call method "%s" of object "%s".', $this->nodes['attribute']->attributes['value'], \get_class($obj)));
                }
                return $toCall(...\array_values($this->nodes['arguments']->evaluate($functions, $values)));
            case self::ARRAY_CALL:
                $array = $this->nodes['node']->evaluate($functions, $values);
                $key = $this->nodes['attribute']->evaluate($functions, $values);
                if (is_array($array) || $array instanceof \ArrayAccess) {
                    return $array[$key];
                } elseif (is_object($array)) {
                    return self::readProperty($array, $key);
                } else {
                    throw new \RuntimeException('Unable to get an item on a non-array.');
                }
        }
    }

    /**
     * A property that is not there reads as null, rather than throwing.
     *
     * TWO ways it can be missing, and WordPress produces both on an ordinary
     * request:
     *
     * - UNINITIALIZED. `WP_Query::init()` does `unset($this->post)` and only
     *   assigns it again when the query returns something, so on an empty
     *   query `public $post;` is declared, public and untyped — exactly the
     *   shape Symfony reports as uninitialized rather than null.
     * - ABSENT. Reading `wp.post.ID` once `wp.post` is null asks stdClass for
     *   an `ID` it has not got.
     *
     * Both used to throw, and an expression is evaluated on `wp` for the
     * apply rules of EVERY template on EVERY request — so one unresolvable
     * URL took the whole site down with it. Reported from a live site: a feed
     * URL for a post that does not exist, `/does-not-exist/feed/`, served 500
     * about 74 times in three days, to Baiduspider among others. WordPress
     * never 404s a feed ({@see \WP::handle_404()} opts feeds out), so the
     * request runs on with an empty WP_Query and the apply rule reads a post
     * that was never there.
     *
     * Null is also what the canvas's JavaScript engine answers for the same
     * read, so the two agree on it rather than one of them exploding.
     *
     * The caller that evaluates apply rules catches throwables as well, since
     * b2fc9fa4 — this is the other half of that: no exception to catch, and
     * every other caller of the expression language gets the same safety
     * without having to know about it.
     */
    private static function readProperty(object $object, string $property): mixed
    {
        try {
            return PropertyAccess::createPropertyAccessor()->getValue($object, $property);
        } catch (UninitializedPropertyException | NoSuchPropertyException) {
            return null;
        }
    }

    public function toArray(): array
    {
        switch ($this->attributes['type']) {
            case self::PROPERTY_CALL:
                return [$this->nodes['node'], '.', $this->nodes['attribute']];
            case self::METHOD_CALL:
                return [$this->nodes['node'], '.', $this->nodes['attribute'], '(', $this->nodes['arguments'], ')'];
            case self::ARRAY_CALL:
                return [$this->nodes['node'], '[', $this->nodes['attribute'], ']'];
            default:
                return [];
        }
    }
}
