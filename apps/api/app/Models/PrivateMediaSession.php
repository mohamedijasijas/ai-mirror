<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class PrivateMediaSession extends Model
{
    use HasUuids;
    protected $guarded = ['id'];
    protected $hidden = ['path','request_id','request_hash','consent_hash'];
    protected function casts(): array
    {
        return ['version'=>'integer','recorded_by'=>'integer','deleted_by'=>'integer','width'=>'integer','height'=>'integer','bytes'=>'integer',
            'consented_at'=>'immutable_datetime','expires_at'=>'immutable_datetime','withdrawn_at'=>'immutable_datetime',
            'deletion_requested_at'=>'immutable_datetime','purged_at'=>'immutable_datetime','uploaded_at'=>'immutable_datetime'];
    }
}
