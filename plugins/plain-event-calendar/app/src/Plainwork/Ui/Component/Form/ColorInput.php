<?php

namespace Plainwork\Ui\Component\Form;

use Plainwork\Http\Request;
use Plainwork\Ui\Component\Form\AbstractInput;

class ColorInput extends AbstractInput
{
    private string $value = '#cbe86b';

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
}
