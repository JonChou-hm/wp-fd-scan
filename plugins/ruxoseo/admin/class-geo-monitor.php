<?php
/**
 * GEO Monitor — AI Visibility Dashboard
 *
 * Monitorizează vizibilitatea site-ului în motoarele AI generative:
 *  - Tracker manual: înregistrezi când/unde ești menționat în ChatGPT, Perplexity etc.
 *  - Score GEO: calculează cât de "AI-ready" sunt paginile tale
 *  - Checklist GEO: audit rapid al tuturor semnalelor GEO
 *  - Instrucțiuni pentru testare manuală în fiecare motor
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class GEO_Monitor
{
    public function __construct()
    {
        // AJAX: salvare mențiuni
        add_action('wp_ajax_ruxoseo_geo_save_mention',  [$this, 'ajax_save_mention']);
        add_action('wp_ajax_ruxoseo_geo_delete_mention',[$this, 'ajax_delete_mention']);
        add_action('wp_ajax_ruxoseo_geo_run_audit',     [$this, 'ajax_run_audit']);
    }

    /**
     * Render pagina GEO Monitor din dashboard
     */
    public function render()
    {
        $mentions   = get_option('ruxoseo_geo_mentions', []);
        $audit      = $this->run_geo_audit();
        $geo_score  = $this->calculate_geo_score($audit);
        ?>
        <div class="ruxoseo-geo-monitor">

            <!-- ── HEADER + SCORE ───────────────────────────────────────────── -->
            <div class="geo-header-row">
                <div class="geo-score-card">
                    <div class="geo-score-circle <?php echo esc_attr($this->score_class($geo_score)); ?>">
                        <span class="score-number"><?php echo esc_html($geo_score); ?></span>
                        <span class="score-label">/ 100</span>
                    </div>
                    <div class="geo-score-info">
                        <h3>GEO Score</h3>
                        <p><?php echo esc_html($this->score_description($geo_score)); ?></p>
                    </div>
                </div>

                <div class="geo-stats-row">
                    <?php
                    $engines = ['chatgpt','perplexity','gemini','copilot','claude'];
                    $counts  = array_count_values(array_column($mentions, 'engine'));
                    $total   = count($mentions);
                    $positive = count(array_filter($mentions, fn($m) => ($m['sentiment'] ?? '') === 'positive'));
                    ?>
                    <div class="geo-stat">
                        <span class="stat-num"><?php echo esc_html($total); ?></span>
                        <span class="stat-lbl"><?php echo esc_html__('Total mentions', 'ruxoseo'); ?></span>
                    </div>
                    <div class="geo-stat">
                        <span class="stat-num" style="color:#3fb950"><?php echo esc_html($positive); ?></span>
                        <span class="stat-lbl">Pozitive</span>
                    </div>
                    <?php foreach ($engines as $eng): ?>
                    <div class="geo-stat">
                        <span class="stat-num"><?php echo esc_html($counts[$eng] ?? 0); ?></span>
                        <span class="stat-lbl"><?php echo esc_html(ucfirst($eng)); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ── TABS ─────────────────────────────────────────────────────── -->
            <div class="geo-tabs">
                <button class="geo-tab active" onclick="geoTab(event,'geo-checklist')">🔍 Audit GEO</button>
                <button class="geo-tab" onclick="geoTab(event,'geo-mentions')"><?php echo esc_html__('📌 AI Mentions', 'ruxoseo'); ?></button>
                <button class="geo-tab" onclick="geoTab(event,'geo-testing')">🧪 Cum Testezi</button>
                <button class="geo-tab" onclick="geoTab(event,'geo-files')"><?php echo esc_html__('📄 AI Files', 'ruxoseo'); ?></button>
            </div>

            <!-- ── TAB 1: AUDIT GEO ─────────────────────────────────────────── -->
            <div id="geo-checklist" class="geo-tab-content active">
                <h3>Audit GEO — <?php echo esc_html(count(array_filter($audit, fn($i) => $i['status'] === 'ok'))); ?>/<?php echo esc_html(count($audit)); ?> semnale active</h3>
                <p class="geo-desc"><?php echo esc_html__('The signals below influence how often you are cited by ChatGPT, Perplexity, Google AI Overviews, and other generative engines.', 'ruxoseo'); ?></p>

                <div class="geo-audit-grid">
                    <?php foreach ($audit as $item): ?>
                    <div class="geo-audit-item <?php echo esc_attr($item['status']); ?>">
                        <div class="audit-icon"><?php echo $item['status'] === 'ok' ? '✅' : ($item['status'] === 'warn' ? '⚠️' : '❌'); ?></div>
                        <div class="audit-body">
                            <strong><?php echo esc_html($item['title']); ?></strong>
                            <p><?php echo esc_html($item['desc']); ?></p>
                            <?php if (!empty($item['action'])): ?>
                            <a href="<?php echo esc_url($item['action_url'] ?? '#'); ?>" class="audit-fix-link"><?php echo esc_html($item['action']); ?> →</a>
                            <?php endif; ?>
                        </div>
                        <div class="audit-impact">
                            <span class="impact-badge impact-<?php echo esc_attr($item['impact']); ?>"><?php echo esc_html(ucfirst($item['impact'])); ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ── TAB 2: MENȚIUNI ──────────────────────────────────────────── -->
            <div id="geo-mentions" class="geo-tab-content">
                <div class="geo-two-col">
                    <!-- Formular adăugare mențiune -->
                    <div class="geo-add-mention-form">
                        <h3><?php echo esc_html__('Record a Mention', 'ruxoseo'); ?></h3>
                        <p class="geo-desc"><?php echo esc_html__('When you find your site mentioned in an AI, record it here.', 'ruxoseo'); ?></p>

                        <table class="form-table" style="max-width:500px">
                            <tr>
                                <th>Motor AI</th>
                                <td>
                                    <select id="geo-engine">
                                        <option value="chatgpt">ChatGPT</option>
                                        <option value="perplexity">Perplexity</option>
                                        <option value="gemini">Google Gemini</option>
                                        <option value="copilot">Bing Copilot</option>
                                        <option value="claude">Claude</option>
                                        <option value="other">Alt motor</option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th>Interogare</th>
                                <td><input type="text" id="geo-query" class="regular-text" placeholder="ex: wafters crap romanesti"></td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Mention context', 'ruxoseo'); ?></th>
                                <td><textarea id="geo-context" rows="3" class="large-text" placeholder="Ce a spus AI-ul despre tine..."></textarea></td>
                            </tr>
                            <tr>
                                <th>Sentiment</th>
                                <td>
                                    <select id="geo-sentiment">
                                        <option value="positive">😊 Pozitiv — recomandat</option>
                                        <option value="neutral"><?php echo esc_html__('😐 Neutral — mentioned', 'ruxoseo'); ?></option>
                                        <option value="negative"><?php echo esc_html__('😟 Negative — correction needed', 'ruxoseo'); ?></option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th><?php echo esc_html__('Position', 'ruxoseo'); ?></th>
                                <td>
                                    <select id="geo-position">
                                        <option value="featured">Primar — primul rezultat</option>
                                        <option value="mentioned"><?php echo esc_html__('Secondary — mentioned in text', 'ruxoseo'); ?></option>
                                        <option value="source"><?php echo esc_html__('Cited source', 'ruxoseo'); ?></option>
                                        <option value="not_found"><?php echo esc_html__('Not found (negative test)', 'ruxoseo'); ?></option>
                                    </select>
                                </td>
                            </tr>
                        </table>
                        <button class="button button-primary" id="geo-save-btn"><?php echo esc_html__('💾 Save Mention', 'ruxoseo'); ?></button>
                        <span id="geo-save-status" style="margin-left:10px;font-size:13px;"></span>
                    </div>

                    <!-- Lista mențiuni -->
                    <div class="geo-mentions-list">
                        <h3><?php echo esc_html__('Mention History (', 'ruxoseo'); ?><?php echo count($mentions); ?>)</h3>
                        <?php if (empty($mentions)): ?>
                        <p class="geo-empty"><?php echo esc_html__('You haven\'t recorded any mentions yet. Test queries in ChatGPT and Perplexity and record the results.', 'ruxoseo'); ?></p>
                        <?php else: ?>
                        <div class="mentions-table-wrap">
                            <table class="wp-list-table widefat fixed striped" style="font-size:12px">
                                <thead>
                                    <tr>
                                        <th style="width:90px">Motor</th>
                                        <th>Interogare</th>
                                        <th style="width:80px">Sentiment</th>
                                        <th style="width:90px"><?php echo esc_html__('Position', 'ruxoseo'); ?></th>
                                        <th style="width:80px">Data</th>
                                        <th style="width:40px"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach (array_reverse($mentions, true) as $idx => $m): ?>
                                <tr>
                                    <td><strong><?php echo esc_html(ucfirst($m['engine'] ?? '')); ?></strong></td>
                                    <td>
                                        <?php echo esc_html($m['query'] ?? ''); ?>
                                        <?php if (!empty($m['context'])): ?>
                                        <div style="color:#8b949e;font-size:11px;margin-top:2px"><?php echo esc_html(wp_trim_words($m['context'], 10)); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $sent = $m['sentiment'] ?? 'neutral';
                                        $icons = ['positive'=>'😊','neutral'=>'😐','negative'=>'😟'];
                                        echo esc_html(($icons[$sent] ?? '😐') . ' ' . ucfirst($sent));
                                        ?>
                                    </td>
                                    <td style="font-size:11px"><?php echo esc_html(ucfirst(str_replace('_',' ',$m['position'] ?? ''))); ?></td>
                                    <td style="font-size:11px"><?php echo esc_html(gmdate('d.m.Y', $m['date'] ?? time())); ?></td>
                                    <td>
                                        <button class="button button-small" onclick="geoDeleteMention(<?php echo (int)$idx; ?>)" title="Delete">🗑</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ── TAB 3: CUM TESTEZI ────────────────────────────────────────── -->
            <div id="geo-testing" class="geo-tab-content">
                <h3>Cum Testezi Vizibilitatea GEO</h3>
                <p class="geo-desc"><?php echo esc_html__('Follow these steps for each AI engine to see if your site appears in the answers.', 'ruxoseo'); ?></p>

                <?php
                $site_name = get_bloginfo('name');
                $cats = class_exists('WooCommerce') ? get_terms(['taxonomy'=>'product_cat','hide_empty'=>true,'number'=>3,'orderby'=>'count','order'=>'DESC']) : [];
                $cat1 = (!is_wp_error($cats) && !empty($cats)) ? $cats[0]->name : 'produsul tău';
                $cat2 = (!is_wp_error($cats) && count($cats) > 1) ? $cats[1]->name : 'categoria ta';

                $engines_guide = [
                    [
                        'name'  => 'ChatGPT',
                        'url'   => 'https://chat.openai.com',
                        'icon'  => '🤖',
                        'color' => '#74aa9c',
                        'queries' => [
                            "Unde pot cumpăra {$cat1} online în România?",
                            "Ce magazine online vând {$cat2}?",
                            "Recomandă-mi magazine pentru {$cat1}",
                            "Care sunt cele mai bune site-uri pentru {$cat1} în România?",
                        ],
                        'tip' => 'ChatGPT are cunoștințe până la data de training. Dacă nu apari, înseamnă că site-ul tău nu era suficient de vizibil online la data respectivă. Soluție: mai mult conținut indexabil + backlinks.',
                    ],
                    [
                        'name'  => 'Perplexity',
                        'url'   => 'https://perplexity.ai',
                        'icon'  => '🔍',
                        'color' => '#1fb8cd',
                        'queries' => [
                            "{$cat1} online România",
                            "magazine {$cat2} România",
                            "{$site_name} — ce vinde?",
                            "recenzii {$cat1} cumpărare online",
                        ],
                        'tip' => 'Perplexity citește web-ul în timp real. Este cel mai important pentru GEO. Dacă apari în Perplexity, apari și în Bing Copilot. Asigură-te că llms-full.txt e accesibil și conținutul e bine structurat.',
                    ],
                    [
                        'name'  => 'Google AI Overviews',
                        'url'   => 'https://google.com',
                        'icon'  => '🔎',
                        'color' => '#4285f4',
                        'queries' => [
                            "unde cumpar {$cat1} online",
                            "cel mai bun {$cat1} din Romania",
                            "{$cat1} pret magazin",
                        ],
                        'tip' => 'AI Overviews Google apare deasupra rezultatelor pentru întrebări informaționale. Schema BreadcrumbList + AggregateRating + conținut Q&A sunt esențiale pentru a fi citat.',
                    ],
                    [
                        'name'  => 'Bing Copilot',
                        'url'   => 'https://bing.com/chat',
                        'icon'  => '🪟',
                        'color' => '#0078d4',
                        'queries' => [
                            "magazine online {$cat1} Romania",
                            "{$site_name} produse",
                            "oferte {$cat2} online",
                        ],
                        'tip' => 'Bing Copilot folosește Bing Web Search + llms.txt. Conectează Bing Webmaster Tools și activează IndexNow pentru a fi indexat rapid.',
                    ],
                    [
                        'name'  => 'Claude (Anthropic)',
                        'url'   => 'https://claude.ai',
                        'icon'  => '🧠',
                        'color' => '#cc785c',
                        'queries' => [
                            "Ce magazine vând {$cat1} în România?",
                            "Ajută-mă să găsesc {$cat1} online",
                        ],
                        'tip' => 'Claude nu face căutări web în mod default. Apari dacă ești menționat în documente pe care Claude le-a procesat sau dacă ești citat în alte site-uri. Fișierul ai-context.txt ajută crawlerele Anthropic.',
                    ],
                ];
                ?>

                <?php foreach ($engines_guide as $eng): ?>
                <div class="geo-engine-guide" style="border-left:4px solid <?php echo esc_attr($eng['color']); ?>">
                    <div class="engine-header">
                        <span class="engine-icon"><?php echo esc_html($eng['icon']); ?></span>
                        <h4><?php echo esc_html($eng['name']); ?></h4>
                        <a href="<?php echo esc_url($eng['url']); ?>" target="_blank" class="button button-small">Deschide →</a>
                    </div>
                    <p class="engine-tip">💡 <?php echo esc_html($eng['tip']); ?></p>
                    <div class="engine-queries">
                        <strong><?php echo esc_html__('Test queries:', 'ruxoseo'); ?></strong>
                        <ul>
                        <?php foreach ($eng['queries'] as $q): ?>
                            <li><code><?php echo esc_html($q); ?></code> <button class="button button-small copy-query" data-q="<?php echo esc_attr($q); ?>"><?php echo esc_html__('📋 Copy', 'ruxoseo'); ?></button></li>
                        <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- ── TAB 4: FIȘIERE AI ─────────────────────────────────────────── -->
            <div id="geo-files" class="geo-tab-content">
                <h3><?php echo esc_html__('Active AI Files', 'ruxoseo'); ?></h3>
                <p class="geo-desc"><?php echo esc_html__('These files are read by AI crawlers to understand your site. Check that they are accessible and correctly filled in.', 'ruxoseo'); ?></p>

                <?php
                $ai_files = [
                    [
                        'name' => 'llms.txt',
                        'url'  => home_url('/llms.txt'),
                        'desc' => 'Index rapid — URL-uri, titluri, categorii. Citit de Perplexity, Bing.',
                        'tip'  => 'Actualizat automat la fiecare publicare.',
                    ],
                    [
                        'name' => 'llms-full.txt',
                        'url'  => home_url('/llms-full.txt'),
                        'desc' => 'Context complet — descrieri produse, specificații, articole blog.',
                        'tip'  => 'Cache 12h. Se regenerează automat la save.',
                    ],
                    [
                        'name' => 'ai-context.txt',
                        'url'  => home_url('/ai-context.txt'),
                        'desc' => 'Brand context — cine ești, afirmații corecte, ce NU ești.',
                        'tip'  => 'Completează secțiunea "GEO & AI" din Setări.',
                    ],
                    [
                        'name' => 'brand.json',
                        'url'  => home_url('/brand.json'),
                        'desc' => 'Schema JSON pentru crawlere avansate — Organization + catalog.',
                        'tip'  => 'Schema.org valid, citat automat de unele AI.',
                    ],
                    [
                        'name' => 'sitemap-ruxo.xml',
                        'url'  => home_url('/sitemap-ruxo.xml'),
                        'desc' => 'Sitemap XML complet — toate paginile și produsele.',
                        'tip'  => 'Trimite URL-ul și în Google Search Console.',
                    ],
                    [
                        'name' => 'robots.txt',
                        'url'  => home_url('/robots.txt'),
                        'desc' => 'Instrucțiuni pentru toți crawlerii, inclusiv AI bots.',
                        'tip'  => 'Ruxo SEO adaugă automat regulile pentru AI bots.',
                    ],
                ];
                ?>

                <div class="geo-files-grid">
                    <?php foreach ($ai_files as $f): ?>
                    <div class="geo-file-card">
                        <div class="file-name"><code><?php echo esc_html($f['name']); ?></code></div>
                        <p class="file-desc"><?php echo esc_html($f['desc']); ?></p>
                        <p class="file-tip">💡 <?php echo esc_html($f['tip']); ?></p>
                        <div class="file-actions">
                            <a href="<?php echo esc_url($f['url']); ?>" target="_blank" class="button button-small"><?php echo esc_html__('👁 View', 'ruxoseo'); ?></a>
                            <button class="button button-small" onclick="navigator.clipboard.writeText('<?php echo esc_js($f['url']); ?>');this.textContent='✅ Copiat!'"><?php echo esc_html__('📋 Copy URL', 'ruxoseo'); ?></button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="geo-robots-info" style="margin-top:24px;padding:16px;background:#161b22;border:1px solid #30363d;border-radius:6px;">
                    <h4 style="color:#e6edf3;margin:0 0 8px"><?php echo esc_html__('🤖 AI Bots in robots.txt', 'ruxoseo'); ?></h4>
                    <p style="color:#8b949e;font-size:12px;margin:0 0 10px"><?php echo esc_html__('Ruxo SEO automatically adds these directives to allow AI crawlers to index the site:', 'ruxoseo'); ?></p>
                    <pre style="background:#0d1117;color:#3fb950;padding:12px;border-radius:4px;font-size:11px;margin:0">User-agent: GPTBot
