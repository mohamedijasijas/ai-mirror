<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class StaffInvitation extends Model
{
    use HasUuids;
    protected $guarded = ['id']; protected $hidden = ['token_hash'];
    protected function casts(): array { return ['expires_at'=>'datetime','accepted_at'=>'datetime','revoked_at'=>'datetime','version'=>'integer']; }
    public function state(): string { return $this->accepted_at ? 'accepted' : ($this->revoked_at ? 'revoked' : ($this->expires_at->isPast() ? 'expired' : 'pending')); }
}
