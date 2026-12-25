<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StallCategory extends Model
{
    protected $guarded = ["id"];
    protected $attributes = ['status' => 'active'];

    public function businessCategory()
    {
        return $this->belongsTo(BusinessCategory::class);
    }
}
