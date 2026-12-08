<?php

namespace SoftminalCache\App\Html;

use SoftminalCache\App\Rewriter\Context;
use SoftminalCache\App\Rewriter\Html\Document;
use SoftminalCache\App\Rewriter\HtmlMinifier;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Pass;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The HTML pass: runs last, after every other pass has changed the page, and makes the finished
 * markup smaller (see HtmlMinifier for what changes and what is left alone).
 */
final class HtmlPass implements Pass
{
    public function id(): string
    {
        return 'html';
    }

    public function phase(): int
    {
        return HtmlRewriter::PHASE_HTML;
    }

    public function process(Document $document, Context $context): void
    {
        $html  = $document->toHtml();
        $small = HtmlMinifier::minify($html);
        if ($small !== $html) {
            $document->reload($small);
        }
    }
}
