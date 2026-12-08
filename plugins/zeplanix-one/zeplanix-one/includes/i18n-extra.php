<?php
/**
 * Extra talen: Frans en Duits.
 * Elke taal is één tabel. Een nieuwe taal toevoegen = een nieuwe tabel in dezelfde vorm.
 * Ontbreekt een vertaling, dan valt de plugin terug op Engels en daarna Nederlands.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Vaste teksten (sleutels uit zeplanix_t). */
function zeplanix_t_extra( $lang ) {
	if ( 'es' === $lang ) {
		return zeplanix_es_t();
	}
	static $t = null;
	if ( null === $t ) {
		$t = array(
			'fr' => array(
				'home' => 'Accueil', 'aanbod' => 'Nos véhicules', 'te-koop' => 'À vendre', 'gereserveerd' => 'Réservé', 'verkocht' => 'Vendu',
				'op_aanvraag' => 'Prix sur demande', 'incl' => 'Garantie et facture de concessionnaire incluses', 'aftrekbaar' => 'TVA déductible', 'excl' => 'Hors TVA',
				'verkocht_sub' => 'Vous cherchez un véhicule similaire ? Nous vous aidons volontiers.', 'wa_cta' => 'Intéressé ? Contactez-nous sur WhatsApp', 'wa_zoek' => 'Trouver un véhicule similaire',
				'bellen' => 'Appeler', 'proefrit' => 'Demander un essai', 'garantie_def' => 'Garantie de 12 à 24 mois', 'factuur' => 'Facture officielle de concessionnaire',
				'carpass' => 'Car-Pass', 'carpass_zie' => 'voir le rapport', 'carpass_def' => 'Car-Pass pour chaque véhicule', 'specs' => 'Caractéristiques', 'opties' => 'Options et équipements',
				'n_opties' => '%d options', 'toon_alle' => 'Voir les %d options', 'toon_minder' => 'Voir moins', 'zoek_optie' => 'Rechercher une option…', 'highlights' => 'Points forts',
				'beschrijving' => 'Description', 'lees_meer' => 'Lire la suite', 'lees_minder' => 'Réduire', 'belofte' => 'Notre engagement', 'bekijk_ook' => 'Vous aimerez aussi', 'bekijk' => 'Voir',
				'fotos' => 'Toutes les photos', 'video' => 'Vidéo', 'delen' => 'Partager', 'gekopieerd' => 'Lien copié', 'sluiten' => 'Fermer', 'vorige' => 'Photo précédente', 'volgende' => 'Photo suivante',
				'zoom' => 'Double-cliquez pour zoomer', 'pk' => 'ch',
				'pr_titel' => 'Demander un essai', 'pr_sub' => 'Choisissez un jour et une heure. Nous confirmons votre rendez-vous au plus vite.', 'pr_naam' => 'Nom', 'pr_tel' => 'Téléphone', 'pr_mail' => 'E-mail',
				'pr_dag' => 'Jour', 'pr_uur' => 'Heure', 'pr_bericht' => 'Remarque (facultatif)', 'pr_inruil' => 'J\'ai un véhicule à reprendre', 'pr_verstuur' => 'Demander un rendez-vous', 'pr_of' => 'ou plutôt via WhatsApp',
				'pr_ok' => 'Merci ! Votre demande a bien été reçue. Nous confirmons votre rendez-vous au plus vite.', 'pr_fout' => 'Une erreur s\'est produite. Réessayez ou envoyez-nous un WhatsApp.', 'pr_kies' => 'Choisissez d\'abord un jour', 'pr_kies_uur' => 'Choisissez encore une heure', 'pr_afspraak' => 'Uniquement sur rendez-vous',
				'ons_aanbod' => 'Nos véhicules', 'aanbod_sub' => 'Des véhicules premium soigneusement sélectionnés, avec garantie, facture de concessionnaire et Car-Pass.', 'n_wagens' => '%d véhicules',
				'zoeken' => 'Rechercher par marque, modèle ou option', 'alle_merken' => 'Toutes les marques', 'brandstof_all' => 'Tous les carburants', 'trans_all' => 'Toutes les transmissions', 'carr_all' => 'Toutes les carrosseries',
				'max_prijs' => 'Prix max.', 'min_jaar' => 'À partir de l\'année', 'max_km' => 'Km max.', 'sorteer' => 'Trier', 's_nieuw' => 'Les plus récents', 's_prijs_l' => 'Prix croissant', 's_prijs_h' => 'Prix décroissant',
				's_km' => 'Kilométrage le plus bas', 's_jaar' => 'Année la plus récente', 'wissen' => 'Effacer les filtres', 'filters' => 'Filtres', 'toon' => 'Voir %d véhicules', 'nieuw_binnen' => 'Nouvel arrivage',
				'geen' => 'Aucun véhicule ne correspond à ces filtres.', 'geen_sub' => 'Dites-nous ce que vous cherchez, nous cherchons dans notre réseau.', 'zoekopdracht' => 'Envoyer votre recherche',
				'verkochte' => 'Vendus récemment', 'volledig' => 'Voir tous nos véhicules',
			),
			'de' => array(
				'home' => 'Startseite', 'aanbod' => 'Fahrzeuge', 'te-koop' => 'Zu verkaufen', 'gereserveerd' => 'Reserviert', 'verkocht' => 'Verkauft',
				'op_aanvraag' => 'Preis auf Anfrage', 'incl' => 'Inkl. Garantie & Händlerrechnung', 'aftrekbaar' => 'MwSt. ausweisbar', 'excl' => 'Zzgl. MwSt.',
				'verkocht_sub' => 'Sie suchen ein ähnliches Fahrzeug? Wir helfen Ihnen gerne.', 'wa_cta' => 'Interesse? Schreiben Sie uns per WhatsApp', 'wa_zoek' => 'Ähnliches Fahrzeug finden',
				'bellen' => 'Anrufen', 'proefrit' => 'Probefahrt anfragen', 'garantie_def' => '12 bis 24 Monate Garantie', 'factuur' => 'Offizielle Händlerrechnung',
				'carpass' => 'Car-Pass', 'carpass_zie' => 'Bericht ansehen', 'carpass_def' => 'Car-Pass zu jedem Fahrzeug', 'specs' => 'Technische Daten', 'opties' => 'Ausstattung',
				'n_opties' => '%d Extras', 'toon_alle' => 'Alle %d Extras anzeigen', 'toon_minder' => 'Weniger anzeigen', 'zoek_optie' => 'Extra suchen…', 'highlights' => 'Highlights',
				'beschrijving' => 'Beschreibung', 'lees_meer' => 'Weiterlesen', 'lees_minder' => 'Weniger', 'belofte' => 'Unser Versprechen', 'bekijk_ook' => 'Das könnte Ihnen auch gefallen', 'bekijk' => 'Ansehen',
				'fotos' => 'Alle Fotos', 'video' => 'Video', 'delen' => 'Teilen', 'gekopieerd' => 'Link kopiert', 'sluiten' => 'Schließen', 'vorige' => 'Vorheriges Foto', 'volgende' => 'Nächstes Foto',
				'zoom' => 'Doppelklicken zum Zoomen', 'pk' => 'PS',
				'pr_titel' => 'Probefahrt anfragen', 'pr_sub' => 'Wählen Sie einen Tag und eine Uhrzeit. Wir bestätigen Ihren Termin so schnell wie möglich.', 'pr_naam' => 'Name', 'pr_tel' => 'Telefon', 'pr_mail' => 'E-Mail',
				'pr_dag' => 'Tag', 'pr_uur' => 'Uhrzeit', 'pr_bericht' => 'Bemerkung (optional)', 'pr_inruil' => 'Ich habe ein Fahrzeug zur Inzahlungnahme', 'pr_verstuur' => 'Termin anfragen', 'pr_of' => 'oder lieber per WhatsApp',
				'pr_ok' => 'Vielen Dank! Ihre Anfrage ist eingegangen. Wir bestätigen Ihren Termin so schnell wie möglich.', 'pr_fout' => 'Etwas ist schiefgelaufen. Bitte erneut versuchen oder per WhatsApp schreiben.', 'pr_kies' => 'Bitte zuerst einen Tag wählen', 'pr_kies_uur' => 'Bitte noch eine Uhrzeit wählen', 'pr_afspraak' => 'Nur nach Terminvereinbarung',
				'ons_aanbod' => 'Unsere Fahrzeuge', 'aanbod_sub' => 'Sorgfältig ausgewählte Premium-Fahrzeuge mit Garantie, Händlerrechnung und Car-Pass.', 'n_wagens' => '%d Fahrzeuge',
				'zoeken' => 'Nach Marke, Modell oder Extra suchen', 'alle_merken' => 'Alle Marken', 'brandstof_all' => 'Alle Kraftstoffe', 'trans_all' => 'Alle Getriebe', 'carr_all' => 'Alle Karosserieformen',
				'max_prijs' => 'Max. Preis', 'min_jaar' => 'Ab Baujahr', 'max_km' => 'Max. km', 'sorteer' => 'Sortieren', 's_nieuw' => 'Neueste zuerst', 's_prijs_l' => 'Preis aufsteigend', 's_prijs_h' => 'Preis absteigend',
				's_km' => 'Niedrigster Kilometerstand', 's_jaar' => 'Neuestes Baujahr', 'wissen' => 'Filter zurücksetzen', 'filters' => 'Filter', 'toon' => '%d Fahrzeuge anzeigen', 'nieuw_binnen' => 'Neu eingetroffen',
				'geen' => 'Keine Fahrzeuge für diese Filter gefunden.', 'geen_sub' => 'Sagen Sie uns, was Sie suchen – wir suchen in unserem Netzwerk.', 'zoekopdracht' => 'Suchauftrag senden',
				'verkochte' => 'Kürzlich verkauft', 'volledig' => 'Alle Fahrzeuge ansehen',
			),
		);
	}
	return isset( $t[ $lang ] ) ? $t[ $lang ] : array();
}

