<?php

namespace SoftminalCache\App\Check;

use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Puts a tiny error collector at the very top of a page's head, but only for the self-check's own
 * visits (a valid one-time token). It records script errors, failed script and style loads from this
 * site, and unhandled promise rejections, and tells the admin screen that opened the page what it
 * saw once the page has finished loading.
 */
final class Probe implements Pass
{
    private string $token;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    public function id(): string
    {
        return 'self-check-probe';
    }

    public function phase(): int
    {
        // Before everything else, so it is in place when the first script runs.
        return HtmlRewriter::PHASE_CSS - 5;
    }

    public function process(Document $document, Context $context): void
    {
        $document->prependToHead('<script data-no-delay>' . self::script($this->token) . '</script>');
    }

    /** The collector, with the token written in as a JSON string. */
    public static function script(string $token): string
    {
        $json = (string) wp_json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return '(function(){var t=' . $json . ',e=[];'
            . 'function add(m,s,l){e.push({message:String(m).slice(0,300),source:String(s||"").slice(0,300),line:l|0});}'
            . 'window.addEventListener("error",function(v){'
            . 'if(v.target&&v.target!==window){var u=v.target.src||v.target.href||"";if(u&&u.indexOf(location.origin)===0){add("Failed to load "+u,u,0);}return;}'
            . 'if(v.message==="Script error."){return;}'
            . 'add(v.message,v.filename,v.lineno);},true);'
            . 'window.addEventListener("unhandledrejection",function(v){var r=v.reason;add("Unhandled promise rejection: "+(r&&r.message?r.message:r),"",0);});'
            . 'window.addEventListener("load",function(){setTimeout(function(){'
            . 'parent.postMessage({type:"softminal-cache-check",token:t,loaded:true,errors:e},' . wp_json_encode(SelfCheck::origin(admin_url()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');},2000);});'
            . '})();';
    }
}
