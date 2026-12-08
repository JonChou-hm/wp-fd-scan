<?php
/**
 * @package 盛大云附件
 * @version 1.0
 */
/*
Plugin Name: 盛大云附件
Plugin URI: "http://mawenjian.net/p/986.html"
Description: 使用盛大云存储ECS作为附件存储空间。This is a plugin that used GrandCloud Storage for attachments remote saving.
Author: 马文建(Wenjian Ma)
Version: 1.0
Author URI: http://mawenjian.net/
*/


if ( !defined('WP_PLUGIN_URL') )
	define( 'WP_PLUGIN_URL', WP_CONTENT_URL . '/plugins' );                           //  plugin url

define('ECS_BASENAME', plugin_basename(__FILE__));
define('ECS_BASEFOLDER', plugin_basename(dirname(__FILE__)));
define('ECS_FILENAME', str_replace(DFM_BASEFOLDER.'/', '', plugin_basename(__FILE__)));

// 初始化选项
register_activation_hook(__FILE__, 'ecs_set_options');

/**
 * 初始化选项
 */
function ecs_set_options() {
    $options = array(
        'bucket' => "",
        'ak' => "",
    	'sk' => "",
		'addr' => "",
		'nolocalsaving' => ""
    );
    
    add_option('ecs_options', $options, '', 'yes');
}


function ecs_admin_warnings() {
    $ecs_options = get_option('ecs_options', TRUE);

    $ecs_bucket = attribute_escape($ecs_options['bucket']);
	if ( !$ecs_options['bucket'] && !isset($_POST['submit']) ) {
		function ecs_warning() {
			echo "
			<div id='ecs-warning' class='updated fade'><p><strong>".__('ECS is almost ready.')."</strong> ".sprintf(__('You must <a href="%1$s">enter your ECS Bucket </a> for it to work.'), "options-general.php?page=" . ECS_BASEFOLDER . "/ecs-support.php")."</p></div>
			";
		}
		add_action('admin_notices', 'ecs_warning');
		return;
	} 
}
ecs_admin_warnings();

//上传函数
function _ecs_file_upload( $object , $file , $content_type=NULL){
	require_once('GrandCloudStorage.php');
	
	//获取WP配置信息
	$ecs_options = get_option('ecs_options', TRUE);
    $ecs_bucket = attribute_escape($ecs_options['bucket']);
	$ecs_ak = attribute_escape($ecs_options['ak']);
	$ecs_sk = attribute_escape($ecs_options['sk']);
	$ecs_addr = attribute_escape($ecs_options['addr']);

	//实例化存储对象
	if(!is_object($storage))
		$storage = new GrandCloudStorage($ecs_addr);
	$storage ->set_key_secret($ecs_ak, $ecs_sk);
	$storage->set_bucket($ecs_bucket);
	//上传原始文件
	//$opt['Expires'] = 'access plus 1 years';
	$content_meta = null;
	$storage->put_object( $object, $file, $content_meta, $content_type );

	return TRUE;
}

//删除本地文件
function _ecs_delete_local_file($file){
	try{
	  //文件不存在
		if(!@file_exists($file))
			return TRUE;
		//删除文件
		if(!@unlink($file))
			return FALSE;
		return TRUE;
	}
	catch(Exception $ex){
		return FALSE;
	}
}

/**
 * 上传所有文件到服务器，没有删除本地文件
*  @static
 * @param $metadata from function wp_generate_attachment_metadata
 * @return array
 */
function ecs_upload_images($metadata)
{	
	//判断是否为图片文件，不是则返回
	if(!defined('ECS_ISIMG'))
		return $metadata;
	//获取上传路径
	$wp_upload_dir = wp_upload_dir();
	$ecs_options = get_option('ecs_options', TRUE);
	$ecs_nolocalsaving = (attribute_escape($ecs_options['nolocalsaving'])=='true') ? true : false;

	$upload_path = get_option('upload_path');
	if($upload_path == '.' ){
		$upload_path = '';
		$object = $metadata['file'];
	}
	else{
		$upload_path = trim($upload_path,'/');
		$object = ltrim($upload_path.'/'.$metadata['file'],'/');
	}
	
	//上传原始文件
	$file = $wp_upload_dir['basedir'].'/'.$metadata['file'];
	_ecs_file_upload ( $object, $file);
	
	//如果不在本地保存，则删除
	if($ecs_nolocalsaving)
		_ecs_delete_local_file($file);

	//上传小尺寸文件
	if (isset($metadata['sizes']) && count($metadata['sizes']) > 0)
	{
		//there may be duplicated filenames,so ....
		foreach ($metadata['sizes'] as $val)
		{
			$object = ltrim( $upload_path.$wp_upload_dir['subdir'].'/'.$val['file'] , '/' );
			$file = $wp_upload_dir['path'].'/'.$val['file'];
			$content_type = $val['mime-type'];
			_ecs_file_upload ( $object, $file, $content_type );
			
			//如果不在本地保存，则删除
			if($ecs_nolocalsaving)
				_ecs_delete_local_file($file);

		}
	}
	return $metadata;
}
//生成缩略图后立即上传生成的文件
add_filter('wp_generate_attachment_metadata', 'ecs_upload_images', 999);

