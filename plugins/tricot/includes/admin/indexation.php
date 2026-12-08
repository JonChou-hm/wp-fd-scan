<?php
/**
 * Gestion de l'indexation du site
 *
 * @package Tricot
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gère l'indexation et l'analyse des traductions du site
 */
class Tricot_Admin_Indexation
{
    
    /**
     * Constructeur
     */
    public function __construct()
    {
    }
    
    /**
     * Affiche la page d'indexation
     */
    public function render($langue_actives)
    {
        $this->get_indexation_html($langue_actives);
    }
    
    /**
     * Retourne le HTML de la page d'indexation
     *
     * @return string HTML de la page
     */
    private function get_indexation_html($langue_actives)
    {
        ?>
        <div class=" tricot-dashboard  tricot-wrap">

            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php  esc_html_e('Content detection', 'tricot'); ?></h1>
                <div class="right indexation-actions">
                    <button type="button" id="start-indexation" class="tricot-button primary">
                        <i class="material-icons">play_arrow</i> <?php  esc_html_e('Run full analysis', 'tricot'); ?>
                    </button>

                    <button type="button" id="stop-indexation" class="tricot-button" disabled>
                        <i class="material-icons">stop</i> <?php  esc_html_e('Stop', 'tricot'); ?>
                    </button>
                </div>
            </div>

            <div class="tricot-card tricot-indexation-options">
                <div class="card-content">
                    <div class="card-bulle">
                        <?php  esc_html_e("The AI will automatically generate a translation for new content detected in the selected languages. All you have to do is approve these translations in your dashboard!", 'tricot'); ?>
                    </div>
                    <div class="col">
                        <div>
                            <h3><?php  esc_html_e('Analysis options', 'tricot'); ?></h3>

                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="checkbox" class="tricot-checkbox tricot-post-type" id="crawl-posts"
                                           data-posttype="post"
                                           checked>
                                    <span class="slider round"></span>
                                </label>
                                <span class="text"><?php  esc_html_e('Analyze articles', 'tricot'); ?></span>
                            </div>

                            <div class="option-group">
                                <label class="tricot-switch">
                                    <input type="checkbox" class="tricot-checkbox tricot-post-type" id="crawl-pages"
                                           data-posttype="page"
                                           checked>
                                    <span class="slider round"></span>
                                </label>
                                <span class="text"><?php  esc_html_e('Analyze pages', 'tricot'); ?></span>
                            </div>
                            <?php
                            global $tricot;
                            $custom_post_types = get_post_types(array(
                                'public' => true,
                                '_builtin' => false
                            ), 'names');

                            foreach ($tricot->ui_excluded_post_types() as $excluded) {
                                unset($custom_post_types[$excluded]);
                            }
                            foreach ($custom_post_types as $post_type) {
                                $postType = get_post_type_object($post_type);
                                
                                
                                if ($postType) {
                                    $type = esc_html($postType->labels->name);
                                } else {
                                    $type = esc_html($post_type);
                                }
                                ?>
                                <div class="option-group">
                                    <label class="tricot-switch">
                                        <input type="checkbox" class="tricot-checkbox tricot-post-type"
                                               id="crawl-<?php echo esc_attr($post_type) ?>"
                                               data-posttype="<?php echo esc_attr($post_type) ?>" checked
                                        >
                                        <span class="slider round"></span>
                                    </label>
                                    <span class="text"><?php  esc_html_e('Analyze', 'tricot'); ?> <?php echo esc_html($type) ?></span>
                                </div>
                            <?php } ?>
                        </div>
                        
                        <div class="option-group">
                            <label class="tricot-switch">
                                <input type="checkbox" class="tricot-checkbox tricot-crawl-seo" id="crawl-seo"
                                       data-posttype="page"
                                       checked>
                                <span class="slider round"></span>
                            </label>
                            <span class="text"><?php  esc_html_e('Analyze SEO content', 'tricot'); ?></span>
                        </div>
                      
                    </div>
                    <div class="col">
                        <div>
                            <h3><?php  esc_html_e('Languages to analyze', 'tricot'); ?></h3>
                            <?php foreach ($langue_actives as $lang => $langue) {
                                if ($lang != TRICOT_DEFAULT_LANG) {
                                    ?>
                                    <div class="option-group">
                                        <label class="tricot-switch">
                                            <input type="checkbox" class="tricot-checkbox  tricot-lang" id="lang-<?php echo esc_attr($lang) ?>" data-lang="<?php echo esc_attr($lang) ?>"
                                                   checked>
                                            <span class="slider round"></span>
                                        </label>
                                        <span class="text"><?php echo esc_html($langue["native_name"]); ?></span>
                                    </div>
                                <?php }
                            } ?>

                        </div>

                    </div>
                </div>
            </div>
            
            <input type="hidden" id="crawl-delay" name="crawl-delay" value="<?php echo esc_attr(get_option('tricot_crawl_delay', 1000)); ?>">


            <div class="tricot-card tricot-indexation-progress">
                <div class="card-content">
                    <div class="progress-container" style="display: none;">
                        <h3><?php  esc_html_e('Progression', 'tricot'); ?></h3>
                        <div class="progress-bar-container">
                            <div class="progress-bar"></div>
                        </div>
                        <div class="progress-stats">
                            <span id="progress-current">0</span> / <span id="progress-total">0</span>
                            (<span id="progress-percent">0%</span>)
                        </div>
                        <div class="progress-details">
                            <p><?php  esc_html_e('Page in progress:', 'tricot'); ?> <span id="current-page-url">-</span></p>
                            <p><?php  esc_html_e('Language:', 'tricot'); ?> <span id="current-page-lang">-</span></p>
                            <p><?php  esc_html_e('Last post:', 'tricot'); ?> <span id="crawl-message">-</span></p>
                        </div>

                        <div class="crawl-log-container">
                            <h4><?php  esc_html_e('Analysis log', 'tricot'); ?></h4>
                            <div id="crawl-log"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tableau des résultats d'indexation -->
            <div class="tricot-card translation-status-card">
                <div class="card-content">
                    <h3><?php  esc_html_e('Translation status by page', 'tricot'); ?></h3>


                    <div class="translation-stats-summary">
                        <div class="stat-card">
                            <div class="stat-title"><?php  esc_html_e('Fully validated pages', 'tricot'); ?></div>
                            <div class="stat-value" id="stat-complete-pages">0</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-title"><?php  esc_html_e('Pages awaiting validation', 'tricot'); ?></div>
                            <div class="stat-value" id="stat-incomplete-pages">0</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-title"><?php  esc_html_e('Overall validation rate', 'tricot'); ?></div>
                            <div class="stat-value" id="stat-completion-rate">0%</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-title"><?php  esc_html_e('Channels validated/total', 'tricot'); ?></div>
                            <div class="stat-value" id="stat-validated-strings">0/0</div>
                        </div>
                    </div>

                    <div class="tricot-table-container">
                        <table class="tricot-table" id="translation-status-table">
                            <thead>
                            <tr>
                                <th class="column-url sortable" data-column="url"><?php  esc_html_e('URL', 'tricot'); ?></th>
                                <th class="column-language sortable"
                                    data-column="language"><?php  esc_html_e('Language', 'tricot'); ?></th>
                                <th class="column-type sortable" data-column="type"><?php  esc_html_e('Type', 'tricot'); ?></th>
                                <th class="column-status sortable"
                                    data-column="status"><?php  esc_html_e('Status', 'tricot'); ?></th>
                                <th class="column-percentage sortable"
                                    data-column="percentage"><?php  esc_html_e('Validation', 'tricot'); ?></th>
                                <th class="column-strings"><?php  esc_html_e('Validated/Total', 'tricot'); ?></th>
                                <th class="column-date sortable"
                                    data-column="date"><?php  esc_html_e('Latest analysis', 'tricot'); ?></th>
                                <th class="column-actions"><?php  esc_html_e('Actions', 'tricot'); ?></th>
                            </tr>
                            </thead>
                            <tbody id="translation-status-body">
                            <tr>
                                <td colspan="8" class="no-results">
                                    <div class="empty-state">
                                        <i class="material-icons">info</i>
                                        <p><?php  esc_html_e('No data available. Run an analysis to see the status of translations.', 'tricot'); ?></p>
                                    </div>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="tricot-pagination-container">
                        <div class="items-count" id="status-count-display"></div>
                        <div class="pagination" id="status-pagination"></div>
                    </div>
                </div>
            </div>

            <!-- Template pour les lignes du tableau d'état -->
            <script type="text/template" id="status-row-template">
                <tr data-url="{{url}}" data-lang="{{language}}" data-type="{{type}}" class="{{row_class}}">
                    <td class="column-url">
                        <div class="url-cell">{{url_display}}</div>
                    </td>
                    <td class="column-language">
                        <span class="lang-tag">{{language}}</span>
                    </td>
                    <td class="column-type">
                        <span class="type-tag">{{type_display}}</span>
                    </td>
                    <td class="column-status">
                        <span class="status-tag {{status_class}}">{{status_display}}</span>
                    </td>
                    <td class="column-percentage">
                        <div class="percentage-bar-container">
                            <div class="percentage-bar" style="width: {{percentage}}%"></div>
                            <span class="percentage-text">{{percentage}}%</span>
                        </div>
                    </td>
                    <td class="column-strings">
                        <span class="strings-count">{{validated_strings}}/{{total_strings}}</span>
                    </td>
                    <td class="column-date">
                        <span class="date-display">{{date_display}}</span>
                    </td>
                    <td class="column-actions">
                        <div class="action-buttons">
                            <a href="{{url}}" target="_blank" class="action-icon"
                               title="<?php  esc_html_e('Visit page', 'tricot'); ?>">
                                <i class="material-icons">visibility</i>
                            </a>
                            <button type="button" class="action-icon reindex-url" data-source="{{source_id}}"
                                    title="<?php  esc_html_e('Reanalyze this page', 'tricot'); ?>">
                                <i class="material-icons">refresh</i>
                            </button>
                        </div>
                    </td>
                </tr>
            </script>

            <!-- Template pour la notification -->
            <div id="tricot-notification" class="tricot-notification" style="display: none;">
                <div class="notification-content">
                    <i class="material-icons notification-icon">check_circle</i>
                    <span class="notification-message"></span>
                </div>
                <button class="close-notification">
                    <i class="material-icons">close</i>
                </button>
            </div>
        </div>
        <?php
    }
    
    
}