<?php
namespace App\Support;
use Illuminate\Http\UploadedFile;
final class GarmentImage
{
    // Decode and re-encode instead of retaining uploaded metadata, comments or trailing bytes.
    public static function normalize(UploadedFile $file): array
    {
        abort_unless(extension_loaded('gd') && extension_loaded('exif'),503,'Image processing is unavailable. Enable PHP GD and EXIF.');
        $info=@getimagesize($file->getRealPath());
        abort_unless($info && in_array($info['mime'],['image/jpeg','image/png','image/webp'],true),422,'Unsupported image type.');
        abort_if($info[0]<256||$info[1]<256||$info[0]>4096||$info[1]>4096||$info[0]*$info[1]>8000000,422,'Images must be 256–4096 pixels per side and at most 8 megapixels.');
        $image=@imagecreatefromstring(file_get_contents($file->getRealPath()));
        abort_unless($image,422,'This image could not be decoded. Choose another file.');
        try {
            if($info['mime']==='image/jpeg'){
                $exif=@exif_read_data($file->getRealPath(),'IFD0');$orientation=(int)($exif['Orientation']??1);
                if(in_array($orientation,[2,4,5,7],true))imageflip($image,in_array($orientation,[2,5,7],true)?IMG_FLIP_HORIZONTAL:IMG_FLIP_VERTICAL);
                $angle=match($orientation){3=>180,5,8=>90,6,7=>-90,default=>0};
                if($angle){$rotated=imagerotate($image,$angle,0);abort_unless($rotated,422,'This image could not be decoded. Choose another file.');imagedestroy($image);$image=$rotated;}
            }
            imagealphablending($image,false);imagesavealpha($image,true);
            ob_start();
            try {$ok=$info['mime']==='image/jpeg'?imagejpeg($image,null,90):imagepng($image,null,6);$bytes=ob_get_contents();}
            finally {ob_end_clean();}
            abort_unless($ok && is_string($bytes) && strlen($bytes)<=8*1024*1024,422,'The normalized image is too large. Use a smaller image.');
            $width=imagesx($image);$height=imagesy($image);$scale=min(1,480/max($width,$height));$tw=max(1,(int)round($width*$scale));$th=max(1,(int)round($height*$scale));
            $thumb=imagecreatetruecolor($tw,$th);imagealphablending($thumb,false);imagesavealpha($thumb,true);imagefill($thumb,0,0,imagecolorallocatealpha($thumb,0,0,0,127));
            try {imagecopyresampled($thumb,$image,0,0,0,0,$tw,$th,$width,$height);ob_start();try{$thumbOk=$info['mime']==='image/jpeg'?imagejpeg($thumb,null,85):imagepng($thumb,null,6);$thumbnail=ob_get_contents();}finally{ob_end_clean();}abort_unless($thumbOk&&is_string($thumbnail),422,'This image could not be decoded. Choose another file.');}finally{imagedestroy($thumb);}
            return ['thumbnail'=>$thumbnail,'contents'=>$bytes,'mime'=>$info['mime']==='image/jpeg'?'image/jpeg':'image/png','extension'=>$info['mime']==='image/jpeg'?'jpg':'png','width'=>imagesx($image),'height'=>imagesy($image),'bytes'=>strlen($bytes)];
        } finally {imagedestroy($image);}
    }
}
