<?php
/**
 * Vaerdierne. Ét sted for hver.
 *
 * GRATIS-ARTEFAKTETS keys.php HAR NUL TOMME FELTER, OG DET ER EN KONSTRUKTION.
 *
 * PLAN.md §1.1: ORBITs tomme-noegle-vagt leder efter `shared/keys.js` og
 * forstaar kun JavaScript. Den kan ikke se den her fil, og DIN TUR-beskeden
 * vil sige "klar til indsendelse", ogsaa hvis alt stod tomt. Derfor er den her
 * fil bygget, saa den ikke KAN vaere ufuldstaendig: der er kun ikke-hemmelige
 * konstanter i den - versionsnummer, praefikser og cache-levetider.
 *
 * Der er ingen adresse til en tjeneste, ingen pris og ingen adresse til vores
 * eget site i katalog-artefaktet. PLAN.md §6 punkt 16.
 *
 * @package Belltime_Events_Calendar
 */

defined( 'ABSPATH' ) || exit;

/** Skal vaere identisk med `Version:` i hovedfilens header. */
define( 'BELLTIME_VERSION', '0.1.0' );

/** Indholdstypen. Max 20 tegn, praefikset som alt andet. */
define( 'BELLTIME_POST_TYPE', 'belltime_event' );

/** Status paa en undtagelsespost. Ikke offentlig - den er ikke en side. */
define( 'BELLTIME_EXCEPTION_STATUS', 'belltime_exc' );

/** Taksonomier. */
define( 'BELLTIME_TAX_CATEGORY', 'belltime_event_category' );
define( 'BELLTIME_TAX_TAG', 'belltime_event_tag' );

/*
 * PRAEFIKSET er `_belltime_` paa meta-noegler og `belltime_` paa options,
 * hooks, funktioner og klasser. Det staar som en KOMMENTAR og ikke som en
 * konstant, fordi ingen kode kan bruge det: meta-noeglerne er klassekonstanter
 * i `Belltime_Event` (saa en tastefejl er en fatal og ikke en tom vaerdi), og
 * `uninstall.php` koerer uden at indlaese den her fil. En konstant, ingen
 * laeser, ser ud som en sandhed, der haandhaeves. Det goer den ikke.
 */

/**
 * Cache-levetider i sekunder.
 *
 * BELLTIME_CACHE_MAX_TTL er LOFTET, ikke en anbefaling: PLAN.md mine 3.
 * `Belltime_Cache::set()` klipper alt ned til det, saa der per konstruktion
 * ikke findes en transient uden udloeb i produktet. En transient uden udloeb
 * lander i `wp_options` med `autoload = yes` og indlaeses paa hver eneste
 * sidevisning paa hele kundens site - ogsaa dem uden kalender.
 */
define( 'BELLTIME_CACHE_TTL', 900 );
define( 'BELLTIME_CACHE_MAX_TTL', 43200 );

/**
 * Jernloftet paa antal periodegennemloeb i udfolderen. PLAN.md §1 spaerre 3.
 *
 * En misdannet gentagelsesregel maa ikke kunne haenge en sidevisning. Naar
 * loftet rammes, SIGER vi det - i stedet for stiltiende at levere en for kort
 * liste.
 */
define( 'BELLTIME_EXPAND_LIMIT', 1000 );

/** Hvor mange begivenheds-POSTER én forespoergsel maa hente. */
define( 'BELLTIME_QUERY_LIMIT', 300 );

/**
 * Hvor mange FOREKOMSTER en visning eller et feed maa levere.
 *
 * D, poleringslisten: de to tal var ét tal, og det er en sammenblanding af to
 * vidt forskellige stoerrelser. 300 POSTER er rigeligt - det er 300 forskellige
 * begivenheder. 300 FOREKOMSTER er derimod lidt: et travlt studie med fire
 * hold om dagen fylder dem paa 75 dage, og saa blev baade maanedsvisningen og
 * ICS-feedet afkortet i stiltiende.
 *
 * Loftet er der stadig - en misdannet regel maa ikke kunne fylde en side - men
 * det er nu sat efter det, det faktisk begraenser. Rammes det, SIGES det:
 * `find()` melder `truncated`, visningen viser en linje til den, der kan rette
 * det, og feedet skriver `X-BELLTIME-TRUNCATED`.
 */
define( 'BELLTIME_OCCURRENCE_LIMIT', 2000 );

/** Standardhorisont i dage. Vinduet er ALTID relativt til `now` - mine 4. */
define( 'BELLTIME_HORIZON_DAYS', 365 );

/** Sentinel for en serie uden ende. Bruges som indeksvaerdi, aldrig vist. */
define( 'BELLTIME_FOREVER', '2099-12-31 00:00:00' );

/**
 * Produktets eget site. Den ENESTE adresse i gratis-artefaktet.
 *
 * C2, 01-09-2026: `Plugin URI` pegede cirkulaert paa wp.org-listen selv, saa
 * readme'ens "Details are on the plugin's home page, linked from this listing"
 * pegede paa sig selv. Og den ene afvislige linje, readme'en lover, havde ingen
 * adresse at pege paa, fordi der ikke fandtes én.
 *
 * PLAN.md §6 punkt 16 tillod netop DET link. Vaerdien er den, ejeren allerede
 * har truffet i `site/assets/keys.js` (`SITE_URL`) - den er ikke gaettet her.
 * Skifter den, skal `Plugin URI` i hovedfilen skifte med; de to er de eneste
 * steder, adressen staar.
 *
 * En TOM vaerdi er lovlig: saa lukker `Belltime_Admin::pro_doors_open()` alle
 * doere til Pro (ejerens beslutning 15-09-2026, PLAN.md §2.3), og artefaktet kan
 * stadig bygges og koeres uden en adresse.
 */
define( 'BELLTIME_HOME_URL', 'https://belltimecalendar.pages.dev/' );