/**
 * 上传附件
 * @param $data
 * @return array()
 */
function mv_attachments_to_ecs($data) {
	$type = $data['type'];
	//如果是图片则不必上传
	if( substr_count($type,"image/")>0 ){
		define("ECS_ISIMG",true);
		return $data;
	}
	//获取上传路径
	$wp_upload_dir = wp_upload_dir();
	$upload_path = get_option('upload_path');
	$upload_url_path = get_option('upload_url_path');
	$ecs_options = get_option('ecs_options', TRUE);
	$ecs_nolocalsaving = (attribute_escape($ecs_options['nolocalsaving'])=='true') ? true : false;
	if($upload_path == '.' )
		$upload_path='';
	else
		$upload_path = trim($upload_path,'/');
	
	//上传原始文件
	$object = trim($upload_path.$wp_upload_dir['subdir'],'/') .'/' . basename($data['file']);
	$file = $data['file'];
	_ecs_file_upload ( $object, $file, $type);
	
	/*/如果不在本地保存，则删除*/
	if($ecs_nolocalsaving){
		_ecs_delete_local_file($file);
	}
	return $data;
}

add_filter('wp_handle_upload', 'mv_attachments_to_ecs');


/**
 * 删除远程服务器上的单个文件
 * @static
 * @param $file
 * @return $file
 */
function ecs_delete_remote_file($file)
{	
	require_once('GrandCloudStorage.php');
	
	//获取WP配置信息
	$ecs_options = get_option('ecs_options', TRUE);
    $ecs_bucket = attribute_escape($ecs_options['bucket']);
	$ecs_ak = attribute_escape($ecs_options['ak']);
	$ecs_sk = attribute_escape($ecs_options['sk']);
	$ecs_addr = attribute_escape($ecs_options['addr']);
	
	//获取保存路径
	$upload_path = get_option('upload_path');
	if($upload_path == '.' )
		$upload_path='';
	else
		$upload_path = trim($upload_path,'/');
	
	//获取上传路径
	$wp_upload_dir = wp_upload_dir();
	
	$del_file = str_replace($wp_upload_dir['basedir'],'',$file);
	$del_file = ltrim( str_replace('./','',$del_file), '/');
	if( $upload_path != '' )
		$del_file = $upload_path .'/'. $del_file;
	
	//实例化存储对象
	try{
		if(!is_object($storage))
			$storage = new GrandCloudStorage($ecs_addr);
		$storage ->set_key_secret($ecs_ak, $ecs_sk);
		$storage->set_bucket($ecs_bucket);
		//删除文件
		$storage->delete_object( $del_file );
	}catch(Exception $ex){}

	return $file;
}

//删除远程附件
add_action('wp_delete_file', 'ecs_delete_remote_file');

function ecs_plugin_action_links( $links, $file ) {
	if ( $file == plugin_basename( dirname(__FILE__).'/ecs-support.php' ) ) {
		$links[] = '<a href="options-general.php?page=' . ECS_BASEFOLDER . '/ecs-support.php">'.__('Settings').'</a>';
	}

	return $links;
}

add_filter( 'plugin_action_links', 'ecs_plugin_action_links', 10, 2 );

function ecs_add_setting_page() {
    add_options_page('ECS Setting', 'ECS Setting', 8, __FILE__, 'ecs_setting_page');
}

add_action('admin_menu', 'ecs_add_setting_page');

