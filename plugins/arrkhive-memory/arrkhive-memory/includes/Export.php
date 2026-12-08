<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

/** Bounded local-only export; never makes a provider request or scans configuration stores. */
final class Export
{
    public const MAX_FILE = 33554432;
    public const MAX_TOTAL = 134217728;
    public const MAX_RECORD_DATA = 8388608;

    public static function build()
    {
        if (! Access::canManage()) return new \WP_Error('arrkhive_memory_export_forbidden',__('You cannot export records.','arrkhive-memory'));
        if (! class_exists('ZipArchive') || ! method_exists('ZipArchive','open')) return new \WP_Error('arrkhive_memory_zip_missing',__('PHP ZIP support is required.','arrkhive-memory'));
        $uploads = wp_upload_dir(null,false);
        if (PrivateLocalFiles::temporaryRoot() === '') return new \WP_Error('arrkhive_memory_export_temp',__('Private temporary export storage is unavailable.','arrkhive-memory'));
        $ids=get_posts(['post_type'=>Core::recordType(),'post_status'=>['publish','private','draft','pending','future','trash'],'posts_per_page'=>10001,'fields'=>'ids','orderby'=>'ID','order'=>'ASC']);
        if (count($ids)>10000) return new \WP_Error('arrkhive_memory_export_limit',__('Arrange an assisted export for more than10000 records.','arrkhive-memory'));
        $path = PrivateLocalFiles::temporaryFile('arrkhive-memory-exit-');
        if ($path === '') return new \WP_Error('arrkhive_memory_export_temp',__('Private temporary export storage is unavailable.','arrkhive-memory'));
        $staging=$path.'-files';$zip=new \ZipArchive();$snapshots=[];$cache=[];$total=0;$files=[];$records=[];$skipped=0;$jsonBytes=0;$opened=false;$ok=false;
        try {
            if (! Filesystem::get()->mkdir($staging,0700) || $zip->open($path,\ZipArchive::OVERWRITE)!==true) throw new \RuntimeException('export_storage');
            $opened=true;
            foreach ($ids as $id) {
                if (! current_user_can('read_post',$id)) { $skipped++; continue; }
                $post=get_post($id); if (! $post) throw new \RuntimeException('export_record_changed');
                $record=[];
                foreach (['ID','post_type','post_status','post_title','post_content','post_excerpt','post_author','post_date','post_date_gmt','post_modified','post_modified_gmt','post_parent','post_name'] as $field) $record[$field]=$post->$field;
                $record['metadata']=[];
                foreach (get_post_meta($id) as $key=>$values) if (str_starts_with($key,'_cap_')||$key==='_thumbnail_id') $record['metadata'][$key]=array_map('maybe_unserialize',$values);
                $jsonBytes+=strlen(wp_json_encode($record));
                if ($jsonBytes>self::MAX_RECORD_DATA) throw new \RuntimeException('export_record_limit');
                $records[]=$record;
                $attachments=get_posts(['post_type'=>'attachment','post_status'=>'any','post_parent'=>$id,'posts_per_page'=>5001,'fields'=>'ids']);
                $attachments[]=(int)get_post_meta($id,'_cap_attachment_id',true);
                $attachments[]=(int)get_post_thumbnail_id($id);
                self::collectBlocks(parse_blocks($post->post_content),$attachments);
                if (preg_match_all('/(?:wp-image-|attachment_)([0-9]+)/',$post->post_content,$matches)) foreach($matches[1] as $found)$attachments[]=(int)$found;

                $attachments=array_unique(array_filter(array_map('absint',$attachments)));
                foreach ($attachments as $attachment) {
                    if (count($files)>=5000) throw new \RuntimeException('export_file_limit');
                    $entry=['record_id'=>$id,'attachment_id'=>$attachment];
                    if (get_post_type($attachment)!=='attachment') { $entry['status']='missing_attachment'; $files[]=$entry; continue; }
                    $private=PrivateLocalFiles::isPrivate($attachment);$entry['private_local']=$private;
                    if (! current_user_can('read_post',$attachment)||($private&&!PrivateLocalFiles::canRead($id,$attachment))) { $entry['status']='permission_denied';$files[]=$entry;continue; }
                    $file=$private?PrivateLocalFiles::path($attachment):(string)get_attached_file($attachment,true);
                    $root=$private?PrivateLocalFiles::attachmentRoot($attachment):realpath($uploads['basedir']);
                    if (is_wp_error($root)||!$root) $root='';
                    $entry+=self::snapshot($file,$root,(string)$attachment,$staging,$zip,$snapshots,$cache,$total);
                    $files[]=$entry;
                    $original=$private?PrivateLocalFiles::path($attachment,'original'):wp_get_original_image_path($attachment,true);
                    if (is_string($original)&&$original!==''&&$original!==$file) $files[]=['record_id'=>$id,'attachment_id'=>$attachment,'variant'=>'original_image']+self::snapshot($original,$root,$attachment.'-original',$staging,$zip,$snapshots,$cache,$total);
                }
                $location=(string)get_post_meta($id,'_cap_storage_location',true);
                $attachment=(int)get_post_meta($id,'_cap_attachment_id',true);
                $internal=false;
                if (PrivateLocalFiles::isPrivate($attachment)) {
                    $parts=wp_parse_url($location);$endpoint=wp_parse_url(admin_url('admin-ajax.php'));$query=[];
                    wp_parse_str($parts['query']??'',$query);
                    $internal=($parts['host']??'')===($endpoint['host']??'')&&($parts['path']??'')===($endpoint['path']??'')
                        &&in_array($query['action']??null,[PrivateLocalFiles::ACTION,'arrkhive_local_file'],true)&&(int)($query['attachment_id']??0)===$attachment;
                }
                if ($location!==''&&!$internal) {
                    $local=self::uploadPath($location,$uploads);
                    $files[]=['record_id'=>$id,'storage_location'=>$location]+($local!==''?self::snapshot($local,(string)realpath($uploads['basedir']),'record-'.$id,$staging,$zip,$snapshots,$cache,$total):['status'=>'external_not_fetched','availability'=>'not_checked']);
                }
                if (count($files)>5000) throw new \RuntimeException('export_file_limit');
                foreach (array_unique(wp_extract_urls($post->post_content)) as $reference) {
                    if ($reference===$location) continue;
                    if (count($files)>=5000) throw new \RuntimeException('export_file_limit');
                    $local=self::uploadPath($reference,$uploads);
                    $files[]=['record_id'=>$id,'content_reference'=>$reference]+($local!==''?self::snapshot($local,(string)realpath($uploads['basedir']),'content-'.$id.'-'.count($files),$staging,$zip,$snapshots,$cache,$total):['status'=>'external_reference_not_fetched','availability'=>'not_checked']);
                }
            }
            $manifest=['format_version'=>1,'created_at_utc'=>gmdate('c'),'record_count'=>count($records),'records_excluded_by_permission'=>$skipped,'file_bytes'=>$total,'file_references'=>$files,'complete_for_visible_record_files'=>$skipped===0&&!array_filter($files,static fn($entry)=>$entry['status']!=='included'),'remote_fetch_attempted'=>false];
            $json=wp_json_encode(['format_version'=>1,'records'=>$records],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
            if ($json===false||strlen($json)>self::MAX_RECORD_DATA) throw new \RuntimeException('export_record_limit');
            if (!$zip->addFromString('records.json',$json)||!$zip->addFromString('manifest.json',wp_json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES))) throw new \RuntimeException('export_write');
            $csvBytes=self::csvRow(['ID','Title','Summary','Importance','Steward role','Handover required','Responsible role','Recurring task','Committee area']);
            foreach ($records as $record) {
                $row=[(string)$record['ID'],$record['post_title']];
                foreach (array_keys(Core::labels()) as $key) $row[]=is_scalar($record['metadata'][$key][0]??'')?(string)($record['metadata'][$key][0]??''):(string)wp_json_encode($record['metadata'][$key][0]);
                $csvBytes.=self::csvRow(array_map([self::class,'cell'],$row));
                if (strlen($csvBytes)>self::MAX_RECORD_DATA) throw new \RuntimeException('export_record_limit');
            }
            if (!$zip->addFromString('records.csv',$csvBytes)) throw new \RuntimeException('export_write');
            if (!$zip->addFromString('README.txt',"Arrkhive Memory local exit package\n\nContains authorised Memory records and readable associated local originals, including private files when configuration and record access permit. Unknown _cap_ metadata is retained. WordPress user credentials, site options and provider connection settings are excluded. Record bodies and metadata may contain confidential information; no secret scanning or redaction is performed. Keep the ZIP private. CSV formula-like cells are prefixed with an apostrophe; JSON is exact.\n\nInspect manifest.json: missing, restricted, outside-storage, unreadable and size-limited files make the package incomplete. External references are listed, not downloaded or availability-checked. Limits:32MiB per original,128MiB total files,8MiB records,10000 records,5000 file references. Derivative thumbnails are regenerated from originals and are not a full media backup.\n\nThis is not a complete WordPress backup or an automatic import/restore system. Premium Handover record types are not included by this free exporter; keep the paid package/data backup for those. No record or file is deleted.\n")) throw new \RuntimeException('export_write');
            if (!$zip->close()) throw new \RuntimeException('export_close');
            $opened=false;$ok=true;return ['path'=>$path,'manifest'=>$manifest];
        } catch (\Throwable $error) {
            return new \WP_Error('arrkhive_memory_export_failed',__('The export could not be completed. Keep your original data and ask the administrator to review storage and package limits.','arrkhive-memory'));
        } finally {
            if ($opened) $zip->close();
            foreach ($snapshots as $snapshot) if (is_file($snapshot)) wp_delete_file($snapshot);
            if (is_dir($staging)) Filesystem::get()->rmdir($staging);
            if (!$ok&&is_file($path)) wp_delete_file($path);
        }
    }

