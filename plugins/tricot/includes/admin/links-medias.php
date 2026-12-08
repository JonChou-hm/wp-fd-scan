<?php
/**
 * Gestion du tableau de bord principal
 *
 * @package Tricot
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Gère le tableau de bord principal pour la gestion des traductions
 */
class Tricot_Links_Medias
{
    
    /**
     * Constructeur
     */
    public function __construct()
    {
        // Rien de spécial à initialiser ici
    }
    
    /**
     * Affiche le tableau de bord
     */
    public function render($langues_actives)
    {
        $this->get_html($langues_actives);
    }
    
    /**
     * Retourne le HTML du dashboard
     *
     * @return string HTML du tableau de bord
     */
    private function get_html($langues_actives)
    {
        ?>
        <div class=" tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL); ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Translation of links and media', 'tricot'); ?></h1>
                <div class="right tricot-header-actions">
                    <?php
                    global $tricot;
                    $can_auto_media_meta = $tricot->translate->can_auto_translate_media_meta();
                    ?>
                    <div class="tricot-media-meta-action">
                        <button type="button" id="tricot-detect-media-meta" class="tricot-button primary <?php echo !$can_auto_media_meta ? 'disabled' : ''; ?>">
                            <i class="material-icons">image_search</i> <?php esc_html_e('Translate media metadata', 'tricot'); ?>
                        </button>
                        <?php if (!$can_auto_media_meta) { ?>
                            <div class="tricot-tooltip-info">
                                <i class="material-icons">info</i>
                                <span class="tricot-tooltip-text"><?php
                                    printf(
                                        esc_html__('Enable automatic media metadata translation in %s.', 'tricot'),
                                        '<a href="' . esc_url(admin_url('admin.php?page=tricot-manage-languages')) . '">' . esc_html__('Manage Languages', 'tricot') . '</a>'
                                    );
                                ?></span>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <div class="tricot-card tricot-medias tricot-wrap">
                <div class="tricot-dashboard-header">
                    <div class="card-content">
                        <h3><?php esc_html_e('Media translation', 'tricot'); ?></h3>

                        <div class="filters-row">

                            <div class="search-container">
                                <i class="material-icons search-icon">search</i>
                                <input type="search" id="tricot-medias-search"
                                       placeholder="<?php esc_html_e('Search for...', 'tricot'); ?>" data-type="medias">
                            </div>

                            <div class="tricot-dropdown">
                                <button class="tricot-button dropdown-toggle" id="filter-button">
                                    <i class="material-icons">filter_list</i> <?php esc_html_e('Filters', 'tricot'); ?>
                                </button>
                                <div class="dropdown-content filter-dropdown">
                                    <?php // Media Language / Source URL filters removed in 3.12.1 —
                                    // they were never applied server-side. Media are filtered by
                                    // the search field and the media type below. ?>

                                    <div class="filter-group">
                                        <label><?php esc_html_e('Media type', 'tricot'); ?></label>
                                        <select id="tricot-medias-filter-type">
                                            <option value="image"><?php esc_html_e('Images', 'tricot'); ?></option>
                                            <option value="pdf"><?php esc_html_e('PDF', 'tricot'); ?></option>
                                            <option value="all"><?php esc_html_e('All types', 'tricot'); ?></option>
                                        </select>
                                    </div>

                                    <div class="filter-actions">
                                        <button type="button" id="filter-medias-clear" class="tricot-button text"
                                                data-type="medias">
                                            <?php esc_html_e('Reset', 'tricot'); ?>
                                        </button>
                                        <button type="button" id="filter-medias-submit" class="tricot-button primary"
                                                data-type="medias">
                                            <?php esc_html_e('Apply', 'tricot'); ?>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="tricot-loader tricot-medias-loader" style="display: none;">
                    <div class="tricot-spinner"></div>
                    <p class="loading-text"><?php esc_html_e('Loading media...', 'tricot'); ?></p>
                </div>

                <div class=" main-card">
                    <div class="card-content">
                        <div class="tricot-table-container">
                            <table class="tricot-table">
                                <thead>
                                <tr>
                                    <th class="column-original" data-column="original">
                                        <div class="th-content">
                                            <?php esc_html_e('Original language', 'tricot'); ?>
                                        </div>
                                    </th>
                                    <?php foreach ($langues_actives as $active_lang => $langue) { ?>
                                        <th class="column-lang column-<?php echo esc_html($active_lang) ?>"
                                            data-column="<?php echo esc_html($active_lang) ?>">
                                            <div class="th-content">
                                                <?php echo esc_html(strtoupper($active_lang)); ?>
                                            </div>
                                        </th>
                                    <?php } ?>
                                </tr>
                                </thead>
                                <tbody id="tricot-medias-translations-list">
                                <tr>
                                    <td colspan="9" class="no-results">
                                        <div class="empty-state">
                                            <i class="material-icons">search</i>
                                            <p><?php esc_html_e('Loading media...', 'tricot'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="tricot-pagination-container">
                            <div class="items-count" id="tricot-medias-count-display"></div>

                            <div class="items-per-page">
                                <label for="tricot-medias-per-page"><?php esc_html_e('Lines per page:', 'tricot'); ?></label>
                                <select id="tricot-medias-per-page" class="tricot-select" data-type="medias">
                                    <option value="20">20</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                    <option value="500">500</option>
                                </select>
                            </div>

                            <div class="pagination-controls">
                                <div class="pagination" id="tricot-medias-pagination"></div>
                            </div>
                        </div>

                        <!-- Template pour les lignes du tableau (utilisé par JavaScript) -->
                        <script type="text/template" id="tricot-medias-row-template">
                            <tr data-id="{{hash}}">
                                <td class="column-original">
                                    <div class=" image-content"><a href="{{original-image-url}}"
                                                                   target="_blank"><img
                                                    src="{{original-thumbnail-url}}"></a> {{original}}
                                    </div>
                                </td>
                                <?php foreach ($langues_actives as $active_lang => $langue) { ?>

                                    <td class="column-lang column-<?php echo esc_html($active_lang) ?>">
                                        <div class="image-content">
                                            <input class="edit-control " type="hidden"
                                                   id="translated-media-{{hash}}-<?php echo esc_html($active_lang) ?>"
                                                   value="{{<?php echo esc_html($active_lang) ?>-translated}}">
                                            <a href="{{<?php echo esc_html($active_lang) ?>-translated-image-url}}"
                                               target="_blank"><img
                                                        id="translated-img-{{hash}}-<?php echo esc_html($active_lang) ?>"
                                                        src="{{<?php echo esc_html($active_lang) ?>-translated-thumbnail-url}}"></a>
                                            <div class="actions-buttons">
                                                <button class="action-button open-media-edit"
                                                        id="btn-media-{{hash}}-<?php echo esc_html($active_lang) ?>"
                                                        data-hash="{{hash}}"
                                                        data-field="translated"
                                                        data-lang="<?php echo esc_html($active_lang) ?>"
                                                        data-type="medias"
                                                        data-id="{{<?php echo esc_html($active_lang) ?>-id}}"><i
                                                            class="material-icons"><?php echo "{{" . esc_html($active_lang) . "-status-icon}}" ?></i>
                                                </button>
                                                <button type="button" class="action-button delete-media-translation"
                                                        id="delete-media-{{hash}}-<?php echo esc_html($active_lang) ?>"
                                                        data-id="{{<?php echo esc_html($active_lang) ?>-id}}"
                                                        data-type="medias"
                                                        style="{{<?php echo esc_html($active_lang) ?>-delete_button}}"
                                                        title="<?php esc_html_e('Delete', 'tricot'); ?>">
                                                    <i class="material-icons">delete</i>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                <?php } ?>

                            </tr>
                        </script>

                        <!-- Template pour la pagination -->
                        <script type="text/template" id="tricot-medias-pagination-template">
                            <button class="pagination-button first-page {{first_disabled}}" aria-label="Première page"
                                    data-type="medias">
                                <i class="material-icons">first_page</i>
                            </button>
                            <button class="pagination-button prev-page {{prev_disabled}}" aria-label="Page précédente"
                                    data-type="medias">
                                <i class="material-icons">chevron_left</i>
                            </button>
                            <div class="page-input">
                                <input class="current-page" id="current-page-selector" type="text"
                                       value="{{current_page}}"
                                       aria-label="Page courante" data-type="medias">
                                <span class="page-separator">sur</span>
                                <span class="total-pages">{{total_pages}}</span>
                            </div>
                            <button class="pagination-button next-page {{next_disabled}}" aria-label="Page suivante"
                                    data-type="medias">
                                <i class="material-icons">chevron_right</i>
                            </button>
                            <button class="pagination-button last-page {{last_disabled}}" aria-label="Dernière page"
                                    data-type="medias">
                                <i class="material-icons">last_page</i>
                            </button>
                        </script>
                    </div>
                </div>

            </div>

            <!-- Template pour l'état vide -->
            <script type="text/template" id="tricot-medias-empty-template">
                <tr>
                    <td colspan="9" class="no-results">
                        <div class="empty-state">
                            <i class="material-icons">search</i>
                            <p>{{message}}</p>
                        </div>
                    </td>
                </tr>
            </script>


            <div class="tricot-card tricot-links tricot-wrap">
                <div class="tricot-dashboard-header">
                    <div class="card-content">
                        <h3><?php esc_html_e('Link translation', 'tricot'); ?></h3>

                        <div class="filters-row">
                            <div class="add-conainter">
                                <button type="button" id="add-link" class="tricot-button primary open-modal-add"
                                        data-type="links">
                                   + <?php esc_html_e('Add link', 'tricot'); ?>
                                </button>
                            </div>
                            <div class="search-container">
                                <i class="material-icons search-icon">search</i>
                                <input type="search" id="tricot-links-search"
                                       placeholder="<?php esc_html_e('Search for...', 'tricot'); ?>" data-type="links">
                            </div>


                            <div class="tricot-dropdown">
                                <button class="tricot-button dropdown-toggle" id="filter-button">
                                    <i class="material-icons">filter_list</i> <?php esc_html_e('Filters', 'tricot'); ?>
                                </button>
                                <div class="dropdown-content filter-dropdown">
                                    <div class="filter-group">
                                        <label><?php esc_html_e('Language', 'tricot'); ?></label>
                                        <select id="tricot-links-filter-lang">
                                            <option value=""><?php esc_html_e('All languages', 'tricot'); ?></option>
                                        </select>
                                    </div>

                                    <div class="filter-group">
                                        <label><?php esc_html_e('URL Source', 'tricot'); ?></label>
                                        <select id="tricot-links-filter-source-url">
                                            <option value=""><?php esc_html_e('All URLs', 'tricot'); ?></option>
                                            <!-- Les options seront remplies par JavaScript -->
                                        </select>
                                    </div>

                                    <div class="filter-actions">
                                        <button type="button" id="filter-links-clear" class="tricot-button text">
                                            <?php esc_html_e('Reset', 'tricot'); ?>
                                        </button>
                                        <button type="button" id="filter-links-submit" class="tricot-button primary"
                                                data-type="links">
                                            <?php esc_html_e('Apply', 'tricot'); ?>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="tricot-dropdown">
                                <button class="tricot-button dropdown-toggle" id="bulk-actions-button">
                                    <i class="material-icons">playlist_add_check</i> <?php esc_html_e('Actions', 'tricot'); ?>
                                </button>
                                <div class="dropdown-content">
                                    <a href="#" class="bulk-action" data-action="delete-hash" data-type="links">
                                        <i class="material-icons">delete</i> <?php esc_html_e('Delete', 'tricot'); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="tricot-loader tricot-links-loader" style="display: none;">
                    <div class="tricot-spinner"></div>
                    <p class="loading-text"><?php esc_html_e('Loading links...', 'tricot'); ?></p>
                </div>

                <div class=" main-card">
                    <div class="card-content">
                        <div class="tricot-table-container">
                            <table class="tricot-table">
                                <thead>
                                <tr>
                                    <th class="check-column">
                                        <label class="tricot-checkbox">
                                            <input type="checkbox" id="tricot-links-select-all">
                                            <span class="checkmark"></span>
                                        </label>
                                    </th>
                                    <th class="column-original" data-column="original">
                                        <div class="th-content">
                                            <?php esc_html_e('Original language', 'tricot'); ?>
                                        </div>
                                    </th>
                                    <?php foreach ($langues_actives as $active_lang => $langue) { ?>
                                        <th class="column-lang column-<?php echo esc_attr($active_lang) ?>"
                                            data-column="<?php echo esc_attr($active_lang) ?>">
                                            <div class="th-content">
                                                <?php echo esc_html(strtoupper($active_lang)); ?>
                                            </div>
                                        </th>
                                    <?php } ?>
                                    <th class="column-source-url sortable" data-column="postid">
                                        <div class="th-content">
                                            <?php esc_html_e('URL Source', 'tricot'); ?>
                                            <i class="material-icons sort-icon">unfold_more</i>
                                        </div>
                                    </th>
                                    <th class="column-date sortable" data-column="timestamp">
                                        <div class="th-content">
                                            <?php esc_html_e('Date', 'tricot'); ?>
                                            <i class="material-icons sort-icon">unfold_more</i>
                                        </div>
                                    </th>
                                    <th class="column-actions">
                                        <div class="th-content">
                                            <?php esc_html_e('Actions', 'tricot'); ?>
                                        </div>
                                    </th>
                                </tr>
                                </thead>
                                <tbody id="tricot-links-translations-list">
                                <tr>
                                    <td colspan="9" class="no-results">
                                        <div class="empty-state">
                                            <i class="material-icons">search</i>
                                            <p><?php esc_html_e('Loading links...', 'tricot'); ?></p>
                                        </div>
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="tricot-pagination-container">
                            <div class="items-count" id="tricot-links-count-display"></div>

                            <div class="items-per-page">
                                <label for="tricot-links-per-page"><?php esc_html_e('Lines per page:', 'tricot'); ?></label>
                                <select id="tricot-links-per-page" class="tricot-select" data-type="links">
                                    <option value="20">20</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                    <option value="500">500</option>
                                </select>
                            </div>

                            <div class="pagination-controls">
                                <div class="pagination" id="tricot-links-pagination"></div>
                            </div>
                        </div>

                        <!-- Template pour les lignes du tableau (utilisé par JavaScript) -->
                        <script type="text/template" id="tricot-links-row-template">
                            <tr data-id="{{hash}}">
                                <td class="check-column">
                                    <label class="tricot-checkbox">
                                        <input type="checkbox" class="tricot-select-item" value="{{hash}}">
                                        <span class="checkmark"></span>
                                    </label>
                                </td>
                                <td class="column-original">
                                    <div class="cell-content" id="original-link-{{hash}}">{{original}}</div>
                                </td>
                                <?php foreach ($langues_actives as $active_lang => $langue) { ?>

                                    <td class="column-lang column-<?php echo esc_attr($active_lang) ?>">
                                        <div class="action-actions">
                                            <input class="edit-control" type="hidden"
                                                   id="translated-link-{{hash}}-<?php echo esc_attr($active_lang) ?>"
                                                   value="{{<?php echo esc_attr($active_lang) ?>-translated}}">
                                            <button class="action-button open-modal-edit"
                                                    id="btn-link-{{hash}}-<?php echo esc_attr($active_lang) ?>"
                                                    data-hash="{{hash}}"
                                                    data-field="translated"
                                                    data-lang="<?php echo esc_attr($active_lang) ?>"
                                                    data-sourceid="{{sourceid}}"
                                                    data-type="links"
                                                    data-id="{{<?php echo esc_attr($active_lang) ?>-id}}"><i
                                                        class="material-icons"><?php echo "{{" . esc_attr($active_lang) . "-status-icon}}" ?></i>
                                            </button>
                                        </div>


                                    </td>
                                <?php } ?>

                                <td class="column-source-url">
                                    <div class="wrap-source-url">
                                        <a href="{{source_url}}" target="_blank" class="source-url {{url_class}}">
                                            <i class="material-icons">link</i>
                                            <span class="url-text">{{source_url_display}}</span>
                                        </a>
                                        {{locations_count}}
                                    </div>
                                </td>
                                <td class="column-date">
                                    <div class="date-cell">{{timestamp}}</div>
                                </td>
                                <td class="column-actions">
                                    <div class="action-buttons">
                                        <button type="button" class="action-button delete-link-translation"
                                                data-id="{{hash}}" data-type="links"
                                                title="<?php esc_html_e('Delete', 'tricot'); ?>">
                                            <i class="material-icons">delete</i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </script>

                        <!-- Template pour la pagination -->
                        <script type="text/template" id="tricot-links-pagination-template">
                            <button class="pagination-button first-page {{first_disabled}}" aria-label="Première page"
                                    data-type="links">
                                <i class="material-icons">first_page</i>
                            </button>
                            <button class="pagination-button prev-page {{prev_disabled}}" aria-label="Page précédente"
                                    data-type="links">
                                <i class="material-icons">chevron_left</i>
                            </button>
                            <div class="page-input">
                                <input class="current-page" id="current-page-selector" type="text"
                                       value="{{current_page}}"
                                       aria-label="Page courante" data-type="links">
                                <span class="page-separator">sur</span>
                                <span class="total-pages">{{total_pages}}</span>
                            </div>
                            <button class="pagination-button next-page {{next_disabled}}" aria-label="Page suivante"
                                    data-type="links">
                                <i class="material-icons">chevron_right</i>
                            </button>
                            <button class="pagination-button last-page {{last_disabled}}" aria-label="Dernière page"
                                    data-type="links">
                                <i class="material-icons">last_page</i>
                            </button>
                        </script>
                    </div>
                </div>

            </div>
            <!-- Template pour l'état vide -->
            <script type="text/template" id="tricot-links-empty-template">
                <tr>
                    <td colspan="9" class="no-results">
                        <div class="empty-state">
                            <i class="material-icons">search</i>
                            <p>{{message}}</p>
                        </div>
                    </td>
                </tr>
            </script>
        </div>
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


        <div id="tricot-translate-add-link-modal" class="tricot-modal">
            <div class="tricot-modal-content">
                <span class="tricot-modal-close"><img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/close.svg"
                                                      class="close"/>
                </span>
                <div class="tricot-modal-body">
                    <h3><?php esc_html_e('Link', 'tricot'); ?></h3>
                    <div class="editable-field">
                        <input type="text" class="edit-control">
                    </div>
                </div>
                <div class="tricot-modal-footer">
                    <button class="tricot-button text cancel-edit"><?php esc_html_e('Cancel', 'tricot'); ?></button>
                    <button class="tricot-button primary save-edit"><?php esc_html_e('Save', 'tricot'); ?></button>
                </div>
            </div>
        </div>
        <div id="tricot-translate-link-modal" class="tricot-modal">
            <div class="tricot-modal-content">
                <span class="tricot-modal-close"><img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/close.svg"
                                                      class="close"/>
                </span>
                <div class="tricot-modal-body">
                    <h3><?php esc_html_e('Translate', 'tricot'); ?></h3>
                    <div class="url_original" style="padding:10px 20px"></div>
                    <h3 class="lang" style="text-transform: uppercase"></h3>
                    <div class="editable-field">
                        <input type="text" class="edit-control">
                    </div>
                </div>
                <div class="tricot-modal-footer">
                    <button class="tricot-button text cancel-edit"><?php esc_html_e('Cancel', 'tricot'); ?></button>
                    <button class="tricot-button primary save-edit"><?php esc_html_e('Save', 'tricot'); ?></button>
                </div>
            </div>
        </div>
        
        
        <?php
    }
}
