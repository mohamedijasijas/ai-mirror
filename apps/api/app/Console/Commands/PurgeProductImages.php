<?php
namespace App\Console\Commands;
use App\Models\CatalogueImage;
use App\Support\ProductImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
class PurgeProductImages extends Command
{
    protected $signature='mirror:purge-product-images {--orphans : Also remove unreferenced normalized files older than 24 hours}';
    protected $description='Retry deleted product image cleanup; optionally remove old orphan files.';
    public function handle(): int
    {
        $failed=0;$purged=0;
        CatalogueImage::onlyTrashed()->where(fn($q)=>$q->whereNotNull('path')->orWhereNotNull('thumbnail_path'))->chunkById(100,function($rows)use(&$failed,&$purged){foreach($rows as $row){if(ProductImages::removeBytes($row))$purged++;else $failed++;}});
        if($this->option('orphans')){
            $disk=Storage::disk('local');foreach($disk->allFiles('catalogue-images') as $path){
                if(!preg_match('~^catalogue-images/[a-f0-9-]{36}/[a-f0-9-]{36}/[a-f0-9-]{36}(?:\.thumb)?\.(jpg|png)$~',$path))continue;
                if($disk->lastModified($path)>now()->subDay()->timestamp||CatalogueImage::withTrashed()->where(fn($q)=>$q->where('path',$path)->orWhere('thumbnail_path',$path))->exists())continue;
                if($disk->delete($path))$purged++;else $failed++;
            }
        }
        $this->info('Purged: '.$purged.'. Failed: '.$failed.'.');return $failed?self::FAILURE:self::SUCCESS;
    }
}
