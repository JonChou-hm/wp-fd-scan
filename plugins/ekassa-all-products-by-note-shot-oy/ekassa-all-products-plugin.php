<?php
//sleep(30);	//Timeout testi.
/**
 * The main plugin file for Ekassa all products.
 * @package   Ekassa_all_products
 * @author    ekassa <info@ekassa.fi>
 * @license   GPL-3.0
 * @link      https://e-kassa.fi/woocommerce-webshop-pos
 * @copyright e-kassa.fi
 *
 * @wordpress-plugin
 * Plugin Name: Ekassa all products by Note Shot Oy
 * Plugin URI: https://e-kassa.fi/woocommerce-webshop-pos
 * Description: e-kassa.fi is perhaps the world's easiest and fastest POS system and it can be connected to WooCommerce. This plugin speeds up the transfer of product data and enables the use of decimals in quantities.
 * Author:  e-kassa.fi
 * Author URI: https://e-kassa.fi/woocommerce-webshop-pos
 * Text Domain: ekassa-all-products
 * Version: 2.6.3
 *
 * WC requires at least: 9.1
 * WC tested up to: 11.3
 *
 * Copyright:         e-kassa.fi
 * License:           GNU General Public License v3.0
 * License URI:       http://www.gnu.org/licenses/gpl-3.0.html
 */
 
 /*
 Kehitys: trunk ja /public_html/mt/wp-content/plugins/ekassa-all-products-by-note-shot-oy/
 
 2.02 Lisätty tuki desimaaleille. Lisää myös uudelleen ohjauksen rest_api_init ja ohjaa /product/ pyynnöt lisäosalle
 2.04 Lisätty versiotiedot ja version hallinta
 2.05 Versionhallinnan testi
 2.4.1 versio Wordpressiin
 2.4.2 korjattu WP vaatimuksien mukaan
 2.4.3 korjattu Osasto/Tuoteryhmä näkymään
 2.4.4 korjattu date_created ja date_modified
 2.4.5 uusi metodi ekassa_set_skuStock
 2.4.6 optimization
 2.4.7 HPOS compatible. Tested WP 6.6.1 and WooCommerce 9.1.4.
 2.4.8 Poistettu turha logitus.
 2.4.9 Lisätään global_unique_id. WooCommerce minimi versio 9.1, aikaisemmin 4. tested up to 9.7.
 2.5.0 Lisätään kustannushinta/ostohinta cogs_value, cost_of_goods_sold (COGS). Tested up to 10.3. Optimoitu metadata.
 2.5.1 Optimointi: Product save tilalle wc_update_product_stock( $product_id, $cur_stock_quantity ). Koska vain varasto tarvitsee päivittää.
 2.5.1 Optimointi: uudelleenohjataan E-kassan tuotelistan kaikkien tuotteiden kysely ja yksittäisen tuotteen kysely tälle lisäosalle.
 2.5.1 Ohjaa myös v3 /wc/v3/products -> allProducts
 2.5.1 Parannettu ja optimoitu viivakoodi/EAN koodi siirto. Toimii sekä global_unique_id että _wpm_gtin_code
 2.5.1 Optimoitu: tuoteryhmän haku, haetaan vain kun haetaan tuotetiedot, eikä haeta joka variaatiolle/muunnelmalle.
 2.5.1 Korjattu: jos Muunnelmatuotteen päätuote muuttuu, tuodaan kaikki alituotteet/variaatiot uudestaan. Tuotteen muokkauspäivä otetaan päätuotteelta.
 2.5.1 pw_get_items hakee kaikki PW Gift card lahjakortit.
 2.5.2 palautetaan kuvat.
 2.5.3 Varasto päivittyy myös välimuistien kanssa.
 2.5.5 Korjataan nollasaldo palautumaan oikein.
 2.5.6 PW Ilmainen ja Pro versio toimimaan.
 2.5.7 Korjattu: joidenkin välimuistien kanssa vielä ongelmaa.
 2.5.8 Optimointi ja korjattu turha varoitus logissa.
 2.5.9 Lisätään palautumaan tuotteen "on_sale". Lisätty tuki vanhoille WP:lle joissa ei ole get_global_unique_id(). Korjattu: Roskakorissa olevat tuotteet ohitetaan kun haetaan SKU. WP testattu 6.9.4. WC testattu 10.7.0.
 2.6.0 Uusi asetus "Tuotteiden haun uudelleenohjaus": Ohjataan myös Normaali/hidas haku tälle lisäosalle ja sivutus
 2.6.1 WP tested 7.1.0. WC tested 11.0.1.
 2.6.2 Lisätieto1-kenttä. Jos asetus käytössä, näkyy Tuote-sivulla Varasto-välilehdellä.
 
 Optimointi Polylang palauttaa vain suomekielisen fi. (tämä ei tullut vielä)
 
 HOX! Virhelogit CP:llä /error_logs/
 
 MUISTA LOGI POIS KÄYTÖSTÄ!
 */

	error_reporting( E_ERROR );
	//Use only when debugging
	//error_reporting( E_ALL );
	//error_reporting( E_DEPRECATED );
	ini_set('display_errors', 0);
	//ini_set('log_errors', 0);
	// Kun WP_DEBUG on päällä, logit menee wp-content/debug.log
	//ekassa_info_log( 'Current PHP version: ' . phpversion() );

	//Use only when debugging
    function ekassa_info_log( $log_msg ) {
		return;	//Logi pois käytöstä
		
        $log_filename = "info_log";

        $logTime = new DateTime('now', new DateTimeZone('Europe/Helsinki'));
        
        $log_msg = $logTime->format('H:i:s') . ' ' . $log_msg;

        if( !file_exists( $log_filename ) ) {
            // create directory/folder uploads.
            mkdir($log_filename, 0777, true);
        }
        $log_file_data = $log_filename.'/log_' . date('d-M-Y') . '.log';
        file_put_contents($log_file_data, $log_msg . "\n", FILE_APPEND);
    }

	
	//päivittää yhden tuotteen varaston ja palauttaa tuotteen perustiedot
    function ekassa_set_custom( $data ) {

		global $wp;
		
		$alkuaika = microtime(true);
	
		ekassa_info_log('setcustom2');
		//ekassa_info_log("DATA " . print_r($data,true));
		
		//id on tuotteen id
		$id = $data->get_param('id');
		//$id = 10415; //10415 = testimuunnelma_m
		
		//vid on variation id. id:nä käytetään variaation id:tä jos kyseessä oli variaatio
		//ekassa_info_log("hae vid");
		$vid = $data->get_param('vid');
		//ekassa_info_log("vid ($vid)");
		
		//Jos vid on annettu, käytä sitä id:nä
		if( $vid != '' ) $id = $vid;
		
		$stock_quantity = $data->get_param('stock_quantity');		
		
		//toimii tuote ja variaatio
		$product = wc_get_product( $id );
		
		//ekassa_info_log("haettu");
		//ekassa_info_log("nyk title " . $product->get_title() );
		
		$sku = $product->get_sku();
		//ekassa_info_log("sku $sku");

		$manage_stock = $product->get_manage_stock();
		//ekassa_info_log("manage_stock $manage_stock");
		
		// Get product stock quantity and stock status
		//$cur_stock_quantity = $product->get_stock_quantity();
		//ekassa_info_log("nyk saldo $cur_stock_quantity");
		//$stock_status   = $product->get_stock_status();

		// Set product stock quantity (zero) and stock status (out of stock)
		//ekassa_info_log("asetetaan saldo $stock_quantity");
		//$product->set_stock_quantity( $stock_quantity );
		//$product->set_stock_status('outofstock');
		//ekassa_info_log("saldo asetettu, tallennetaan");
		// Save the data and refresh caches
		//$product->save();
		
		//2.5.7 kaikki välimuistit ei osaa päivittyä tällä
		//$uusi_saldo = wc_update_product_stock( $id, $stock_quantity, 'set', true );
		$uusi_saldo = wc_update_product_stock( $id, $stock_quantity, 'set', false );
		ekassa_info_log("UUSI SALDO: $uusi_saldo");
		
		ekassa_info_log('tallennettu aika ' . (microtime(true) - $alkuaika) );
		
		//palautetaan tulos esim.
		/*(
			[id] => 21440
			[sku] => q10
			[stock_quantity] => 26
			[manage_stock] => 1
		)*/
		
		$add_product = [
			'id' => $id,
			'sku' => $sku,
			'stock_quantity' => $stock_quantity,
			'manage_stock' => $manage_stock
		];
		
		//ekassa_info_log('PALUU DATA ' . print_r($add_product,true) );
		ekassa_info_log("VALMIS aika " . (microtime(true) - $alkuaika) );
        
        return new WP_REST_Response( $add_product, 200 );
	}


	//päivittää useamman tuotteen varaston ja palauttaa arrayna perustiedot
    function ekassa_set_skuStock( $data ) {
		
		$alkuaika = microtime(true);
		
		ekassa_info_log('ekassa_set_skuStock ' /*. print_r($data,true)*/ );
		
		//tulokset kerätään tähän
		$array_add_product = array();
		
		$skuStock = $data->get_param('skuStock');
		
		//TÄHÄN VALIDOINTI!
		if( !is_array( $skuStock ) ) {
			ekassa_info_log("skuStock ei ole array");
			return new WP_REST_Response($array_add_product, 500);
		}
		
		//ekassa_info_log("ekassa_set_skuStock " . print_r($skuStock,true) );
		
		/* esimerkki request $data
		[skuStock] => Array
			(
				[0] => Array
					(
						[sku] => q1
						[stock_quantity] => 1.10
					)

				...
			)
		*/
		
		// Loopataan tuotteet
		foreach ( $skuStock as $item ) {
			
			ekassa_info_log('item ' . print_r($item,true) );
			
			//TÄHÄN VALIDOINTI!
			if( !is_array( $item ) ) {
				ekassa_info_log('item ei ole array');
				return new WP_REST_Response( array('err' => 'ITEM_FORMAT'), 500 );
			}
			if( !is_string( $item['sku'] ) ){
				ekassa_info_log("sku $item[sku] ei ole string");
				return new WP_REST_Response( array('err' => 'SKU_FORMAT'), 500 );
			}
			if( !is_numeric($item['stock_quantity']) ) {
				ekassa_info_log("stock_quantity [$item[stock_quantity]] ei ole numero");
				//continue;
				return new WP_REST_Response( array('err' => 'STOCK_QUANTITY_FORMAT'), 500 );
			}
			
			//id on tuotteen id
			$id = wc_get_product_id_by_sku( $item['sku'] );
			if( $id == null ) {
				ekassa_info_log("sku $item[sku] ei löytynyt");
				//lisätään virhe tulokseen
				$array_add_product[] =  [ 'sku' => $item['sku'], 'err' => 'NOT_FOUND' ];
				continue;
			}
			ekassa_info_log("id $id");
			//$id = 10415; //10415 = testimuunnelma_m
			
			
			$stock_quantity = $item['stock_quantity'];
			ekassa_info_log("stock_quantity $stock_quantity");
			
			if( ! $stock_quantity ) {
				ekassa_info_log('stock_quantity oli nolla, ohita');
				//lisätään virhe tulokseen
				$array_add_product[] =  [ 'sku' => $item['sku'], 'err' => 'NOT_FOUND' ];
				continue;
			}
			
			//toimii tuote ja variaatio
			$product = wc_get_product( $id );
			
			//ekassa_info_log("haettu");
			//ekassa_info_log("nyk title " . $product->get_title() );
			
			$sku = $item['sku'];
			//ekassa_info_log("sku $sku");

			$manage_stock = $product->get_manage_stock();
			ekassa_info_log("manage_stock $manage_stock");
			
			// Get product stock quantity and stock status
			//$cur_stock_quantity = $product->get_stock_quantity();
			//ekassa_info_log("nyk saldo $cur_stock_quantity vähennä $stock_quantity");
			
			//2.5.1 alku
			ekassa_info_log("2.5.1: e-kassasta myyty $stock_quantity");

			// $stock_quantity = e-kassasta varaston vähennys, jos suurempi kuin nolla lisätään varastoon eli hyvitys, jos pienempi kuin nolla, vähennetään varastosta
			if( $stock_quantity !== 0 && $manage_stock ) {

				if( $stock_quantity > 0 ) {
					//$uusi_saldo = wc_update_product_stock( $id, abs( $stock_quantity ), 'decrease', true );
					//2.5.3 Jos välimuisti on käytössä tuote pitää päivittää
					$uusi_saldo = wc_update_product_stock( $id, abs( $stock_quantity ), 'decrease', false );
				} else {
					//$uusi_saldo = wc_update_product_stock( $id, abs( $stock_quantity ), 'increase', true );
					//2.5.3 Jos välimuisti on käytössä tuote pitää päivittää
					$uusi_saldo = wc_update_product_stock( $id, abs( $stock_quantity ), 'increase', false );
				}
				
				if( $uusi_saldo === false || $uusi_saldo === null ) {
					// Tapahtui virhe (tuotetta ei löytynyt)
					ekassa_info_log("VIRHE: sku $item[sku] varaston päivitys epäonnistui");
					//lisätään virhe. palautetaan ei löydy virhe koska e-kassa ei tue muuta
					$array_add_product[] =  [ 'sku' => $item['sku'], 'err' => 'NOT_FOUND' ];
					continue;
				}
				else {
					// Onnistui – $new_stock on uusi saldo
					$cur_stock_quantity = $uusi_saldo;
					ekassa_info_log("INFO: uusisaldo on $cur_stock_quantity");
				}
				
				//ekassa_info_log("2.5.1: uusi saldo: $uusi_saldo");
			}
			elseif( $stock_quantity !== 0 && !$manage_stock ) {
				ekassa_info_log('VARASTO EI KÄYTÖSSÄ');
			}
			//$cur_stock_quantity = $product->get_stock_quantity();
			ekassa_info_log("2.5.1: tuotteen saldo: $cur_stock_quantity");
			// 2.5.1 loppu
			
			
			/*
			$cur_stock_quantity -= $stock_quantity;
			ekassa_info_log("uusi saldo $cur_stock_quantity");
			//$stock_status = $product->get_stock_status();

			// Set product stock quantity (zero) and stock status (out of stock)
			//ekassa_info_log("asetetaan saldo $stock_quantity");
			
			//TÄMÄ ASETTAA VARASTOSALDOKSI SUORAAN ANNETUN SALDON
			//$product->set_stock_quantity( $stock_quantity );
			
			//TÄMÄ VÄHENTÄÄ SALDOSTA ANNETUN MÄÄRÄN JA ASETTAA SALDOKSI SEN
			$product->set_stock_quantity( $cur_stock_quantity );
			
			//$product->set_stock_status('outofstock');
			
			ekassa_info_log("saldo asetettu, tallennetaan");

			// Save the data and refresh caches
			$product->save();
			*/
			ekassa_info_log('tallennettu (saldo päivitetty)');
			
			//lisätään tulos
			$add_product = [
				'id' => $id,
				'sku' => $sku,
				//'stock_quantity' => $stock_quantity,
				'stock_quantity' => $cur_stock_quantity,
				'manage_stock' => $manage_stock
			];
			
			//lisätään tulokseen
			$array_add_product[] = $add_product;
		}
		
		ekassa_info_log('palautetaan ' . sizeof($array_add_product) . ' tuotetta' );
		ekassa_info_log("VALMIS aika " . (microtime(true) - $alkuaika) );
		
		//palautetaan tulos
		return new WP_REST_Response( $array_add_product, 200 );
	}
 
 
    function ekassa_get_custom( $data ) {
		
		//palautettava tulos kerätään tähän
		$products = array();
		
		//Onko polylang käännökset käytössä
		$isPolylang = function_exists('pll_get_post_language');
    	//ekassa_info_log("Polylang " . $isPolylang);
		
		$is_cogs_enabled = wc_get_container()->get(Automattic\WooCommerce\Internal\Features\FeaturesController::class)->feature_is_enabled('cost_of_goods_sold');
		ekassa_info_log("is_cogs_enabled: $is_cogs_enabled");
		
    	$args = array(
            'limit' => -1,
            'status' => array( 'draft', 'publish' )
        );
		
		// 2.6.0 sivutus esim. &per_page=100&page=2
		ekassa_info_log("SIVUTUS KÄYTTÖÖN? " . $data->get_param('per_page') . ' ' . $data->get_param('page') );
		if( $data->get_param('per_page') ) {
			ekassa_info_log("sivutus käytössä!");
			$args['limit'] = 1000; //$data->get_param('per_page');
			$args['page'] = $data->get_param('page');
		}
        
        ekassa_info_log('Getting products ' /*. print_r($args,true)*/ );
		//ekassa_info_log('data ' . print_r($data,true) );
		
		//id on tuotteen id
		$id = $data->get_param('id');
		
		//jos sku annettu, haetaan sillä, muuten palautetaan kaikki tuotteet
		$sku = $data->get_param('sku');
		ekassa_info_log("sku $sku");
		
		//A: jos id annettu
		if( $id ) {
			$args['include'] = array( $id );
			$args['limit'] = 1;
		}
		//B: muuten jos sku annettu.
		elseif( $sku ) {
			//$args['sku'] = $sku;
			//2.5.1: sku haku on like haku, joten haetaan ensin id ja käytetään sitä
			//$id = wc_get_product_id_by_sku( $sku );
			$id = ekassa_wc_get_product_or_variation_id_by_sku( $sku );
			$args['include'] = array( $id );
			//$args['include'] = array( ekassa_wc_get_product_or_variation_id_by_sku( $sku ) );
			$args['limit'] = 1;
			$args['type'] = [ 'simple', 'variable' ];	//'variation'
		}

		//C: jos ids on JSON parametrina
		$ids = $data->get_param('ids');
		
		//D: jos skus on JSON parametrina, looppaa skus ja hae niille id:t
		$skus = $data->get_param('skus');
		ekassa_info_log('skus ' . print_r($skus,true) );
		
		if( is_array( $skus ) ) {
			$ids = array();
			ekassa_info_log('skus ' . print_r($skus,true) );
			foreach( $skus as $sku ) {
				ekassa_info_log("sku: $sku" );
				$product_id = wc_get_product_id_by_sku( $sku );
				//jos tuote löytyy
				if( $product_id != null ) {
					$ids[] = $product_id;
					ekassa_info_log("id added: $product_id" );
				}
				//jos ei löydy, lisää se virheenä
				else {
					ekassa_info_log("ei löydy $sku" );
					$add_product = array('sku' => "$sku", 'err' => 'NOT_FOUND');
					$products[] = $add_product;
					continue;
				}
			}
		}
		
		ekassa_info_log('ids ' . print_r($ids,true) );
		
		//jos ID:t oli annettu ids parametrina tai skus, haetaan vain ko. tuotteet
		if( $ids ) $args['include'] = $ids;
		
		ekassa_info_log('args ' . print_r($args,true) );
		
		$alkuaika = round(microtime(true)*1000);
		//ekassa_info_log("Tuotteita " . sizeof($p) . " aika " . (round(microtime(true)*1000) - $alkuaika) );
		
		// 2.5.1 Hae vain suomenkieliset
		//$args['lang'] = 'fi';
		/*if ( function_exists( 'pll_current_language' ) ) {
			
			$args['tax_query'] = [
				'relation' => 'OR',
				[
					'taxonomy' => 'language',
					'field'    => 'slug',
					'terms'    => [ 'fi' ],
				],
				[
					'taxonomy' => 'language',
					'operator' => 'NOT EXISTS',
				],
			];
		}*/

		// HAE TUOTTEET
        $p = wc_get_products( $args );
 
		ekassa_info_log('Tuotteita ' . sizeof($p) . ' aika ' . (round(microtime(true)*1000) - $alkuaika) );
  
        //$currentTime = date('Y-m-d\TH:i:s', time());
        
        foreach( $p as $product ) {
            
            try {
				//$a = 1 / 0;	//Virhetesti
                //ekassa_info_log("Handling " . $product);
                
                $add_product = [];
                $add_product_data = $product->get_data();
				// 2.5.9 lisää on_sale
				ekassa_info_log("product->is_on_sale: " . $product->is_on_sale() );
				$add_product_data['on_sale'] = $product->is_on_sale();
                
                $product_type = $product->get_type();
				
				// Osasto/Tuoteryhmä (Optimoitu, turha hakea joka variaatiolle)
				if( ! $sku ) {
					$add_category_object = new \stdClass;
					$add_category_object->id = $add_product_data['category_ids'][0];
					$category = get_term_by( 'id', $add_category_object->id, 'product_cat' ); // Hae kategorian tiedot
					$add_category_object->name = $category->name;
					ekassa_info_log('OSASTO ' . $add_category_object->name );
				}
				else ekassa_info_log('SKU HAKU, OSASTOA EI TARVITA');
                
				//Jos muunnelmatuote, varsinaiselle tuotteelle ei tarvitse tehdä mitään, loopataan sen muunnelmat ja lisätään ne
                if( $product_type == 'variable' ) {
					
                    ekassa_info_log('VARIABLE');
                    
					// Loopataan muunnelmat
					foreach( $product->get_children() as $child_id ) {
						
						$variable_product = new WC_Product_Variation( $child_id );
						
						ekassa_info_log("Käsittele variaatio: " . $variable_product->get_name() );
						
						// Jos sku haku ja variaation sku on muu, ohita (sku haku on nykyisin käytössä ja variaatiotuotteiden kohdalla pitää hakea päätuote)
						if( $sku && $variable_product->get_sku() != $sku ) {
							ekassa_info_log("SKU ON $sku, OHITA SKU " . $variable_product->get_sku() );
							continue;
						}
						
						//ekassa_info_log(print_r( $variable_product->get_data(), true) );
						//ekassa_info_log("Handling variable " . $variable_product);
						
						$add_product['id'] = $variable_product->get_id();
						$add_product['name'] = $variable_product->get_name();
						$add_product['type'] = 'simple';
						$add_product['sku'] = $variable_product->get_sku();
						$add_product['price'] = $variable_product->get_price();
						$add_product['regular_price'] = $variable_product->get_regular_price();
						$add_product['sale_price'] = $variable_product->get_sale_price();
						$add_product['tax_status'] = $variable_product->get_tax_status();
						$add_product['tax_class'] = $variable_product->get_tax_class();
						$add_product['manage_stock'] = $variable_product->get_manage_stock();
						$add_product['stock_quantity'] = $variable_product->get_stock_quantity();
						//2.5.1 parent_id pitää lisätä variaatioille
						ekassa_info_log('PARENT_ID: ' . $variable_product->get_parent_id() );
						$add_product['parent_id'] = $variable_product->get_parent_id();
						
						// 2.5.9 Palauta on_sale
						ekassa_info_log("Variaatio variable_product->is_on_sale: " . $variable_product->is_on_sale() );
						$add_product['on_sale'] = $variable_product->is_on_sale();
						
						//Korjataan 0 saldo '0' merkkijonoksi
						//if( $add_product['stock_quantity'] == 0 ) $add_product['stock_quantity'] = '0';
						
						//ekassa_info_log("get_manage_stock " . $variable_product->get_manage_stock() . "," . $variable_product->get_name() . ",is_in_stock:" . $variable_product->is_in_stock() . ", stock_quantity:" . $add_product['stock_quantity'] );
						
						//Jos varastomäärä ei ole käytössä ja tuote on merkitty olevan varastossa, aseta saldoksi 1
						//if($add_product['manage_stock'] == false && $variable_product->is_in_stock() ) $add_product['stock_quantity'] = 1;
						
						//$add_product['in_stock'] = $variable_product->in_stock;
						//$add_product['in_stock'] = $variable_product->is_in_stock();
						
						//Metadata
						$add_product['meta_data'] = array();
						
						//Jos viivakoodi on annettu
						$gtin_code = $variable_product->get_meta( '_wpm_gtin_code', true );
						
						if( $gtin_code != '' ) {
							
							// 2.5.1
							$add_product['meta_data'][]  = [ 'key' => '_wpm_gtin_code', 'value' => $gtin_code ];							
						}
						
						// 2.6.3 Lisätieto1 _ekassa_attribute_value1
						$ekassa_attribute_value1 = $variable_product->get_meta( '_ekassa_attribute_value1', true );
						if( $ekassa_attribute_value1 != '' ) {
							$add_product['meta_data'][]  = [ 'key' => '_ekassa_attribute_value1', 'value' => $ekassa_attribute_value1 ];							
						}
						
						$add_product['date_created'] = $variable_product->get_date_created()->date('Y-m-d\TH:i:s');
						//$add_product['date_modified'] = $variable_product->get_date_modified()->date('Y-m-d\TH:i:s');
						//if( strtotime( $add_product_data['date_modified']->date('Y-m-d\TH:i:s') ) > strtotime( $variable_product->get_date_modified()->date('Y-m-d\TH:i:s') ) ) {
							//ekassa_info_log( 'PÄÄTUOTE OLI UUDEMPI!' );
							$add_product['date_modified'] = $add_product_data['date_modified']->date('Y-m-d\TH:i:s');
						//}

						// Osasto/Tuoteryhmä (Optimoitu, turha hakea joka variaatiolle)
						if( ! $sku ) {
							$add_product['categories'] = array();
							array_push( $add_product['categories'], $add_category_object );
						}
						else ekassa_info_log('SKU HAKU, OSASTOA EI PALAUTETA');
						
						//Onko käännöksiä
						if( $isPolylang ) $add_product['lang'] = pll_get_post_language( $add_product_data['id'] );
						
						//2.4.9
						if( method_exists($variable_product, 'get_global_unique_id') ) $add_product['global_unique_id'] = $variable_product->get_global_unique_id();
						//ekassa_info_log('global_unique_id ' . $add_product['global_unique_id']);
						
						//ekassa_info_log("ONKO VARIAATIOLLA COGS? : " . $variable_product->get_cogs_value() );
						
						$cogs_value = 0;
						
						// Onko Muunnelmatuotteella eli päätuotteella cogs
						if( $is_cogs_enabled && ! empty( $product->get_cogs_value() ) ) {
							$cogs_value = ekassa_parse_float( $product->get_cogs_value() );
							ekassa_info_log("Muunnelmatuotteen cogs $cogs_value");
						}
						elseif( $product->get_meta( '_alg_wc_cog_cost' ) ) {
							$cogs_value = ekassa_parse_float( $product->get_meta( '_alg_wc_cog_cost' ) );
							ekassa_info_log("Muunnelmatuotteen _alg_wc_cog_cost $cogs_value");
						}
						
						//2.5.0 Jos variaatiolla / tuotteella on COGS ostohinta
						if( $is_cogs_enabled && ! empty( $variable_product->get_cogs_value() ) ) {
							
							$cogs_value = ekassa_parse_float( $variable_product->get_cogs_value() );
							ekassa_info_log("variaation cogs_value: {$variable_product->get_cogs_value()}");
							
							/*
							"cost_of_goods_sold": {
							"values": [
							  {
								"defined_value": 5,
								"effective_value": 5
							  }
							],
							"total_value": 5
							}					
							*/
							/*$add_product['cost_of_goods_sold'] = [
								'values' => [
									[
										'defined_value'   => $product->get_cogs_value(),          // tai muu lähde
										'effective_value' => $product->get_cogs_effective_value() // Woo 10.x ominaisuus
									]
								],
								'total_value' => $product->get_cogs_total_value(), // Woo 10.x ominaisuus
							];
							
							// Lisätään myös meta_data taaksepäin yhteensopivasti
							$add_product['meta_data'][] = [
								'key'   => '_alg_wc_cog_cost',
								'value' => $variable_product->get_cogs_value(),
							];*/
						
						}
						// Muuten tarkista onko Cost of Goods ostohinta
						//else {
						elseif( $variable_product->get_meta( '_alg_wc_cog_cost' ) ) {
							$cogs_value = ekassa_parse_float( $variable_product->get_meta( '_alg_wc_cog_cost' ) );
							ekassa_info_log("variaation _alg_wc_cog_cost: $cogs_value");
							ekassa_info_log("tarkista onko _alg_wc_cog_cost (Cost of Goods)");
							ekassa_info_log("Variaation meta: " . $variable_product->get_meta( '_alg_wc_cog_cost' ) );
							//Jos ostohinta on annettu (Cost of Goods)
							/*$buy_price = ekassa_parse_float( $variable_product->get_meta( '_alg_wc_cog_cost' ) );
							if( $buy_price > 0 ) {
								ekassa_info_log("VARIATION _alg_wc_cog_cost $buy_price");
								
								$add_product['meta_data'][] = [
									'key'   => '_alg_wc_cog_cost',
									'value' => $buy_price
								];
							}
							else ekassa_info_log('ei ostohintaa');*/
						}
						
						// Aseta/palauta COGS jos se löytyi
						if( $cogs_value ) {
							ekassa_info_log("ASETA COGS $cogs_value");
							$add_product['cost_of_goods_sold'] = [
								'values' => [
									[
										'defined_value'   => $cogs_value,
										'effective_value' => $cogs_value // Woo 10.x ominaisuus
									]
								],
								'total_value' => $cogs_value, // Woo 10.x ominaisuus
							];
							
							// Lisätään myös meta_data taaksepäin yhteensopivasti
							$add_product['meta_data'][] = [
								'key'   => '_alg_wc_cog_cost',
								'value' => $cogs_value,
							];
						}
						else ekassa_info_log("EI PALAUTETA COGS!");
						
						
						// 2.5.2 kuva. Pääkuva
						$main_image_id = $variable_product->get_image_id();
						if ( $main_image_id ) {
							$add_product['images'] = [[
								'src'  => wp_get_attachment_image_url( $main_image_id, 'full' ),
							]];
						}						

						$products[] = $add_product;
						
						// 2.5.1: Lisätään vain suomenkielinen tai jos kieltä ei määritetty
						/*if( ! $isPolylang || $add_product['lang'] == 'fi' || $add_product['lang'] == '' )
							$products[] = $add_product;
						else ekassa_info_log("ohita kieli $add_product[lang]");*/
					}                    
                    
                }
				
				//Perustuote (tai yksittäinen variaatio sku haku)
				else {

					ekassa_info_log("SIMPLE $product_type " . $add_product_data['name'] );
					
					//ekassa_info_log(print_r( $add_product_data, true) );
					//ekassa_info_log("id:" . $add_product_data['id'] );
                    $add_product['id'] = $add_product_data['id'];
					//ekassa_info_log("name:" . $add_product_data['name'] );
                    $add_product['name'] = $add_product_data['name'];
                    $add_product['status'] = $add_product_data['status'];
                    $add_product['sku'] = $add_product_data['sku'];
                    $add_product['price'] = $add_product_data['price'];
                    $add_product['regular_price'] = $add_product_data['regular_price'];
                    $add_product['sale_price'] = $add_product_data['sale_price'];
                    $add_product['tax_status'] = $add_product_data['tax_status'];
                    $add_product['tax_class'] = $add_product_data['tax_class'];
                    $add_product['manage_stock'] = $add_product_data['manage_stock'];
                    $add_product['stock_quantity'] = $add_product_data['stock_quantity'];
					//ekassa_info_log("stock_quantity:" . $add_product['stock_quantity']);
					//Korjataan 0 saldo "0" merkkijonoksi
					//if( $add_product['stock_quantity'] == 0 ) $add_product['stock_quantity'] = '0';
					//ekassa_info_log("stock_quantity:" . $add_product['stock_quantity']);

					//Jos varastomäärä ei ole käytössä ja tuote on merkitty olevan varastossa, aseta saldoksi 1					
					//if($add_product['manage_stock'] == false && $variable_product->is_in_stock() ) $add_product['stock_quantity'] = 1;
					
					//ekassa_info_log($add_product['name'] . "," . $add_product['manage_stock'] . "," . $add_product['stock_quantity'] . ",is_in_stock:" . $product->is_in_stock() );
					//ekassa_info_log($add_product_data['name'] . $add_product_data['in_stock']);
					
                    //$add_product['in_stock'] = ""; //$add_product_data['in_stock'];
					//$add_product['in_stock'] = $product->is_in_stock();
					
					// HOX! Tässä menee kaikki metadata!
                    //$add_product['meta_data'] = $add_product_data['meta_data'];
					
                    $add_product['tax_class'] = $add_product_data['tax_class'];
					
					// 2.5.9 Palauta on_sale
					ekassa_info_log("2.5.9 Palauta on_sale: " . $add_product_data['on_sale'] );
					$add_product['on_sale'] = $add_product_data['on_sale'];
					ekassa_info_log("2.5.9 Palauta on_sale ok");
					
					
					//Jos viivakoodi on annettu
					$gtin_code = $product->get_meta( '_wpm_gtin_code', true );
					
					ekassa_info_log("GTIN $gtin_code");
					
					if( $gtin_code != '' ) {
						// 2.5.1
						$add_product['meta_data'][]  = [ 'key' => '_wpm_gtin_code', 'value' => $gtin_code ];
					}
					
					// 2.6.3 Lisätieto1 _ekassa_attribute_value1
					$ekassa_attribute_value1 = $product->get_meta( '_ekassa_attribute_value1', true );
					if( $ekassa_attribute_value1 != '' ) {
						$add_product['meta_data'][]  = [ 'key' => '_ekassa_attribute_value1', 'value' => $ekassa_attribute_value1 ];							
					}					
					
					$add_product['date_created'] = $add_product_data['date_created']->date('Y-m-d\TH:i:s');
					$add_product['date_modified'] = $add_product_data['date_modified']->date('Y-m-d\TH:i:s');
					//ekassa_info_log("date_modi " . $add_product['date_modified']);
					
                    $add_product['type'] = $product->get_type();
                    
                    
                    // Osasto/Tuoteryhmä (Optimoitu, turha hakea jos sku haku)
					if( ! $sku ) {
						$alkuaika_tuoteryhmä = (microtime(true)*1000);
						$add_product['categories'] = array();
						array_push( $add_product['categories'], $add_category_object );
						ekassa_info_log('Tuoteryhmä ajassa: ' . ( (microtime(true)*1000) - $alkuaika_tuoteryhmä ) );
						//ekassa_info_log( print_r( $add_product['categories'], true) );
					}
					else ekassa_info_log('SKU HAKU, OSASTOA EI PALAUTETA');					
					
					//Onko käännöksiä
					if( $isPolylang ) $add_product['lang'] = pll_get_post_language( $add_product_data['id'] );
					
					//2.4.9
					$add_product['global_unique_id'] = $product->get_global_unique_id();
					//ekassa_info_log('global_unique_id ' . $add_product['global_unique_id']);

					//2.5.0 Jos tuotteella on COGS ostohinta
					if( $is_cogs_enabled && ! empty( $product->get_cogs_value() ) ) {
						ekassa_info_log("perustuote cogs_value: {$product->get_cogs_value()}");
						
						$add_product['cost_of_goods_sold'] = [
							'values' => [
								[
									'defined_value'   => $product->get_cogs_value(),
									'effective_value' => $product->get_cogs_effective_value() // Woo 10.x ominaisuus
								]
							],
							'total_value' => $product->get_cogs_total_value(), // Woo 10.x ominaisuus
						];
						
						// Lisätään myös "meta_data" taaksepäin Cost of Goods yhteensopivasti
						/* Esim:
						  1 => array:3 [
							"id" => 471283
							"key" => "_alg_wc_cog_cost"
							"value" => "2"
						  ]
						*/
						ekassa_info_log('asetetaan _alg_wc_cog_cost');
						$add_product['meta_data'][] = [
							'key'   => '_alg_wc_cog_cost',
							'value' => $product->get_cogs_value(),
						];
						
					}
					// Muuten tarkista onko Cost of Goods ostohinta
					else {
						ekassa_info_log('tarkista onko Cost of Goods, ID: ' . $product->get_id() );
						//Jos ostohinta on annettu (Cost of Goods)
						$buy_price = ekassa_parse_float( $product->get_meta( '_alg_wc_cog_cost' ) );
						ekassa_info_log("BUY PRICE $buy_price");
						if( $buy_price > 0 ) {
							ekassa_info_log("SIMPLE _alg_wc_cog_cost $buy_price");
							
							$add_product['meta_data'][] = [
								'key'   => '_alg_wc_cog_cost',
								'value' => $buy_price,
							];
						}
						else ekassa_info_log('EI ostohintaa!');
					}
					
					// 2.5.2 kuva. Pääkuva
					$main_image_id = $product->get_image_id();
					if ( $main_image_id ) {
						$add_product['images'] = [[
							//'id'    => $main_image_id,
							'src'  => wp_get_attachment_image_url( $main_image_id, 'full' ),
							//'thumb' => wp_get_attachment_image_url( $main_image_id, 'woocommerce_thumbnail' ),
							//'alt'   => get_post_meta( $main_image_id, '_wp_attachment_image_alt', true ),
						]];
					}
					
					//ekassa_info_log("TUOTTEEN TIEDOT " . print_r($add_product,true) );
                    
					$products[] = $add_product;
					// 2.5.1: Lisätään vain suomenkielinen tai jos kieltä ei määritetty
					/*if( ! $isPolylang || $add_product['lang'] == 'fi' || empty($add_product['lang']) )
						$products[] = $add_product;
					else ekassa_info_log("ohita kieli ($add_product[lang])");*/
					
					//ekassa_info_log("mt3." . $add_product_data['id']);
					//ekassa_info_log("mt4." . print_r( get_post_meta($add_product_data['id'],'',false), true) );
                }
                
            } catch( Throwable $t ) {
                //echo "Exception at $i";
                //ekassa_info_log(print_r($t, true));
            } catch( Exception $e ) {
                //ekassa_info_log(print_r($e, true));
            }
            
        }
		
		ekassa_info_log('PALAUTE ' . print_r($products,true) );
        ekassa_info_log('return ' . sizeof($products) . ' aika ' . (round(microtime(true)*1000) - $alkuaika) );
		
		// PALAUTA DATA ja status 200 (OK)
        return new WP_REST_Response( $products, 200 );
    }
	
	
	function ekassa_parse_float( $value ) {
		// Poista välilyönnit
		$value = trim($value);

		// Vaihda pilkku pisteeksi
		$value = str_replace(',', '.', $value);

		// Pakota floatiksi
		return floatval($value);
	}	
		
	
	/**
	 * Palauttaa tuotteen TAI variaation ID:n SKU:n perusteella.
	 *
	 * @param string $sku
	 * @return int  Product tai variation ID, 0 jos ei löydy
	 */
	/*function ekassa_wc_get_product_or_variation_id_by_sku( $sku ) {
		global $wpdb;

		if ( empty( $sku ) ) {
			return 0;
		}

		return (int) $wpdb->get_var( $wpdb->prepare(
			"
			SELECT pm.post_id
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_sku'
			  AND pm.meta_value = %s
			  AND p.post_type IN ('product', 'product_variation')
			LIMIT 1
			",
			$sku
		) );
	}*/
	
	/**
	 * Palauttaa SKU:n perusteella:
	 * - variation_id,parent_id  (jos SKU kuuluu variaatioon)
	 * - product_id,product_id   (jos SKU kuuluu päätuotteelle)
	 *
	 * @param string $sku
	 * @return string Pilkulla erotettu "child_id,parent_id" tai tyhjä string jos ei löydy
	 */
	function ekassa_wc_get_product_or_variation_id_by_sku( $sku ) {
		global $wpdb;
		
		ekassa_info_log('ekassa_wc_get_product_or_variation_id_by_sku');

		if ( empty( $sku ) ) {
			return '';
		}

		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT p.ID, p.post_parent, p.post_type FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_sku' AND pm.meta_value = %s AND p.post_type IN ('product', 'product_variation') AND p.post_status != 'trash' LIMIT 1",
			$sku ) );

		if ( ! $row ) {
			return '';
		}

		// Jos variaatio → ID,parent
		ekassa_info_log('post_type: ' . $row->post_type);
		if ( $row->post_type === 'product_variation' && $row->post_parent ) {
			ekassa_info_log('post_parent ' . $row->post_parent);
			return $row->post_parent;
		}

		// Perustuote/simple
		ekassa_info_log('palauta vain päätuote');
		return $row->ID;
	}
	
    
    //Ei tällä hetkellä käytössä, vaatii product_modified -parametrin. (E-kassa lähettää jo?)
    function ekassa_get_custom_new( $data ) {
		
		ekassa_info_log('ekassa_get_custom_new');
        
        $modified_date = $data->get_param('product_modified');
    	
    	$args = array( 'limit' => -1 );
        
        $products = array();
        $p = wc_get_products( $args );
        
        foreach( $p as $product ) {
            $add_product = [];
            $add_product_data = $product->get_data();
            $add_product['id'] = $add_product_data['id'];
            $add_product['name'] = $add_product_data['name'];
            $add_product['status'] = $add_product_data['status'];
            $add_product['sku'] = $add_product_data['sku'];
            $add_product['price'] = $add_product_data['price'];
            $add_product['regular_price'] = $add_product_data['regular_price'];
            $add_product['sale_price'] = $add_product_data['sale_price'];
            $add_product['tax_status'] = $add_product_data['tax_status'];
            $add_product['tax_class'] = $add_product_data['tax_class'];
            $add_product['manage_stock'] = $add_product_data['manage_stock'];
            $add_product['stock_quantity'] = $add_product_data['stock_quantity'];
            //$add_product['in_stock'] = $add_product_data['in_stock'];
            $add_product['meta_data'] = $add_product_data['meta_data'];
            $add_product['tax_class'] = $add_product_data['tax_class'];
            //$add_product['date_created'] = $add_product_data['date_created']->date('Y-m-d\TH:i:s');
            //$add_product['date_modified'] = $add_product_data['date_modified']->date('Y-m-d\TH:i:s');
            $add_product['date_created'] = $add_product_data['date_created']->setTimezone(new DateTimeZone('Europe/Helsinki'));
            $add_product['date_created'] = $add_product['date_created']->date('Y-m-d\TH:i:s');
            $add_product['date_modified'] = $add_product_data['date_modified']->setTimezone(new DateTimeZone('Europe/Helsinki'));
            $add_product['date_modified'] = $add_product['date_modified']->date('Y-m-d\TH:i:s');
            $add_product['type'] = $product->get_type();
            $add_product['variations'] = $product->get_children();
            $add_product['categories'][0]->id = $add_product_data['category_ids'][0];
            
            if( $add_product['date_modified'] > $modified_date ) {
                $products[] = $add_product;
            }
        }
        
		// Palauta data
        return new WP_REST_Response( $products, 200 );
    }
	
	// 2.5.1 Hae lahjakortit. pw-gift-cards-rest-controller.php get_items
	function ekassa_pw_get_items( /*$request*/ ) {
        global $wpdb;

        $number_where = '';
		$like_number = '';
		$number = isset($_GET['number']) ? sanitize_text_field($_GET['number']) : '';

        if( !empty( $number ) ) {
			$number_where = "AND gift_card.number LIKE %s";
			$like_number   = '%' . $wpdb->esc_like($number) . '%';			
        }
	
		$limit = 100;

        $sql = "
            SELECT
                gift_card.*,
                (SELECT SUM(amount) FROM {$wpdb->pimwick_gift_card_activity} AS a WHERE a.pimwick_gift_card_id = gift_card.pimwick_gift_card_id) AS balance
            FROM `{$wpdb->pimwick_gift_card}` AS gift_card
            WHERE
                gift_card.active = true
                $number_where
            ORDER BY
                gift_card.create_date DESC,
                gift_card.pimwick_gift_card_id DESC
            LIMIT $limit
        ";
		
		if( !empty( $number ) ) {
			$sql = $wpdb->prepare($sql, $like_number);
		}

        $results = $wpdb->get_results( $sql );
		
		if( $wpdb->last_error ) {
			return new WP_REST_Response( [ 'wc_error' => 1, 'msg' => 'SQL', ], 500 );
		}
/*
        $data = array();

        if ( $results !== null ) {
            foreach ( $results as $row ) {
                $itemdata = $this->prepare_item_for_response( $row, $request );
                $data[] = $this->prepare_response_for_collection( $itemdata );
            }
        }

        $data = apply_filters( 'pwgc_rest_api_response_get_items', $data );
*/
        return new WP_REST_Response( $results, 200 );		
	}
	
	// 2.5.1 Päivitä PW Gift Card lahjakortti
	function ekassa_pw_update_item( $request ) {
		
        $id = $_GET['id'];
        $id = absint( $id );
		//echo "ID:$id";
		$balance = isset( $_GET['balance'] ) ? floatval( $_GET['balance'] ) : null;
		//echo "balance:$balance";
		$note = sanitize_text_field( wp_unslash( $request->get_param( 'note' ) ) ); //"E-kassa";
		//echo "note:$note";

        $gift_card = PW_Gift_Card::get_by_id( $id );

		// Jos lahjakorttia ei löytynyt, palauta virhe
        if ( empty( $gift_card ) ) {
            return new WP_Error( '001', __( 'Gift Card Not Found', 'pw-woocommerce-gift-cards' ) );
        }
		//echo "lahjak:";
		//print_r($gift_card);
		
        if ( !is_null( $balance ) ) {
            if ( $balance >= 0 ) {
                $adjustment_amount = $balance - $gift_card->get_balance();
                if ( $adjustment_amount != 0 ) {
                    $gift_card->adjust_balance( $adjustment_amount, $note );
                }
            } else {
                return new WP_Error( '004', __( 'Balance must be zero or greater.', 'pw-woocommerce-gift-cards' ) );
            }
		}
		else return new WP_Error( '004', __( 'Balance missing.', 'pw-woocommerce-gift-cards' ) );
		
		
		$results = [
			'id' => $gift_card->get_id(),
			'number' => $gift_card->get_number(),
			'balance' => $gift_card->get_balance(),
		];
		
		return new WP_REST_Response( $results, 200 );		
	}
	
	// 2.5.1 Päivitä PW Gift Card lahjakortti
	function ekassa_pw_debit( $request ) {
		
        $id = $_GET['id'];
        $id = absint( $id );
		//echo "ID:$id";
		$amount = isset( $_GET['amount'] ) ? floatval( $_GET['amount'] ) : null;
		//echo "value:$value";
		$note = sanitize_text_field( wp_unslash( $request->get_param( 'note' ) ) ); //"E-kassa";
		//echo "note:$note";

        $gift_card = PW_Gift_Card::get_by_id( $id );

		// Jos lahjakorttia ei löytynyt, palauta virhe
        if ( empty( $gift_card ) ) {
            return new WP_Error( '001', __( 'Gift Card Not Found', 'pw-woocommerce-gift-cards' ) );
        }
		//echo "lahjak:";
		//print_r($gift_card);
		
		if( $gift_card->get_balance() - $amount < 0 ) {
			//echo "virhe";
			//return new WP_Error( 'invalid_value', 'Amount over balance.', [ 'status' => 422 ] );
			return new WP_REST_Response( [ 'wc_error' => 1, 'msg' => 'Amount over balance.', ], 422 );
		}
		
		$gift_card->adjust_balance( -$amount, $note );
		
		$results = [
			'id' => $gift_card->get_id(),
			'number' => $gift_card->get_number(),
			'balance' => $gift_card->get_balance(),
		];
		
		return new WP_REST_Response( $results, 200 );		
	}	
	
	//2.5.1 Luo lahjakortti ekassa_pw_create_item
	function ekassa_pw_create_item( WP_REST_Request $request ) {
		global $wpdb;
		
		try {
			ekassa_info_log('ekassa_pw_create_item');
			//ekassa_info_log( print_r($request,true) );
			
			$balance = floatval( $request->get_param( 'balance' ) );
			//echo "balance:$balance";
			$note = $request->get_param( 'note' ); //"E-kassa";
			$recipient_name = sanitize_text_field( $request->get_param( 'recipient_name' ) );	// Nimi
			$recipient_email = sanitize_email( $request->get_param( 'recipient_email' ) );
			$from = sanitize_text_field( $request->get_param( 'from' ) ); //"Ystäväsi"; //$mailer = WC()->mailer->get_from_address();
			$email_message = sanitize_text_field( $request->get_param( 'email_message' ) ); //"Sinulle on luotu lahjakortti";
			$expiration_date = $request->get_param( 'expiration_date' );
			
			if( empty($balance) ) {
				return new WP_Error( '001', __( 'Pakollinen tieto puuttuu. Required information is missing.', 'pw-woocommerce-gift-cards' ) );
			}
			
			if ( !empty( $expiration_date ) ) {
				$date_array = date_parse( $expiration_date );
				if ( $date_array !== false ) {
					$expiration_date = date('Y-m-d H:i:s', mktime( $date_array['hour'], $date_array['minute'], $date_array['second'], $date_array['month'], $date_array['day'], $date_array['year'] ));
				}
			}
			
			$gift_card = PW_Gift_Card::create_card( $note );
			// Jos lahjakorttia ei löytynyt, palauta virhe
			if ( empty( $gift_card ) ) {
				//return new WP_Error( '001', __( 'Gift Card Not Found', 'pw-woocommerce-gift-cards' ) );
				return new WP_REST_Response( [ 'wc_error' => 1, 'msg' => 'Create gift card failed', ], 500 );
			}
			
			$gift_card->credit( $balance );
			$gift_card->set_expiration_date( $expiration_date, true );	// Ainakin tällä hetkellä tässä vaikuttaa olevan bugi eikä tee mitään. Joten aseta suoraan kantaan alla:
			
			if( $gift_card->get_id() ) {
				//echo "pvm:$expiration_date"; 
				//$affected = $wpdb->query("UPDATE {$wpdb->pimwick_gift_card} SET expiration_date = '$expiration_date' WHERE pimwick_gift_card_id = " . $gift_card->get_id() );
				//echo "tulos:$affected";
				//if( !$affected ) return new WP_REST_Response( [ 'wc_error' => 1, 'msg' => 'SQL2', ], 422 );
				//Aseta nimi
				/*$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->pimwick_gift_card} SET recipient_name = %s WHERE pimwick_gift_card_id = %d ", $recipient_name, $gift_card->get_id()
					)
				);*/
				
				// PW Pro versio voi asettaa nimet
				if( class_exists( 'PW_Giftcard_Pro' ) ) {
					
					$affected = $wpdb->update(
						$wpdb->pimwick_gift_card,  // taulu
						[                          // päivitettävät kentät
							'expiration_date' => $expiration_date,
							'recipient_name'  => $recipient_name,
							'recipient_email' => $recipient_email,
							'from' => $from,
						],
						[ 'pimwick_gift_card_id' => $gift_card->get_id(), ],	// WHERE ehdot 
						[ '%s', '%s', '%s', '%s' ],             // formaatit päivitettäville kentille
						[ '%d' ]                    // formaatit WHERE-arvoille
					);
				}
				// PW Ilmainen free versio aseta voimassa
				else {
					$affected = $wpdb->update(
						$wpdb->pimwick_gift_card,  // taulu
						[                          // päivitettävät kentät
							'expiration_date' => $expiration_date,
						],
						[ 'pimwick_gift_card_id' => $gift_card->get_id(), ],	// WHERE ehdot 
						[ '%s' ],             // formaatit päivitettäville kentille
						[ '%d' ]                    // formaatit WHERE-arvoille
					);		
				}
				
				//if( !$affected ) return new WP_REST_Response( [ 'wc_error' => 1, 'msg' => 'SQL2', ], 422 );
			}
			// Alla olevat on PRO versiossa, kantaan suoraan saa tarvittaessa ja palautuu hakiessa:
			//$gift_card->set_recipient_email( $recipient_email, true );
			//$gift_card->set_recipient_name( $recipient_name, true );
			//$gift_card->set_from( $from, true );
			//$gift_card->set_message( $email_message, true );
			//$gift_card->set_email_design_id( $pw_gift_card_design_id, true );
			//$gift_card->set_product_id( $product_id, true );
			//$gift_card->set_variation_id( $variation_id, true );
			//$gift_card->set_order_item_id( $order_item_id, true );		
			
			do_action( 'pw_gift_cards_send_email_manually', $gift_card->get_number(), $recipient_email, $from, $recipient_name, $email_message, $balance, '' );		
			
			$results = [
				'id' => $gift_card->get_id(),
				'number' => $gift_card->get_number(),
				'balance' => $gift_card->get_balance(),
			];
			
			return new WP_REST_Response( $results, 200 );
		}
		catch ( Throwable $t ) {
			$msg = "Odottamaton virhe, ota yhteys tukeen. Unexpected error, please contact support.";
			if( $t->getMessage() == "Class 'PW_Gift_Card' not found" ) $msg = "PW Gift Card ei ole käytössä. PW Gift Card is not in use.";
			return new WP_REST_Response( [ 'wc_error' => 1, 'msg' => $msg, ], 500 );
		}
	}
	
	
