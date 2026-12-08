<?php
/*
Plugin Name: JAKIM e-Solat
Plugin URI: http://guabob.com/esolat-plugin/
Description: Display prayer times in your blog. Sometimes blogging is neglect. <a href="http://ibnuyahya.com/simple-jakim-esolat-wrapper/lang/en-us/">JAKIM wrapper</a> created by Muhammad Hanafiah
Author: Guabob	
Version: 1.0.3
Author URI: http://guabob.com/

License:

    Copyright 2011 Guabob (wp@guabob.com)

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License, version 2, as 
    published by the Free Software Foundation.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA

*/

add_action('widgets_init', 'esolat_load_widgets');
function esolat_load_widgets()
{
    register_widget('Esolat_Widget');
}

add_action('wp_head', 'esolat_load_style');
function esolat_load_style()
{
    $colors = get_option('widget_esolat-widget');
    foreach ($colors as $color) {
        if (isset($color['color']))
            echo '<link type="text/css" rel="stylesheet" media="screen" href="' . WP_PLUGIN_URL . '/e-solat/css/' . $color['color'] . '.css" />' . "\n";
    }
}

class Esolat_Widget extends WP_Widget
{

    function Esolat_Widget()
    {
        $widget_ops  = array(
            'classname' => 'esolat',
            'description' => __('Display JAKIM prayer times on your blog sidebar.', 'esolat')
        );
        $control_ops = array(
            'width' => 450,
            'height' => 350,
            'id_base' => 'esolat-widget'
        );
        $this->WP_Widget('esolat-widget', __('JAKIM e-Solat', 'esolat'), $widget_ops, $control_ops);
    }
    
    function widget($args, $instance)
    {
        extract($args);
        
        $title    = apply_filters('widget_title', $instance['title']);
        $location = $instance['location'];
        $credit   = $instance['credit'];
		$color    = $instance['color'];

        echo $before_widget;
        
        if ($title)
            echo $before_title . $title . $after_title;
        
        
        $data = file_get_contents('http://www.e-solat.gov.my/solat.php?kod=' . $location);
        $data = strip_tags($data, '<table><tr><td></td></tr></table>');
        $data = str_replace("&nbsp;", "", $data);
        
        $dom                     = new DOMDocument();
        $dom->prevservWhiteSpace = false;
        $dom->loadHTML($data);
        $trs = $dom->getElementsByTagName('tr');
        foreach ($trs as $tr) {
            $td     = $tr->getElementsByTagName('td');
            $result = array();
            foreach ($td as $row) {
                $result[] = trim($row->nodeValue);
            }
            $results[] = $result;
        }
        
        $data            = array();
        $data['kawasan'] = $results[0][0];
        $data['tarikh']  = trim($results[1][0], 'JAKIM');
        $data['kiblat']  = $results[3][1];
        $data['gmt']     = $results[2][1];
        
        $data['jadual'][$results[5][0]]    = $results[5][1];
        $data['jadual'][($results[6][0])]  = $results[6][1];
        $data['jadual'][($results[7][0])]  = $results[7][1];
        $data['jadual'][($results[8][0])]  = $results[8][1];
        $data['jadual'][($results[9][0])]  = $results[9][1];
        $data['jadual'][($results[10][0])] = $results[10][1];
        $data['jadual'][($results[11][0])] = $results[11][1];
        
        $json = json_encode($data);
        $json = json_decode($json);
		
		  echo "<ul id='e-solat'>\n";
			  echo "<li class='e-solat-lokasi'>" . $json->kawasan . "</li>\n";
			  echo "<li class='e-solat-widget'><span class='e-solat-kiblat'>" . $json->kiblat ."</span><span class='e-solat-tarikh'>" . $json->tarikh . "</span></li>\n";
			  foreach($json->jadual as $key => $row ){
				  echo "<li class='e-solat-widget'><span class='e-solat-waktu'>" . $key . "</span><span class='e-solat-masa'>" . $row . "</span></li>\n";
			  }
			  
			  if ($credit == 'yes')
			  echo "<li class='e-solat-kredit'><a class='jakim' href='http://www.e-solat.gov.my/'>JAKIM</a> <a class='guabob' href='http://guabob.com/esolat-plugin/' title='Download e-Solat Widget'>Widget e-Solat</a></li>\n";

		  echo "</ul>\n";	
        
        echo $after_widget;
    }

    function update($new_instance, $old_instance)
    {
        $instance = $old_instance;
        
        $instance['title']    = strip_tags($new_instance['title']);
        $instance['location'] = strip_tags($new_instance['location']);
        $instance['credit']   = strip_tags($new_instance['credit']);
		$instance['color']    = strip_tags($new_instance['color']);
        
        return $instance;
    }
    
