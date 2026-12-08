<?php
defined('ABSPATH') || exit;
final class SayIn5_Media {
    public static function boot(): void { add_action('template_redirect',[self::class,'serve'],0);add_action('delete_comment',[self::class,'delete'],10,1); }
    public static function ready(): bool { return function_exists('openssl_encrypt') && (extension_loaded('gd')||extension_loaded('imagick')); }
    public static function folder(): string {
        $u=wp_upload_dir();if (!empty($u['error'])) throw new RuntimeException('The site upload directory is unavailable.');
        $dir=$u['basedir'].'/sayin5-private';if (!wp_mkdir_p($dir)) throw new RuntimeException('Cannot create the photo directory.');
        if (!file_exists($dir.'/index.php')) file_put_contents($dir.'/index.php',"<?php http_response_code(404); exit;\n");
        return $dir;
    }
    public static function prepare(array $file): array {
        if (!self::ready()) throw new RuntimeException('Photo processing is unavailable on this site. Please submit without photos or contact the store.');
        if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Photo upload failed. Please select the image again.');
        if ($file['size']>10*1024*1024) throw new RuntimeException('Each original photo must be 10 MB or smaller.');
        $info=wp_getimagesize($file['tmp_name']);
        if (!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)) throw new RuntimeException('Use JPG, PNG or WebP photos.');
        if ($info[0]*$info[1]>24000000 || $info[0]>12000 || $info[1]>12000) throw new RuntimeException('This photo is too large to process. Please use a smaller image.');
        $editor=wp_get_image_editor($file['tmp_name']);if (is_wp_error($editor)) throw new RuntimeException('This photo could not be processed.');
        if ($info[0]>1600 || $info[1]>1600) {
            $resized=$editor->resize(1600,1600,false);if (is_wp_error($resized)) throw new RuntimeException('This photo could not be resized.');
        }
        require_once ABSPATH.'wp-admin/includes/file.php';
        $temp=wp_tempnam('sayin5-photo');$saved=null;
        try {
            foreach ([80,65,50] as $quality) {
                $editor->set_quality($quality);$saved=$editor->save($temp,'image/jpeg');
                if (is_wp_error($saved)) throw new RuntimeException('This photo could not be saved.');
                clearstatcache(true,$saved['path']);if (filesize($saved['path'])<=500*1024) break;
            }
            $bytes=file_get_contents($saved['path']);
            if (strlen($bytes)>500*1024) throw new RuntimeException('This photo is still too large after compression. Please use a smaller image.');
            $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($bytes,'aes-256-gcm',hex2bin(SayIn5::key()),OPENSSL_RAW_DATA,$iv,$tag);
            if ($cipher===false) throw new RuntimeException('Could not protect the uploaded photo.');
            $name=bin2hex(random_bytes(20)).'.s5';$path=self::folder().'/'.$name;
            if (file_put_contents($path,$iv.$tag.$cipher,LOCK_EX)===false) throw new RuntimeException('The store could not save this photo.');
            return ['file'=>$name,'mime'=>'image/jpeg','width'=>$saved['width'],'height'=>$saved['height'],'bytes'=>strlen($bytes)];
        } finally { if ($saved&&!is_wp_error($saved)&&file_exists($saved['path'])) wp_delete_file($saved['path']);if (file_exists($temp)) wp_delete_file($temp); }
    }
    public static function remove(array $photos): void { foreach ($photos as $p) if (isset($p['file'])&&preg_match('/^[a-f0-9]{40}\.s5$/D',$p['file'])) { $path=self::folder().'/'.$p['file'];if (is_file($path)) wp_delete_file($path); } }
    public static function delete(int $comment): void { self::remove((array)get_comment_meta($comment,'_sayin5_photos',true)); }
    public static function url(int $comment,int $index): string { return add_query_arg(['sayin5_image'=>$comment,'photo'=>$index],home_url('/')); }
    public static function serve(): void {
        if (!isset($_GET['sayin5_image'])) return;
        $id=absint($_GET['sayin5_image']);$n=absint($_GET['photo']??0);$c=get_comment($id);
        if (!$c || ($c->comment_approved!=='1'&&!current_user_can('moderate_comments'))) { status_header(404);nocache_headers();exit; }
        $photos=(array)get_comment_meta($id,'_sayin5_photos',true);$photo=$photos[$n]??null;
        if (!$photo||!preg_match('/^[a-f0-9]{40}\.s5$/D',$photo['file'])) {status_header(404);exit;}
        try { $raw=@file_get_contents(self::folder().'/'.$photo['file']);$bytes=$raw&&strlen($raw)>28?openssl_decrypt(substr($raw,28),'aes-256-gcm',hex2bin(SayIn5::key()),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16)):false; }
        catch (Throwable $e) { $bytes=false; }
        if ($bytes===false) { status_header(404);exit; }
        nocache_headers();header('Content-Type: image/jpeg');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($bytes));// The response is authenticated/approved, decrypted JPEG binary; HTML escaping corrupts it.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary JPEG response, not HTML.
        echo $bytes;exit;
    }
}
