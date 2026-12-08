<?php

namespace Plainwork\Ui\Component\Form;

use Plainwork\Http\Request;
use Plainwork\Ui\Component\Form\AbstractInput;

class TimeInput extends AbstractInput
{
    private ?int $value = null;

    public function grab(Request $request): ?int
    {
        $ret = $request->postParam($this->getName());
        if (null !== $ret) {
            $ret = (int) $ret;
        }

        return $ret;
    }

    public function setValue(?int $v): self
    {
        $this->value = $v;

        return $this;
    }

    public function getValue(): ?int
    {
        return $this->value;
    }

    public function render(self $el, Request $request, callable $next)
    {
        $value = $el->getValue();
        // $htmlValue = (null !== $value) ? $value->format('Y-m-d') : '';
        $htmlValue = $value;
// H:i

        if (null !== $value) {
            $m = ($value/60) % 60;
            $h = (($value/60) - $m) / 60;

            $htmlValue = sprintf("%02d:%02d", $h, $m);
        }

        $el = $el
            ->withTag('input')
            ->withAttr('type', 'time')
            ->withAttr('value', $htmlValue)
            ;

        return $next($el, $request);
    }

}
