<?php

namespace Plainwork\Ui\Component\Form;

use Plainwork\Http\Request;
use Plainwork\Ui\Component\Form\AbstractInput;

class PasswordInput extends AbstractInput
{
    private string $value = '';

    public function grab(Request $request): ?string
    {
        return $request->postParam($this->getName());
    }

    public function setValue(string $v): self
    {
        $this->value = $v;

        return $this;
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function render(self $el, Request $request, callable $next)
    {
        $el = $el
            ->withTag('input')
            ->withAttr('type', 'password')
            ->withAttr('value', $el->getValue())
            ;

        return $next($el, $request);
    }
}
