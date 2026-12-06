<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class CatalogueImport extends Model
{
    use HasUuids;
    protected $guarded=['id'];
    protected $hidden=['plan','fingerprint','file_hash'];
    protected function casts(): array {return ['plan'=>'array','summary'=>'array','row_count'=>'integer','expires_at'=>'datetime','applied_at'=>'datetime'];}
    public function state(): string {return $this->status==='preview'&&$this->expires_at->isPast()?'expired':$this->status;}
}
