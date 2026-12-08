<?php

namespace Plainwork\Ui\Component;

class Collection
{
    private array $items = [];

    public function __construct(...$items)
    {
        if ((1 === count($items)) && is_array(current($items))){
            $items = current($items);
        }
        $this->items = $items;
    }

    public function add($item): self
    {
        $this->items[] = $item;

        return $this;
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function render(self $el)
    {
        $items = $el->getItems();
        if (!$items) {
            return;
        }

        $ret = new HtmlElement('');
        foreach ($items as $item) {
            $ret->append($item);
        }

        return $ret;
    }
}
