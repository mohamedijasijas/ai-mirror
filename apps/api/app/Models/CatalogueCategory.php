<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class CatalogueCategory extends Model
{
    use HasUuids;
    protected $table = 'catalogue_categories';
    protected $guarded = ['id'];
    protected function casts(): array { return ['version'=>'integer']; }
}
