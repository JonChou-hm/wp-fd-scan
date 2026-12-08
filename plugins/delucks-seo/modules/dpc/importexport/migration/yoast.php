<?php

class DPC_Module_Dpc_Importexport_Migration_Yoast {

	var $adapterKey			= 'yoast';
	var $adapterDirectory	= 'wordpress-seo';
	var $adapterName		= '';
	var $adapterVersion		= '1.0';
	var $dpc				= null;
	var $optionSettings		= array();
	var $migrationCount		= array();
	var $srcValueState		= null;

	function __construct(&$dpc){
		$this->dpc = $dpc;
		$this->getFields();
		$this->adapterName = esc_html__('Yoast SEO', 'delucks-seo');
	}

	function migrationDone(){
	    $this->dpc->activateModule('basic_metadata');
	    $this->dpc->activateModule('basic_sitemaps');
	    $this->dpc->activateModule('basic_statistics');
	    $this->dpc->activateModule('basic_urls');
	}

	function showWizard($step = 'wizard'){
		$this->dpc->parseSettingsByXml(dirname(__FILE__) . '/'.$this->adapterKey.'.xml', $step, false, true);
	}

	function getFields($index = false){
		$cpt = $this->dpc->oFunctions->getCustomPostTypes('attachment');

		if(!count($this->optionSettings)){
			/**
			 * Post Types
			 * @todo: Books CPT fehlt
			 */
			foreach($cpt as $k => $v){
			    $this->optionSettings['basic_sitemaps'][] 			= array('module_name' => esc_html__('Sitemaps', 'delucks-seo'), 'module' => 'basic_sitemaps', 'src_key' => 'wpseo_xml', 'src_field' => 'post_types-'.$v['name'].'-not_in_sitemap', 'dest_field' => 'default][cpt]['.$v['name'].'][status', 'label' =>  esc_html__('Include type', 'delucks-seo').': '.esc_html__($v['label'], 'delucks-seo'));
			}

			$this->optionSettings['basic_metadata'][] 				= array('module_name' => esc_html__('Metadata', 'delucks-seo'), 'module' => 'basic_metadata', 'src_key' => 'wpseo', 'src_field' => 'alexaverify', 'dest_field' => 'verify][alexa', 'label' => esc_html__('Verify website', 'delucks-seo').': Alexa');
			$this->optionSettings['basic_metadata'][] 				= array('module_name' => esc_html__('Metadata', 'delucks-seo'), 'module' => 'basic_metadata', 'src_key' => 'wpseo', 'src_field' => 'msverify', 'dest_field' => 'verify][bing', 'label' => esc_html__('Verify website', 'delucks-seo').': Bing');
			$this->optionSettings['basic_metadata'][] 				= array('module_name' => esc_html__('Metadata', 'delucks-seo'), 'module' => 'basic_metadata', 'src_key' => 'wpseo', 'src_field' => 'googleverify', 'dest_field' => 'verify][google', 'label' => esc_html__('Verify website', 'delucks-seo').': Google+');
			$this->optionSettings['basic_metadata'][] 				= array('module_name' => esc_html__('Metadata', 'delucks-seo'), 'module' => 'basic_metadata', 'src_key' => 'wpseo', 'src_field' => 'pinterestverify', 'dest_field' => 'verify][pinterest', 'label' => esc_html__('Verify website', 'delucks-seo').': Pinterest');
			$this->optionSettings['basic_urls'][] 					= array('module_name' => esc_html__('URL optimization', 'delucks-seo'), 'module' => 'basic_urls', 'src_key' => 'wpseo_permalinks', 	'src_field' => 'cleanslugs', 'dest_field' => 'stopwords', 'label' => esc_html__('Remove stopwords from urls', 'delucks-seo'));
			$this->optionSettings['basic_urls'][] 					= array('module_name' => esc_html__('URL optimization', 'delucks-seo'), 'module' => 'basic_urls', 'src_key' => 'wpseo_permalinks', 	'src_field' => 'force_transport', 'dest_field' => 'forceSSL', 'label' => esc_html__('Force encrypted connection', 'delucks-seo'));
			$this->optionSettings['professional_microdata'][] 		= array('module_name' => esc_html__('Microdata', 'delucks-seo'), 'module' => 'professional_microdata', 'src_key' => 'wpseo_social', 'src_field' => 'facebook_site', 'dest_field' => 'facebookUrl', 'label' => esc_html__('Social metatag', 'delucks-seo').': Facebook');
			$this->optionSettings['professional_microdata'][] 		= array('module_name' => esc_html__('Microdata', 'delucks-seo'), 'module' => 'professional_microdata', 'src_key' => 'wpseo_social', 'src_field' => 'plus-publisher',	'dest_field' => 'googleUrl', 'label' => esc_html__('Social metatag', 'delucks-seo').': Google+');
			$this->optionSettings['professional_microdata'][] 		= array('module_name' => esc_html__('Microdata', 'delucks-seo'), 'module' => 'professional_microdata', 'src_key' => 'wpseo_social', 'src_field' => 'x_site', 'dest_field' => 'xname', 'label' => esc_html__('Social metatag', 'delucks-seo').': X');
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-sep', 'dest_field' => 'de][seperator', 'label' => esc_html__('Delimiter', 'delucks-seo'));
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-home', 'dest_field' => 'de][homeText', 'label' => esc_html__('Frontpage text', 'delucks-seo'));
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-prefix', 'dest_field' => 'de][prefixBefore',	'label' => esc_html__('Prefix', 'delucks-seo').': '.esc_html__('Before breadcrumbs', 'delucks-seo'));
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-archiveprefix', 'dest_field' => 'de][prefixArchive', 'label' => esc_html__('Prefix', 'delucks-seo').': '.esc_html__('Before archive', 'delucks-seo'));
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-searchprefix', 'dest_field' => 'de][prefixSearch', 'label' => esc_html__('Prefix', 'delucks-seo').': '.esc_html__('Search result pages', 'delucks-seo'));
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-404crumb', 'dest_field' => 'de][prefixNotFound', 'label' => esc_html__('Prefix', 'delucks-seo').': '.esc_html__('404 pages', 'delucks-seo'));
			$this->optionSettings['professional_breadcrumbs'][] 	= array('module_name' => esc_html__('Breadcrumbs', 'delucks-seo'), 'module' => 'professional_breadcrumbs', 'src_key' => 'wpseo_internallinks', 'src_field' => 'breadcrumbs-boldlast', 'dest_field' => 'lastBold', 'label' => esc_html__('Show last page in bold', 'delucks-seo'));
		}

		if($index){
			return $this->optionSettings[$index];
		} else {
			$data = array();
			foreach($this->optionSettings as $module => $sdata){
				foreach($sdata as $k => $field){
					$sdata[$k]['module'] = $module;
				}
				$data = array_merge($data, $sdata);
			}

			return $data;
		}
	}

