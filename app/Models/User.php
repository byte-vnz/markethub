<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;
    protected $fillable = ["name", "email", "password", "active"];
    protected $hidden = ["password", "remember_token"];
    protected $casts = ["email_verified_at" => "datetime", "active" => "boolean"];

    public function canManageTenantAccounts(): bool
    {
        return $this->active && $this->hasAnyRole(['Super Administrator', 'Market Administrator'])
            && $this->can('tenants.view') && $this->can('tenants.manage');
    }
}