    public static function cell(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/',$value)?"'".$value:$value;
    }

    private static function collectBlocks(array $blocks, array &$ids): void
    {
        foreach ($blocks as $block) {
            if (in_array($block['blockName']??'', ['core/image','core/file','core/gallery','core/media-text','core/audio','core/video'],true)) {
                foreach (['id','mediaId'] as $key) if (isset($block['attrs'][$key])) $ids[]=absint($block['attrs'][$key]);
                foreach (($block['attrs']['ids']??[]) as $id) $ids[]=absint($id);
            }
            if (!empty($block['innerBlocks'])) self::collectBlocks($block['innerBlocks'],$ids);
        }
    }

    private static function csvRow(array $row): string
    {
        return implode(',',array_map(static fn($value)=>'"'.str_replace('"','""',(string)$value).'"',$row))."\r\n";
    }

    private static function uploadPath(string $url,array $uploads): string
    {
        $parts=wp_parse_url($url);$base=wp_parse_url($uploads['baseurl']);
        if (!is_array($parts)||!is_array($base)||isset($parts['user'])||isset($parts['pass'])) return '';
        foreach (['scheme','host','port'] as $key) if (($parts[$key]??null)!==($base[$key]??null)) return '';
        $prefix=rtrim($base['path']??'','/').'/';$path=$parts['path']??'';
        return str_starts_with($path,$prefix)?$uploads['basedir'].'/'.rawurldecode(substr($path,strlen($prefix))):'';
    }

