<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class BranchInventory extends Model {
 use HasUuids;
 protected $table='branch_inventory';protected $guarded=['id'];
 protected function casts(): array {return ['quantity'=>'integer','low_stock_threshold'=>'integer','version'=>'integer'];}
}