/** Labels van de velden. */
function zeplanix_label_extra( $lang, $key ) {
	if ( 'es' === $lang ) {
		$es = zeplanix_es_labels();
		return isset( $es[ $key ] ) ? $es[ $key ] : '';
	}
	static $l = array(
		'fr' => array(
			'status' => 'Statut', 'prijs' => 'Prix', 'oude_prijs' => 'Ancien prix', 'btw' => 'TVA', 'garantie' => 'Garantie', 'uitgelicht' => 'En vedette', 'stock' => 'N° de stock',
			'merk' => 'Marque', 'model' => 'Modèle', 'uitvoering' => 'Version', 'bouwjaar' => 'Année', 'inschrijving' => 'Première immatriculation', 'km' => 'Kilométrage',
			'brandstof' => 'Carburant', 'transmissie' => 'Transmission', 'carrosserie' => 'Carrosserie', 'aandrijving' => 'Traction', 'conditie' => 'État',
			'vermogen' => 'Puissance (kW)', 'motorinhoud' => 'Cylindrée (cc)', 'batterij' => 'Batterie (kWh)', 'bereik' => 'Autonomie (km)', 'co2' => 'CO2 (g/km)', 'euronorm' => 'Norme Euro',
			'kleur' => 'Couleur', 'interieur' => 'Intérieur', 'deuren' => 'Portes', 'zitplaatsen' => 'Places', 'eigenaars' => 'Propriétaires précédents', 'carpass' => 'Car-Pass', 'video' => 'Vidéo',
			'soort' => 'Type de véhicule', 'lengte' => 'Longueur (m)', 'breedte_m' => 'Largeur (m)', 'uren' => 'Heures moteur', 'motoren' => 'Moteurs', 'gasten' => 'Invités', 'hutten' => 'Cabines', 'ligplaats' => 'Port d\'attache', 'slaapplaatsen' => 'Couchages', 'laadvolume' => 'Volume de chargement (m³)', 'laadvermogen' => 'Charge utile (kg)',
		),
		'de' => array(
			'status' => 'Status', 'prijs' => 'Preis', 'oude_prijs' => 'Alter Preis', 'btw' => 'MwSt.', 'garantie' => 'Garantie', 'uitgelicht' => 'Empfohlen', 'stock' => 'Bestandsnr.',
			'merk' => 'Marke', 'model' => 'Modell', 'uitvoering' => 'Ausführung', 'bouwjaar' => 'Baujahr', 'inschrijving' => 'Erstzulassung', 'km' => 'Kilometerstand',
			'brandstof' => 'Kraftstoff', 'transmissie' => 'Getriebe', 'carrosserie' => 'Karosserie', 'aandrijving' => 'Antrieb', 'conditie' => 'Zustand',
			'vermogen' => 'Leistung (kW)', 'motorinhoud' => 'Hubraum (cm³)', 'batterij' => 'Batterie (kWh)', 'bereik' => 'Reichweite (km)', 'co2' => 'CO2 (g/km)', 'euronorm' => 'Schadstoffklasse',
			'kleur' => 'Farbe', 'interieur' => 'Innenausstattung', 'deuren' => 'Türen', 'zitplaatsen' => 'Sitzplätze', 'eigenaars' => 'Vorbesitzer', 'carpass' => 'Car-Pass', 'video' => 'Video',
			'soort' => 'Fahrzeugtyp', 'lengte' => 'Länge (m)', 'breedte_m' => 'Breite (m)', 'uren' => 'Betriebsstunden', 'motoren' => 'Motoren', 'gasten' => 'Gäste', 'hutten' => 'Kabinen', 'ligplaats' => 'Liegeplatz', 'slaapplaatsen' => 'Schlafplätze', 'laadvolume' => 'Ladevolumen (m³)', 'laadvermogen' => 'Nutzlast (kg)',
		),
	);
	return isset( $l[ $lang ][ $key ] ) ? $l[ $lang ][ $key ] : '';
}