/*
Esimerkki route

add_action( 'rest_api_init', function () {
  register_rest_route( 'myplugin/v1', '/author/(?P<id>\d+)', array(
    'methods' => 'GET',
    'callback' => 'my_awesome_func',
    'args' => array(
      'id' => array(
        'validate_callback' => 'is_numeric'
      ),
    ),
    'permission_callback' => function () {
      return current_user_can( 'edit_others_posts' );
    }
  ) );
} );

*/
	// hae kaikki tuotteet v2
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts', array(
			'methods' => 'GET',
			'callback' => 'ekassa_get_custom',
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
/*	// hae kaikki tuotteet (PUT, uusi 15.1.2024) eli ids tai skus haku (EI KÄYTÖSSÄ)
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts', array(
			'methods' => 'PUT',
			'callback' => 'ekassa_get_custom',
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
*//*	
	// hae tuote ID:llä (uusi 15.1.2024)
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts(?:/(?P<id>\d+))?', array(
			'methods' => 'GET',
			'callback' => 'ekassa_get_custom',
			'args' => [
                'id'
            ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
	// hae tuote ID:llä (uusi 15.1.2024) v3
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v3', 'getAllProducts(?:/(?P<id>\d+))?', array(
			'methods' => 'GET',
			'callback' => 'ekassa_get_custom',
			'args' => [
                'id'
            ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
*/
	//päivitä perustuotteen varasto ID:llä
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts(?:/(?P<id>\d+))?', array(
			'methods' => 'PUT',
			'callback' => 'ekassa_set_custom',
			'args' => [ 'id' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});

	//päivitä variaation varasto ID:llä
	///10414/variations/10415
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts(?:/(?P<id>\d+)/variations/(?P<vid>\d+))?', array(
			'methods' => 'PUT',
			'callback' => 'ekassa_set_custom',
			'args' => [ 'id', 'vid' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
	
	//päivitä useamman tuotteen varasto skun perusteella
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts/skuStock/', array(
			'methods' => 'PUT',
			'callback' => 'ekassa_set_skuStock',
			'args' => [ 'id' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});

    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getNewProducts(?:/(?P<product_modified>\d+))?', array(
    		'methods' => 'GET',
    		'callback' => 'ekassa_get_custom_new',
    		'args' => [ 'product_modified' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	));
    });
	
	//2.5.1 Hae PW Gift Card lahjakortit. ks. pw-gift-cards-rest-controller.php get_items
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts/pw_get_items/', array(
			'methods' => 'GET',
			'callback' => 'ekassa_pw_get_items',
			'args' => [ 'number' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
	
	//2.5.1. Päivitä PW Gift Card saldo. ks. pw-gift-cards-rest-controller.php update_item
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts/pw_update_item/', array(
			'methods' => 'GET',
			'callback' => 'ekassa_pw_update_item',
			'args' => [ 'id', 'value' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
	
	//2.5.1. Vähennä PW Gift Card saldoa. ks. pw-gift-cards-rest-controller.php debit
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts/pw_debit/', array(
			'methods' => 'GET',
			'callback' => 'ekassa_pw_debit',
			'args' => [ 'id', 'value' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});
	
	//2.5.1 Luo lahjakortti. ks. pw-gift-cards-rest-controller.php create_item
    add_action( 'rest_api_init', function () {
    	register_rest_route( 'wc/v2', 'getAllProducts/pw_create_item/', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => 'ekassa_pw_create_item',
			//'args' => [ 'balance' ],
			'permission_callback' => function () { return current_user_can( 'edit_others_posts' ); }
    	)
		);
	});	
	
	//Lisätään uudelleen ohjaus rest_api_ini "wp-json/wc/v2/products/"
	add_action('rest_api_init', 'ekassa_note_rest_filter_add_filters');
	/**
	 * Add the necessary filter to each post type
	 **/
	function ekassa_note_rest_filter_add_filters() {
		global $wp;
		global $wp_query;
		global $_POST;
		global $_GET;
		

		ekassa_info_log("ekassa_note_rest_filter_add_filters\r\n--------------------------------------------");
		$alkuaika = round(microtime(true)*1000);

		//ekassa_info_log( "SERVER " . print_r($_SERVER,true) );
		//ekassa_info_log( "REQUEST " . print_r($wp->request,true) );
		//ekassa_info_log( "VARS " . print_r($wp->query_vars,true) );
		//ekassa_info_log( "POST " . print_r($_POST,true) );	
		//ekassa_info_log( "GET " . print_r($_GET,true) );	
		//ekassa_info_log("METHOD ($_SERVER[REQUEST_METHOD])");
		
		/*
		req wp-json/wc/v2/products/4524 vars Array
		[rest_route] => /wc/v2/products/4524
		
		req wp-json/wc/v2/getAllProducts vars Array
		[rest_route] => /wc/v2/getAllProducts		
		*/
		
		//JOS METHOD ON GET, PARAMETRI PITÄÄ OLLA SKU
		//JOS METHOD ON PUT, PARAMETRI ID
		
		if( $_SERVER['REQUEST_METHOD'] == 'GET') {
			ekassa_info_log("METHOD ON GET. REQUEST_URI ON $_SERVER[REQUEST_URI]");
			
			// Uudelleen ohjaa yksittäisen tuotteen kyselyn
			//Jos pyyntö on "wp-json/wc/v2/products/" ja kutsu tulee e-kassalta 212.47.208. tai 185.86.211.
			//if ( strpos($wp->request, "wp-json/wc/v2/products/?sku=") !== FALSE && strpos($_SERVER["REMOTE_ADDR"], "212.47.208.") !== FALSE )
			//[REQUEST_URI] => /tese//wp-json/wc/v2/products?sku=testi
			// ei ohjata: URI:/mt//wp-json/wc/v2/products?sku=q10, IP:185.86.211.130
			// ei ohjata: /mt//wp-json/wc/v2/products?_fields=id,name,lang,type,status,sku,price,regular_price,sale_price,tax_status,tax_class,manage_stock,stock_quantity,in_stock,meta_data,categories,variations,date_created,date_modified&per_page=100&page=1
			if( strpos($_SERVER['REQUEST_URI'], 'wp-json/wc/v2/products?sku=') !== FALSE && ( strpos($_SERVER['REMOTE_ADDR'], '212.47.208.') !== FALSE || strpos($_SERVER['REMOTE_ADDR'], '185.86.211.') !== FALSE ) ) {
				ekassa_info_log("UUDELLEEN OHJAUS1 URI:" . $_SERVER['REQUEST_URI'] . ', IP:' . $_SERVER['REMOTE_ADDR'] );
				//2.5.1 optimointi käyttöön: Uudelleen ohjataan pyynnöt tälle lisäosalle (?)
				ekassa_info_log('alkup. ' . $wp->request);
				$wp->request = str_replace('wp-json/wc/v2/products/', 'wp-json/wc/v2/getAllProducts/', $wp->request);
				ekassa_info_log('muutt. ' . $wp->request);
				ekassa_info_log('alkup. ' . $wp->query_vars['rest_route']);
				$wp->query_vars['rest_route'] = str_replace('/wc/v2/products', '/wc/v2/getAllProducts', $wp->query_vars['rest_route']);
				ekassa_info_log('muutt. ' . $wp->query_vars['rest_route']);
			}
			// 2.5.1 optimointi: Uudelleen ohjaa kaikkien tuotteiden kysely e-kassan tuotelistalta (JA CP:n v3)
			// Esim. /mt//wp-json/wc/v2/products?_fields=id,name,lang,type,status,sku,price,regular_price,sale_price,tax_status,tax_class,manage_stock,stock_quantity,in_stock,meta_data,categories,variations,date_created,date_modified&per_page=100&page=1
			elseif ( 
				(
					strpos($_SERVER['REQUEST_URI'], 'wp-json/wc/v2/products?_fields=') !== FALSE 
					// 2.6.0 ohjaa myös wp-json/wc/v3/products?_fields= jos uudelleenohjaus käytössä
					|| ( strpos($_SERVER['REQUEST_URI'], 'wp-json/wc/v3/products?_fields=') !== FALSE && get_option( 'ekassa_redirect_products', false ) )
				) 
				&& ( strpos($_SERVER['REMOTE_ADDR'], '212.47.208.') !== FALSE || strpos($_SERVER['REMOTE_ADDR'], '185.86.211.') !== FALSE ) ) {
				
				ekassa_info_log("UUDELLEEN OHJAUS2 (EI) URI:" . $_SERVER['REQUEST_URI'] . ', IP:' . $_SERVER['REMOTE_ADDR'] );
				
				//Jos lisäosa palauttaa kaikki kerralla, niin toinen sivu laitetaan palauttaa aina tyhjä. Tai sitten tähän rakentaa sivutus.
				//if( isset($_GET['page']) && $_GET['page'] > 1 ) {
				//	ekassa_info_log('TOINEN SIVU, PALAUTA TYHJÄ');
				//	echo json_encode( [] );
				//	exit;
				//}
				
				//Uudelleen ohjataan pyynnöt tälle lisäosalle
				ekassa_info_log('alkup. ' . $wp->request);
				$wp->request = str_replace('wp-json/wc/v2/products', 'wp-json/wc/v2/getAllProducts', $wp->request);
				//2.5.1: ohjaa myös v3
				$wp->request = str_replace('wp-json/wc/v3/products', 'wp-json/wc/v2/getAllProducts', $wp->request);

				ekassa_info_log('muutt. ' . $wp->request);
				ekassa_info_log('alkup. ' . $wp->query_vars['rest_route']);
				$wp->query_vars['rest_route'] = str_replace('/wc/v2/products', '/wc/v2/getAllProducts', $wp->query_vars['rest_route']);
				//2.5.1: ohjaa myös v3
				$wp->query_vars['rest_route'] = str_replace('/wc/v3/products', '/wc/v2/getAllProducts', $wp->query_vars['rest_route']);
				
				ekassa_info_log('muutt. ' . $wp->query_vars['rest_route']);
			}
			else ekassa_info_log("GET EI OHJATA $_SERVER[REQUEST_URI] REQ:$wp->request VARS:" . print_r($wp->query_vars,true) );
		
		}
		else if( $_SERVER['REQUEST_METHOD'] == 'PUT') {
			ekassa_info_log("METHOD ON PUT. REQUEST_URI ON $_SERVER[REQUEST_URI]");
			//REQUEST_URI ON /tese//wp-json/wc/v2/products/4524
			// /wp-json/wc/v2/products/10414/variations/10415
			if ( preg_match('/\/wp-json\/wc\/v2\/products\/\d+\z/', $_SERVER['REQUEST_URI'] ) || preg_match('/\/wp-json\/wc\/v2\/products\/\d+\/variations\/\d+\z/', $_SERVER['REQUEST_URI'] ) ) {
				//ekassa_info_log("UUDELLEEN OHJAUS");
				//Uudelleen ohjataan pyynnöt tälle lisäosalle
				$wp->request = str_replace('wp-json/wc/v2/products/', 'wp-json/wc/v2/getAllProducts/', $wp->request);
				$wp->query_vars['rest_route'] = str_replace('/wc/v2/products/', '/wc/v2/getAllProducts/', $wp->query_vars['rest_route']);
			}
			else ekassa_info_log("PUT EI OHJATA $_SERVER[REQUEST_URI]");
		}
		
		ekassa_info_log('aika ' . (round(microtime(true)*1000) - $alkuaika) );
	}
	
	// HPOS tuki
	add_action('before_woocommerce_init', function(){

		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}

	});
	
	
	/*add_filter( 'rest_pre_serve_request', function ( $served, $result, $request ) {
		if ( $request->get_route() === '/wc/v2/products' ) {
			ekassa_info_log( print_r( $result, true ) );
		}
		return $served;
	}, 10, 3 );*/
	
	
	/**
	 * Lisää asetussivu WooCommerce-valikon alle.
	 */
	add_action( 'admin_menu', 'ekassa_add_settings_page' );

	function ekassa_add_settings_page() {
		add_submenu_page(
			null, // Ei WooCommerce-valikkoon 'woocommerce',
			'Ekassa-asetukset',
			'Ekassa-asetukset',
			'manage_woocommerce',
			'ekassa-settings',
			'ekassa_render_settings_page'
		);
	}

	/**
	 * Rekisteröi asetukset.
	 */
	add_action( 'admin_init', 'ekassa_register_settings' );

	function ekassa_register_settings() {

		register_setting(
			'ekassa_settings_group',
			'ekassa_redirect_products',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'ekassa_sanitize_boolean',
				'default'           => false,
			)
		);

		add_settings_section(
			'ekassa_general_section',
			'Yleiset asetukset',
			'__return_false',
			'ekassa-settings'
		);

		add_settings_field(
			'ekassa_redirect_products',
			'Tuotteiden haun uudelleenohjaus',
			'ekassa_render_redirect_products_field',
			'ekassa-settings',
			'ekassa_general_section'
		);
		
		// Lisätieto1
		register_setting(
			'ekassa_settings_group',
			'ekassa_attribute_value1_enabled',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'ekassa_sanitize_boolean',
				'default'           => false,
			)
		);

		add_settings_field(
			'ekassa_attribute_value1_enabled',
			'Lisätieto1',
			'ekassa_render_attribute_value1_enabled_field',
			'ekassa-settings',
			'ekassa_general_section'
		);		
	}
	
	// Render Lisätieto
	function ekassa_render_attribute_value1_enabled_field() {
		$enabled = get_option( 'ekassa_attribute_value1_enabled', false );
		?>
		<label>
			<input type="checkbox"
				   name="ekassa_attribute_value1_enabled"
				   value="1"
				   <?php checked( $enabled ); ?>>
			Lisätieto1 käytössä: Lisätieto1-kenttä näkyy tuotteen tiedoissa Varasto-välilehdellä ja siirtyy E-kassaan tuotteen Lisätieto1-kenttään.
		</label>
		<?php
	}
	
	// Näytä Lisätieto1-kenttä tuotesivulla
	add_action(
		'woocommerce_product_options_inventory_product_data',
		'ekassa_render_product_attribute_value1'
	);

	function ekassa_render_product_attribute_value1() {
		if ( ! get_option( 'ekassa_attribute_value1_enabled', false ) ) {
			return;
		}

		woocommerce_wp_text_input(
			array(
				'id'    => '_ekassa_attribute_value1',
				'label' => 'Lisätieto1',
			)
		);
	}

	add_action(
		'woocommerce_admin_process_product_object',
		'ekassa_save_product_attribute_value1'
	);

	function ekassa_save_product_attribute_value1( $product ) {
		if ( ! get_option( 'ekassa_attribute_value1_enabled', false ) ) {
			return;
		}

		if ( isset( $_POST['_ekassa_attribute_value1'] ) ) {
			$product->update_meta_data(
				'_ekassa_attribute_value1',
				sanitize_text_field(
					wp_unslash( $_POST['_ekassa_attribute_value1'] )
				)
			);
		}
	}
	
