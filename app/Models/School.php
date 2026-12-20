<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class School extends Model
{
    use HasFactory;
	use SoftDeletes;
	protected $fillable = [
        'name',
        'transport_fee',   // not used any more (each student has their own price); old values are kept
        'address',
        'am_pickup_time',
        'pm_pickup_time',
    ];

    protected $casts = [
        'transport_fee' => 'decimal:2',
    ];

    public function students()
    {
        return $this->hasMany(Student::class);
    }
}
