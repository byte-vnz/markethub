<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentBasisCorrection extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['old_values','new_values'];
    protected $casts = ['old_values'=>'encrypted:array','new_values'=>'encrypted:array'];

    protected static function booted()
    {
        static::updating(function () { throw new \LogicException('Assignment corrections are immutable.'); });
        static::deleting(function () { throw new \LogicException('Assignment corrections must be retained.'); });
    }
}
