<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class Branch extends Model
{
    use HasUuids;
    protected $fillable = ['name','code','address','phone','email','timezone','opening_hours','status'];
    protected function casts(): array { return ['opening_hours' => 'array', 'version' => 'integer']; }
}
