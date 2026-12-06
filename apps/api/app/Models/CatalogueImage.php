<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class CatalogueImage extends Model
{
    use HasUuids, SoftDeletes;
    protected $table='catalogue_images';
    protected $guarded=['id'];
    protected $hidden=['path','thumbnail_path'];
    protected function casts(): array { return ['reviewed_at'=>'datetime','width'=>'integer','height'=>'integer','bytes'=>'integer','position'=>'integer','cover_slot'=>'integer']; }
}