/** Waarden en opties (kleine letters NL => vertaling). */
function zeplanix_tr_extra( $lang ) {
	$t = function_exists( 'zeplanix_soort_termen_lang' ) && in_array( $lang, array( 'fr', 'de', 'es' ), true ) ? zeplanix_soort_termen_lang( $lang, true ) : array(); // 2.0.1
	if ( 'es' === $lang ) {
		return zeplanix_es_tr() + $t;
	}
	static $m = array(
		'fr' => array(
			'benzine' => 'Essence', 'diesel' => 'Diesel', 'elektrisch' => 'Électrique', 'hybride' => 'Hybride', 'plug-in hybride' => 'Hybride rechargeable', 'plug-in' => 'Rechargeable', 'mild hybride' => 'Hybride léger',
			'hybride (benzine/elektrisch)' => 'Hybride (essence/électrique)', 'hybride (diesel/elektrisch)' => 'Hybride (diesel/électrique)',
			'automaat' => 'Automatique', 'handgeschakeld' => 'Manuelle', 'gebruikt' => 'Occasion', 'nieuw' => 'Neuf', 'demo' => 'Démonstration',
			'vierwielaandrijving' => 'Quatre roues motrices', 'achterwielaandrijving' => 'Propulsion', 'voorwielaandrijving' => 'Traction avant', '4x4' => '4x4',
			'break' => 'Break', 'cabrio' => 'Cabriolet', 'coupé' => 'Coupé', 'sportwagen' => 'Sportive', 'bestelwagen' => 'Utilitaire', 'sport sedan' => 'Berline sportive',
			'zwart' => 'Noir', 'wit' => 'Blanc', 'grijs' => 'Gris', 'zilver' => 'Argent', 'blauw' => 'Bleu', 'rood' => 'Rouge', 'groen' => 'Vert', 'bruin' => 'Brun', 'beige' => 'Beige', 'geel' => 'Jaune', 'oranje' => 'Orange',
			'360° camera' => 'Caméra 360°', 'achteruitrijcamera' => 'Caméra de recul', 'adaptieve lichten' => 'Phares adaptatifs', 'airconditioning' => 'Climatisation', 'alarm' => 'Alarme',
			'centrale vergrendeling' => 'Verrouillage central', 'climate control' => 'Climatisation automatique', 'dodehoekdetectie' => 'Détection d\'angle mort', 'elektrische buitenspiegels' => 'Rétroviseurs électriques',
			'elektrische koffer' => 'Hayon électrique', 'elektrische ramen' => 'Vitres électriques', 'elektrische stoelverstelling' => 'Sièges électriques', 'lane departure warning' => 'Alerte de franchissement de ligne',
			'lederen bekleding' => 'Sellerie cuir', 'lichtmetalen velgen' => 'Jantes en alliage', 'lichtsensor' => 'Capteur de luminosité', 'metaalkleur' => 'Peinture métallisée', 'navigatiesysteem' => 'Navigation',
			'open dak' => 'Toit ouvrant', 'panoramadak' => 'Toit panoramique', 'parkeerassistent' => 'Aide au stationnement', 'parkeersensoren' => 'Capteurs de stationnement', 'sportpakket' => 'Pack sport', 'sportstoelen' => 'Sièges sport',
			'spraakbediening' => 'Commande vocale', 'start-stop-systeem' => 'Start-stop', 'startonderbreker' => 'Antidémarrage', 'stoelmassage' => 'Sièges massants', 'stoelventilatie' => 'Sièges ventilés',
			'stuurwielverwarming' => 'Volant chauffant', 'stoelverwarming' => 'Sièges chauffants', 'trekhaak' => 'Crochet d\'attelage', 'verkeersbordherkenning' => 'Reconnaissance des panneaux',
			'vermoeidheidsdetectie' => 'Détecteur de fatigue', 'verwarmde buitenspiegels' => 'Rétroviseurs chauffants', 'regensensor' => 'Capteur de pluie', 'boordcomputer' => 'Ordinateur de bord',
			'luchtvering' => 'Suspension pneumatique', 'sfeerverlichting' => 'Éclairage d\'ambiance', 'draadloos laden' => 'Recharge sans fil', 'getinte ramen' => 'Vitres teintées', 'head-up display' => 'Affichage tête haute',
			'led verlichting' => 'Phares LED', 'keyless entry' => 'Accès sans clé',
		),
		'de' => array(
			'benzine' => 'Benzin', 'diesel' => 'Diesel', 'elektrisch' => 'Elektro', 'hybride' => 'Hybrid', 'plug-in hybride' => 'Plug-in-Hybrid', 'plug-in' => 'Plug-in', 'mild hybride' => 'Mild-Hybrid',
			'hybride (benzine/elektrisch)' => 'Hybrid (Benzin/Elektro)', 'hybride (diesel/elektrisch)' => 'Hybrid (Diesel/Elektro)',
			'automaat' => 'Automatik', 'handgeschakeld' => 'Schaltgetriebe', 'gebruikt' => 'Gebraucht', 'nieuw' => 'Neu', 'demo' => 'Vorführwagen',
			'vierwielaandrijving' => 'Allradantrieb', 'achterwielaandrijving' => 'Hinterradantrieb', 'voorwielaandrijving' => 'Frontantrieb', '4x4' => 'Allrad',
			'break' => 'Kombi', 'cabrio' => 'Cabrio', 'coupé' => 'Coupé', 'sportwagen' => 'Sportwagen', 'bestelwagen' => 'Transporter', 'sport sedan' => 'Sportlimousine',
			'zwart' => 'Schwarz', 'wit' => 'Weiß', 'grijs' => 'Grau', 'zilver' => 'Silber', 'blauw' => 'Blau', 'rood' => 'Rot', 'groen' => 'Grün', 'bruin' => 'Braun', 'beige' => 'Beige', 'geel' => 'Gelb', 'oranje' => 'Orange',
			'360° camera' => '360°-Kamera', 'achteruitrijcamera' => 'Rückfahrkamera', 'adaptieve lichten' => 'Adaptives Licht', 'airconditioning' => 'Klimaanlage', 'alarm' => 'Alarmanlage',
			'centrale vergrendeling' => 'Zentralverriegelung', 'climate control' => 'Klimaautomatik', 'dodehoekdetectie' => 'Totwinkel-Assistent', 'elektrische buitenspiegels' => 'Elektrische Außenspiegel',
			'elektrische koffer' => 'Elektrische Heckklappe', 'elektrische ramen' => 'Elektrische Fensterheber', 'elektrische stoelverstelling' => 'Elektrische Sitze', 'lane departure warning' => 'Spurhalteassistent',
			'lederen bekleding' => 'Lederausstattung', 'lichtmetalen velgen' => 'Leichtmetallfelgen', 'lichtsensor' => 'Lichtsensor', 'metaalkleur' => 'Metallic-Lackierung', 'navigatiesysteem' => 'Navigationssystem',
			'open dak' => 'Schiebedach', 'panoramadak' => 'Panoramadach', 'parkeerassistent' => 'Parkassistent', 'parkeersensoren' => 'Parksensoren', 'sportpakket' => 'Sportpaket', 'sportstoelen' => 'Sportsitze',
			'spraakbediening' => 'Sprachsteuerung', 'start-stop-systeem' => 'Start-Stopp-System', 'startonderbreker' => 'Wegfahrsperre', 'stoelmassage' => 'Massagesitze', 'stoelventilatie' => 'Sitzbelüftung',
			'stuurwielverwarming' => 'Lenkradheizung', 'stoelverwarming' => 'Sitzheizung', 'trekhaak' => 'Anhängerkupplung', 'verkeersbordherkenning' => 'Verkehrszeichenerkennung',
			'vermoeidheidsdetectie' => 'Müdigkeitswarner', 'verwarmde buitenspiegels' => 'Beheizbare Außenspiegel', 'regensensor' => 'Regensensor', 'boordcomputer' => 'Bordcomputer',
			'luchtvering' => 'Luftfederung', 'sfeerverlichting' => 'Ambientebeleuchtung', 'draadloos laden' => 'Kabelloses Laden', 'getinte ramen' => 'Getönte Scheiben', 'head-up display' => 'Head-up-Display',
			'led verlichting' => 'LED-Scheinwerfer', 'keyless entry' => 'Keyless Entry',
		),
	);
	return ( isset( $m[ $lang ] ) ? $m[ $lang ] : array() ) + $t;
}

/** Losse zinnen in 5 talen: zeplanix_l( NL, EN, FR, DE, ES ). */
function zeplanix_l( $nl, $en = '', $fr = '', $de = '', $es = '' ) {
	$v = function_exists( 'zeplanix_vnoun' ) ? 'zeplanix_vnoun' : 'strval'; // 2.2.20: "motor" i.p.v. "wagen" bij een motorzaak
	switch ( zeplanix_lang() ) {
		case 'en':
			return $v( '' !== $en ? $en : $nl );
		case 'fr':
			return $v( '' !== $fr ? $fr : ( '' !== $en ? $en : $nl ) );
		case 'de':
			return $v( '' !== $de ? $de : ( '' !== $en ? $en : $nl ) );
		case 'es':
			return $v( '' !== $es ? $es : ( '' !== $en ? $en : $nl ) );
		case 'nl':
			return function_exists( 'zeplanix_nl_nl' ) ? zeplanix_nl_nl( $v( $nl ) ) : $v( $nl );
	}
	return zeplanix_is_xlang() ? zeplanix_xl( '' !== $en ? $en : $nl ) : $nl;
}
