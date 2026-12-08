<?php

namespace Plainwork\Ui\Component;

final class HomePinger
{
    public string $home = 'https://host.local/homepinger/';
    public string $version = '';
    public string $product = '';
    public string $license = '';
    public string $currentUri = '';
    public bool $debug = false;

    public function render(self $el)
    {
        if ($el->debug) {
            $el->home = 'https://host.local/homepinger/';
        }

        $props = $this->props($el);
        if (!$props) {
            return;
        }

        $propString = [];
        foreach ($props as $k => $v) {
            $propString[] = 'data-pw-' . $k . '="' . htmlspecialchars($v, ENT_QUOTES) . '"';
        }
        $propString = join(' ', $propString);

        $tag = '<div id="pw-homepinger" ' . $propString . '>';
        $closeTag = '</div>';

        $content = '';
        if ($el->debug) {
            $content = 'HomePinger: ' . htmlspecialchars($tag . $closeTag);
        }

        $ret = $tag . $content . $closeTag;

        return $ret;
    }

    private function props(self $el): array
    {
        $p = [];

        if ($el->home) {
            $p['home'] = $el->home;
        }
        if ($el->product) {
            $p['prd'] = $el->product;
        }
        if ($el->version) {
            $va = explode('.', $el->version);
            $versionNo = 1000 * $va[0] + 100 * $va[1] + $va[2];
            $p['ver'] = $versionNo;
        }
        if ($el->license) {
            $p['lic'] = md5($el->license);
        }
        if ($el->debug) {
            $p['debug'] = 1;
        }

        return $p;
    }
}
