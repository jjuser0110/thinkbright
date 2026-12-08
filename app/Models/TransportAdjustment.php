<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A one-day change to a transport assignment (time, driver / teacher, or no pickup). */
class TransportAdjustment extends Model
{
    protected $fillable = ['transport_assignment_id', 'date', 'pickup_time', 'driver_id', 'teacher_id', 'cancelled', 'note'];

    protected $casts = ['date' => 'date', 'cancelled' => 'boolean'];

    public function assignment()
    {
        return $this->belongsTo(TransportAssignment::class, 'transport_assignment_id');
    }
}
