<?php

namespace Resplease\Core\Web;

use Plainwork\Ui\Html;

class RsvpPresenter
{
    public function state(string $stateId, ?string $forceLabel = null)
    {
        $allStyle = ['padding' => '0 .25em', 'border-radius' => '.25em'];
        $style = [
            'yes' => ['background-color' => '#0b0', 'color' => '#fff'],
            'no' => ['background-color' => '#b00', 'color' => '#fff'],
            'pending' => ['background-color' => '#fc3'],
        ];

        $options = [
            'yes' => '__Yes__',
            'no' => '__No__',
            'pending' => '__Maybe__',
        ];

        $html = new Html();

        $k = $stateId;
        $title = $options[$k];
        $v = $forceLabel ?? $title;

        $ret = $html->el('span', $v)
            ->withAttr('title', $title)
            ->withAttr('style', $allStyle + $style[$k])
            ;

        return $ret;
    }
}