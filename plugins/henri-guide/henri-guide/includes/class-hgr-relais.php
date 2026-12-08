<?php
/**
 * Relais de la boutique : tout ce que le visiteur voit d'Henri, servi par la
 * boutique (1.0.48).
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * LA BOUTIQUE SERT CE QU'ELLE AFFICHE (décision du client, 03/11/2026).
 *
 * Badge, pastilles, listes d'avis, carrousel, vitrine, photos et police :
 * avis.js v2 les demande à la boutique (route REST henri-guide/v1/relais),
 * et non plus à henri.guide. Le plugin va les chercher chez nous au premier
 * besoin, les garde, et les sert.
 *
 * RIEN DE LIVRÉ DANS LE PLUGIN. Aucun dessin dans le zip : le client fait
 * évoluer les dessins sur la plateforme, et toutes les boutiques suivent.
 *
 * COPIE GARDÉE, PAS DE CACHE QUI EXPIRE (décision du client). Une copie vaut
 * tant que ce qu'elle montre n'a pas changé : chacune garde l'empreinte de
 * contenu qu'elle avait au téléchargement — celle du produit (table des
 * notes) ou celle de la boutique (`contenus.boutique`). Rien n'est
 * retéléchargé parce qu'il a vieilli ; une photo ne l'est jamais. Le
 * contrôle de conformité du soir (HENRIGR_Affichage) corrige les empreintes.
 *
 * PAS UN RELAIS OUVERT. Liste fermée de demandes ; l'adresse appelée est
 * reconstruite à partir des seules valeurs validées, sur un hôte fixe, avec
 * le slug du plugin — jamais celui de la demande. Appels vers henri.guide
 * plafonnés par minute ; réponse vérifiée (200, type attendu, taille).
 * CAHIER_DES_CHARGES_WIDGETS_EN_CACHE.md, § 11.
 * ═══════════════════════════════════════════════════════════════════════════
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Relais
{
    /** Seul hôte appelé, en dur. */
    public const HOTE = 'https://henri.guide';

    /** Cache du navigateur : l'adresse porte `g`, qui change avec le contenu. */
    public const DUREE = 86400;

    /** Photos et police : elles ne changent jamais. */
    public const DUREE_LONGUE = 2592000;

    /** Propriétaire d'une copie qui ne change jamais (photo, police). */
    public const TOUJOURS = '*';

    /** Script v2 : son adresse porte sa version, il ne change jamais sous elle (1.0.50). */
    public const DUREE_SCRIPT = 31536000;

    /** Propriétaire d'une copie du script : valable tant que la version reste la même. */
    public const SCRIPT = 's';

    public const TAILLE_MAX = 4194304;
    public const TAILLE_MAX_PHOTO = 8388608;

    /** Appels vers henri.guide par minute et par boutique, au plus. */
    public const APPELS_MINUTE = 30;

    public const FICHIERS_MAX = 5000;
    public const DELAI = 5;

    /** Les 14 langues des widgets ; une autre est retirée de la demande. */
    public const LANGUES = ['fr', 'en', 'de', 'es', 'it', 'nl', 'pt', 'pl', 'sv', 'da', 'no', 'fi', 'ja', 'ko'];

    public const POLICES = ['RedHatText-VF.woff2'];

    public const TYPES_IMAGE = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'];

    public const RE_UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    public static function route()
    {
        // Route publique, à dessein : ce sont les navigateurs des visiteurs
        // qui la lisent, sans compte. Elle ne modifie rien et ne sert que la
        // liste fermée de servir() (badges, avis, photos, police),
        // téléchargée à l'hôte fixe de henri.guide ; toute autre demande
        // reçoit 400, sans appel.
        register_rest_route('henri-guide/v1', '/relais', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'repondre'],
            'permission_callback' => '__return_true',
        ]);
    }

    /** Adresse du relais, écrite dans la page ; vide hors HTTPS. */
    public static function url(): string
    {
        $url = function_exists('rest_url') ? (string) rest_url('henri-guide/v1/relais') : '';

        return 0 === strpos($url, 'https://') ? $url : '';
    }

    /**
     * Réponse brute, sans l'enveloppe JSON de l'API REST : une image doit
     * partir telle quelle.
     *
     * @param WP_REST_Request $requete
     */
    public static function repondre($requete)
    {
        try {
            [$code, $type, $corps, $duree] = self::servir((array) $requete->get_query_params());
        } catch (\Throwable $e) {
            [$code, $type, $corps, $duree] = [500, 'application/json', '{}', 0];
        }

        status_header($code);

        // Script v2 que le relais n'a pas pu fournir (1.0.50) : renvoi à son
        // adresse exacte chez henri.guide, composée par servir().
        if (302 === $code) {
            header('Location: '.$corps);
            header('Cache-Control: no-store');
            exit;
        }

        header('Content-Type: '.$type.(in_array($type, ['application/json', 'image/svg+xml', 'application/javascript', 'text/javascript'], true) ? '; charset=utf-8' : ''));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: '.(200 === $code && $duree > 0 ? 'public, max-age='.(int) $duree : 'no-store'));

        if ('image/svg+xml' === $type) {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:");
        }

        // Contenu servi tel quel, jamais du HTML : JSON, SVG (sous une
        // politique de sécurité qui interdit tout script), image, police ou
        // le script des widgets, chacun avec son type et nosniff. Il vient de
        // la liste fermée de servir() et de l'hôte fixe de henri.guide.
        echo $corps; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- corps binaire ou JSON, voir ci-dessus
        exit;
    }

    /**
     * @param array<string, mixed> $q
     *
     * @return array{0: int, 1: string, 2: string, 3: int} code HTTP, type, corps, durée de cache du navigateur
     */
    public static function servir(array $q): array
    {
        $slug = (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG);

        // Compte non visible, plus de 3 jours d'échecs, ou rien reçu encore :
        // rien à servir, comme les widgets.
        if ('' === $slug || [] === HENRIGR_Settings::design()) {
            return [404, 'application/json', '{}', 0];
        }

        $demande = self::demande($q, $slug);

        if (null === $demande) {
            return [400, 'application/json', '{}', 0];
        }

        if (isset($demande['local'])) {
            return [200, 'application/json', $demande['local'], self::DUREE];
        }

        $reponse = self::lire($demande);

        // Script v2 sans copie et téléchargement impossible : le navigateur
        // est renvoyé à son adresse exacte chez henri.guide (hôte fixe, version
        // contrôlée), plutôt que de rester sans widgets (1.0.50).
        if (self::SCRIPT === $demande['o'] && 200 !== $reponse[0]) {
            return [302, 'text/plain', self::HOTE.$demande['chemin'], 0];
        }

        return $reponse;
    }

    /**
     * La demande validée, ou null. LISTE FERMÉE : tout ce qui n'est pas prévu
     * ici est refusé.
     *
     * @param array<string, mixed> $q
     *
     * @return array<string, mixed>|null
     */
    public static function demande(array $q, string $slug): ?array
    {
        $p = static fn (string $cle): string => isset($q[$cle]) && is_string($q[$cle]) ? $q[$cle] : '';
        $s = rawurlencode($slug);

        switch ($p('r')) {
            case 'badge':
                $design = $p('design');
                $style = $p('style');

                // Un dessin OU un style, jamais les deux, jamais aucun.
                if (('' === $design) === ('' === $style)
                    || ('' !== $design && !preg_match('/^[a-z0-9-]{1,40}$/D', $design))
                    || ('' !== $style && !preg_match('/^[a-z]{1,12}$/D', $style))) {
                    return null;
                }

                $params = '' !== $design ? ['design' => $design] : ['style' => $style];
                $theme = $p('theme');

                if ('' !== $theme) {
                    if (!in_array($theme, ['clair', 'sombre'], true)) {
                        return null;
                    }

                    $params['theme'] = $theme;
                }

                $langue = strtolower($p('lang'));

                if (in_array($langue, self::LANGUES, true)) {
                    $params['lang'] = $langue;
                }

                $v = $p('v');

                if ('' !== $v) {
                    if (!preg_match('/^[0-9]{1,2}$/D', $v)) {
                        return null;
                    }

                    $params['v'] = $v;
                }

                return self::fiche('/badge/'.$s.'.svg?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986), ['image/svg+xml'], self::TAILLE_MAX, 'b');

            case 'avis':
                $produit = $p('produit');
                $page = self::entier($p('page'), 1, 50, 1);
                $par = self::entier($p('per_page'), 1, 50, 5);

                if (null === $page || null === $par || ('' !== $produit && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $produit))) {
                    return null;
                }

                $vide = (string) wp_json_encode(['reviews' => [], 'page' => $page, 'per_page' => $par, 'next' => null]);

                // Le nombre d'avis est connu : une page qui ne peut rien
                // contenir est répondue ici, sans appel. Le nombre de pages
                // à garder est ainsi borné par les vrais avis.
                if ('' !== $produit) {
                    $note = ctype_digit($produit) ? HENRIGR_Rated_Products::note((int) $produit) : null;
                    $connue = '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_READY, '0')
                        && '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_SHOWN, '0');

                    if (($connue && null === $note) || (null !== $note && $page > max(1, (int) ceil($note['count'] / $par)))) {
                        return ['local' => $vide];
                    }

                    $chemin = '/api/v1/public/products/'.$s.'/'.rawurlencode($produit).'/reviews';
                    $proprio = 'p:'.$produit;
                } else {
                    $score = HENRIGR_Settings::shop_score();
                    $nombre = isset($score['score']['count']) ? (int) $score['score']['count'] : 0;

                    if ($page > max(1, (int) ceil($nombre / $par))) {
                        return ['local' => $vide];
                    }

                    $chemin = '/api/v1/public/merchants/'.$s.'/reviews';
                    $proprio = 'b';
                }

                return self::fiche($chemin.'?page='.$page.'&per_page='.$par, ['application/json'], self::TAILLE_MAX, $proprio);

            case 'photos':
                $produit = $p('produit');
                $limite = self::entier($p('limite'), 1, 50, 12);

                if (null === $limite || ('' !== $produit && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $produit))) {
                    return null;
                }

                return self::fiche(
                    '/api/v1/public/merchants/'.$s.'/photos?limite='.$limite.('' !== $produit ? '&produit='.rawurlencode($produit) : ''),
                    ['application/json'],
                    self::TAILLE_MAX,
                    '' !== $produit ? 'p:'.$produit : 'b'
                );

            case 'photo':
                $id = $p('id');
                $t = $p('t');

                if (!preg_match(self::RE_UUID, $id) || !in_array($t, ['', 'thumb'], true)) {
                    return null;
                }

                return self::fiche('/photos/'.$id.('' !== $t ? '/thumb' : ''), self::TYPES_IMAGE, self::TAILLE_MAX_PHOTO, self::TOUJOURS, $id);


            case 'police':
                return in_array($p('f'), self::POLICES, true)
                    ? self::fiche('/fonts/'.$p('f'), ['font/woff2'], self::TAILLE_MAX, self::TOUJOURS)
                    : null;
        }

        return null;
    }

    /**
     * @param array<string> $types
     *
     * @return array<string, mixed>
     */
    private static function fiche(string $chemin, array $types, int $max, string $proprio, string $photo = ''): array
    {
        return ['chemin' => $chemin, 'types' => $types, 'max' => $max, 'o' => $proprio, 'i' => $photo];
    }

    /**
     * Empreinte de contenu actuelle d'un propriétaire ('b' la boutique,
     * 'p:<produit>', TOUJOURS) : une copie faite sous une autre empreinte est
     * périmée.
     */
    public static function empreinte_de(string $proprio): string
    {
        if (self::TOUJOURS === $proprio) {
            return self::TOUJOURS;
        }

        // Copie du script : valable pour sa version ; une version remplacée
        // est périmée et part au ménage du soir.
        if (self::SCRIPT === $proprio) {
            return HENRIGR_Settings::version_script();
        }

        if (0 === strpos($proprio, 'p:')) {
            $produit = substr($proprio, 2);

            return ctype_digit($produit) ? HENRIGR_Rated_Products::contenu((int) $produit) : '';
        }

        return (string) HENRIGR_Settings::get(HENRIGR_Settings::CONTENUS_BOUTIQUE, '');
    }

    /** Entier dans les bornes, défaut si absent, null si invalide. */
    private static function entier(string $v, int $min, int $max, int $defaut): ?int
    {
        if ('' === $v) {
            return $defaut;
        }

        if (!ctype_digit($v) || strlen($v) > 4 || (int) $v < $min || (int) $v > $max) {
            return null;
        }

        return (int) $v;
    }

    /**
     * La copie gardée si elle vaut encore, sinon le téléchargement ; à défaut,
     * l'ancienne copie, quel que soit son âge.
     *
     * @param array<string, mixed> $d
     *
     * @return array{0: int, 1: string, 2: string, 3: int}
     */
    private static function lire(array $d): array
    {
        $dossier = self::dossier(true);
        $navigateur = self::SCRIPT === $d['o'] ? self::DUREE_SCRIPT : (self::TOUJOURS === $d['o'] ? self::DUREE_LONGUE : self::DUREE);

        if ('' === $dossier) {
            return [503, 'application/json', '{}', 0];
        }

        $cle = sha1($d['chemin']);
        $fichier = $dossier.'/'.substr($cle, 0, 2).'/'.$cle;
        $empreinte = self::empreinte_de($d['o']);
        $copie = self::copie($fichier);

        if (null !== $copie && $copie[0]['c'] === $empreinte) {
            return [200, $copie[0]['t'], $copie[1], $navigateur];
        }

        if (!is_dir(dirname($fichier)) && !wp_mkdir_p(dirname($fichier))) {
            return [503, 'application/json', '{}', 0];
        }

        // Une seule demande télécharge une même ressource ; les autres
        // attendent puis lisent sa copie. Verrou nommé MySQL (1.0.51, au lieu
        // d'un fichier verrouillé), comme pour la file d'envoi : il tombe de
        // lui-même si le processus meurt.
        $verrou = self::verrouiller('henrigr_relais_'.substr($cle, 0, 20), self::DELAI);

        try {
            $copie = self::copie($fichier);

            if (null !== $copie && $copie[0]['c'] === $empreinte) {
                return [200, $copie[0]['t'], $copie[1], $navigateur];
            }

            $permis = self::quota($dossier);
            $obtenu = $permis ? self::telecharger($d) : null;

            if (null !== $obtenu && 'application/json' === $obtenu[0]) {
                $obtenu[1] = self::reecrire($obtenu[1]);

                if (null === $obtenu[1]) {
                    $obtenu = null;
                }
            }

            if (null === $obtenu) {
                // henri.guide injoignable ou plafond atteint : l'ancienne
                // copie plutôt que rien, gardée peu de temps par le
                // navigateur pour reprendre vite la bonne.
                return null !== $copie
                    ? [200, $copie[0]['t'], $copie[1], 300]
                    : [$permis ? 502 : 503, 'application/json', '{}', 0];
            }

            // 'l' : longueur du contenu. Une copie lue pendant qu'elle
            // s'écrit (ou tronquée) n'est jamais servie : voir copie().
            $meta = (string) wp_json_encode(['t' => $obtenu[0], 'c' => $empreinte, 'o' => $d['o'], 'i' => $d['i'], 'u' => $d['chemin'], 'h' => time(), 'l' => strlen($obtenu[1])]);
            $temporaire = $fichier.'.'.getmypid().'.tmp';
            $fs = self::fs();

            if (null === $fs || !$fs->put_contents($temporaire, $meta."\n".$obtenu[1], 0644) || !$fs->move($temporaire, $fichier, true)) {
                wp_delete_file($temporaire);
            }

            return [200, $obtenu[0], $obtenu[1], $navigateur];
        } finally {
            self::deverrouiller($verrou);
        }
    }

    /**
     * Fichiers écrits par l'API de WordPress (1.0.51, relecture wordpress.org).
     *
     * WP_Filesystem_Direct, et non WP_Filesystem() : la méthode FTP que ce
     * dernier peut choisir demande des identifiants, impossibles à saisir
     * depuis une page publique. Le dossier est dans uploads, où WordPress
     * écrit lui-même directement. Null si la classe est introuvable.
     *
     * @return WP_Filesystem_Direct|null
     */
    private static function fs()
    {
        static $fs = false;

        if (false === $fs) {
            if (!class_exists('WP_Filesystem_Direct') && is_file(ABSPATH.'wp-admin/includes/class-wp-filesystem-direct.php')) {
                require_once ABSPATH.'wp-admin/includes/class-wp-filesystem-base.php';
                require_once ABSPATH.'wp-admin/includes/class-wp-filesystem-direct.php';
            }

            // 1.0.53 : aucune constante FS_CHMOD_* à définir. WP_Filesystem_Direct
            // ne les lit que pour un chmod sans droits donnés ; put_contents()
            // reçoit toujours 0644, et le repli de move() (copy() sans droits)
            // ne fait pas de chmod. Les dossiers sont créés par wp_mkdir_p().
            $fs = class_exists('WP_Filesystem_Direct') ? new WP_Filesystem_Direct(null) : null;
        }

        return $fs;
    }

    /**
     * Verrou nommé MySQL, attendu au plus $secondes ; '' s'il n'a pas été
     * obtenu (on continue sans : au pire, deux téléchargements).
     */
    private static function verrouiller(string $nom, int $secondes): string
    {
        global $wpdb;

        $nom = substr($nom.'|'.$wpdb->prefix, 0, 64);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- verrou nommé, rien à mettre en cache
        return 1 === (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $nom, $secondes)) ? $nom : '';
    }

    private static function deverrouiller(string $nom): void
    {
        global $wpdb;

        if ('' !== $nom) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- verrou nommé, rien à mettre en cache
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $nom));
        }
    }

    /** @return array{0: array<string, mixed>, 1: string}|null */
    private static function copie(string $fichier): ?array
    {
        $brut = is_file($fichier) ? file_get_contents($fichier) : false;

        if (false === $brut || false === ($fin = strpos($brut, "\n"))) {
            return null;
        }

        $meta = json_decode(substr($brut, 0, $fin), true);
        $corps = (string) substr($brut, $fin + 1);

        // Longueur notée à l'écriture (1.0.51) : une copie incomplète est
        // tenue pour absente. Les copies d'avant n'ont pas de longueur.
        return is_array($meta) && isset($meta['t'], $meta['c'], $meta['o']) && is_string($meta['t']) && is_string($meta['c']) && is_string($meta['o'])
            && (!isset($meta['l']) || (int) $meta['l'] === strlen($corps))
            ? [$meta, $corps]
            : null;
    }

    /**
     * Compte les appels vers henri.guide de la minute ; faux au-delà du
     * plafond. Compteur dans une option (1.0.51, au lieu d'un fichier),
     * protégé par un verrou nommé.
     */
    private static function quota(string $dossier): bool
    {
        $verrou = self::verrouiller('henrigr_relais_quota', 2);

        if ('' === $verrou) {
            return false;
        }

        try {
            $minute = (int) floor(time() / 60);
            $etat = explode(' ', (string) get_option(HENRIGR_Settings::RELAIS_QUOTA, ''));
            $n = isset($etat[1]) && (int) $etat[0] === $minute ? (int) $etat[1] : 0;

            if ($n >= self::APPELS_MINUTE) {
                return false;
            }

            update_option(HENRIGR_Settings::RELAIS_QUOTA, $minute.' '.($n + 1), false);

            return true;
        } finally {
            self::deverrouiller($verrou);
        }
    }

    /**
     * Téléchargement chez henri.guide, par l'API HTTP de WordPress : 200
     * seulement, type attendu, taille plafonnée, aucune redirection, HTTPS
     * et certificat vérifié.
     *
     * @param array<string, mixed> $d
     *
     * @return array{0: string, 1: string}|null type, corps
     */
    private static function telecharger(array $d): ?array
    {
        if (!function_exists('wp_remote_get')) {
            return null;
        }

        $max = (int) $d['max'];
        $reponse = wp_remote_get(self::HOTE.$d['chemin'], [
            'timeout' => self::DELAI,
            'redirection' => 0,
            'sslverify' => true,
            'reject_unsafe_urls' => true,
            // Un octet de plus que le plafond : une réponse coupée là est
            // trop grosse, et refusée.
            'limit_response_size' => $max + 1,
            'user-agent' => 'HenriGuideReview-WooCommerce/'.HENRIGR_VERSION.' relais (PHP '.PHP_VERSION.')',
        ]);

        if (is_wp_error($reponse)) {
            return null;
        }

        $statut = (int) wp_remote_retrieve_response_code($reponse);
        $type = strtolower(trim(explode(';', (string) wp_remote_retrieve_header($reponse, 'content-type'))[0]));
        $corps = (string) wp_remote_retrieve_body($reponse);

        if (200 !== $statut || '' === $corps || strlen($corps) > $max || !in_array($type, $d['types'], true)) {
            return null;
        }

        return [$type, $corps];
    }

    /**
     * Les adresses de photos d'une réponse JSON pointent vers le relais ;
     * `next` (adresse henri.guide) est retiré.
     */
    public static function reecrire(string $json): ?string
    {
        $donnees = json_decode($json, true);

        if (!is_array($donnees)) {
            return null;
        }

        unset($donnees['next']);
        $relais = self::url();

        $photo = static function ($ph) use ($relais) {
            if (!is_array($ph)) {
                return $ph;
            }

            foreach (['url' => '', 'thumbnail_url' => 'thumb'] as $champ => $t) {
                if ('' !== $relais && isset($ph['id'], $ph[$champ]) && is_string($ph['id']) && preg_match(self::RE_UUID, $ph['id'])) {
                    $ph[$champ] = $relais.(false === strpos($relais, '?') ? '?' : '&').'r=photo&id='.$ph['id'].('' !== $t ? '&t='.$t : '');
                }
            }

            return $ph;
        };

        if (isset($donnees['photos']) && is_array($donnees['photos'])) {
            $donnees['photos'] = array_map($photo, $donnees['photos']);
        }

        if (isset($donnees['reviews']) && is_array($donnees['reviews'])) {
            foreach ($donnees['reviews'] as $i => $avis) {
                if (is_array($avis) && isset($avis['photos']) && is_array($avis['photos'])) {
                    $donnees['reviews'][$i]['photos'] = array_map($photo, $avis['photos']);
                }
            }
        }

        $sortie = wp_json_encode($donnees, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return false === $sortie ? null : $sortie;
    }

    /** Dossier du relais, dans uploads, accès direct interdit. '' si indisponible. */
    public static function dossier(bool $creer = false): string
    {
        $base = function_exists('wp_upload_dir') ? (wp_upload_dir(null, false)['basedir'] ?? '') : '';

        if ('' === $base) {
            return '';
        }

        $dossier = rtrim($base, '/').'/henri-guide-relais';

        if ($creer && !is_dir($dossier)) {
            if (!wp_mkdir_p($dossier)) {
                return '';
            }

            $fs = self::fs();

            if (null !== $fs) {
                $fs->put_contents($dossier.'/.htaccess', "Require all denied\nDeny from all\n", 0644);
                $fs->put_contents($dossier.'/index.php', "<?php\n// Silence.\n", 0644);
            }
        }

        return is_dir($dossier) && wp_is_writable($dossier) ? $dossier : '';
    }

    /**
     * PRÉCHARGEMENT (décision du client, 03/11/2026) : juste après un signal
     * suivi d'un appel réussi, les copies que la boutique avait déjà et qui
     * viennent de changer (badge dans chaque langue affichée, listes de la
     * boutique, listes des produits concernés) sont retéléchargées
     * aussitôt. Ce qui n'a jamais été affiché attend sa première vue ; les
     * photos restent à la demande. Borné par le temps et par le plafond
     * d'appels : le reste se fait à la vue suivante.
     *
     * @return int copies retéléchargées
     */
    public static function rafraichir(float $budget = 4.0): int
    {
        $dossier = self::dossier();

        if ('' === $dossier || [] === HENRIGR_Settings::design()) {
            return 0;
        }

        $fin = microtime(true) + $budget;
        $faites = 0;
        $empreintes = [];

        foreach ((array) glob($dossier.'/*/*') as $f) {
            if (microtime(true) > $fin) {
                break;
            }

            if (!is_string($f) || '.lock' === substr($f, -5) || '.tmp' === substr($f, -4) || !is_file($f)) {
                continue;
            }

            $copie = self::copie($f);
            $meta = null !== $copie ? $copie[0] : null;

            // Seulement une copie écrite par lire(), pour une adresse que
            // demande() sait produire.
            if (null === $meta || self::TOUJOURS === $meta['o'] || !isset($meta['u']) || !is_string($meta['u'])
                || sha1($meta['u']) !== basename($f)
                || 1 !== preg_match('#^/(badge/|api/v1/public/(products|merchants)/)#', $meta['u'])) {
                continue;
            }

            $empreintes[$meta['o']] ??= self::empreinte_de($meta['o']);

            if ($meta['c'] === $empreintes[$meta['o']]) {
                continue;
            }

            $reponse = self::lire(self::fiche($meta['u'], [$meta['t']], self::TAILLE_MAX, $meta['o']));

            // Plafond atteint ou henri.guide injoignable (ancienne copie
            // servie, gardée 5 min) : le reste attendra la vue suivante.
            if (200 !== $reponse[0] || 300 === $reponse[3]) {
                break;
            }

            ++$faites;
        }

        return $faites;
    }

    /**
     * Ménage quotidien : copies périmées (empreinte changée), verrous
     * abandonnés, photos que plus aucune liste gardée n'affiche, puis les
     * plus anciennes au-delà de FICHIERS_MAX. Rien n'est supprimé pour son
     * âge seul.
     */
    public static function purger(): void
    {
        $dossier = self::dossier();

        if ('' === $dossier) {
            return;
        }

        $gardees = [];
        $photos = [];
        $affichees = [];
        $empreintes = [];

        foreach ((array) glob($dossier.'/*/*') as $f) {
            if (!is_string($f) || !is_file($f)) {
                continue;
            }

            if ('.lock' === substr($f, -5) || '.tmp' === substr($f, -4)) {
                if (time() - (int) filemtime($f) > 3600) {
                    wp_delete_file($f);
                }

                continue;
            }

            $copie = self::copie($f);

            if (null === $copie) {
                wp_delete_file($f);
                continue;
            }

            $meta = $copie[0];

            if (self::TOUJOURS === $meta['o']) {
                if (isset($meta['i']) && is_string($meta['i']) && '' !== $meta['i']) {
                    $photos[$f] = $meta['i'];
                }

                $gardees[$f] = (int) filemtime($f);
                continue;
            }

            // Photos affichées : relevées AVANT de retirer une liste périmée.
            // Retéléchargée, elle les montrera encore ; une photo n'est
            // supprimée qu'une fois absente de toutes les listes gardées.
            if ('application/json' === $meta['t'] && preg_match_all('/r=photo&id=([0-9a-f-]{36})/', $copie[1], $m)) {
                foreach ($m[1] as $id) {
                    $affichees[$id] = true;
                }
            }

            $empreintes[$meta['o']] ??= self::empreinte_de($meta['o']);

            if ($meta['c'] !== $empreintes[$meta['o']]) {
                wp_delete_file($f);
                continue;
            }

            $gardees[$f] = (int) filemtime($f);
        }

        foreach ($photos as $f => $id) {
            if (!isset($affichees[$id])) {
                wp_delete_file($f);
                unset($gardees[$f]);
            }
        }

        if (count($gardees) > self::FICHIERS_MAX) {
            asort($gardees);

            foreach (array_slice(array_keys($gardees), 0, count($gardees) - self::FICHIERS_MAX) as $f) {
                wp_delete_file($f);
            }
        }
    }

    /** Déraccordement : tout est supprimé. */
    public static function vider(): void
    {
        $dossier = self::dossier();

        if ('' === $dossier) {
            return;
        }

        foreach ((array) glob($dossier.'/*/*') as $f) {
            if (is_string($f) && is_file($f)) {
                wp_delete_file($f);
            }
        }

        $fs = self::fs();

        foreach ((array) glob($dossier.'/*', GLOB_ONLYDIR) as $d) {
            if (is_string($d) && null !== $fs) {
                $fs->rmdir($d);
            }
        }

        // « quota » : fichier du compteur d'avant la 1.0.51.
        foreach (['quota', '.htaccess', 'index.php'] as $f) {
            wp_delete_file($dossier.'/'.$f);
        }

        if (null !== $fs) {
            $fs->rmdir($dossier);
        }

        delete_option(HENRIGR_Settings::RELAIS_QUOTA);
    }
}
