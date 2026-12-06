<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Business extends Model
{
    use HasUuids;
    protected static function booted(): void {static::created(function (Business $business): void {\App\Support\Entitlements::initialize($business->id);\App\Support\CreditWallet::initialize($business->id);});}
    protected $hidden = ['logo_path', 'logo_mime'];
    protected function casts(): array { return ['branding_reviewed_at' => 'datetime', 'setup_confirmed_at' => 'datetime']; }
    protected $fillable = ['name', 'timezone', 'currency'];
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'business_memberships')->withPivot(['role', 'status', 'version'])->withTimestamps();
    }
}
