<?php
namespace App\Console\Commands;
use App\Models\CatalogueImport;
use Illuminate\Console\Command;
class PurgeCatalogueImports extends Command
{
    protected $signature='mirror:purge-catalogue-imports';
    protected $description='Clear expired CSV preview payloads; preserve import audit metadata.';
    public function handle(): int {$count=CatalogueImport::where('status','preview')->where('expires_at','<=',now())->update(['status'=>'expired','plan'=>null]);$this->info("Expired previews cleared: {$count}");return self::SUCCESS;}
}
