<?php

namespace SoftminalCache\App\Images;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pieces of markup the images pass adds: the YouTube preview, the lazy background loader and the lazy
 * render rules. Pure PHP, so it runs in unit tests without WordPress.
 */
final class Media
{
    /** Class that keeps an element's background image off until it nears the screen. */
    const BG_CLASS = 'smc-lazy-bg';

    /** Class on <html> while the loader runs; without JavaScript backgrounds simply load as usual. */
    const BG_ROOT_CLASS = 'smc-lazy-bg-on';

    /** Where a lazily rendered section is assumed to be this tall until it is drawn (avoids scroll jumps). */
    const RENDER_HEIGHT = '600px';

    /**
     * The video id of a YouTube player address, or null when it is not a plain single-video player
     * (playlists, and players driven by a script through `enablejsapi`, are left alone).
     */
    public static function youtubeId(string $src): ?string
    {
        $src = trim(html_entity_decode($src, ENT_QUOTES));
        if (strpos($src, '//') === 0) {
            $src = 'https:' . $src;
        }
        if (!preg_match('~^https?://(?:www\.)?(?:youtube\.com|youtube-nocookie\.com)/embed/([A-Za-z0-9_-]{11})(?:[?&#]|$)~i', $src, $match)) {
            return null;
        }
        if (preg_match('/[?&](enablejsapi=1|list=)/i', $src)) {
            return null;
        }

        return $match[1];
    }

    /**
     * The `srcdoc` of a YouTube preview: the video's picture and a play button. A click puts the real
     * player in the frame, playing; the link does the same if the script cannot run.
     */
    public static function youtubePreview(string $src, string $id, string $title): string
    {
        $src   = trim(html_entity_decode($src, ENT_QUOTES));
        $src   = strpos($src, '//') === 0 ? 'https:' . $src : $src;
        $play  = $src . (strpos($src, '?') === false ? '?' : '&') . 'autoplay=1';
        $title = $title !== '' ? $title : 'YouTube video';
        $esc   = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES);

        return '<style>*{margin:0;padding:0;overflow:hidden}html,body{height:100%;background:#000}a{display:block;height:100%}'
            . 'img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}'
            . 'span{position:absolute;inset:0;margin:auto;width:68px;height:48px;border-radius:14px;background:rgba(23,23,23,.8)}'
            . 'span::after{content:"";position:absolute;left:26px;top:14px;border-style:solid;border-width:10px 0 10px 18px;border-color:transparent transparent transparent #fff}'
            . 'a:hover span,a:focus span{background:#f00}</style>'
            . '<a href="' . $esc($play) . '" aria-label="' . $esc($title) . '">'
            . '<img src="https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg" alt="' . $esc($title) . '" loading="lazy"><span></span></a>'
            // Load the player into the page's own frame, so the click counts for the page and the video starts at once.
            . '<script>document.querySelector("a").onclick=function(e){var f=window.frameElement;if(!f)return;e.preventDefault();f.src=this.href;f.removeAttribute("srcdoc")}</script>';
    }

    /** Whether an inline style sets a background image that can wait (not one forced with `!important`). */
    public static function hasLazyBackground(string $style): bool
    {
        return (bool) preg_match('/background(?:-image)?\s*:[^;]*url\s*\(/i', $style)
            && !preg_match('/background(?:-image)?\s*:[^;]*!\s*important/i', $style);
    }

    /** Script at the top of <head>: switches the hiding rule on before anything is drawn. */
    public static function backgroundHead(): string
    {
        return '<style id="softminal-cache-lazy-bg">html.' . self::BG_ROOT_CLASS . ' .' . self::BG_CLASS . '{background-image:none!important}</style>'
            . '<script data-no-delay>document.documentElement.classList.add("' . self::BG_ROOT_CLASS . '")</script>';
    }

    /** Script at the end of <body>: lets each background load as its element comes within 300px of the screen. */
    public static function backgroundLoader(): string
    {
        return '<script id="softminal-cache-lazy-bg-loader" data-no-delay>(function(){var c="' . self::BG_CLASS . '",e=document.querySelectorAll("."+c);'
            . 'function show(n){n.classList.remove(c)}'
            . 'if(!("IntersectionObserver" in window)){e.forEach(show);return}'
            . 'var o=new IntersectionObserver(function(l){l.forEach(function(i){if(i.isIntersecting){show(i.target);o.unobserve(i.target)}})},{rootMargin:"300px 0px"});'
            . 'e.forEach(function(n){o.observe(n)})})();</script>';
    }

    /**
     * The lazy render rules, one per selector so a selector the browser does not know cannot cancel the others.
     *
     * @param array<int, mixed> $selectors
     */
    public static function renderStyle(array $selectors): string
    {
        $rules = '';
        foreach ($selectors as $selector) {
            $selector = self::selector((string) $selector);
            if ($selector !== null) {
                $rules .= $selector . '{content-visibility:auto;contain-intrinsic-size:auto ' . self::RENDER_HEIGHT . '}';
            }
        }

        return $rules === '' ? '' : '<style id="softminal-cache-lazy-render">' . $rules . '</style>';
    }

    /** A CSS selector safe to write into a style block, or null. */
    public static function selector(string $line): ?string
    {
        $line = trim($line);
        if ($line === '' || strlen($line) > 200 || !preg_match('~^[A-Za-z0-9\s_\-.#:>+*\[\]="\'(),^$|/\~]+$~', $line) || strpos($line, '/*') !== false || strpos($line, '*/') !== false) {
            return null;
        }
        // Brackets, parentheses and quotes must pair up, or the rule would swallow the ones after it.
        if (substr_count($line, '[') !== substr_count($line, ']') || substr_count($line, '(') !== substr_count($line, ')')
            || substr_count($line, '"') % 2 !== 0 || substr_count($line, "'") % 2 !== 0) {
            return null;
        }

        return preg_replace('/\s+/', ' ', $line);
    }
}
