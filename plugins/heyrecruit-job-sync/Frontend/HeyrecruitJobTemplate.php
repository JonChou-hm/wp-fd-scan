<?php

namespace heyrecruit\JobSync\Frontend;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;

/**
 * Eine eigene Block-Vorlage fuer die Stellenseite in Block-Themes.
 *
 * Ohne sie nimmt WordPress die Vorlage "single" des Themes - gebaut fuer
 * Blogbeitraege. In Twenty Twenty-Five stand dadurch unter jedem Stellentitel
 * eine leere Zeile "Written by ... in ...", denn Stellen haben weder Autor
 * noch Kategorie, und darunter Schlagwoerter, Vor/Zurueck zur naechsten Stelle,
 * Kommentare und "More posts" mit den Blogbeitraegen.
 *
 * Die Vorlage hier enthaelt nur Kopf und Fuss des Themes, das Kopfbild der
 * Stelle als Beitragsbild, den Titel und den Beitragstext - das
 * Bewerbungsformular haengt HeyrecruitJobPage an den Text. Ohne Kopfbild gibt
 * der Bild-Block nichts aus.
 *
 * Sie tritt zurueck, sobald es eine eigene gibt: eine Datei
 * templates/single-heyrecruit_job.html im Theme oder eine im Website-Editor
 * angepasste Fassung. Klassische Themes bleiben unberuehrt - dort gilt die
 * PHP-Vorlagenhierarchie.
 *
 * Bewusst ueber die Filter get_block_templates und pre_get_block_file_template
 * und nicht ueber register_block_template(): das gibt es erst ab WordPress
 * 6.7, die Erweiterung laeuft ab 6.5.
 */
final class HeyrecruitJobTemplate {

    /**
     * @var string
     */
    public const SLUG = 'single-' . HeyrecruitJobPostType::POST_TYPE;

    /**
     * @return void
     */
    public function boot(): void {

        add_filter('get_block_templates', [$this, 'addToTemplateList'], 10, 3);

        add_filter('pre_get_block_file_template', [$this, 'provideTemplate'], 10, 3);
    }

    /**
     * Haengt die Vorlage an die Ergebnisse von get_block_templates() an.
     *
     * Ueber diesen Weg findet WordPress beim Seitenaufruf die Vorlage fuer
     * eine Stelle (resolve_block_template fragt mit slug__in nach
     * single-heyrecruit_job, single, singular, index), und der Website-Editor
     * listet sie.
     *
     * @param mixed $templates
     * @param mixed $query
     * @param mixed $templateType
     *
     * @return mixed
     */
    public function addToTemplateList($templates, $query = [], $templateType = 'wp_template') {

        if ($templateType !== 'wp_template' || !is_array($templates))
            return $templates;

        $query = is_array($query) ? $query : [];

        if (!empty($query['slug__in']) && !in_array(self::SLUG, (array)$query['slug__in'], true))
            return $templates;

        // Die Vorlagenauswahl im Editor fragt je Post Type. Fuer eine Seite
        // oder einen Beitrag ist diese Vorlage keine Option.
        if (!empty($query['post_type']) && $query['post_type'] !== HeyrecruitJobPostType::POST_TYPE)
            return $templates;

        // Das Theme oder eine angepasste Fassung aus dem Website-Editor hat
        // Vorrang - beide stehen dann schon in der Liste.
        foreach ($templates as $template) {
            if (is_object($template) && ($template->slug ?? '') === self::SLUG)
                return $templates;
        }

        $template = $this->template();

        if ($template !== null)
            $templates[] = $template;

        return $templates;
    }

    /**
     * Liefert die Vorlage, wenn der Website-Editor sie ueber ihre Id laedt.
     *
     * get_block_template() sucht erst in der Datenbank - dort liegt eine
     * angepasste Fassung -, dann im Theme. Dieser Filter laeuft vor der
     * Suche im Theme und springt nur ein, wenn es dort keine Datei gibt.
     *
     * @param mixed $template
     * @param mixed $id
     * @param mixed $templateType
     *
     * @return mixed
     */
    public function provideTemplate($template, $id = '', $templateType = 'wp_template') {

        if ($template !== null || $templateType !== 'wp_template' || $id !== self::id())
            return $template;

        if ($this->themeHasOwnTemplate())
            return $template;

        return $this->template();
    }

    /**
     * Die Id im Format theme//slug.
     *
     * Mit dem Stylesheet des aktiven Themes als erstem Teil: eine im
     * Website-Editor gespeicherte Fassung bekommt dieselbe Id und ersetzt
     * diese Vorlage damit auf dem ueblichen Weg.
     *
     * @return string
     */
    public static function id(): string {

        return get_stylesheet() . '//' . self::SLUG;
    }

    /**
     * Das Block-Markup der Vorlage.
     *
     * @return string
     */
    public static function content(): string {

        return implode("\n", [
            '<!-- wp:template-part {"slug":"header"} /-->',
            '',
            '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"var:preset|spacing|60"},"padding":{"bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->',
            '<main class="wp-block-group" style="margin-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)">',
            '<!-- wp:post-featured-image /-->',
            '',
            '<!-- wp:post-title {"level":1} /-->',
            '',
            '<!-- wp:post-content {"layout":{"type":"constrained"}} /-->',
            '</main>',
            '<!-- /wp:group -->',
            '',
            '<!-- wp:template-part {"slug":"footer"} /-->',
        ]);
    }

    /**
     * @return \WP_Block_Template|null null in klassischen Themes oder wenn der
     *                                  Filter die Vorlage abschaltet
     */
    private function template(): ?\WP_Block_Template {

        if (!function_exists('wp_is_block_theme') || !wp_is_block_theme())
            return null;

        /**
         * Filter heyrecruit_job_block_template
         *
         * Das Block-Markup der Stellenseite in Block-Themes. Ein leerer String
         * schaltet die eigene Vorlage ab; dann gilt wieder "single" des Themes.
         *
         * @param string $content
         */
        $content = (string)apply_filters('heyrecruit_job_block_template', self::content());

        if ($content === '')
            return null;

        $template = new \WP_Block_Template();

        $template->id = self::id();
        $template->theme = get_stylesheet();
        $template->slug = self::SLUG;
        $template->source = 'plugin';
        $template->type = 'wp_template';
        $template->title = __('Single Job', 'heyrecruit-job-sync');
        $template->description = __('Displays a single job synchronised from Heyrecruit, with the application form below the text.', 'heyrecruit-job-sync');
        $template->content = $content;
        $template->status = 'publish';
        $template->has_theme_file = false;
        $template->is_custom = false;
        $template->post_types = [];
        $template->area = 'uncategorized';

        return $template;
    }

    /**
     * Bringt das aktive Theme (oder sein Eltern-Theme) eine eigene Datei mit?
     *
     * @return bool
     */
    private function themeHasOwnTemplate(): bool {

        foreach (array_unique([get_stylesheet_directory(), get_template_directory()]) as $directory) {
            if (is_file($directory . '/templates/' . self::SLUG . '.html'))
                return true;
        }

        return false;
    }
}
