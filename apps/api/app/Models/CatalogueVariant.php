<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class CatalogueVariant extends Model
{
    use HasUuids;
    protected $table = 'catalogue_variants';
    protected $guarded = ['id'];
    protected function casts(): array { return ['price'=>'decimal:2']; }
}
