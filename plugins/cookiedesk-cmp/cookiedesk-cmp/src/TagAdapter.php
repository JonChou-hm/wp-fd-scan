<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

use JsonException;
use WP_HTML_Tag_Processor;

final class TagAdapter
{
    /** @var array<string, string> */
    private array $review = [];

    /** @var array<string, string> */
    private array $scriptSources = [];

    public function __construct(private readonly ResourceRules $rules, private readonly bool $releaseAllowed = true) {}

    public function register(): void
    {
        add_filter('script_loader_tag', [$this, 'scriptTag'], PHP_INT_MAX, 3);
        add_filter('wp_inline_script_attributes', [$this, 'inlineAttributes'], PHP_INT_MAX, 2);
        add_filter('style_loader_tag', [$this, 'styleTag'], PHP_INT_MAX, 4);
        add_filter('wp_resource_hints', [$this, 'resourceHints'], PHP_INT_MAX, 2);
    }

    /** @param array<string, string> $sources */
    public function registerScriptSources(array $sources): void
    {
        $this->scriptSources = $sources;
    }

    /** @return array<string, string> */
    public function reviewRequired(): array
    {
        return $this->review;
    }

    public function reviewScriptModules(): void
    {
        if (! function_exists('wp_script_modules')) {
            return;
        }
        $modules = wp_script_modules();
        if (! method_exists($modules, 'get_queue') || ! method_exists($modules, 'get_registered')) {
            $this->recordReview('modules', 'unsupported_script_module_registry');

            return;
        }
        foreach ($modules->get_queue() as $id) {
            $registered = $modules->get_registered($id);
            $category = $this->rules->scriptCategory($id, (string) ($registered['src'] ?? ''));
            if ($category === 'necessary') {
                continue;
            }
            $this->recordReview('module:'.substr(preg_replace('/[^A-Za-z0-9_.-]/', '_', $id), 0, 80), 'unsupported_script_module');
            if ($category !== null) {
                $modules->dequeue($id);
            }
        }
    }

    public function scriptTag(string $tag, string $handle, string $source): string
    {
        $category = $this->rules->scriptCategory($handle, $source);
        if ($category === null || $category === 'necessary') {
            if ($category === null) {
                $this->recordReview('script:'.$handle, 'unknown_handle_or_vendor_scope');
            }

            return $tag;
        }

        $quarantine = ! $this->releaseAllowed || $category === 'quarantine';
        if ($quarantine) {
            $this->recordReview('script:'.$handle, 'invalid_configuration_quarantine');
        }
        $processor = new WP_HTML_Tag_Processor($tag);
        while ($processor->next_tag('SCRIPT')) {
            $type = $processor->get_attribute('type');
            $type = is_string($type) ? strtolower(trim($type)) : '';
            if ($quarantine) {
                $deferred = $processor->get_attribute('data-cookiedesk-src');
                if (is_string($deferred)) {
                    $processor->set_attribute('data-cookiedesk-wp-quarantined-src', $deferred);
                }
                $processor->remove_attribute('data-cookiedesk-src');
                $processor->remove_attribute('data-cookiedesk-category');
                $processor->remove_attribute('data-cookiedesk-wp-category');
                $processor->remove_attribute('data-cookiedesk-wp-src');
            }
            if (! in_array($type, ['', 'text/javascript', 'application/javascript', 'module'], true)) {
                if ($type !== 'text/plain') {
                    $this->recordReview('script:'.$handle, 'unsupported_script_type');
                }

                continue;
            }
            if ($type !== '') {
                $processor->set_attribute('data-cookiedesk-wp-script-type', $type);
            }
            $sourceAttribute = $processor->get_attribute('src');
            if (is_string($sourceAttribute)) {
                $processor->set_attribute($quarantine ? 'data-cookiedesk-wp-quarantined-src' : 'data-cookiedesk-wp-src', $sourceAttribute);
                $processor->remove_attribute('src');
            }
            $processor->set_attribute('type', 'text/plain');
            if (! $quarantine) {
                $processor->set_attribute('data-cookiedesk-wp-category', $category);
            }
            $processor->set_attribute('data-cookiedesk-wp-handle', $handle);
        }

        return $processor->get_updated_html();
    }

