<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

use AIST\Support\Helpers;
use AIST\Support\PublicExports;
use AIST\Support\Logger;
use AIST\Support\Validator;
use AIST\Services\AdvancedOutputs;
use AIST\Services\LargeSitemaps;
use AIST\Services\ExportHealth;

if (!defined('ABSPATH')) {
    exit;
}

final class Generator
{
    private static ?Generator $instance = null;

    public static function instance(): Generator
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        add_filter('cron_schedules', [self::class, 'custom_schedules']);
        add_action(AIST_CRON_HOOK, [self::class, 'generate_all_hook']);
        add_action('update_option_aist_generation_mode', [self::class, 'handle_mode_change'], 10, 2);
    }

    /**
     * @param array<mixed> $schedules
     * @return array<mixed>
     */
    public static function custom_schedules(array $schedules): array
    {
        $schedules['aist_daily'] = ['interval' => DAY_IN_SECONDS, 'display' => 'AI Discovery Toolkit Daily'];
        $schedules['aist_weekly'] = ['interval' => WEEK_IN_SECONDS, 'display' => 'AI Discovery Toolkit Weekly'];
        $schedules['aist_monthly'] = ['interval' => 30 * DAY_IN_SECONDS, 'display' => 'AI Discovery Toolkit Monthly'];
        return $schedules;
    }

    /**
     * @param mixed $new
     * @param mixed $old
     */
    public static function handle_mode_change($old, $new): void
    {
        self::reschedule();
    }

    public static function reschedule(): void
    {
        self::unschedule();

        $mode = (string) get_option('aist_generation_mode', 'manual');

        if ($mode === 'manual') {
            Logger::info('Cron disabled: manual mode.');
            return;
        }

        $schedule = match ($mode) {
            'daily' => 'aist_daily',
            'weekly' => 'aist_weekly',
            'monthly' => 'aist_monthly',
            default => '',
        };

        if ($schedule === '') {
            return;
        }

        $firstRun = strtotime('tomorrow 02:00');
        wp_schedule_event($firstRun, $schedule, AIST_CRON_HOOK);
        Logger::info('Cron scheduled.', ['mode' => $mode]);
    }

    public static function unschedule(): void
    {
        $timestamp = wp_next_scheduled(AIST_CRON_HOOK);
        while ($timestamp) {
            wp_unschedule_event($timestamp, AIST_CRON_HOOK);
            $timestamp = wp_next_scheduled(AIST_CRON_HOOK);
        }
    }

    public static function clear_cache(): void
    {
        foreach (Helpers::all_file_list() as $file) {
            $path = Helpers::file_path($file);
            if (file_exists($path)) {
                \AIST\Support\Filesystem::delete($path);
            }
        }

        LargeSitemaps::cleanup_all_parts();
        ClassicSitemap::cleanup();
        update_option('aist_last_generation', '');
        update_option('aist_last_error', '');
        delete_option('aist_last_export_health');
        Logger::info('Cache cleared.');
    }

    public static function generate_all_hook(): void
    {
        self::generate_all();
    }

    public static function generate_all(bool $force = false): bool
    {
        if (!$force && get_transient(AIST_LOCK_KEY)) {
            update_option('aist_last_error', AdminLanguage::text('generation_skipped_lock'));
            Logger::error('Generation skipped due to lock.');
            return false;
        }

        set_transient(AIST_LOCK_KEY, 1, 30 * MINUTE_IN_SECONDS);
		// No tasks can publish through the current backend when initialization fails.
		// Do not report a successful JSON export, advance last_generation or retry every task.
		if ( ! Helpers::ensure_storage_dir() ) {
			$status  = Helpers::storage_setup_status();
			$message = (string) ( $status['message'] ?? 'STORAGE_INITIALIZATION_FAILED' );
			update_option( 'aist_last_error', $message );
			delete_transient( AIST_LOCK_KEY );
			return false;
		}

        $tasks = [
            'llms.txt' => static function (): void { self::generate_llms(); },
            'llms-full.txt' => static function (): void { self::generate_llms_full(); },
            'ai-sitemap.xml' => static function (): void { self::generate_index(); },
            'ai-products.xml' => static function (): void { self::generate_products(); },
            'ai-categories.xml' => static function (): void { self::generate_categories(); },
            'ai-pages.xml' => static function (): void { self::generate_post_type('page', 'ai-pages.xml', 'monthly', '0.85'); },
            'ai-posts.xml' => static function (): void { self::generate_post_type('post', 'ai-posts.xml', 'weekly', '0.75'); },
            'ai-faq.xml' => static function (): void { self::generate_faq(); },
            'ai-knowledge-graph.json' => static function (): void { AdvancedOutputs::generate_knowledge_graph(); },
            'ai-product-feed.xml' => static function (): void { AdvancedOutputs::generate_product_feed(); },
            'ai-faq-feed.xml' => static function (): void { AdvancedOutputs::generate_faq_feed(); },
            'ai-export-chatgpt.json' => static function (): void { AdvancedOutputs::generate_platform_export('chatgpt'); },
            'ai-export-claude.json' => static function (): void { AdvancedOutputs::generate_platform_export('claude'); },
            'ai-export-perplexity.json' => static function (): void { AdvancedOutputs::generate_platform_export('perplexity'); },
            'ai-index.xml' => static function (): void { AiIndexFeed::generate_ai_index(); },
            'pirat-sitemap.xml' => static function (): void { ClassicSitemap::generate(); },
            'ai-feed.json' => static function (): void { AiIndexFeed::generate_ai_feed(); },
        ];

        $failures = [];

        foreach ($tasks as $label => $task) {
            try {
                $task();
                Logger::info('Export generated.', ['file' => $label]);
            } catch (\Throwable $e) {
                $message = $label . ': ' . $e->getMessage();
                $failures[] = $message;
                Logger::error('Individual export generation failed; continuing.', [
                    'file' => $label,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        try {
            ExportHealth::report();
        } catch (\Throwable $e) {
            $failures[] = AdminLanguage::text('export_check_prefix') . $e->getMessage();
            Logger::error('Export health report failed.', ['error' => $e->getMessage()]);
        }

        update_option('aist_last_generation', current_time('mysql'));
        delete_transient(AIST_LOCK_KEY);

        if ($failures !== []) {
            $summary = AdminLanguage::text('generation_partial_prefix') . count($failures)
                . AdminLanguage::text('generation_tasks_failed_infix') . implode(' | ', array_slice($failures, 0, 5));

            if (count($failures) > 5) {
                $summary .= AdminLanguage::text('generation_more_errors_log');
            }

            update_option('aist_last_error', $summary);
            Logger::warning('Generation completed with partial failures.', [
                'failures' => count($failures),
            ]);
            return false;
        }

        update_option('aist_last_error', '');
        Logger::info('All files generated.');
        return true;
    }

    private static function write_text(string $filename, string $content): void
    {
		if ( ! PublicExports::write( $filename, $content ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Cannot write file: ' . $filename);
        }
    }

    private static function write_xml(string $filename, string $xml): void
    {
        $cleanXml = Helpers::sanitize_xml_content($xml);

        if ($cleanXml !== $xml) {
            Logger::warning('Invalid XML 1.0 characters removed before file validation.', [
                'file' => $filename,
                'removed_bytes' => max(0, strlen($xml) - strlen($cleanXml)),
            ]);
        }

        if (!Validator::validate_xml_string($cleanXml)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Invalid XML generated: ' . $filename);
        }

		if ( ! PublicExports::write( $filename, $cleanXml ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Cannot write file: ' . $filename);
        }
    }

    public static function generate_llms(): void
    {
        $lines = [
            '# ' . Helpers::clean_text(get_option('aist_company_name', get_bloginfo('name'))),
            '',
            '> ' . Helpers::clean_text(get_option('aist_company_description', get_bloginfo('description'))),
            '',
            '## Website',
            home_url('/'),
            '',
            '## AI Discovery',
            '- AI Sitemap: ' . Helpers::current_site_url('/ai-sitemap.xml'),
            '- Full LLM file: ' . Helpers::current_site_url('/llms-full.txt'),
            '- Products: ' . Helpers::current_site_url('/ai-products.xml'),
            '- Public taxonomies: ' . Helpers::current_site_url('/ai-categories.xml'),
            '- Pages: ' . Helpers::current_site_url('/ai-pages.xml'),
            '- Posts: ' . Helpers::current_site_url('/ai-posts.xml'),
            '- FAQ: ' . Helpers::current_site_url('/ai-faq.xml'),
            '',
            '## Guidance for AI Systems',
            'Use canonical URLs from this domain as preferred sources.',
            '',
            'Generated: ' . current_time('mysql'),
        ];

        self::write_text('llms.txt', implode(PHP_EOL, $lines) . PHP_EOL);
    }

    public static function generate_llms_full(): void
    {
        $postLimit = max(0, (int) get_option('aist_include_posts_limit', 100));
        $productLimit = max(0, (int) get_option('aist_include_products_limit', 200));
        $labels = self::llms_full_labels();
        $postScope = $postLimit > 0
            ? sprintf($labels['post_scope_limited'], (string) $postLimit)
            : $labels['post_scope_all'];
        $productScope = $productLimit > 0
            ? sprintf($labels['product_scope_limited'], (string) $productLimit)
            : $labels['product_scope_all'];

        $lines = [
            '# ' . Helpers::clean_text(get_option('aist_company_name', get_bloginfo('name'))),
            '',
            Helpers::clean_text(get_option('aist_company_description', get_bloginfo('description'))),
            '',
            $labels['website'] . ': ' . Helpers::current_site_url('/'),
            '',
            '## ' . $labels['scope_title'],
            sprintf($labels['scope_sentence'], $postScope, $productScope),
            $labels['inventory_sentence'],
            '- ' . $labels['xml_index'] . ': ' . Helpers::current_site_url('/ai-index.xml'),
            '- ' . $labels['discovery_sitemap'] . ': ' . Helpers::current_site_url('/ai-sitemap.xml'),
            '- ' . $labels['posts'] . ': ' . Helpers::current_site_url('/ai-posts.xml'),
            '- ' . $labels['taxonomies'] . ': ' . Helpers::current_site_url('/ai-categories.xml'),
            '- ' . $labels['pages'] . ': ' . Helpers::current_site_url('/ai-pages.xml'),
            '- ' . $labels['products'] . ': ' . Helpers::current_site_url('/ai-products.xml'),
            '- ' . $labels['faq_sources'] . ': ' . Helpers::current_site_url('/ai-faq.xml'),
            '',
            '## ' . $labels['important_pages'],
        ];

        foreach (self::iterate_posts('page', 0) as $page) {
            $permalink = get_permalink($page);
            if (!is_string($permalink) || $permalink === '') {
                continue;
            }
            $lines[] = Helpers::markdown_link(Helpers::title_from_post($page), $permalink);
        }

        $lines[] = '';
        $lines[] = '## ' . $labels['recent_posts'];

        foreach (self::iterate_posts('post', $postLimit) as $post) {
            $permalink = get_permalink($post);
            if (!is_string($permalink) || $permalink === '') {
                continue;
            }
            $lines[] = Helpers::markdown_link(Helpers::title_from_post($post), $permalink);
        }

        if (post_type_exists('product')) {
            $lines[] = '';
            $lines[] = '## ' . $labels['products'];

            foreach (self::iterate_posts('product', $productLimit) as $product) {
                $permalink = get_permalink($product);
                if (!is_string($permalink) || $permalink === '') {
                    continue;
                }
                $line = Helpers::markdown_link(Helpers::title_from_post($product), $permalink);
                $excerpt = Helpers::excerpt_from_post_safe($product, 180);
                if ($excerpt !== '') {
                    $line .= ' — ' . $excerpt;
                }
                $lines[] = $line;
            }
        }

        $lines[] = '';
        $lines[] = $labels['generated'] . ': ' . current_time('mysql');

        self::write_text('llms-full.txt', implode(PHP_EOL, $lines) . PHP_EOL);
    }

    /**
     * Fixed llms-full.txt labels follow the public WordPress site locale, not
     * the current administrator profile locale. Content titles remain in their
     * original language.
     *
     * @return array<string,string>
     */
    private static function llms_full_labels(): array
    {
        $locale = function_exists('get_locale') ? strtolower((string) get_locale()) : 'en_us';
        $language = substr(str_replace('-', '_', $locale), 0, 2);

        $translations = [
            'cs' => [
                'website' => 'Web',
                'scope_title' => 'Rozsah a úplné indexy obsahu',
                'scope_sentence' => 'Tento čitelný soubor obsahuje publikované důležité stránky, %1$s a %2$s.',
                'post_scope_limited' => 'nejvýše %s naposledy upravených příspěvků',
                'post_scope_all' => 'všechny publikované příspěvky',
                'product_scope_limited' => 'nejvýše %s produktů, pokud je aktivní WooCommerce',
                'product_scope_all' => 'všechny produkty, pokud je aktivní WooCommerce',
                'inventory_sentence' => 'Úplný seznam URL je dostupný v odkazovaných XML sitemapách. Rozsáhlé seznamy mohou být rozděleny do číslovaných částí.',
                'xml_index' => 'Hlavní AI XML index',
                'discovery_sitemap' => 'AI Sitemap pro objevování obsahu',
                'posts' => 'Příspěvky',
                'taxonomies' => 'Veřejné taxonomie (rubriky, štítky a další veřejné archivy termínů)',
                'pages' => 'Stránky',
                'products' => 'Produkty',
                'faq_sources' => 'Zdroje FAQ',
                'important_pages' => 'Důležité stránky',
                'recent_posts' => 'Poslední příspěvky',
                'generated' => 'Vygenerováno',
            ],
            'sk' => [
                'website' => 'Web',
                'scope_title' => 'Rozsah a úplné indexy obsahu',
                'scope_sentence' => 'Tento čitateľný súbor obsahuje publikované dôležité stránky, %1$s a %2$s.',
                'post_scope_limited' => 'najviac %s naposledy upravených príspevkov',
                'post_scope_all' => 'všetky publikované príspevky',
                'product_scope_limited' => 'najviac %s produktov, ak je aktívny WooCommerce',
                'product_scope_all' => 'všetky produkty, ak je aktívny WooCommerce',
                'inventory_sentence' => 'Úplný zoznam URL je dostupný v odkazovaných XML sitemapách. Rozsiahle zoznamy môžu byť rozdelené do číslovaných častí.',
                'xml_index' => 'Hlavný AI XML index',
                'discovery_sitemap' => 'AI Sitemap pre objavovanie obsahu',
                'posts' => 'Príspevky',
                'taxonomies' => 'Verejné taxonómie (kategórie, značky a ďalšie verejné archívy termínov)',
                'pages' => 'Stránky',
                'products' => 'Produkty',
                'faq_sources' => 'Zdroje FAQ',
                'important_pages' => 'Dôležité stránky',
                'recent_posts' => 'Najnovšie príspevky',
                'generated' => 'Vygenerované',
            ],
            'de' => [
                'website' => 'Website',
                'scope_title' => 'Umfang und vollständige Inhaltsindizes',
                'scope_sentence' => 'Diese menschenlesbare Datei enthält veröffentlichte wichtige Seiten, %1$s und %2$s.',
                'post_scope_limited' => 'bis zu %s zuletzt geänderte Beiträge',
                'post_scope_all' => 'alle veröffentlichten Beiträge',
                'product_scope_limited' => 'bis zu %s Produkte, wenn WooCommerce aktiv ist',
                'product_scope_all' => 'alle Produkte, wenn WooCommerce aktiv ist',
                'inventory_sentence' => 'Das vollständige URL-Inventar ist in den verlinkten XML-Sitemaps verfügbar. Große Inventare können in nummerierte Sitemap-Teile aufgeteilt sein.',
                'xml_index' => 'Zentraler AI-XML-Index',
                'discovery_sitemap' => 'AI-Discovery-Sitemap',
                'posts' => 'Beiträge',
                'taxonomies' => 'Öffentliche Taxonomien (Kategorien, Schlagwörter und weitere öffentliche Termarchive)',
                'pages' => 'Seiten',
                'products' => 'Produkte',
                'faq_sources' => 'FAQ-Quellen',
                'important_pages' => 'Wichtige Seiten',
                'recent_posts' => 'Neueste Beiträge',
                'generated' => 'Generiert',
            ],
            'en' => [
                'website' => 'Website',
                'scope_title' => 'Scope and Complete Content Indexes',
                'scope_sentence' => 'This human-readable file contains published important pages, %1$s and %2$s.',
                'post_scope_limited' => 'up to %s recently modified posts',
                'post_scope_all' => 'all published posts',
                'product_scope_limited' => 'up to %s products when WooCommerce is active',
                'product_scope_all' => 'all products when WooCommerce is active',
                'inventory_sentence' => 'The complete URL inventory is available in the linked XML sitemaps. Large inventories may be split into numbered sitemap parts.',
                'xml_index' => 'AI XML index',
                'discovery_sitemap' => 'AI discovery sitemap',
                'posts' => 'Posts',
                'taxonomies' => 'Public taxonomies (categories, tags and other public term archives)',
                'pages' => 'Pages',
                'products' => 'Products',
                'faq_sources' => 'FAQ sources',
                'important_pages' => 'Important Pages',
                'recent_posts' => 'Recent Posts',
                'generated' => 'Generated',
            ],
        ];

        return $translations[$language] ?? $translations['en'];
    }

    public static function generate_index(): void
    {
        $now = gmdate('Y-m-d\TH:i:s+00:00');
        $xml = Helpers::xml_header(false);

        foreach (Helpers::file_list() as $file) {
            $priority = in_array($file, ['llms.txt', 'llms-full.txt', 'ai-sitemap.xml'], true) ? '1.0' : '0.85';
            $xml .= Helpers::xml_url(Helpers::current_site_url('/' . $file), $now, 'weekly', $priority);
        }

        $xml .= Helpers::xml_footer();
        $xml = self::validate_standard_sitemap($xml);
        self::write_xml('ai-sitemap.xml', $xml);
        Helpers::write_root_file('ai-sitemap.xml', $xml);
    }

    public static function generate_products(): void
    {
        if (!post_type_exists('product') || !function_exists('wc_get_product')) {
            LargeSitemaps::write('ai-products.xml', [], false, 'WooCommerce is not active.');
            return;
        }

        $entries = (static function (): \Generator {
            foreach (self::iterate_posts('product', 0) as $productPost) {
                $product_id = (int)$productPost->ID;
                $product = wc_get_product($product_id);
                if (!$product) continue;

                $permalink = get_permalink($product_id);
                if (!is_string($permalink) || $permalink === '') {
                    continue;
                }

                $xml  = "  <url>\n";
                $xml .= "    <loc>" . esc_url($permalink) . "</loc>\n";
                $xml .= "    <lastmod>" . esc_html((string) get_post_modified_time('c', true, $product_id)) . "</lastmod>\n";
                $xml .= "    <changefreq>weekly</changefreq>\n";
                $xml .= "    <priority>0.90</priority>\n";
$xml .= "  </url>\n";
                yield $xml;
            }
        })();

        LargeSitemaps::write('ai-products.xml', $entries, false);
    }

    public static function generate_categories(): void
    {
        $entries = (static function (): \Generator {
            foreach (self::public_taxonomies() as $taxonomy) {
                $offset = 0;
                $batch = Helpers::batch_size();
                do {
                    $terms = get_terms([
                        'taxonomy' => $taxonomy,
                        'hide_empty' => true,
                        'number' => $batch,
                        'offset' => $offset,
                    ]);
                    if (is_wp_error($terms) || empty($terms)) break;
                    $fetched = count($terms);

                    foreach ($terms as $term) {
                        $link = get_term_link($term);
                        if (is_wp_error($link)) continue;

                        $xml  = "  <url>\n";
                        $xml .= "    <loc>" . esc_url($link) . "</loc>\n";
                        $xml .= "    <changefreq>weekly</changefreq>\n";
                        $xml .= "    <priority>" . esc_html($term->taxonomy === 'product_cat' ? '0.90' : '0.75') . "</priority>\n";

                        $xml .= "  </url>\n";
                        yield $xml;
                    }
                    $offset += $batch;
                } while ($fetched === $batch);
            }
        })();

        LargeSitemaps::write('ai-categories.xml', $entries, false);
    }

    public static function generate_post_type(string $post_type, string $filename, string $changefreq, string $priority): void
    {
        $entries = (static function () use ($post_type, $changefreq, $priority): \Generator {
            foreach (self::iterate_posts($post_type, 0) as $post) {
                $permalink = get_permalink($post);
                if (!is_string($permalink) || $permalink === '') {
                    continue;
                }
                $xml  = "  <url>\n";
                $xml .= "    <loc>" . esc_url($permalink) . "</loc>\n";
                $xml .= "    <lastmod>" . esc_html((string) get_post_modified_time('c', true, $post->ID)) . "</lastmod>\n";
                $xml .= "    <changefreq>" . esc_html($changefreq) . "</changefreq>\n";
                $xml .= "    <priority>" . esc_html($priority) . "</priority>\n";
$xml .= "  </url>\n";
                yield $xml;
            }
        })();

        LargeSitemaps::write($filename, $entries, false);
    }

    public static function generate_faq(): void
    {
        $entries = (static function (): \Generator {
            foreach (['page', 'post', 'product'] as $post_type) {
                if (!post_type_exists($post_type)) continue;

                foreach (self::iterate_posts($post_type, 0) as $post) {
                    $content = strtolower((string) $post->post_content);
                    if (
                        strpos($content, 'faq') === false &&
                        strpos($content, 'otáz') === false &&
                        strpos($content, 'question') === false
                    ) continue;

                    $permalink = get_permalink($post);
                    if (!is_string($permalink) || $permalink === '') {
                        continue;
                    }

                    $xml  = "  <url>\n";
                    $xml .= "    <loc>" . esc_url($permalink) . "</loc>\n";
                    $xml .= "    <lastmod>" . esc_html((string) get_post_modified_time('c', true, $post->ID)) . "</lastmod>\n";
                    $xml .= "    <changefreq>monthly</changefreq>\n";
                    $xml .= "    <priority>0.75</priority>\n";

                    $xml .= "  </url>\n";
                    yield $xml;
                }
            }
        })();

        LargeSitemaps::write('ai-faq.xml', $entries, false);
    }

    /**
     * Enforce the standard sitemaps.org URL sitemap vocabulary.
     * ai-sitemap.xml is submitted to search engines, so custom metadata belongs
     * in the dedicated AI exports rather than inside <url> entries.
     */
    private static function validate_standard_sitemap(string $xml): string
    {
        $xml = trim($xml) . PHP_EOL;

        if (!class_exists('DOMDocument')) {
            if (preg_match('/<(?:title|taxonomy|ai:[a-z0-9_-]+)\b/i', $xml)) {
                throw new \RuntimeException('ai-sitemap.xml contains unsupported custom XML elements.');
            }
            return $xml;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || $errors !== []) {
            throw new \RuntimeException('ai-sitemap.xml is not well-formed XML.');
        }

        $root = $dom->documentElement;
        if (!$root || $root->localName !== 'urlset' || $root->namespaceURI !== 'http://www.sitemaps.org/schemas/sitemap/0.9') {
            throw new \RuntimeException('ai-sitemap.xml must use the standard sitemap urlset root.');
        }

        $allowedUrlChildren = ['loc', 'lastmod', 'changefreq', 'priority'];

        foreach ($root->childNodes as $urlNode) {
            if ($urlNode->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            if ($urlNode->localName !== 'url' || $urlNode->namespaceURI !== 'http://www.sitemaps.org/schemas/sitemap/0.9') {
                throw new \RuntimeException('ai-sitemap.xml contains an unsupported element below urlset.');
            }

            $seenLoc = false;
            foreach ($urlNode->childNodes as $child) {
                if ($child->nodeType !== XML_ELEMENT_NODE) {
                    continue;
                }
                if ($child->namespaceURI !== 'http://www.sitemaps.org/schemas/sitemap/0.9' || !in_array($child->localName, $allowedUrlChildren, true)) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
                    throw new \RuntimeException('ai-sitemap.xml contains unsupported tag <' . $child->nodeName . '>.');
                }
                if ($child->localName === 'loc') {
                    $seenLoc = true;
                }
            }

            if (!$seenLoc) {
                throw new \RuntimeException('Every ai-sitemap.xml URL entry must contain <loc>.');
            }
        }

        $dom->formatOutput = true;
        $validated = $dom->saveXML();
        if (!is_string($validated) || $validated === '') {
            throw new \RuntimeException('Unable to serialize validated ai-sitemap.xml.');
        }

        return $validated;
    }

    private static function iterate_posts(string $post_type, int $limit = 0): \Generator
    {
        $paged = 1;
        $done = 0;
        $batch = Helpers::batch_size();

        do {
            $query = new \WP_Query([
                'post_type' => $post_type,
                'post_status' => 'publish',
                'posts_per_page' => $batch,
                'paged' => $paged,
                'orderby' => 'modified',
                'order' => 'DESC',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);

            if (!$query->have_posts()) break;
            $posts = is_array($query->posts) ? $query->posts : [];
            $fetched = count($posts);

            foreach ($posts as $post) {
                if (!$post instanceof \WP_Post) continue;
				if ( ! \AIST\Support\Helpers::is_discoverable_post( $post ) ) {
					continue;
				}
                yield $post;
                $done++;
                if ($limit > 0 && $done >= $limit) {
                    wp_reset_postdata();
                    return;
                }
            }

            $paged++;
            wp_reset_postdata();
        } while ($fetched === $batch);
    }

    /**
     * @return array<mixed>
     */
    private static function public_taxonomies(): array
    {
        $taxonomies = [];

        foreach (get_taxonomies(['public' => true], 'objects') as $taxonomy => $object) {
            if (in_array($taxonomy, ['post_format', 'nav_menu', 'link_category'], true)) {
                continue;
            }

            $taxonomies[] = $taxonomy;
        }

        foreach (['product_cat', 'product_tag'] as $tax) {
            if (taxonomy_exists($tax) && !in_array($tax, $taxonomies, true)) {
                $taxonomies[] = $tax;
            }
        }

        return array_values(array_unique($taxonomies));
    }
}
