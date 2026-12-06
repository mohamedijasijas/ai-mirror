<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class CreditReservation extends Model {use HasUuids;protected $guarded=['id'];protected function casts(): array {return ['credits'=>'integer','expires_at'=>'datetime','started_at'=>'datetime','settled_at'=>'datetime','refunded_at'=>'datetime'];}}
