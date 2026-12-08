<?php

namespace Plainwork\Ui\Component\Form;

use Plainwork\Http\Request;
use Plainwork\Ui\Component\Form\AbstractInput;

class TextareaInput extends AbstractInput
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

    public function getValue(): string
    {
        return $this->value;
    }

    public function render(self $el, Request $request, callable $next)
    {
        $value = $el->getValue();
        $value = esc_textarea($value);

        $el = $el
            ->withTag('textarea')
            ->setContent($value)
            ;

        if (null === $el->getAttr('rows')) {
            $el->withAttr('rows', 6);
        }

        return $next($el, $request);
    }
}
