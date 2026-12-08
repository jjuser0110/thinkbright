<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A driver: no login, only admins see them. */
class Driver extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['name', 'phone', 'vehicle', 'note', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function assignments()
    {
        return $this->hasMany(TransportAssignment::class);
    }
}