	function getFormdata(){
		if(isset($_REQUEST['dpc']['dpc_importexport_migration_'.$this->adapterKey])){
			return $_REQUEST['dpc']['dpc_importexport_migration_'.$this->adapterKey];
		}
		return false;
	}

	function migrate(){
		if(is_array($formdata = $this->getFormdata())){
			if(isset($formdata['settings'])){ //settings
				foreach($this->getFields() as $k => $data){
					$migrate = false;
					if(!isset($formdata[$data['module']])){
						continue;
					}

					if(!strpos($data['dest_field'], '][')){
						if(isset($formdata[$data['module']]) && isset($formdata[$data['module']][$data['dest_field']])) {
							$migrate = true;
						}
					} else {
						$temp = &$formdata[$data['module']];
						foreach($parts = explode('][', $data['dest_field']) as $i => $key) {
							if(!isset($temp[$key])){
								continue;
							} else {
								$temp = &$temp[$key];
								if($i+1 == count($parts)){
									$migrate = true;
								}
							}
						}
					}

					if(!$migrate) continue;
					if(!isset($this) && isset($this->migrationCount[esc_html__($data['module_name'], 'delucks-seo')])){
					    $this->migrationCount[esc_html__($data['module_name'], 'delucks-seo')] = 0;
					}
					$this->migrationCount[esc_html__($data['module_name'], 'delucks-seo')] = $this->migrationCount[esc_html__($data['module_name'], 'delucks-seo')] +1; //count for success area
					$destSettings 	= $this->dpc->getModuleSettings($data['module']);
					$srcValue		= $this->modifyValue($data['dest_field'], $this->getSrcValue($data['src_field'], $data['src_key']));
					$destSettings	= $this->setValueToDestSettings($destSettings, $data['dest_field'], $srcValue);
					update_option('dpc_'.$data['module'], $destSettings);

				}
			}

			if(isset($formdata['metadata'])){ //metadata
			    $this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] = 0;
				global $wpdb;
				$sql = "SELECT `ID` FROM $wpdb->posts WHERE `post_type` IN('".join("','",get_post_types(array('public' => true)))."') AND `post_type` NOT IN('".join("','",array('attachment', 'revision'))."') AND `post_status` NOT IN('".join("','",array('auto-draft', 'trash'))."')";
				$posts = $wpdb->get_results($wpdb->prepare($sql), ARRAY_A);

				foreach($posts as $id){
					if(isset($formdata['metadata']['focus_keyword'])){
						$focusKeyword = get_post_meta($id['ID'], '_yoast_wpseo_focuskw', true);
						if((isset($formdata['metadata']['focus_keyword']) && !empty($focusKeyword)) || !isset($formdata['metadata']['skip_empty'])){
							$keyword		= '';
							$keywordList	= explode(',', $focusKeyword);

							if(count($keywordList)){
								foreach($keywordList as $k => $v){
									$keywordList[$k] = trim($v);
								}
								$keyword = array_shift($keywordList);
							}

							update_post_meta($id['ID'], '_dpc-keyword', $keyword);
							update_post_meta($id['ID'], '_dpc-keyword-list', $keywordList);
							$this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] = $this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] +1; //count for success area
						}
					}

					if(isset($formdata['metadata']['seo_title'])){
						$title = get_post_meta($id['ID'], '_yoast_wpseo_title', true);
						if((isset($formdata['metadata']['seo_title']) && !empty($title)) || !isset($formdata['metadata']['skip_empty'])){
							update_post_meta($id['ID'], '_dpc-meta-title', $title);
							$this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] = $this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] +1; //count for success area
						}
					}


					if(isset($formdata['metadata']['meta_description'])){
						$metaDescription = get_post_meta($id['ID'], '_yoast_wpseo_metadesc', true);
						if((isset($formdata['metadata']['meta_description']) && !empty($metaDescription)) || !isset($formdata['metadata']['skip_empty'])){
							update_post_meta($id['ID'], '_dpc-meta-description', $metaDescription);
							$this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] = $this->migrationCount[esc_html__('Metadata fields', 'delucks-seo')] +1; //count for success area
						}
					}
				}
			}

			$this->dpc->parseSettingsByXml(dirname(__FILE__) . '/'.$this->adapterKey.'.xml', 'success', false, true);
			add_action('init', array($this, 'migrationDone'));
		}
		die();
	}

	function modifyValue($destField, $value){
		switch($destField){
			case 'forceSSL':
				if($value == 'https'){
					$value = 'on';
				} else {
					$value = null;
				}
				break;
			case 'default][cpt][post][status':
			case 'default][cpt][page][status':
				if($value == 1){
					$value = null;
				} else {
					$value = 'on';
				}

				break;
		}
		return $value;
	}

	function setValueToDestSettings(array $dest, $destField, $value){
		if(strpos($destField, '][') !== false){
			$temp = &$dest;
			foreach(explode('][', $destField) as $key) {
			    $temp = &$temp[$key];
			}
			$temp = $value;

			unset($temp);
			return $dest;
		}
		$dest[$destField] = $value;

		if($value == null){
			unset($dest[$destField]);
		}

		return $dest;
	}

	function getSrcValue($optionField, $optionKey = false){
		if($optionKey){
			$data = get_option($optionKey);
			if(isset($data[$optionField])){
				return $data[$optionField];
			}
			return '';

		}
		return get_option($optionField);
	}

	function getMigrationCount(){
		$data = array();
		foreach($this->migrationCount as $module => $count){
			$data[] = array('module' => $module, 'count' => $count);
		}
		return $data;
	}

}