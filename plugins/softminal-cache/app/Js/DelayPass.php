<?php

namespace SoftminalCache\App\Js;

use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\Html\Tag;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Delay JS: scripts wait until the visitor first scrolls, taps, moves the mouse or presses a key.
 *
 * Each delayed `<script>` gets `type="text/softminal-delay"` (the original type in `data-smc-type`)
 * and its `src` moved to `data-smc-src`, so the browser skips it. A small loader at the end of the
 * page then runs them all in their original order on the first interaction. Listeners the delayed
 * scripts add for `DOMContentLoaded` and `load` are called once they have all run, because those
 * events are long gone by then.
 *
 * Never delayed: logged-in visitors' pages, data scripts (JSON, templates), jQuery itself (inline
 * code everywhere expects it), consent banners from KEEP, scripts marked `data-no-delay` or
 * `data-cfasync="false"`, and the user's exclusion list.
 */
final class DelayPass implements Pass
{
    const TYPE = 'text/softminal-delay';

    /** Cookie and consent tools: they must show before any tracking can start. Matched like exclusions. */
    const KEEP = [
        'complianz', 'cmplz', 'cookieyes', 'cookie-law-info', 'cookielawinfo', 'borlabs', 'iubenda', 'cookiebot',
        'consent.cookiebot', 'usercentrics', 'termly', 'osano', 'otSDKStub', 'optanon', 'onetrust', 'real-cookie-banner',
        'moove_gdpr', 'gdpr-cookie-compliance', 'cookie-notice', 'cookie-notice-front', 'gdpr-cookie-consent',
        "gtag('consent'", 'gtag("consent"',
    ];

    /** @var list<string> */
    private array $exclusions;

    private bool $immediate;

    /**
     * @param array<string, mixed> $options   Cleaned settings of the JS module.
     * @param bool                 $immediate Run the scripts at once (the self-check loads the page with no visitor to interact).
     */
    public function __construct(array $options, bool $immediate = false)
    {
        $this->exclusions = array_values(array_map('strval', (array) ($options['exclusions'] ?? [])));
        $this->immediate  = $immediate;
    }

    public function id(): string
    {
        return 'js-delay';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_JS;
    }

    public function process(Document $document, Context $context): void
    {
        if ($context->isLoggedIn()) {
            return;
        }

        $delayed = 0;
        foreach ($document->tags('script') as $tag) {
            if ($this->delay($tag)) {
                ++$delayed;
            }
        }
        if ($delayed === 0) {
            return;
        }

        $loader = '<script id="softminal-cache-delay" data-no-delay>' . self::loader($this->immediate) . '</script>';
        if (!$document->appendToBody($loader)) {
            $document->appendToHead($loader);
        }
    }

    private function delay(Tag $tag): bool
    {
        if ($tag->inNoscript() || $tag->inTemplate() || $tag->hasAttr('data-no-delay') || $tag->hasAttr('data-smc-src')) {
            return false;
        }
        if (strtolower((string) $tag->attr('data-cfasync')) === 'false') {
            return false;
        }
        $type = strtolower(trim((string) $tag->attr('type')));
        if (!in_array($type, JsPass::CLASSIC, true) && $type !== 'module') {
            return false;
        }

        $src  = (string) $tag->attr('src');
        $id   = (string) $tag->attr('id');
        $code = $src === '' ? $tag->content() : '';
        if ($src === '' && trim($code) === '') {
            return false;
        }
        if (JsPass::isJquery($src, $id) || ExclusionList::matches(self::KEEP, $src, $id, $code) || ExclusionList::matches($this->exclusions, $src, $id, $code)) {
            return false;
        }

        if ($src !== '') {
            $tag->setAttr('data-smc-src', $src);
            $tag->removeAttr('src');
        }
        if ($type !== '') {
            $tag->setAttr('data-smc-type', (string) $tag->attr('type'));
        }
        $tag->setAttr('type', self::TYPE);

        return true;
    }

    /** The loader: one statement per line of PHP, kept small because it is inlined in every delayed page. */
    public static function loader(bool $immediate): string
    {
        return '(function(d,w){var T="' . self::TYPE . '",E=["keydown","mousedown","mousemove","touchstart","touchmove","wheel","scroll"],done=0;'
            . 'function go(){if(done)return;done=1;E.forEach(function(e){w.removeEventListener(e,go,{passive:true})});'
            . 'if(d.readyState==="loading"){d.addEventListener("DOMContentLoaded",run)}else{run()}}'
            . 'function run(){var list=[].slice.call(d.querySelectorAll(\'script[type="\'+T+\'"]\')),dA=d.addEventListener,wA=w.addEventListener,cap=[],ol=w.onload,i=0;'
            . 'd.addEventListener=function(t,f,o){if(t==="DOMContentLoaded"||t==="readystatechange"){cap.push([d,t,f]);return}return dA.call(this,t,f,o)};'
            . 'w.addEventListener=function(t,f,o){if(t==="load"||t==="DOMContentLoaded"){cap.push([w,t,f]);return}return wA.call(this,t,f,o)};'
            . 'function fire(c){try{typeof c[2]==="function"?c[2].call(c[0],new Event(c[1])):c[2].handleEvent(new Event(c[1]))}catch(e){setTimeout(function(){throw e})}}'
            . 'function end(){d.addEventListener=dA;w.addEventListener=wA;cap.forEach(function(c){if(c[1]==="load"&&d.readyState!=="complete"){wA.call(w,"load",c[2])}else{fire(c)}});'
            . 'if(w.onload&&w.onload!==ol){fire([w,"load",w.onload])}}'
            . 'function next(){if(i>=list.length){end();return}var o=list[i++],s=d.createElement("script"),a,n,src=o.getAttribute("data-smc-src"),ty=o.getAttribute("data-smc-type");'
            . 'if(o.hasAttribute("nomodule")&&"noModule" in s){next();return}'
            . 'for(a=0;a<o.attributes.length;a++){n=o.attributes[a].name;if(n!=="type"&&n!=="data-smc-src"&&n!=="data-smc-type")s.setAttribute(n,o.attributes[a].value)}'
            . 'if(ty)s.type=ty;'
            . 'if(src){s.src=src;if(o.hasAttribute("async")){o.parentNode.replaceChild(s,o);next();return}s.async=false;s.onload=s.onerror=next;o.parentNode.replaceChild(s,o)}'
            . 'else{s.text=o.text;o.parentNode.replaceChild(s,o);next()}}next()}'
            . 'E.forEach(function(e){w.addEventListener(e,go,{passive:true})});' . ($immediate ? 'go();' : '')
            . '})(document,window);';
    }
}