function ecs_setting_page() {

	$options = array();
	if($_POST['bucket']) {
		$options['bucket'] = trim(stripslashes($_POST['bucket']));
	}
	if($_POST['ak']) {
		$options['ak'] = trim(stripslashes($_POST['ak']));
	}
	if($_POST['sk']) {
		$options['sk'] = trim(stripslashes($_POST['sk']));
	}
	if($_POST['addr']) {
		$options['addr'] = trim(stripslashes($_POST['addr']));
	}
	if($_POST['nolocalsaving']) {
		$options['nolocalsaving'] = (isset($_POST['nolocalsaving']))?'true':'false';
	}
	
	//检查AK/SK是否有该Bucket的管理权限
	$flag = 1;
	if($_POST['bucket']&&$_POST['ak']&&$_POST['sk']&&$_POST['addr']){
		require_once('GrandCloudStorage.php');
		$flag = 0;
		$storage = new GrandCloudStorage($options['addr']);
		$storage ->set_key_secret( $options['ak'], $options['sk'] );
		$buckets = $storage->get_allbuckets();
		foreach ($buckets as $bucket){
			$bucket_name = $bucket->get_name();
			if( $bucket_name != $options['bucket'] )
				continue;
			else{
				$flag = 1; break;
			}
		}
	}

	if($options !== array() ){
	
		update_option('ecs_options', $options);
		update_option('upload_path', trim(stripslashes($_POST['upload_path'])) );
		update_option('upload_url_path', trim(stripslashes($_POST['upload_url_path'])) );
        
?>
<div class="updated"><p><strong>设置已保存！<?php if($flag==0) echo '<span style="color:#F00">注意，您的AK/SK没有管理该Bucket的权限，因此不能正常使用！</span>'; ?></strong></p></div>
<?php
    }

    $ecs_options = get_option('ecs_options', TRUE);
	$upload_path = get_option('upload_path');
	$upload_url_path = get_option('upload_url_path');

    $ecs_bucket = attribute_escape($ecs_options['bucket']);
    $ecs_ak = attribute_escape($ecs_options['ak']);
    $ecs_sk = attribute_escape($ecs_options['sk']);
	$ecs_addr = attribute_escape($ecs_options['addr']);
	
	$ecs_nolocalsaving = attribute_escape($ecs_options['nolocalsaving']);
	($ecs_nolocalsaving == 'true') ? ($ecs_nolocalsaving = true) : ($ecs_nolocalsaving = false);
?>
<div class="wrap" style="margin: 10px;">
    <h2>盛大云存储 设置</h2>
    <form name="form1" method="post" action="<?php echo wp_nonce_url('./options-general.php?page=' . ECS_BASEFOLDER . '/ecs-support.php'); ?>">
        <fieldset>
            <legend>Bucket 设置</legend>
            <input type="text" name="bucket" value="<?php echo $ecs_bucket;?>" placeholder="请输入云存储使用的 bucket"/>
            <p>请先访问 <a href="http://i.sdo.com/dashboard?type=ecs">盛大云存储</a> 创建 bucket 后，填写以上内容。</p>
        </fieldset>
        <fieldset>
            <legend>Access Key / API key</legend>
            <input type="text" name="ak" value="<?php echo $ecs_ak;?>" placeholder=""/>
            <p>访问 <a href="http://i.sdo.com/access_key/" target="_blank">盛大云 密钥管理页面</a>，获取 AK/SK</p>
        </fieldset>
        <fieldset>
            <legend>Secret Key</legend>
            <input type="text" name="sk" value="<?php echo $ecs_sk;?>" placeholder=""/>
        </fieldset>
        <fieldset>
            <legend>管理地址：</legend>
            <input type="text" name="addr" value="<?php echo $ecs_addr;?>" placeholder="http://storage-huabei-1.sdcloud.cn"/>
            <p>华北节点：http://storage-huabei-1.sdcloud.cn，华东节点：http://storage-huadong-1.sdcloud.cn</p>
        </fieldset>
        <fieldset>
            <legend>不在本地保留备份：</legend>
            <input type="checkbox" name="nolocalsaving" <?php if($ecs_nolocalsaving) echo 'checked="TRUE"';?> />
        </fieldset>
        <fieldset>
            <legend><br/><br/>---------------WordPress系统配置-----------<br/>默认上传路径：</legend>
            <input type="text" name="upload_path" value="<?php echo $upload_path;?>" placeholder="默认上传路径"/>
            <p>例如：.</p>
        </fieldset>
        <fieldset>
            <legend>文件的完整 URL 地址：</legend>
            <input type="text" name="upload_url_path" value="<?php echo $upload_url_path;?>" placeholder="文件的完整 URL 地址"/>
            <p>例如：http://img.mawenjian.net</p>
        </fieldset>
        <fieldset class="submit">
            <legend>更新选项</legend>
            <input type="submit" name="submit" value="更新" />
        </fieldset>
    </form>
</div>
<?php
}
