<?php

namespace Plainwork\Ui\Component;

use Plainwork\Ui\Component\HtmlElement;

final class BlockList extends AbstractTag
{
    public bool $asTable = false;
    private array $items = [];
    private int $spacing = 2;

    public function __construct(...$items)
    {
        if ((1 === count($items)) && is_array(current($items))){
            $items = current($items);
        }
        $this->items = $items;
    }

    public function asTable(bool $v = true): self
    {
        $this->asTable = $v;

        return $this;
    }

    public function smallSpacing(): self
    {
        return $this->setSpacing(1);
    }

    public function largeSpacing(): self
    {
        return $this->setSpacing(3);
    }

    public function noSpacing(): self
    {
        return $this->setSpacing(0);
    }

    public function setSpacing(int $v): self
    {
        if ($v < 0) {
            $v = 0;
        }
        if ($v > 3) {
            $v = 3;
        }
        $this->spacing = $v;

        return $this;
    }

    public function getSpacing(): int
    {
        return $this->spacing;
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function add($item): self
    {
        $this->items[] = $item;

        return $this;
    }

    public function render(self $el)
    {
        $spacing = $el->getSpacing();
        $items = $el->getItems();
        if (!$items) {
            return;
        }

        if ($el->asTable) {
            $ret = (new Table());
            foreach ($items as $id => $item) {
                $ret->withCell($id, 1)->setContent($item);
            }

            return $ret;
        }

        if (count($items) < 2) {
            return current($items);
        }

        $ret = (new HtmlElement('div'))
            ->withAttr('class', 'pw-block-list')
            ;

        if (2 !== $spacing) {
            $ret->withAttr('class', 'pw-spacing-' . $spacing);
        }

        $attr = $el->getAttr();
        foreach ($attr as $k_ => $v_) {
            $ret->withAttr($k_, $v_);
        }

        foreach ($items as $item) {
            $attrs = [];

        // item with attributes
            if (is_array($item) && isset($item[1]) && is_array($item[1])) {
                list($item, $attrs) = $item;
            }

            $v = new HtmlElement('div', $item);
            foreach ($attrs as $attrK => $attrV) {
                $v->withAttr($attrK, $attrV);
            }

            $ret->append($v);
        }

        foreach ($el->getChildren() as $child) {
            $ret->append($child);
        }

        return $ret;
    }
}
