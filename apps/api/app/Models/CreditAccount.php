<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CreditAccount extends Model {protected $table='credit_wallets';protected $primaryKey='business_id';public $incrementing=false;protected $keyType='string';protected $guarded=[];protected function casts(): array {return ['available'=>'integer','reserved'=>'integer','version'=>'integer'];}}
