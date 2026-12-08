<?php
//ver1.14
if( !defined('ABSPATH') ) exit;
function zipaddr_jp_forms($input,$keyword){
	$output= $input;
	$result= strstr($output,$keyword);            // forms
	if( !empty($result) ){                        // formsキーワードチェック
		if( preg_match('/<form[\s\S]*?<\/form>/ui', $output, $matches) ){
			if( !empty($matches) && count($matches) == 1 ){
				$output= zipaddr_jp_forms_change($matches[0],$output,$keyword);
	}	}	}
	return $output;
}
function zipaddr_jp_forms_change($matches,$input, $keyword){
	$output= $input;
	$fdt= "<table";
	$fdl= "<p><label";
	$fdd= "<dl";
	$fdp= "<p>";
	$fds= '<div class="wp-block-snow-monkey-forms-item smf-item';
	$cf7= "_wpcf7_version";
	$key1=  strstr($matches, $fdt);               // <table
	$key2=  strstr($matches, $fdl);               // <p><label
	$key3=  strstr($matches, $fdd);               // <dl
	$key9=  strstr($matches, $fdp);               // <p>
	$keys=  strstr($matches, $fds);               // snow-monkey
	$keyc= "";
	if( $keyword == $cf7 ){                       // cf7_check
		$ptrn=array();
		$ptrn[0]= '<div class="form-row">';
		$ptrn[1]= '<div class="form-item">';
		$ptrn[2]= '<div class="contact-row">';
		$ptrn[3]= '<div class="contact-item">';
		$ptrn[4]= '<div class="form_row">';
		$keyc= zipaddr_jp_forms_cf7_check($ptrn,$matches);
	}
	if( $keyword == $cf7 && $keyc!="" ){          // cf7_専用仕様
		$ans= zipaddr_jp_forms_tag(ZIPADDR_JP_BURA,"div");
		 if( $keyc=="0" ) $output= preg_replace('/<div class="form-row">/',    $ans."\n".$ptrn[0], $output,1);
	else if( $keyc=="1" ) $output= preg_replace('/<div class="form-item">/',   $ans."\n".$ptrn[1], $output,1);
	else if( $keyc=="2" ) $output= preg_replace('/<div class="contact-row">/', $ans."\n".$ptrn[2], $output,1);
	else if( $keyc=="3" ) $output= preg_replace('/<div class="contact-item">/',$ans."\n".$ptrn[3], $output,1);
	else if( $keyc=="4" ) $output= preg_replace('/<div class="form_row">/',    $ans."\n".$ptrn[4], $output,1);
	}
//cf7メインで5件程度対応
	else
	if( !empty($keys) ){                          // snow-monkey
		$output= zipaddr_jp_forms_smf($fds,$output);
	}
	else
	if( !empty($key1) ){                          // <table
		if( preg_match('/<table[\s\S]*?<\/table>/ui', $matches, $tablea) ){
			if( !empty($tablea) && count($tablea)> 0 ){
				$array= explode("</tr>",$tablea[0]);
				if( count($array) > 0 ) $output= zipaddr_jp_forms_table($array[0],$output);
	}	}	}
	else
	if( !empty($key2) ){                          // <p><labelの先頭にセットする
		$ans= zipaddr_jp_forms_tag(ZIPADDR_JP_BURA,"p");
		$output= preg_replace('/<p><label/',$ans."\n".$fdl, $output,1);
	}
	else
	if( !empty($key3) ){                          // <dlの先頭にセットする
		$ans=  zipaddr_jp_forms_tag(ZIPADDR_JP_BURM,"dt");
		$ans.= zipaddr_jp_forms_tag(ZIPADDR_JP_BURA,"dd");
		$ans=  zipaddr_jp_forms_tag($ans,"dl");
		$output= preg_replace('/<dl/',      $ans."\n".$fdd, $output,1);
	}
	else
	if( !empty($key9) ){                          // <p>の先頭にセットする
		$ans= zipaddr_jp_forms_tag(ZIPADDR_JP_BURA,"p");
		$output= preg_replace('/<p>/',      $ans."\n".$fdp, $output,1);
	}
	return $output;
}
function zipaddr_jp_forms_table($array,$input){
	$output= $input;
	$style= ' style="text-align:center;">';       // style
	$cnth= substr_count($array, "<th");
	$cntd= substr_count($array, "<td");
	$cnth2=substr_count($array, '<th colspan="2"');
	$cntd2=substr_count($array, '<td colspan="2"');
	if( $cnth2>0 || $cntd2>0 ) $cnt= $cnth2 * 2 + $cntd2 * 2;
	else $cnt= $cnth + $cntd;
	$ans= "";
	if( $cnt == 2 ) $ans.= '<td'.$style.ZIPADDR_JP_BURM.'</td>';
	if( 1 <= $cnt && $cnt <= 2 ){
		$ans.= zipaddr_jp_forms_tag(ZIPADDR_JP_BURA,"td");
		$ans=  zipaddr_jp_forms_tag($ans,"tr");
		$output= preg_replace("/<tr/", $ans."\n<tr", $output,1);
	}
	return $output;
}
function zipaddr_jp_forms_cf7_check($ptrn,$matches){
	$keyc= "";
	for( $i=0;$i<count($ptrn);$i++ ){
		$ret= strstr($matches, $ptrn[$i]);
		if( $ret != "" ) {$keyc=$i; break;}
	}
	return $keyc;
}
function zipaddr_jp_forms_smf($fds,$input){
	$output= $input;
	$snowm= $fds.'">';
	$snowm.='<div class="smf-item__col smf-item__col--label">';
	$snowm.='<div class="smf-item__label">aaa</div></div>';
	$snowm.='<div class="smf-item__col smf-item__col--controls">';
	$snowm.='<div class="smf-item__controls">nnnbbb</div></div></div>';
	$ans= str_replace("aaa",ZIPADDR_JP_BURM,$snowm);
	$ans= str_replace("bbb",ZIPADDR_JP_BURA,$ans);
	$ans= str_replace("nnn", "\n",          $ans);
	$output= preg_replace('/<div class="wp-block-snow-monkey-forms-item smf-item/', $ans."\n".$fds, $output,1);
	return $output;
}
function zipaddr_jp_forms_tag($data,$tag){
	$ans= "<".$tag.">".$data."</".$tag.">";       // <tag>xxxxx</tag>
	return $ans;
}
?>
