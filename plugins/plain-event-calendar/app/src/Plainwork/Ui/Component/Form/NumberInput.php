<?php

namespace Plainwork\Ui\Component\Form;

use Plainwork\Http\Request;
use Plainwork\Ui\Component\Form\AbstractInput;

class NumberInput extends AbstractInput
{
    private ?int $value = null;
    private ?int $min = null;
    private ?int $max = null;
    private int $step = 1;

    public function grab(Request $request): ?int
    {
        $ret = $request->postParam($this->getName());
        if (null !== $ret) {
            $ret = (int) $ret;
        }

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

    public function setMin(int $min): self
    {
        $this->min = $min;

        if (null === $this->value) {
            $this->setValue($min);
        }

        return $this;
    }

    public function getMin(): ?int
    {
        return $this->min;
    }

    public function setMax(int $max): self
    {
        $this->max = $max;

        return $this;
    }

    public function getMax(): ?int
    {
        return $this->max;
    }

    public function setStep(int $v): self
    {
        $this->step = $v;

        return $this;
    }

    public function getStep(): int
    {
        return $this->step;
    }

    public function render(self $el, Request $request, callable $next)
    {
        $el = $el
            ->withTag('input')
            ->withAttr('type', 'number')
            ->withAttr('value', (string) $el->getValue())
            ;

        $min = $el->getMin();
        if (null !== $min) {
            $el->withAttr('min', $min);
        }

        $max = $el->getMax();
        if (null !== $max) {
            $el->withAttr('max', $max);
        }

        $step = $el->getStep();
        if (null !== $step) {
            $el->withAttr('step', $step);
        }

        if (!$el->getAttr('size')) {
            $el = $el->withAttr('size', 6);
        }

        return $next($el, $request);
    }
}