// Näytä kenttä variaation tiedoissa.
add_action(
    'woocommerce_product_after_variable_attributes',
    'ekassa_render_variation_attribute_value1',
    10,
    3
);

function ekassa_render_variation_attribute_value1(
    $loop,
    $variation_data,
    $variation
) {
    if ( ! get_option( 'ekassa_attribute_value1_enabled', false ) ) {
        return;
    }

    $product = wc_get_product( $variation->ID );

    if ( ! $product ) {
        return;
    }

    woocommerce_wp_text_input(
        array(
            'id'            => 'ekassa_variation_attribute_value1_' . $loop,
            'name'          => 'ekassa_variation_attribute_value1[' . $loop . ']',
            'label'         => 'Lisätieto1',
            'value'         => $product->get_meta( '_ekassa_attribute_value1' ),
            'wrapper_class' => 'form-row form-row-full',
        )
    );
}

// Tallenna variaation arvo.
add_action(
    'woocommerce_admin_process_variation_object',
    'ekassa_save_variation_attribute_value1',
    10,
    2
);

function ekassa_save_variation_attribute_value1( $variation, $loop ) {
    if ( ! get_option( 'ekassa_attribute_value1_enabled', false ) ) {
        return;
    }

    if ( ! isset( $_POST['ekassa_variation_attribute_value1'][ $loop ] ) ) {
        return;
    }

    $value = sanitize_text_field(
        wp_unslash(
            $_POST['ekassa_variation_attribute_value1'][ $loop ]
        )
    );

    $variation->update_meta_data(
        '_ekassa_attribute_value1',
        $value
    );

    // WooCommerce tallentaa variaation tämän jälkeen.
}	

	/**
	 * Muuntaa arvon booleaniksi.
	 */
	function ekassa_sanitize_boolean( $value ) {
		return ! empty( $value );
	}

	/**
	 * Näyttää checkbox-kentän.
	 */
	function ekassa_render_redirect_products_field() {

		$enabled = (bool) get_option( 'ekassa_redirect_products', false );

		?>
		<label>
			<input
				type="checkbox"
				name="ekassa_redirect_products"
				value="1"
				<?php checked( $enabled ); ?>
			>
			Käytä tuotteiden haun uudelleenohjausta.
		</label>

		<p class="description">
			Ohjaa WooCommercen tuotteiden haun Ekassan toteutukseen.
		</p>
		<?php
	}

	/**
	 * Näyttää asetussivun.
	 */
	function ekassa_render_settings_page() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		?>
		<div class="wrap">
			<h1>Ekassa-asetukset</h1>

			<form method="post" action="options.php">

				<?php
				settings_fields( 'ekassa_settings_group' );
				do_settings_sections( 'ekassa-settings' );
				submit_button();
				?>

			</form>
		</div>
		<?php
	}
	
	/**
	 * Lisää "Asetukset"-linkin Lisäosat-sivulle.
	 */
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'ekassa_plugin_action_links' );

	function ekassa_plugin_action_links( $links ) {

		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			admin_url( 'admin.php?page=ekassa-settings' ),
			__( 'Asetukset', 'ekassa' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}	
?>