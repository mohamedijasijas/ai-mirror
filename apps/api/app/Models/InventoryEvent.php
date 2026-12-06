<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class InventoryEvent extends Model {
 use HasUuids;
 public $timestamps=false;protected $guarded=['id'];protected $hidden=['request_hash','request_id'];
 protected function casts(): array {return ['before_quantity'=>'integer','after_quantity'=>'integer','before_threshold'=>'integer','after_threshold'=>'integer','delta'=>'integer','stock_version'=>'integer','created_at'=>'datetime'];}
}