    private static function snapshot(string $path,string $root,string $id,string $staging,\ZipArchive $zip,array &$snapshots,array &$cache,int &$total): array
    {
        $real=realpath($path);
        if (!$real||!is_file($real)) return ['status'=>'missing'];
        if ($root===''||!str_starts_with($real,rtrim($root,'/').'/')) return ['status'=>'outside_storage'];
        if (!is_readable($real)) return ['status'=>'unreadable'];
        if (isset($cache[$real])) return $cache[$real];
        $size=filesize($real);
        if ($size===false||$size>self::MAX_FILE||$total+$size>self::MAX_TOTAL) return ['status'=>'size_limit'];
        $snapshot=$staging.'/'.count($snapshots);$snapshots[]=$snapshot;
        if (!Filesystem::get()->copy($real,$snapshot,false,0600)) throw new \RuntimeException('export_snapshot');
        clearstatcache(true,$snapshot);
        $bytes=filesize($snapshot);
        if ($bytes===false||$bytes>self::MAX_FILE||$total+$bytes>self::MAX_TOTAL) return ['status'=>'size_limit'];
        $hash=hash_file('sha256',$snapshot);
        if ($hash===false) throw new \RuntimeException('export_hash');
        $name='files/'.sanitize_file_name($id.'-'.basename($real));
        if (!$zip->addFile($snapshot,$name)) throw new \RuntimeException('export_write');
        $total+=$bytes;return $cache[$real]=['status'=>'included','archive_path'=>$name,'bytes'=>$bytes,'sha256'=>$hash];
    }

    public static function handle(): void
    {
        check_admin_referer('arrkhive_memory_export');
        $result=self::build();
        if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()),'',400);
        $path=$result['path'];
        // Release the completed file even if the client interrupts the stream or PHP stops the request.
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) wp_delete_file($path);
        });
        nocache_headers();header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="arrkhive-memory-local-exit.zip"');header('X-Content-Type-Options: nosniff');header('Content-Length: '.filesize($path));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Authenticated private ZIP is streamed, avoiding loading up to128MiB into PHP memory. WP_Filesystem has no streaming response API.
        try { readfile($path); }
        finally { wp_delete_file($path); }
        exit;
    }
}
