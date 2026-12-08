<?php
/**
 * Article Generator Page - Matching React App UI
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap powarticle-generator">
    
    <!-- Step 1: Initial Form -->
    <div class="powarticle-step" id="step-1" style="display:block;">
        <div class="generator-header">
            <h1 class="main-title">
                <span class="title-dark"><?php esc_html_e( 'Découvrez vos', 'powarticle' ); ?></span><br>
                <span class="title-orange"><?php esc_html_e( 'meilleures opportunités', 'powarticle' ); ?></span>
            </h1>
            <p class="subtitle">
                <?php
                echo wp_kses(
                    __( 'Décrivez votre activité et obtenez 10 idées d\'articles<br>stratégiques, prêtes à publier.', 'powarticle' ),
                    array( 'br' => array() )
                );
                ?>
            </p>
        </div>
        
        <div class="generator-form">
            <div class="form-row">
                <div class="form-group">
                    <label for="activity-sector"><?php esc_html_e( 'ACTIVITÉ / SECTEUR *', 'powarticle' ); ?></label>
                    <input type="text" 
                           id="activity-sector" 
                           class="form-input" 
                           placeholder="<?php esc_attr_e( 'Ex : agence web, e-commerce, cabinet RH...', 'powarticle' ); ?>"
                           value="">
                </div>
                
                <div class="form-group">
                    <label for="keywords"><?php esc_html_e( 'MOTS-CLÉS DE DÉPART', 'powarticle' ); ?></label>
                    <input type="text" 
                           id="keywords" 
                           class="form-input" 
                           placeholder="<?php esc_attr_e( 'SEO, référencement...', 'powarticle' ); ?>"
                           value="">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="website"><?php esc_html_e( 'SITE WEB', 'powarticle' ); ?></label>
                    <input type="url" 
                           id="website" 
                           class="form-input" 
                           placeholder="<?php esc_attr_e( 'https://votre-site.com', 'powarticle' ); ?>"
                           value="<?php echo esc_attr(get_site_url()); ?>">
                </div>
                
                <div class="form-group">
                    <label for="target-country"><?php esc_html_e( 'PAYS CIBLE', 'powarticle' ); ?></label>
                    <select id="target-country" class="form-select">
                        <option value="France"><?php esc_html_e( 'France', 'powarticle' ); ?></option>
                        <option value="Canada"><?php esc_html_e( 'Canada', 'powarticle' ); ?></option>
                        <option value="Belgium"><?php esc_html_e( 'Belgium', 'powarticle' ); ?></option>
                        <option value="Switzerland"><?php esc_html_e( 'Switzerland', 'powarticle' ); ?></option>
                        <option value="Morocco"><?php esc_html_e( 'Morocco', 'powarticle' ); ?></option>
                        <option value="Algeria"><?php esc_html_e( 'Algeria', 'powarticle' ); ?></option>
                        <option value="Tunisia"><?php esc_html_e( 'Tunisia', 'powarticle' ); ?></option>
                    </select>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="language"><?php esc_html_e( 'LANGUE DE RÉDACTION', 'powarticle' ); ?></label>
                    <select id="language" class="form-select">
                        <option value="Français">Français</option>
                        <option value="English">English</option>
                        <option value="Español">Español</option>
                        <option value="Deutsch">Deutsch</option>
                        <option value="Italiano">Italiano</option>
                    </select>
                </div>
                <div class="form-group">
                    <!-- Empty space for layout balance -->
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" 
                        id="generate-ideas-btn" 
                        class="btn-primary btn-large"
                        disabled>
                    <?php esc_html_e( 'Générer les Idées', 'powarticle' ); ?>
                </button>
            </div>
        </div>
    </div>
    
    <!-- Step 2: Loading Animation -->
    <div class="powarticle-step" id="step-2" style="display:none;">
        <div class="loading-container">
            <div class="loading-lines">
                <div class="line line-1"></div>
                <div class="line line-2"></div>
                <div class="line line-3"></div>
                <div class="line line-4"></div>
            </div>
            <h2 class="loading-title"><?php esc_html_e( 'Analyse de votre secteur...', 'powarticle' ); ?></h2>
            <div class="loading-dots">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </div>
    
    <!-- Step 3: Article Ideas Selection -->
    <div class="powarticle-step" id="step-3" style="display:none;">
        <div class="ideas-header">
            <button class="back-button" onclick="goToStep(1)">
                <span class="back-icon">←</span>
                <span><?php esc_html_e( 'Modifier la recherche', 'powarticle' ); ?></span>
            </button>
            
            <div class="step-indicator">
                <span class="step-label"><?php esc_html_e( 'ÉTAPE 01', 'powarticle' ); ?></span>
                <span class="step-separator">—</span>
                <span class="step-title"><?php esc_html_e( 'RÉSULTATS', 'powarticle' ); ?></span>
            </div>
            
            <div class="search-actions">
                <button type="button" class="btn-secondary new-search-btn"><?php esc_html_e( 'Nouvelle recherche', 'powarticle' ); ?></button>
            </div>
        </div>
        
        <div class="ideas-title">
            <h1>
                <span class="title-dark"><?php esc_html_e( 'Vos opportunités', 'powarticle' ); ?></span><br>
                <span class="title-orange"><?php esc_html_e( 'éditoriales', 'powarticle' ); ?></span>
            </h1>
        </div>
        
        <div class="filter-tags">
            <span class="filter-country"><?php esc_html_e( 'France', 'powarticle' ); ?></span>
            <span class="filter-language">Français</span>
        </div>
        
        <div id="ideas-container" class="ideas-grid">
            <!-- Ideas will be populated here -->
        </div>
    </div>
    
    <!-- Step 4: Article Configuration -->
    <div class="powarticle-step" id="step-4" style="display:none;">
        <button type="button" class="back-button" onclick="goToStep(3)">
            <span class="back-icon">←</span>
            <span><?php esc_html_e( 'Retour aux idées', 'powarticle' ); ?></span>
        </button>
        <div class="config-header">
            <h1>
                <span class="title-dark"><?php esc_html_e( 'Configurez', 'powarticle' ); ?></span><br>
                <span class="title-orange"><?php esc_html_e( 'votre article', 'powarticle' ); ?></span>
            </h1>
        </div>
        
        <div class="config-form">
            <div class="config-main">
                <div class="form-group full-width">
                    <label for="main-keyword"><?php esc_html_e( 'MOT-CLÉ PRINCIPAL *', 'powarticle' ); ?></label>
                    <input type="text" 
                           id="main-keyword" 
                           class="form-input" 
                           placeholder="<?php esc_attr_e( 'IA générative 2026 guide complet', 'powarticle' ); ?>"
                           value="">
                    <div class="keyword-suggestion">
                        <span class="suggestion-icon">★</span>
                        <span class="suggestion-text"><?php esc_html_e( 'Titre : Guide complet de l\'IA générative en 2026 : applications et outils', 'powarticle' ); ?></span>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="niche"><?php esc_html_e( 'NICHE / SECTEUR', 'powarticle' ); ?></label>
                        <input type="text" 
                               id="niche" 
                               class="form-input" 
                               placeholder="<?php esc_attr_e( 'web', 'powarticle' ); ?>"
                               value="">
                    </div>
                    
                    <div class="form-group">
                        <label for="target-audience"><?php esc_html_e( 'PUBLIC CIBLE', 'powarticle' ); ?></label>
                        <input type="text" 
                               id="target-audience" 
                               class="form-input" 
                               placeholder="<?php esc_attr_e( 'PME, débutants, directeurs...', 'powarticle' ); ?>"
                               value="">
                    </div>
                </div>
                
                <div class="tone-selector">
                    <label><?php esc_html_e( 'TON ÉDITORIAL', 'powarticle' ); ?></label>
                    <div class="tone-buttons">
                        <button type="button" class="tone-btn active" data-tone="expert"><?php esc_html_e( 'Expert', 'powarticle' ); ?></button>
                        <button type="button" class="tone-btn" data-tone="marketing"><?php esc_html_e( 'Marketing', 'powarticle' ); ?></button>
                        <button type="button" class="tone-btn" data-tone="pedagogique"><?php esc_html_e( 'Pédagogique', 'powarticle' ); ?></button>
                        <button type="button" class="tone-btn" data-tone="storytelling"><?php esc_html_e( 'Storytelling', 'powarticle' ); ?></button>
                        <button type="button" class="tone-btn" data-tone="inspirant"><?php esc_html_e( 'Inspirant', 'powarticle' ); ?></button>
                    </div>
                </div>
                
                <div class="length-selector">
                    <label><?php esc_html_e( 'LONGUEUR', 'powarticle' ); ?></label>
                    <div class="length-buttons">
                        <button type="button" class="length-btn" data-length="800">
                            <span class="length-label"><?php esc_html_e( 'Court', 'powarticle' ); ?></span>
                            <span class="length-value"><?php /* translators: %s: approximate number of words */ echo esc_html( sprintf( __( '~%s mots', 'powarticle' ), '800' ) ); ?></span>
                        </button>
                        <button type="button" class="length-btn active" data-length="1500">
                            <span class="length-label"><?php esc_html_e( 'Moyen', 'powarticle' ); ?></span>
                            <span class="length-value"><?php /* translators: %s: approximate number of words */ echo esc_html( sprintf( __( '~%s mots', 'powarticle' ), '1500' ) ); ?></span>
                        </button>
                        <button type="button" class="length-btn" data-length="2500">
                            <span class="length-label"><?php esc_html_e( 'Long', 'powarticle' ); ?></span>
                            <span class="length-value"><?php /* translators: %s: approximate number of words */ echo esc_html( sprintf( __( '~%s mots', 'powarticle' ), '2500' ) ); ?></span>
                        </button>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="country"><?php esc_html_e( 'PAYS CIBLE', 'powarticle' ); ?></label>
                        <select id="country" class="form-select">
                            <option value="France"><?php esc_html_e( 'France', 'powarticle' ); ?></option>
                            <option value="Canada"><?php esc_html_e( 'Canada', 'powarticle' ); ?></option>
                            <option value="Belgium"><?php esc_html_e( 'Belgium', 'powarticle' ); ?></option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="article-language"><?php esc_html_e( 'LANGUE', 'powarticle' ); ?></label>
                        <select id="article-language" class="form-select">
                            <option value="Français">Français</option>
                            <option value="English">English</option>
                        </select>
                    </div>
                </div>
                
                <div class="links-section" id="links-section">
                    <label><?php esc_html_e( 'LIENS INTERNES', 'powarticle' ); ?></label>
                    <div class="links-input">
                        <input type="url" 
                               class="form-input internal-link" 
                               placeholder="<?php esc_attr_e( 'https://...', 'powarticle' ); ?>"
                               value="">
                        <button type="button" class="add-link-btn" aria-label="<?php esc_attr_e( 'Ajouter un lien', 'powarticle' ); ?>">+</button>
                    </div>
                    <div class="links-note"><?php esc_html_e( 'Aucun lien', 'powarticle' ); ?></div>
                </div>
            </div>
            
            <div class="config-sidebar">
                <div class="url-generator">
                    <label><?php esc_html_e( 'SLUG URL', 'powarticle' ); ?></label>
                    <div class="url-preview">
                        <span id="slug-preview"><?php esc_html_e( 'généré automatiquement', 'powarticle' ); ?></span>
                        <button type="button" id="generate-url-btn" class="generate-url-btn"><?php esc_html_e( 'Générer', 'powarticle' ); ?></button>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="form-actions">
            <button type="button" 
                    id="generate-article-btn" 
                    class="btn-primary btn-large">
                <span><?php esc_html_e( 'Générer l\'article', 'powarticle' ); ?></span>
                <span class="btn-icon">→</span>
            </button>
        </div>
    </div>
    
    <!-- Step 5: Generation Loading States -->
    <div class="powarticle-step" id="step-5a" style="display:none;">
        <div class="loading-container">
            <div class="loading-lines">
                <div class="line line-1"></div>
                <div class="line line-2"></div>
                <div class="line line-3"></div>
            </div>
            <h2 class="loading-title"><?php esc_html_e( 'Génération des métadonnées SEO...', 'powarticle' ); ?></h2>
            <div class="loading-dots">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </div>
    
    <div class="powarticle-step" id="step-5b" style="display:none;">
        <div class="loading-container">
            <div class="loading-lines">
                <div class="line line-1"></div>
                <div class="line line-2"></div>
                <div class="line line-3"></div>
                <div class="line line-4"></div>
            </div>
            <h2 class="loading-title"><?php esc_html_e( 'Rédaction de l\'article...', 'powarticle' ); ?></h2>
            <div class="loading-dots">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </div>
    
    <!-- Step 6: Final Article Result -->
    <div class="powarticle-step" id="step-6" style="display:none;">
        <div class="result-header">
            <button class="back-button" onclick="goToStep(4)">
                <span class="back-icon">←</span>
                <span><?php esc_html_e( 'Modifier les paramètres', 'powarticle' ); ?></span>
            </button>
            
            <div class="step-indicator">
                <span class="step-label"><?php esc_html_e( 'ARTICLE GÉNÉRÉ', 'powarticle' ); ?></span>
            </div>
            
            <div class="result-actions">
                <div class="platform-toggle">
                    <button class="platform-btn active">WordPress</button>
                </div>
                <button type="button" id="new-article-btn" class="btn-header-secondary"><?php esc_html_e( '+ Nouvel article', 'powarticle' ); ?></button>
            </div>
        </div>
        
        <div class="result-title">
            <h1 id="generated-title"><?php esc_html_e( 'IA générative', 'powarticle' ); ?></h1>
        </div>
        
        <div class="google-preview">
            <div class="preview-label"><?php esc_html_e( 'APERÇU GOOGLE', 'powarticle' ); ?></div>
            <div class="preview-content">
                <div class="preview-url" id="preview-url">https://votre-site.com/ia-generative-creation-contenu-web/</div>
                <div class="preview-title" id="preview-title"><?php esc_html_e( 'L\'IA générative révolutionne la création de contenu web', 'powarticle' ); ?></div>
                <div class="preview-description" id="preview-description"><?php esc_html_e( 'Découvrez comment l\'IA générative transforme la création de contenu web. Guide complet sur les outils, techniques et applications pour développeurs.', 'powarticle' ); ?></div>
            </div>
        </div>
        
        <div class="article-stats">
            <div class="stats-main">
                <div class="stat-item seo-score">
                    <div class="stat-circle good">
                        <span id="seo-score-value">–</span>
                    </div>
                    <div class="stat-label"><?php esc_html_e( 'Score SEO', 'powarticle' ); ?></div>
                </div>
                
                <div class="stat-item readability">
                    <div class="stat-circle good">
                        <span id="word-count-value">–</span>
                    </div>
                    <div class="stat-label"><?php esc_html_e( 'Mots', 'powarticle' ); ?></div>
                </div>
                
                <div class="stat-item density">
                    <div class="stat-value orange" id="density-value">–</div>
                    <div class="stat-label"><?php esc_html_e( 'Densité', 'powarticle' ); ?></div>
                </div>
                
                <div class="stat-item analysis">
                    <div class="stat-badge good" id="analysis-badge">–</div>
                    <div class="stat-details" id="analysis-details"></div>
                    <div class="stat-date" id="analysis-date"></div>
                </div>
            </div>
            
            <div class="stats-tags">
                <span class="filter-country"><?php esc_html_e( 'France', 'powarticle' ); ?></span>
                <span class="filter-language">Français</span>
            </div>
        </div>
        
        <div class="article-settings">
            <div class="settings-row">
                <div class="setting-group">
                    <label><?php esc_html_e( 'Paramètres :', 'powarticle' ); ?></label>
                    <span class="setting-tag expert"><?php esc_html_e( 'Ton : Expert', 'powarticle' ); ?></span>
                    <span class="setting-tag"><?php /* translators: %s: approximate number of words */ echo esc_html( sprintf( __( '~%s mots', 'powarticle' ), '500' ) ); ?></span>
                </div>
            </div>
        </div>
        
        <div class="alternative-titles">
            <h3><?php esc_html_e( 'TITRES ALTERNATIFS', 'powarticle' ); ?></h3>
            <div class="title-options">
                <div class="title-option recommended">
                    <span class="title-star">★</span>
                    <span class="title-text"><?php esc_html_e( 'L\'IA générative révolutionne la création de contenu web', 'powarticle' ); ?></span>
                    <span class="title-score"><?php esc_html_e( '95 car. ✓ Optimal', 'powarticle' ); ?></span>
                    <button class="copy-btn"><?php esc_html_e( 'Copier', 'powarticle' ); ?></button>
                </div>
                
                <div class="title-option">
                    <span class="title-text"><?php esc_html_e( 'Comment l\'intelligence artificielle générative transforme le web', 'powarticle' ); ?></span>
                    <span class="title-score warning"><?php esc_html_e( '64 car. ↓ trop long', 'powarticle' ); ?></span>
                    <button class="copy-btn"><?php esc_html_e( 'Copier', 'powarticle' ); ?></button>
                </div>
            </div>
        </div>
        
        <div class="article-content">
            <div class="content-editor">
                <!-- WordPress Editor will be inserted here -->
                <?php
                wp_editor('', 'article-content-editor', array(
                    'media_buttons' => false,
                    'textarea_rows' => 18,
                    'quicktags'     => true,
                    'tinymce'       => array(
                        'height'   => 420,
                        'toolbar1' => 'formatselect,bold,italic,bullist,numlist,link,unlink,undo,redo',
                    ),
                ));
                ?>
            </div>
        </div>
        
        <div class="form-actions final-actions">
            <button type="button" id="save-draft-btn" class="btn-secondary btn-large">
                <?php esc_html_e( 'Sauvegarder brouillon', 'powarticle' ); ?>
            </button>
            <button type="button" id="publish-article-btn" class="btn-primary btn-large">
                <?php esc_html_e( 'Publier l\'article', 'powarticle' ); ?>
            </button>
            <div id="publish-status" class="publish-status" role="status"></div>
        </div>
    </div>
    
</div>
