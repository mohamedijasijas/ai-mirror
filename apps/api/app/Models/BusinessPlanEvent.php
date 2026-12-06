<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class BusinessPlanEvent extends Model {use HasUuids;public $timestamps=false;protected $guarded=['id'];protected function casts(): array {return ['before_state'=>'array','after_state'=>'array','created_at'=>'datetime'];}}