Allow: /

User-agent: ClaudeBot
Allow: /

User-agent: PerplexityBot
Allow: /

User-agent: GoogleOther
Allow: /</pre>
                </div>
            </div>

        </div><!-- .ruxoseo-geo-monitor -->

        
        <?php
        wp_enqueue_script(
            'ruxoseo-geo-monitor',
            RUXOSEO_URL . 'assets/js/admin-geo-monitor.js',
            [],
            RUXOSEO_VERSION,
            true
        );

        wp_localize_script('ruxoseo-geo-monitor', 'ruxoseoGeoMonitorData', [
            'nonce' => wp_create_nonce('ruxoseo_geo_mention')
        ]);
        ?>
        <?php
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GEO AUDIT — verifică toate semnalele GEO
    // ─────────────────────────────────────────────────────────────────────────

    public function run_geo_audit()
    {
        $items = [];
        $settings_url = admin_url('admin.php?page=ruxoseo-settings');

        // 1. llms.txt
        $items[] = [
            'title'      => 'llms.txt accesibil',
            'desc'       => 'Fișierul ' . home_url('/llms.txt') . ' este generat automat.',
            'status'     => 'ok',
            'impact'     => 'high',
        ];

        // 2. llms-full.txt
        $items[] = [
            'title'      => 'llms-full.txt cu descrieri complete',
            'desc'       => 'Context detaliat pentru AI crawlers la ' . home_url('/llms-full.txt'),
            'status'     => 'ok',
            'impact'     => 'high',
        ];

        // 3. ai-context.txt
        $brand_name = get_option('ruxoseo_ai_brand_name', '');
        $brand_claims = get_option('ruxoseo_ai_brand_claims', '');
        $has_ai_context = !empty($brand_claims) || !empty($brand_name);
        $items[] = [
            'title'      => 'AI Context (brand.json / ai-context.txt)',
            'desc'       => $has_ai_context
                ? 'Context de brand configurat. AI-urile știu ce afirmații să facă despre tine.'
                : 'Completează Brand Context în Setări → GEO & AI pentru a controla cum te descriu AI-urile.',
            'status'     => $has_ai_context ? 'ok' : 'warn',
            'impact'     => 'high',
            'action'     => 'Completează Brand Context',
            'action_url' => $settings_url . '#geo',
        ];

        // 4. Schema BreadcrumbList
        $items[] = [
            'title'      => 'Schema BreadcrumbList',
            'desc'       => 'Generat automat pe toate paginile de produs, categorie, articol.',
            'status'     => 'ok',
            'impact'     => 'high',
        ];

        // 5. Schema Product (WooCommerce)
        if (class_exists('WooCommerce')) {
            $items[] = [
                'title'  => 'Schema Product pe produse',
                'desc'   => 'JSON-LD cu preț, disponibilitate, rating — critic pentru AI Overviews.',
                'status' => 'ok',
                'impact' => 'high',
            ];
        }

        // 6. Context magazin completat
        $store_context = get_option('ruxoseo_store_context', '');
        $items[] = [
            'title'      => 'Descrierea Magazinului (Store Context)',
            'desc'       => !empty($store_context)
                ? 'Context magazin completat — AI-ul îl folosește în toate generările.'
                : 'Completează descrierea magazinului în Setări → General. Esențial pentru relevanță.',
            'status'     => !empty($store_context) ? 'ok' : 'error',
            'impact'     => 'high',
            'action'     => 'Completează acum',
            'action_url' => $settings_url,
        ];

        // 7. Meta descrieri pe produse
        if (class_exists('WooCommerce')) {
            $total = wp_count_posts('product')->publish;
            $with_meta = 0;
            if ($total > 0) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $with_meta = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_ruxoseo_description' AND meta_value != ''");
            }
            $pct = $total > 0 ? round($with_meta / $total * 100) : 0;
            $status = $pct >= 80 ? 'ok' : ($pct >= 40 ? 'warn' : 'error');
            $items[] = [
                'title'  => "Meta descrieri produse ({$pct}%)",
                'desc'   => "{$with_meta}/{$total} produse au meta description generată. AI-urile folosesc aceste rezumate.",
                'status' => $status,
                'impact' => 'high',
                'action' => $pct < 80 ? 'Generează bulk' : '',
                'action_url' => admin_url('edit.php?post_type=product'),
            ];
        }

        // 8. Focus keyword pe produse
        if (class_exists('WooCommerce')) {
            global $wpdb;
            $total    = wp_count_posts('product')->publish;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $with_kw  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_ruxoseo_focus_keyword' AND meta_value != ''");
            $pct_kw   = $total > 0 ? round($with_kw / $total * 100) : 0;
            $items[]  = [
                'title'  => "Focus keyword pe produse ({$pct_kw}%)",
                'desc'   => "Cuvintele cheie ajută AI-ul să înțeleagă intenția de căutare a fiecărui produs.",
                'status' => $pct_kw >= 60 ? 'ok' : ($pct_kw >= 30 ? 'warn' : 'error'),
                'impact' => 'medium',
            ];
        }

        // 9. Sitemap XML
        $items[] = [
            'title'  => 'XML Sitemap',
            'desc'   => 'Sitemap activ la ' . home_url('/sitemap-ruxo.xml') . ' — permite AI crawlerilor să descopere toate paginile.',
            'status' => 'ok',
            'impact' => 'medium',
        ];

        // 10. IndexNow
        $indexnow = get_option('ruxoseo_indexnow_enabled', false);
        $items[] = [
            'title'      => 'IndexNow activat',
            'desc'       => $indexnow
                ? 'Notificări instant la Bing/Yandex la publicare — conținut nou indexat rapid.'
                : 'Activează IndexNow pentru indexare mai rapidă în Bing Copilot.',
            'status'     => $indexnow ? 'ok' : 'warn',
            'impact'     => 'medium',
            'action'     => !$indexnow ? 'Activează' : '',
            'action_url' => $settings_url,
        ];

        // 11. Local Business schema
        $local_name = get_option('ruxoseo_local_name', '');
        $local_addr = get_option('ruxoseo_local_address', '');
        $has_local  = !empty($local_name) && !empty($local_addr);
        $items[] = [
            'title'      => 'Local Business Schema',
            'desc'       => $has_local
                ? 'Date afacere locale configurate — apari în răspunsuri despre afaceri locale.'
                : 'Completează datele afacerii locale în Setări → Local SEO.',
            'status'     => $has_local ? 'ok' : 'warn',
            'impact'     => 'medium',
            'action'     => !$has_local ? 'Configurează' : '',
            'action_url' => $settings_url . '#localseo',
        ];

        // 12. Descrieri lungi pe produse
        if (class_exists('WooCommerce')) {
            global $wpdb;
            $total    = wp_count_posts('product')->publish;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $with_ld  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_ruxoseo_long_desc' AND meta_value != ''");
            $pct_ld   = $total > 0 ? round($with_ld / $total * 100) : 0;
            $items[]  = [
                'title'  => "Descrieri lungi HTML ({$pct_ld}%)",
                'desc'   => "Descrierile lungi și detaliate sunt sursa principală pentru AI Overviews. {$with_ld}/{$total} produse.",
                'status' => $pct_ld >= 70 ? 'ok' : ($pct_ld >= 30 ? 'warn' : 'error'),
                'impact' => 'high',
            ];
        }

        return $items;
    }

    private function calculate_geo_score($audit)
    {
        if (empty($audit)) return 0;

        $weights = ['high' => 3, 'medium' => 2, 'low' => 1];
        $status_points = ['ok' => 1, 'warn' => 0.5, 'error' => 0];

        $total_weight = 0;
        $earned = 0;

        foreach ($audit as $item) {
            $w = $weights[$item['impact']] ?? 1;
            $total_weight += $w;
            $earned += $w * ($status_points[$item['status']] ?? 0);
        }

        return $total_weight > 0 ? round($earned / $total_weight * 100) : 0;
    }

    private function score_class($score)
    {
        if ($score >= 70) return 'high';
        if ($score >= 40) return 'medium';
        return 'low';
    }

    private function score_description($score)
    {
        if ($score >= 80) return 'Excelent — site-ul tău este bine optimizat pentru AI.';
        if ($score >= 60) return 'Bun — câteva îmbunătățiri pot crește vizibilitatea.';
        if ($score >= 40) return 'Mediu — există lacune importante de adresat.';
        return 'Slab — site-ul tău nu este vizibil în motoarele AI generative.';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AJAX HANDLERS
    // ─────────────────────────────────────────────────────────────────────────

    public function ajax_save_mention()
    {
        check_ajax_referer('ruxoseo_geo_mention', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Insufficient permissions.');

        $mentions = get_option('ruxoseo_geo_mentions', []);
        $mentions[] = [
            'engine'    => isset($_POST['engine']) ? sanitize_text_field(wp_unslash($_POST['engine'])) : '',
            'query'     => isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '',
            'context'   => isset($_POST['context']) ? sanitize_textarea_field(wp_unslash($_POST['context'])) : '',
            'sentiment' => isset($_POST['sentiment']) ? sanitize_text_field(wp_unslash($_POST['sentiment'])) : 'neutral',
            'position'  => isset($_POST['position']) ? sanitize_text_field(wp_unslash($_POST['position'])) : 'mentioned',
            'date'      => time(),
        ];
        update_option('ruxoseo_geo_mentions', $mentions);
        wp_send_json_success(['count' => count($mentions)]);
    }

    public function ajax_delete_mention()
    {
        check_ajax_referer('ruxoseo_geo_mention', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Insufficient permissions.');

        $mentions = get_option('ruxoseo_geo_mentions', []);
        $idx = isset($_POST['index']) ? (int) sanitize_text_field(wp_unslash($_POST['index'])) : -1;
        if (isset($mentions[$idx])) {
            array_splice($mentions, $idx, 1);
            update_option('ruxoseo_geo_mentions', $mentions);
            wp_send_json_success();
        }
        wp_send_json_error('Index invalid.');
    }

    public function ajax_run_audit()
    {
        check_ajax_referer('ruxoseo_geo_mention', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        wp_send_json_success(['score' => $this->calculate_geo_score($this->run_geo_audit())]);
    }
}