    /** @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    public function inlineAttributes(array $attributes, string $data): array
    {
        $id = $attributes['id'] ?? null;
        if (! is_string($id) || preg_match('/^(.+)-js-(?:before|after|extra|translations)$/D', $id, $match) !== 1) {
            return $attributes;
        }
        $handle = $match[1];
        $source = $this->scriptSources[$handle] ?? '';
        if (function_exists('wp_scripts')) {
            $registered = wp_scripts()->registered[$handle] ?? null;
            if ($registered !== null && is_string($registered->src)) {
                $source = $registered->src;
                if (str_starts_with($source, '//')) {
                    $source = (is_ssl() ? 'https:' : 'http:').$source;
                }
            }
        }
        $category = $this->rules->scriptCategory($handle, $source);
        if ($category === null || $category === 'necessary') {
            if ($category === null) {
                $this->recordReview('inline:'.$handle, 'unknown_inline_handle_scope');
            }

            return $attributes;
        }
        $type = $attributes['type'] ?? '';
        if (! $this->releaseAllowed || $category === 'quarantine') {
            unset($attributes['data-cookiedesk-category'], $attributes['data-cookiedesk-src'], $attributes['data-cookiedesk-wp-category'], $attributes['data-cookiedesk-wp-src']);
        }
        if (! in_array($type, ['', 'text/javascript', 'application/javascript', 'module'], true)) {
            return $attributes;
        }
        if ($type !== '') {
            $attributes['data-cookiedesk-wp-script-type'] = $type;
        }
        $attributes['type'] = 'text/plain';
        if ($this->releaseAllowed && $category !== 'quarantine') {
            $attributes['data-cookiedesk-wp-category'] = $category;
        } else {
            $this->recordReview('inline:'.$handle, 'invalid_configuration_quarantine');
        }
        $attributes['data-cookiedesk-wp-handle'] = $handle;

        return $attributes;
    }

    public function styleTag(string $tag, string $handle, string $source, string $media): string
    {
        $category = $this->rules->styleCategory($handle, $source);
        if ($category === null || $category === 'necessary') {
            if ($category === null) {
                $this->recordReview('style:'.$handle, 'unknown_style_handle_scope');
            }

            return $tag;
        }

        $processor = new WP_HTML_Tag_Processor($tag);
        $matched = false;
        while ($processor->next_tag('LINK')) {
            if ($processor->get_attribute('href') === html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                && in_array('stylesheet', preg_split('/\s+/', strtolower((string) $processor->get_attribute('rel'))) ?: [], true)) {
                $matched = true;
                break;
            }
        }
        if (! $matched) {
            $this->recordReview('style:'.$handle, 'unsupported_style_markup');

            return $tag;
        }
        if (! $this->releaseAllowed || $category === 'quarantine') {
            $processor->remove_attribute('href');
            $this->recordReview('style:'.$handle, 'invalid_configuration_quarantine');

            return $processor->get_updated_html();
        }
        $attributes = [];
        foreach ($processor->get_attribute_names_with_prefix('') ?? [] as $name) {
            $attributes[$name] = $processor->get_attribute($name);
        }
        $attributes['data-cookiedesk-wp-controlled-style'] = $category;
        $marker = substr(hash('sha256', $handle."\0".$source), 0, 24);
        $processor->remove_attribute('href');
        $processor->set_attribute('data-cookiedesk-wp-style', $marker);
        try {
            $serialized = json_encode($attributes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->recordReview('style:'.$handle, 'invalid_style_attributes');

            return $processor->get_updated_html();
        }
        $script = '(function(){const attributes='.$serialized.';const link=document.createElement("link");'
            .'for(const [name,value] of Object.entries(attributes)){if(value!==false&&value!==null){link.setAttribute(name,value===true?"":value);}}'
            .'const placeholder=document.querySelector(\'[data-cookiedesk-wp-style="'.$marker.'"]\');if(placeholder){placeholder.replaceWith(link);}else{document.currentScript.after(link);}'
            .'const withdraw=()=>{if(window.CookieDesk?.getCategories()[attributes["data-cookiedesk-wp-controlled-style"]]!==true){link.remove();window.removeEventListener("cookiedesk:scripts-updated",withdraw);}};'
            .'window.addEventListener("cookiedesk:scripts-updated",withdraw);})();';
        $nonce = $processor->get_attribute('nonce');

        return $processor->get_updated_html().'<script type="text/plain" data-cookiedesk-category="'.$category.'"'
            .' data-cookiedesk-wp-handle="'.htmlspecialchars($handle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"'
            .(is_string($nonce) ? ' nonce="'.htmlspecialchars($nonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"' : '')
            .'>'.$script.'</script>';
    }

    /** @param array<int, string|array<string, mixed>> $hints
     * @return array<int, string|array<string, mixed>>
     */
    public function resourceHints(array $hints, string $relation): array
    {
        if (! in_array($relation, ['dns-prefetch', 'preconnect', 'prefetch', 'prerender'], true)) {
            return $hints;
        }
        $resources = [];
        foreach (['script' => 'wp_scripts', 'style' => 'wp_styles'] as $kind => $registryFunction) {
            if (! function_exists($registryFunction)) {
                continue;
            }
            $registry = $registryFunction();
            $pending = $registry->queue;
            $seen = [];
            while ($pending !== []) {
                $handle = array_pop($pending);
                if (isset($seen[$handle]) || ! isset($registry->registered[$handle])) {
                    continue;
                }
                $seen[$handle] = true;
                $dependency = $registry->registered[$handle];
                array_push($pending, ...$dependency->deps);
                if (! is_string($dependency->src) || $dependency->src === '') {
                    continue;
                }
                $source = $dependency->src;
                if (str_starts_with($source, '//')) {
                    $source = 'https:'.$source;
                }
                if (wp_parse_url($source, PHP_URL_HOST) === null) {
                    $source = rtrim($registry->base_url, '/').'/'.ltrim($source, '/');
                }
                $resources[] = ['source' => $source, 'category' => $kind === 'script'
                    ? $this->rules->scriptCategory($handle, $source) : $this->rules->styleCategory($handle, $source)];
            }
        }

        return array_values(array_filter($hints, static function (mixed $hint) use ($resources, $relation): bool {
            $href = is_array($hint) ? ($hint['href'] ?? null) : $hint;
            if (! is_string($href)) {
                return true;
            }
            $href = str_starts_with($href, '//') ? 'https:'.$href : $href;
            if ($relation === 'dns-prefetch' && wp_parse_url($href, PHP_URL_HOST) === null
                && preg_match('/^[A-Za-z0-9.-]+$/D', $href) === 1) {
                $href = 'https://'.$href;
            }
            $host = strtolower((string) wp_parse_url($href, PHP_URL_HOST));
            $optional = false;
            foreach ($resources as $resource) {
                $matches = in_array($relation, ['dns-prefetch', 'preconnect'], true)
                    ? $host !== '' && $host === strtolower((string) wp_parse_url($resource['source'], PHP_URL_HOST))
                    : $href === $resource['source'];
                if (! $matches) {
                    continue;
                }
                if ($resource['category'] === 'necessary' || $resource['category'] === null) {
                    return true;
                }
                $optional = true;
            }

            return ! $optional;
        }));
    }

    private function recordReview(string $handle, string $reason): void
    {
        if (count($this->review) < 100) {
            $key = substr(preg_replace('/[^A-Za-z0-9_.:-]/', '_', $handle), 0, 100);
            $this->review[$key] = $reason;
        }
    }
}
