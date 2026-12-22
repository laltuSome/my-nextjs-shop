<?php
declare(strict_types=1);

namespace Store\Controllers;

use Store\Core\Auth;
use Store\Core\CacheRevalidator;
use Store\Core\Database;
use Store\Core\Http;

final class MediaController
{
    private \PDO $db;
    private const BUCKETS = ['products', 'pages', 'posts', 'blog', 'puja', 'logos', 'payments'];
    private const MAX_BYTES = 10485760;
    private const MAX_PIXELS = 8000000;

    public function __construct() { $this->db = Database::connection(); }

    public function dispatch(?string $id, ?string $action): never
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $user = Auth::requireRole(['owner', 'admin', 'editor', 'staff']);
        if (in_array($method, ['POST', 'PATCH', 'DELETE'], true)) {
            Auth::requireRole(['owner', 'admin', 'editor']);
        }
        if ($method === 'GET' && $id && $action === 'file') $this->privateFile((int)$id);
        if ($method === 'GET' && !$id) {
            $query = 'SELECT id,file_name,file_path,thumbnail_path,mime_type,file_size,width,height,alt_text,title,description,is_public,created_at FROM media WHERE is_deleted=0';
            $params = [];
            if (!in_array($user['role'], ['owner','admin'], true)) $query .= ' AND is_public=1';
            if (isset($_GET['bucket'])) {
                if (!in_array($_GET['bucket'], self::BUCKETS, true)) Http::json(['error'=>'Invalid media bucket'],422);
                $query .= ' AND file_path LIKE ?'; $params[] = 'media/' . $_GET['bucket'] . '/%';
            }
            $query .= ' ORDER BY created_at DESC LIMIT 100';
            $stmt = $this->db->prepare($query); $stmt->execute($params); $rows = $stmt->fetchAll();
            foreach ($rows as &$row) {
                $row['file_size'] = (int)$row['file_size'];
                $row['url'] = $row['is_public'] ? $this->publicUrl($row['file_path']) : '/admin/media/' . $row['id'] . '/file';
                $row['thumbnail_url'] = $row['is_public'] && $row['thumbnail_path'] ? $this->publicUrl($row['thumbnail_path']) : null;
                unset($row['is_public']);
            }
            unset($row); Http::json(['data'=>$rows]);
        }
        if ($method === 'POST' && !$id) $this->upload($user);
        if ($method === 'POST' && $id && $action === 'replace') $this->replaceImage((int)$id, $user);
        if ($method === 'PATCH' && $id) $this->updateMetadata((int)$id, $user);
        if ($method === 'DELETE' && $id) $this->softDelete((int)$id, $user);
        Http::json(['error'=>'Method not allowed'],405);
    }

    private function upload(array $user): never
    {
        if (!class_exists(\Imagick::class) && (!extension_loaded('gd') || !function_exists('imagewebp'))) Http::json(['error'=>'Image optimization requires Imagick or GD with WebP support'],503);
        $bucket = $_POST['bucket'] ?? '';
        if (!in_array($bucket, self::BUCKETS, true)) Http::json(['error'=>'Choose a supported media bucket'],422);
        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) Http::json(['error'=>'A valid image upload is required'],422);
        if ((int)$file['size'] < 1 || (int)$file['size'] > self::MAX_BYTES) Http::json(['error'=>'Image must be 10 MB or smaller'],413);
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg','image/png','image/webp','image/avif'], true)) Http::json(['error'=>'Only valid JPEG, PNG, WebP, or supported AVIF images are accepted'],415);
        [$width, $height] = [(int)$info[0], (int)$info[1]];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) Http::json(['error'=>'Image dimensions exceed the supported limit'],422);

        $private = $bucket === 'payments';
        $basePath = $private ? dirname(__DIR__,2) . '/storage/private/payments' : dirname(__DIR__,2) . '/public/media/' . $bucket;
        if (!is_dir($basePath) && !mkdir($basePath, 0750, true) && !is_dir($basePath)) Http::json(['error'=>'Media storage is unavailable'],500);
        $filename = bin2hex(random_bytes(20)) . '.webp';
        $tempPath = $basePath . '/' . $filename . '.tmp';
        $dimensions = $this->writeWebp($file['tmp_name'], $tempPath, 2400, 82);
        if (!$dimensions || !rename($tempPath, $basePath . '/' . $filename)) {
            @unlink($tempPath);
            Http::json(['error'=>'Image could not be decoded or optimized as WebP'],415);
        }
        [$outputWidth,$outputHeight] = $dimensions;
        $thumbName = null;
        if (!$private) {
            $thumbPath = $basePath . '/thumb-' . $filename;
            if ($this->writeWebp($file['tmp_name'], $thumbPath, 480, 76)) $thumbName='media/'.$bucket.'/thumb-'.$filename;
            else @unlink($thumbPath);
        }
        $relative = ($private ? 'private/payments/' : 'media/'.$bucket.'/') . $filename;
        $alt = isset($_POST['alt_text']) ? mb_substr(trim((string)$_POST['alt_text']),0,500) : '';
        $title = isset($_POST['title']) ? mb_substr(trim((string)$_POST['title']),0,240) : '';
        $description = isset($_POST['description']) ? mb_substr(trim((string)$_POST['description']),0,4000) : '';
        try {
            $stmt=$this->db->prepare('INSERT INTO media(file_name,file_path,thumbnail_path,mime_type,file_size,width,height,alt_text,title,description,is_public) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$filename,$relative,$thumbName,'image/webp',(int)filesize($basePath.'/'.$filename),$outputWidth,$outputHeight,$alt,$title,$description,$private?0:1]);
        } catch (\Throwable $error) { @unlink($basePath.'/'.$filename); if ($thumbName) @unlink(dirname(__DIR__,2).'/public/'.$thumbName); throw $error; }
        $id=(int)$this->db->lastInsertId();
        $this->log($user,'media.upload',$id);
        CacheRevalidator::storefront();
        Http::json(['data'=>['id'=>$id,'file_name'=>$filename,'mime_type'=>'image/webp','width'=>$outputWidth,'height'=>$outputHeight,'file_size'=>(int)filesize($basePath.'/'.$filename),'url'=>$private?'/admin/media/'.$id.'/file':$this->publicUrl($relative),'thumbnail_url'=>$thumbName?$this->publicUrl($thumbName):null,'is_public'=>!$private]],201);
    }

    private function replaceImage(int $id, array $user): never
    {
        $file=$_FILES['image']??null;
        if (!is_array($file) || ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'')) Http::json(['error'=>'Choose a valid replacement image'],422);
        if ((int)($file['size']??0)<1 || (int)$file['size']>self::MAX_BYTES) Http::json(['error'=>'Replacement image must be 10 MB or smaller'],413);
        $info=@getimagesize($file['tmp_name']);
        if (!$info || !in_array($info['mime']??'', ['image/jpeg','image/png','image/webp','image/avif'], true)) Http::json(['error'=>'Only valid JPEG, PNG, WebP, or supported AVIF images are accepted'],415);
        if ((int)$info[0]<1 || (int)$info[1]<1 || (int)$info[0]*(int)$info[1]>self::MAX_PIXELS) Http::json(['error'=>'Image dimensions exceed the supported limit'],422);
        $q=$this->db->prepare('SELECT file_path,is_public FROM media WHERE id=? AND is_deleted=0'); $q->execute([$id]); $media=$q->fetch();
        if (!$media || !(int)$media['is_public']) Http::json(['error'=>'This media item cannot be replaced'],404);
        if (!preg_match('#^media/(products|pages|posts|blog|puja|logos)/([a-f0-9]{40}\\.webp)$#',$media['file_path'],$matches)) Http::json(['error'=>'Media path is invalid'],409);
        $basePath=dirname(__DIR__,2).'/public/media/'.$matches[1];
        $filename=$matches[2];
        $target=$basePath.'/'.$filename;
        $temp=$basePath.'/.replace-'.bin2hex(random_bytes(12)).'.webp';
        $dimensions=$this->writeWebp($file['tmp_name'],$temp,2400,82);
        if (!$dimensions || !rename($temp,$target)) { @unlink($temp); Http::json(['error'=>'Replacement image could not be optimized'],415); }
        $thumbPath=$basePath.'/thumb-'.$filename;
        $thumbTemp=$basePath.'/.thumb-'.bin2hex(random_bytes(12)).'.webp';
        $thumbnail=$this->writeWebp($file['tmp_name'],$thumbTemp,480,76);
        if ($thumbnail && rename($thumbTemp,$thumbPath)) $thumbnailName='media/'.$matches[1].'/thumb-'.$filename;
        else { @unlink($thumbTemp); @unlink($thumbPath); $thumbnailName=null; }
        [$width,$height]=$dimensions;
        $stmt=$this->db->prepare('UPDATE media SET mime_type=\'image/webp\',file_size=?,width=?,height=?,thumbnail_path=? WHERE id=? AND is_public=1');
        $stmt->execute([(int)filesize($target),$width,$height,$thumbnailName,$id]);
        $this->log($user,'media.replace',$id); CacheRevalidator::storefront();
        Http::json(['ok'=>true,'data'=>['id'=>$id,'width'=>$width,'height'=>$height,'thumbnail_url'=>$thumbnailName?$this->publicUrl($thumbnailName):null]]);
    }

    public function storePaymentEvidence(mixed $file): int
    {
        if (!class_exists(\Imagick::class) && (!extension_loaded('gd') || !function_exists('imagewebp'))) Http::json(['error'=>'Payment image processing is unavailable'],503);
        if (!is_array($file) || ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'')) Http::json(['error'=>'Upload a valid payment screenshot'],422);
        if ((int)($file['size']??0)<1 || (int)$file['size']>5242880) Http::json(['error'=>'Payment screenshots must be 5 MB or smaller'],413);
        $info=@getimagesize($file['tmp_name']);
        if (!$info || !in_array($info['mime']??'', ['image/jpeg','image/png','image/webp','image/avif'], true)) Http::json(['error'=>'Payment screenshots must be valid JPEG, PNG, WebP, or supported AVIF images'],415);
        [$width,$height]=[(int)$info[0],(int)$info[1]];
        if ($width<1 || $height<1 || $width*$height>self::MAX_PIXELS) Http::json(['error'=>'Payment screenshot dimensions are too large'],422);
        $basePath=dirname(__DIR__,2).'/storage/private/payments';
        if (!is_dir($basePath) && !mkdir($basePath,0750,true) && !is_dir($basePath)) Http::json(['error'=>'Private payment storage is unavailable'],500);
        $filename=bin2hex(random_bytes(20)).'.webp';
        $path=$basePath.'/'.$filename;
        $dimensions=$this->writeWebp($file['tmp_name'],$path,2400,82);
        if (!$dimensions) { @unlink($path); Http::json(['error'=>'Payment screenshot could not be decoded or optimized'],415); }
        [$outputWidth,$outputHeight]=$dimensions;
        try {
            $stmt=$this->db->prepare('INSERT INTO media(file_name,file_path,mime_type,file_size,width,height,is_public) VALUES(?,?,?,?,?,?,0)');
            $stmt->execute([$filename,'private/payments/'.$filename,'image/webp',(int)filesize($path),$outputWidth,$outputHeight]);
        } catch (\Throwable $error) { @unlink($path); throw $error; }
        return (int)$this->db->lastInsertId();
    }

    private function writeWebp(string $sourcePath, string $targetPath, int $maxDimension, int $quality): ?array
    {
        if (class_exists(\Imagick::class)) {
            try {
                $image=new \Imagick();
                $image->readImage($sourcePath);
                if ($image->getNumberImages()>1) $image->setIteratorIndex(0);
                $image->autoOrientImage();
                $image->stripImage();
                $image->thumbnailImage($maxDimension,$maxDimension,true);
                $image->setImageFormat('webp');
                $image->setImageCompressionQuality($quality);
                $width=$image->getImageWidth(); $height=$image->getImageHeight();
                $written=$image->writeImage($targetPath);
                $image->clear(); $image->destroy();
                if ($written && $width>0 && $height>0) return [$width,$height];
            } catch (\Throwable) {
                if (isset($image) && $image instanceof \Imagick) { $image->clear(); $image->destroy(); }
            }
        }
        if (!extension_loaded('gd') || !function_exists('imagewebp')) return null;
        $bytes=@file_get_contents($sourcePath);
        $source=$bytes===false?false:@imagecreatefromstring($bytes);
        if (!$source) return null;
        $width=imagesx($source); $height=imagesy($source);
        if ($width<1 || $height<1) { imagedestroy($source); return null; }
        $scale=min(1,$maxDimension/max($width,$height));
        $outputWidth=max(1,(int)round($width*$scale)); $outputHeight=max(1,(int)round($height*$scale));
        $optimized=imagecreatetruecolor($outputWidth,$outputHeight);
        if (!$optimized) { imagedestroy($source); return null; }
        imagealphablending($optimized,false); imagesavealpha($optimized,true);
        imagecopyresampled($optimized,$source,0,0,0,0,$outputWidth,$outputHeight,$width,$height);
        $written=imagewebp($optimized,$targetPath,$quality);
        imagedestroy($source); imagedestroy($optimized);
        return $written ? [$outputWidth,$outputHeight] : null;
    }

    private function updateMetadata(int $id, array $user): never

    {
        $data=Http::body(); $allowed=['alt_text'=>500,'title'=>240,'description'=>4000]; $sets=[]; $values=[];
        foreach ($allowed as $field=>$limit) if (array_key_exists($field,$data)) {
            if (!is_string($data[$field]) || mb_strlen($data[$field])>$limit) Http::json(['error'=>"Invalid {$field}"],422);
            $sets[]="{$field}=?"; $values[]=trim($data[$field]);
        }
        if (!$sets) Http::json(['error'=>'No supported metadata fields supplied'],422);
        $values[]=$id; $stmt=$this->db->prepare('UPDATE media SET '.implode(',',$sets).' WHERE id=? AND is_deleted=0'); $stmt->execute($values);
        if (!$stmt->rowCount()) { $q=$this->db->prepare('SELECT id FROM media WHERE id=? AND is_deleted=0'); $q->execute([$id]); if (!$q->fetch()) Http::json(['error'=>'Media not found'],404); }
        $this->log($user,'media.update',$id); CacheRevalidator::storefront(); Http::json(['ok'=>true]);
    }

    private function softDelete(int $id, array $user): never
    {
        $stmt=$this->db->prepare('SELECT file_path FROM media WHERE id=? AND is_deleted=0'); $stmt->execute([$id]); $media=$stmt->fetch();
        if (!$media) Http::json(['error'=>'Media not found'],404);
        $path=$media['file_path'];
        if (str_starts_with($path,'media/')) {
            $url=$this->publicUrl($path); $escaped=addcslashes($url,'_%\\');
            foreach ([['products','image_url'],['products','gallery'],['posts','featured_image'],['pages','og_image']] as [$table,$column]) {
                $check=$this->db->prepare("SELECT id FROM {$table} WHERE {$column} LIKE ? LIMIT 1"); $check->execute(['%'.$escaped.'%']);
                if ($check->fetch()) Http::json(['error'=>'This image is referenced by published content. Update that content before removing it from the library.'],409);
            }
            $check=$this->db->prepare('SELECT setting_key FROM settings WHERE setting_value LIKE ? LIMIT 1'); $check->execute(['%'.$escaped.'%']);
            if ($check->fetch()) Http::json(['error'=>'This image is referenced by store settings. Update those settings before removing it.'],409);
        }
        $stmt=$this->db->prepare('UPDATE media SET is_deleted=1 WHERE id=?'); $stmt->execute([$id]);
        $this->log($user,'media.delete',$id); CacheRevalidator::storefront(); Http::json(['ok'=>true]);
    }

    private function privateFile(int $id): never
    {
        $this->requireFinanceRole();
        $stmt=$this->db->prepare('SELECT file_path,mime_type,file_name FROM media WHERE id=? AND is_public=0 AND is_deleted=0'); $stmt->execute([$id]); $media=$stmt->fetch();
        if (!$media || !str_starts_with($media['file_path'],'private/payments/')) Http::json(['error'=>'File not found'],404);
        $file=dirname(__DIR__,2).'/storage/'.$media['file_path'];
        if (!is_file($file)) Http::json(['error'=>'File not found'],404);
        header('Content-Type: image/webp'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); header('Content-Disposition: inline; filename="payment-evidence.webp"');
        readfile($file); exit;
    }

    private function requireFinanceRole(): void { Auth::requireRole(['owner','admin']); }
    private function publicUrl(string $path): string
    {
        $base=rtrim(getenv('PUBLIC_MEDIA_BASE_URL')?:'', '/');
        return ($base ? $base.'/' : '/') . ltrim($path,'/');
    }
    private function log(array $user,string $action,int $id): void
    {
        $q=$this->db->prepare('INSERT INTO activity_logs(user_id,action,resource,resource_id,ip_address) VALUES(?,?,?,?,?)');
        $q->execute([$user['id'],$action,'media',(string)$id,$_SERVER['REMOTE_ADDR']??null]);
    }
}