    function form($instance)
    {
        $defaults = array(
            'title' => __('Waktu Solat', 'esolat'),
            'location' => __('sgr03', 'esolat'),
            'credit' => __('yes', 'esolat'),
			'color' => __('white', 'esolat'),
        );
        $instance = wp_parse_args((array) $instance, $defaults);
	?>	
		<p>
			<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php _e('Title:', 'esolat'); ?></label>
			<input id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" value="<?php echo $instance['title']; ?>" style="width:100%;" />
		</p>

		<p>
			<label for="<?php echo $this->get_field_id( 'location' ); ?>"><?php _e('Select Location:', 'esolat'); ?></label> 
			<select id="<?php echo $this->get_field_id( 'location' ); ?>" name="<?php echo $this->get_field_name( 'location' ); ?>" class="widefat" style="width:100%;">
            <optgroup label="Johor">
            <option value="jhr02"<?php if ( 'jhr02' == $instance['location'] ) echo ' selected="selected"'; ?>>Kota Tinggi, Mersing, Johor Bahru</option>
            <option value="jhr04"<?php if ( 'jhr04' == $instance['location'] ) echo ' selected="selected"'; ?>>Batu Pahat, Muar, Segamat, Gemas</option>
            <option value="jhr03"<?php if ( 'jhr03' == $instance['location'] ) echo ' selected="selected"'; ?>>Kluang dan Pontian</option>
            <option value="jhr01"<?php if ( 'jhr01' == $instance['location'] ) echo ' selected="selected"'; ?>>Pulau Aur dan Pemanggil</option>
            </optgroup>
            <optgroup label="Kedah">
            <option value="kdh06"<?php if ( 'kdh06' == $instance['location'] ) echo ' selected="selected"'; ?>>Kulim, Bandar Baharu</option>
            <option value="kdh01"<?php if ( 'kdh01' == $instance['location'] ) echo ' selected="selected"'; ?>>Baling, Sik, Padang Terap</option>
            <option value="kdh05"<?php if ( 'kdh05' == $instance['location'] ) echo ' selected="selected"'; ?>>Pendang, Kuala Muda, Yan</option>
            <option value="kdh02"<?php if ( 'kdh02' == $instance['location'] ) echo ' selected="selected"'; ?>>Kubang Pasu, Kota Setar</option>
            <option value="kdh03"<?php if ( 'kdh03' == $instance['location'] ) echo ' selected="selected"'; ?>>Puncak Gunung Jerai</option>
            <option value="kdh04"<?php if ( 'kdh04' == $instance['location'] ) echo ' selected="selected"'; ?>>Langkawi</option>
            </optgroup>
            <optgroup label="Kelantan">
            <option value="ktn03"<?php if ( 'ktn03' == $instance['location'] ) echo ' selected="selected"'; ?>>Jeli, Gua Musang (Mukim Galas, Bertam)</option>
            <option value="ktn01"<?php if ( 'ktn01' == $instance['location'] ) echo ' selected="selected"'; ?>>K.Bharu, Bachok, Pasir Puteh, Tumpat, Pasir Mas, Tnh. Merah, Machang, Kuala Krai, Mukim Chiku</option>
            </optgroup>
            <optgroup label="Melaka">
            <option value="mlk01"<?php if ( 'mlk01' == $instance['location'] ) echo ' selected="selected"'; ?>>Bandar Melaka, Alor Gajah, Jasin, Masjid Tanah, Merlimau, Nyalas</option>
            </optgroup>
            <optgroup label="Negeri Sembilan">
            <option value="ngs02"<?php if ( 'ngs02' == $instance['location'] ) echo ' selected="selected"'; ?>>Port Dickson, Seremban, Kuala Pilah, Jelebu, Rembau</option>
            <option value="ngs01"<?php if ( 'ngs01' == $instance['location'] ) echo ' selected="selected"'; ?>>Jempol, Tampin</option>
            </optgroup>
            <optgroup label="Pahang">
            <option value="phg05"<?php if ( 'phg05' == $instance['location'] ) echo ' selected="selected"'; ?>>Genting Sempah, Janda Baik, Bukit Tinggi</option>
            <option value="phg04"<?php if ( 'phg04' == $instance['location'] ) echo ' selected="selected"'; ?>>Bentong, Raub, Kuala Lipis</option>
            <option value="phg03"<?php if ( 'phg03' == $instance['location'] ) echo ' selected="selected"'; ?>>Maran, Chenor, Temerloh, Bera, Jerantut</option>
            <option value="phg06"<?php if ( 'phg06' == $instance['location'] ) echo ' selected="selected"'; ?>>Bukit Fraser, Genting Higlands, Cameron Higlands</option>
            <option value="phg02"<?php if ( 'phg02' == $instance['location'] ) echo ' selected="selected"'; ?>>Kuantan, Pekan, Rompin, Muadzam Shah</option>
            <option value="phg01"<?php if ( 'phg01' == $instance['location'] ) echo ' selected="selected"'; ?>>Pulau Tioman</option>
            </optgroup>
            <optgroup label="Perak">
            <option value="prk07"<?php if ( 'prk07' == $instance['location'] ) echo ' selected="selected"'; ?>>Bukit Larut</option>
            <option value="prk02"<?php if ( 'prk02' == $instance['location'] ) echo ' selected="selected"'; ?>>Ipoh, Batu Gajah, Kampar, Sg. Siput dan Kuala Kangsar</option>
            <option value="prk01"<?php if ( 'prk01' == $instance['location'] ) echo ' selected="selected"'; ?>>Tapah,Slim River dan Tanjung Malim</option>
            <option value="prk03"<?php if ( 'prk03' == $instance['location'] ) echo ' selected="selected"'; ?>>Pengkalan Hulu, Grik dan Lenggong</option>
            <option value="prk04"<?php if ( 'prk04' == $instance['location'] ) echo ' selected="selected"'; ?>>Temengor dan Belum</option>
            <option value="prk05"<?php if ( 'prk05' == $instance['location'] ) echo ' selected="selected"'; ?>>Teluk Intan, Bagan Datoh, Kg.Gajah,Sri Iskandar, Beruas,Parit,Lumut,Setiawan dan Pulau Pangkor</option>
            <option value="prk06"<?php if ( 'prk06' == $instance['location'] ) echo ' selected="selected"'; ?>>Selama, Taiping, Bagan Serai dan Parit Buntar</option>
            </optgroup>
            <optgroup label="Perlis">
            <option value="pls01"<?php if ( 'pls01' == $instance['location'] ) echo ' selected="selected"'; ?>>Kangar, Padang Besar, Arau</option>
            </optgroup>
            <optgroup label="Pulau Pinang">
            <option value="png01"<?php if ( 'png01' == $instance['location'] ) echo ' selected="selected"'; ?>>Seluruh Negeri Pulau Pinang</option>
            </optgroup>
            <optgroup label="Sabah">
            <option value="sbh01"<?php if ( 'sbh01' == $instance['location'] ) echo ' selected="selected"'; ?>>Sandakan, Bdr. Bkt. Garam, Semawang, Temanggong, Tambisan</option>
            <option value="sbh02"<?php if ( 'sbh02' == $instance['location'] ) echo ' selected="selected"'; ?>>Pinangah, Terusan, Beluran, Kuamut, Telupit</option>
            <option value="sbh03"<?php if ( 'sbh03' == $instance['location'] ) echo ' selected="selected"'; ?>>Lahad Datu, Kunak, Silabukan, Tungku, Sahabat, Semporna</option>
            <option value="sbh04"<?php if ( 'sbh04' == $instance['location'] ) echo ' selected="selected"'; ?>>Tawau, Balong, Merotai, Kalabakan</option>
            <option value="sbh05"<?php if ( 'sbh05' == $instance['location'] ) echo ' selected="selected"'; ?>>Kudat, Kota Marudu, Pitas, Pulau Banggi</option>
            <option value="sbh06"<?php if ( 'sbh06' == $instance['location'] ) echo ' selected="selected"'; ?>>Gunung Kinabalu</option>
            <option value="sbh07"<?php if ( 'sbh07' == $instance['location'] ) echo ' selected="selected"'; ?>>Papar, Ranau, Kota Belud, Tuaran, Penampang, Kota Kinabalu</option>
            <option value="sbh08"<?php if ( 'sbh08' == $instance['location'] ) echo ' selected="selected"'; ?>>Pensiangan, Keningau, Tambunan, Nabawan</option>
            <option value="sbh09"<?php if ( 'sbh09' == $instance['location'] ) echo ' selected="selected"'; ?>>Sipitang, Membakut, Beaufort, Kuala Penyu, Weston, Tenom, Long Pa Sia</option>
            </optgroup>
            <optgroup label="Sarawak">
            <option value="swk01"<?php if ( 'swk01' == $instance['location'] ) echo ' selected="selected"'; ?>>Limbang, Sundar, Terusan, Lawas</option>
            <option value="swk02"<?php if ( 'swk02' == $instance['location'] ) echo ' selected="selected"'; ?>>Niah, Belaga, Sibuti, Miri, Bekenu, Marudi</option>
            <option value="swk03"<?php if ( 'swk03' == $instance['location'] ) echo ' selected="selected"'; ?>>Song, Belingan, Sebauh, Bintulu, Tatau, Kapit</option>
            <option value="swk04"<?php if ( 'swk04' == $instance['location'] ) echo ' selected="selected"'; ?>>Igan, Kanowit, Sibu, Dalat, Oya</option>
            <option value="swk05"<?php if ( 'swk05' == $instance['location'] ) echo ' selected="selected"'; ?>>Belawai, Matu, Daro, Sarikei, Julau, Bitangor, Rajang</option>
            <option value="swk06"><?php if ( 'swk06' == $instance['location'] ) echo ' selected="selected"'; ?>Kabong, Lingga, Sri Aman, Engkelili, Betong, Spaoh, Pusa, Saratok, Roban, Debak</option>
            <option value="swk07"<?php if ( 'swk07' == $instance['location'] ) echo ' selected="selected"'; ?>>Samarahan, Simunjan, Serian, Sebuyau, Meludam</option>
            <option value="swk08"<?php if ( 'swk08' == $instance['location'] ) echo ' selected="selected"'; ?>>Kuching, Bau, Lundu,Sematan</option>
            </optgroup>
            <optgroup label="Selangor &amp; Wilayah Persekutuan">
            <option value="sgr01"<?php if ( 'sgr01' == $instance['location'] ) echo ' selected="selected"'; ?>>Gombak, H.Selangor, Rawang, H.Langat, Sepang, Petaling, S.Alam</option>
            <option value="sgr02"<?php if ( 'sgr02' == $instance['location'] ) echo ' selected="selected"'; ?>>Sabak Bernam, Kuala Selangor, Klang, Kuala Langat</option>
            <option value="sgr03"<?php if ( 'sgr03' == $instance['location'] ) echo ' selected="selected"'; ?>>Kuala Lumpur</option>
            <option value="sgr04"<?php if ( 'sgr04' == $instance['location'] ) echo ' selected="selected"'; ?>>Putrajaya</option>
            </optgroup>
            <optgroup label="Terengganu">
            <option value="trg01"<?php if ( 'trg01' == $instance['location'] ) echo ' selected="selected"'; ?>>Kuala Terengganu, Marang</option>
            <option value="trg04"<?php if ( 'trg04' == $instance['location'] ) echo ' selected="selected"'; ?>>Kemaman Dungun</option>
            <option value="trg03"<?php if ( 'trg03' == $instance['location'] ) echo ' selected="selected"'; ?>>Hulu Terengganu</option>
            <option value="trg02"<?php if ( 'trg02' == $instance['location'] ) echo ' selected="selected"'; ?>>Besut, Setiu</option>
            </optgroup>
            <optgroup label="Wilayah Persekutuan Labuan">
            <option value="wly02"<?php if ( 'wly02' == $instance['location'] ) echo ' selected="selected"'; ?>>Labuan</option>
            </optgroup>            
			</select>
		</p>

		<p>
			<label for="<?php echo $this->get_field_id( 'color' ); ?>"><?php _e('Select Color:', 'esolat'); ?></label> 
			<select id="<?php echo $this->get_field_id( 'color' ); ?>" name="<?php echo $this->get_field_name( 'color' ); ?>" class="widefat" style="width:100%;">
            <option value="white" <?php if ( 'white' == $instance['color'] ) echo ' selected="selected"'; ?>>White</option>
            <option value="green"<?php if ( 'green' == $instance['color'] ) echo ' selected="selected"'; ?>>Green</option>
            <option value="blue"<?php if ( 'blue' == $instance['color'] ) echo ' selected="selected"'; ?>>Blue</option>
            <option value="gray"<?php if ( 'gray' == $instance['color'] ) echo ' selected="selected"'; ?>>Gray</option>
            <option value="black"<?php if ( 'black' == $instance['color'] ) echo ' selected="selected"'; ?>>Black</option>
            <option value="orange"<?php if ( 'orange' == $instance['color'] ) echo ' selected="selected"'; ?>>Orange</option>
            <option value="pink"<?php if ( 'pink' == $instance['color'] ) echo ' selected="selected"'; ?>>Pink</option>
			</select>
		</p>

		<p>
			<label for="<?php echo $this->get_field_id( 'credit' ); ?>"><?php _e('Show Credit?:', 'esolat'); ?></label> 
			<select id="<?php echo $this->get_field_id( 'credit' ); ?>" name="<?php echo $this->get_field_name( 'credit' ); ?>" class="widefat" style="width:100%;">
            <option value="yes"<?php if ( 'yes' == $instance['credit'] ) echo ' selected="selected"'; ?>>Yes</option>
            <option value="no"<?php if ( 'no' == $instance['credit'] ) echo ' selected="selected"'; ?>>No</option>
			</select>
		</p>
        
	<?php
    }
}

?>