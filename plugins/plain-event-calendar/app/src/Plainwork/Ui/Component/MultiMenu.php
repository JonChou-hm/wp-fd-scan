<?php

namespace Plainwork\Ui\Component;

use Plainwork\Http\Request;
use Plainwork\Ui\Html;
use Plainwork\Ui\Component\Menu;

class MultiMenu extends AbstractTag
{
    private array $sections = [];
    private array $sectionLabels = [];

    public function getSections(): array
    {
        return array_keys($this->sections);
    }

    public function addSection(string $sectionId, $label): self
    {
        $this->sections[$sectionId] ??= new Menu();
        $this->sectionLabels[$sectionId] = $label;

        return $this;
    }

    public function add(string $sectionId, $item, ?int $weight = null): self
    {
        if (!isset($this->sections[$sectionId])) {
            throw new \InvalidArgumentException('section ' . $sectionId . ' is not registered');
        }
        $this->sections[$sectionId]->add($item, $weight);

        return $this;
    }

    public function render(self $el, Request $request)
    {
        $html = new Html();

        $ret = [];
        foreach ($this->sections as $sectionId => $menu) {
            $menu->setVertical(true);
            $menu->setCollapsible($this->sectionLabels[$sectionId] ?? '__Menu__');
            $ret[] = $menu;
        }
        $ret = $html->grid(4, $ret);

        return $ret;
    }
}
