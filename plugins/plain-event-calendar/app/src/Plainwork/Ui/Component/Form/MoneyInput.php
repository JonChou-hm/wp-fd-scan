<?php

namespace Plainwork\Ui\Component\Form;

use Plainwork\Http\Request;
use Plainwork\Ui\Html;
use Plainwork\Ui\Component\Form\AbstractInput;
use Plainwork\Ui\Component\Form\NumberInput;

class MoneyInput extends AbstractInput
{
    private ?int $value = null;

    public function grab(Request $request): ?int
    {
        $name = $this->getName();

        $dollar = new NumberInput($name);
        $ret = $dollar->grab($request);

        if (null === $ret) {
            return null;
        }

        $nameCent = $name . '_cent';
        $cent = new NumberInput($nameCent);
        $retCent = $cent->grab($request);

        $ret = $ret * 100 + $retCent;

        return $ret;
    }

    public function setValue(int $v): self
    {
        $this->value = $v;

        return $this;
    }

    public function getValue(): ?int
    {
        return $this->value;
    }

    public function render(self $el, Request $request)
    {
        $name = $this->getName();

        $nameDollar = $name;
        $nameCent = $name . '_cent';

        $value = $this->getValue();
        if (null !== $value) {
            $valueCent = $value % 100;
            $valueDollar = ($value - $valueCent) / 100;
        }

        $html = new Html();
        $dollar = $html->numberInput($nameDollar);
        if (null !== $value) {
            $dollar->setValue($valueDollar);
        }
        $dollar->setMin(0);

        $cent = $html->numberInput($nameCent);
        if (null !== $value) {
            $cent->setValue($valueCent);
        }
        $cent->setMin(0);
        $cent->setMax(99);

        $ret = $html->inlineList($dollar, $cent);

        return $ret;
    }
}
