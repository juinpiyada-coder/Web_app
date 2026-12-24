<?php
declare(strict_types=1);

final class UploadController
{
    public static function save(bool $image): array
    {
        $file = $_FILES['file'] ?? [];
        if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) fail(422,'Select a valid file within the upload limit.');
        if ($file['size'] > ($image ? 5 : 50)*1024*1024) fail(413,'File too large');
        $types = $image
            ? ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp']
            : ['video/mp4'=>'mp4','video/webm'=>'webm','video/quicktime'=>'mov'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset($types[$mime]) || ($image && !@getimagesize($file['tmp_name']))) fail(422,'Unsupported media format');
        $folder='uploads/'.($image?'images':'videos');
        $dir=__DIR__.'/../'.$folder;
        if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) fail(500,'Upload folder unavailable');
        $path=$folder.'/'.bin2hex(random_bytes(20)).'.'.$types[$mime];
        if (!move_uploaded_file($file['tmp_name'],__DIR__.'/../'.$path)) fail(500,'Upload failed');
        return ['path'=>$path,'url'=>rtrim($_ENV['PUBLIC_API_URL'],'/').'/'.$path];
    }

    public static function validatePath(?string $url, string $kind): void
    {
        if (!$url) return;
        $prefix = rtrim($_ENV['PUBLIC_API_URL'],'/').'/uploads/'.$kind.'/';
        if (!str_starts_with($url,$prefix) || !preg_match('/^[a-z0-9_.-]+\.(png|jpg|webp|mp4|mov|webm)$/iD',substr($url,strlen($prefix)))) {
            fail(422,'Please upload the media first');
        }
    }
}
