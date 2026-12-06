<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class CreditEntry extends Model {use HasUuids;protected $table='credit_ledger';public $timestamps=false;protected $guarded=['id'];protected $hidden=['request_id','request_hash'];protected function casts(): array {return ['credits'=>'integer','available_delta'=>'integer','reserved_delta'=>'integer','available_after'=>'integer','reserved_after'=>'integer','wallet_version'=>'integer','created_at'=>'datetime'];}}
