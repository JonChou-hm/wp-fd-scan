<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Image handling in the page: load images when they are needed (native lazy loading), add the width
 * and height a browser needs to reserve space, show YouTube players as a picture until clicked, load
 * inline background images late, preload the main image and draw far-down sections late (lazy
 * render), and keep Gravatar pictures on this site. Off until turned on (a new install's Safe profile
 * turns lazy loading and sizes on). Compression and resizing of library files are settings of this
 * module too, but they change files, not pages, so they run from Compress (outside Safe Mode).
 */
final class Images implements Module
{
    /** How many images at the top of a page are never delayed. */
    const FIRST = [0, 1, 2, 3, 4, 5];

    /** Sections drawn only when they come near the screen, until the person chooses others. */
    const RENDER_SELECTORS = ['#comments', '.comments-area', '.site-footer', 'footer.wp-block-template-part'];

    /** Most lazy render selectors kept. */
    const MAX_SELECTORS = 20;

    /** Switches that can change how a page looks, so turning them on is followed by the self-check. */
    const RISKY = ['youtube', 'backgrounds', 'lazy_render', 'gravatar'];

    public function id(): string
    {
        return 'images';
    }

    public function label(): string
    {
        return __('Images', 'softminal-cache');
    }

    public function defaults(): array
    {
        return [
            'lazy' => false, 'first' => 2, 'iframes' => false, 'dimensions' => false, 'webp' => false, 'avif' => false, 'quality' => 82,
            'youtube' => false, 'backgrounds' => false, 'preload_lcp' => false, 'lazy_render' => false, 'render_selectors' => self::RENDER_SELECTORS,
            'compress' => false, 'compress_quality' => 82, 'resize' => false, 'max_side' => 2560, 'gravatar' => false,
        ];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        foreach (['lazy', 'iframes', 'dimensions', 'webp', 'avif', 'youtube', 'backgrounds', 'preload_lcp', 'lazy_render', 'compress', 'resize', 'gravatar'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $clean[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }
        if (isset($input['first']) && in_array((int) $input['first'], self::FIRST, true)) {
            $clean['first'] = (int) $input['first'];
        }
        if (isset($input['quality']) && in_array((int) $input['quality'], Formats::QUALITIES, true)) {
            $clean['quality'] = (int) $input['quality'];
        }
        if (isset($input['compress_quality']) && in_array((int) $input['compress_quality'], Formats::QUALITIES, true)) {
            $clean['compress_quality'] = (int) $input['compress_quality'];
        }
        if (isset($input['max_side']) && in_array((int) $input['max_side'], Compress::MAX_SIDES, true)) {
            $clean['max_side'] = (int) $input['max_side'];
        }
        if (array_key_exists('render_selectors', $input)) {
            $selectors = [];
            foreach (ExclusionList::clean($input['render_selectors']) as $line) {
                $selector = Media::selector($line);
                if ($selector !== null) {
                    $selectors[] = $selector;
                }
            }
            $clean['render_selectors'] = array_slice(array_values(array_unique($selectors)), 0, self::MAX_SELECTORS);
        }

        return $clean;
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->options($before);
        $now = $this->options($after);
        foreach (self::RISKY as $risky) {
            if ($now[$risky] && !$was[$risky]) {
                return true;
            }
        }

        return $now['lazy_render'] && $now['render_selectors'] !== $was['render_selectors'];
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('images') === null;
    }

    public function isEnabled(array $settings): bool
    {
        return $this->options($settings) !== $this->defaults();
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        $options = $this->options(Config::get());
        $formats = self::formats($options);

        // Copies go away with the image they belong to, whatever is switched on now.
        add_filter('wp_delete_file', [Formats::class, 'deleteCopies']);
        add_action('delete_attachment', static fn($id) => Formats::deleteAttachment((int) $id), 1);

        if ($formats !== [] && Compat::overlaps('image-formats') === null) {
            $quality = (int) $options['quality'];
            add_filter('wp_generate_attachment_metadata', static fn($meta, $id) => is_array($meta) ? Formats::convertUpload($meta, (int) $id, $formats, $quality) : $meta, 20, 2);
        } else {
            $formats = [];
        }
        if ($options['gravatar'] && !is_admin()) {
            // Front end only: the admin screens keep gravatar.com, and nothing is queued from them.
            add_filter('get_avatar_url', [Gravatar::class, 'filterUrl'], 20);
        }
        if ($options['lazy'] || $options['iframes'] || $options['dimensions'] || $formats !== [] || $options['youtube'] || $options['backgrounds'] || $options['preload_lcp'] || $options['lazy_render']) {
            $rewriter->register(new ImagesPass($options + ['formats' => $formats], Config::hosts()));
        }
    }

    /**
     * The formats turned on, best first.
     *
     * @param array<string, mixed> $options
     * @return list<string>
     */
    public static function formats(array $options): array
    {
        $on = [];
        foreach (array_keys(Formats::MIME) as $format) {
            if (!empty($options[$format])) {
                $on[] = $format;
            }
        }

        return $on;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function options(array $settings): array
    {
        $modules = isset($settings['modules']) && is_array($settings['modules']) ? $settings['modules'] : [];
        $section = isset($modules[$this->id()]) && is_array($modules[$this->id()]) ? $modules[$this->id()] : [];

        return $this->sanitize($section);
    }
}
