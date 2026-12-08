<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Rewriter\Html\Document;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Parses a page once and runs every registered pass over it, in a fixed order:
 * CSS, JS, images, fonts, bloat, CDN, dynamic placeholders, and last the page's own HTML.
 *
 * A pass that throws is skipped and the page goes back to how it was before
 * that pass, so one broken optimisation never breaks the page.
 */
final class HtmlRewriter
{
    const PHASE_CSS     = 10;
    const PHASE_JS      = 20;
    const PHASE_IMAGES  = 30;
    const PHASE_FONTS   = 40;
    const PHASE_BLOAT   = 50;
    const PHASE_CDN     = 60;
    const PHASE_DYNAMIC = 70;
    const PHASE_HTML    = 80;

    /** @var list<Pass> */
    private array $passes = [];

    private bool $sorted = true;

    /** @var array<string, string> Pass id => error message, for passes that failed on this request. */
    private array $failures = [];

    public function register(Pass $pass): void
    {
        $this->passes[] = $pass;
        $this->sorted   = false;
    }

    public function hasPasses(): bool
    {
        return $this->passes !== [];
    }

    /** @return array<string, string> */
    public function failures(): array
    {
        return $this->failures;
    }

    public function rewrite(string $html, Context $context): string
    {
        if ($this->passes === []) {
            return $html;
        }

        $this->sort();
        $document = Document::parse($html);

        foreach ($this->passes as $pass) {
            $before = $document->toHtml();
            try {
                $pass->process($document, $context);
            } catch (\Throwable $error) {
                $this->failures[$pass->id()] = $error->getMessage();
                $document = Document::parse($before);

                /**
                 * Fires when an optimisation pass failed and was skipped.
                 *
                 * @param string     $id    Pass id.
                 * @param \Throwable $error What went wrong.
                 */
                do_action('softminal_cache_pass_failed', $pass->id(), $error);
            }
        }

        return $document->toHtml();
    }

    private function sort(): void
    {
        if ($this->sorted) {
            return;
        }

        // usort is not stable before PHP 8.0, so ties keep registration order explicitly.
        $indexed = [];
        foreach ($this->passes as $index => $pass) {
            $indexed[] = [$pass, $index];
        }
        usort($indexed, fn(array $a, array $b) => [$a[0]->phase(), $a[1]] <=> [$b[0]->phase(), $b[1]]);
        $this->passes = array_map(fn(array $item) => $item[0], $indexed);
        $this->sorted = true;
    }
}
