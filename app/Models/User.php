<?php

namespace App\Models;

use App\Notifications\SpaResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'is_admin',
        'role',
        'signed_up_with_google',
        'suspended_at',
        'admin_customer_note',
        'customer_tags',
        'customer_segment',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'signed_up_with_google' => 'boolean',
            'suspended_at' => 'datetime',
            'customer_tags' => 'array',
        ];
    }

    /**
     * @return list<string>
     */
    public function adminPermissions(): array
    {
        return \App\Services\AdminPermissions::forRole((string) $this->role);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Registered storefront accounts (exclude admin / staff roles).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeStorefrontCustomers(Builder $query): Builder
    {
        $adminRoles = ['owner', 'manager', 'staff', 'viewer'];

        return $query
            ->where(function (Builder $q): void {
                $q->where('is_admin', false)->orWhereNull('is_admin');
            })
            ->where(function (Builder $q) use ($adminRoles): void {
                $q->whereNull('role')
                    ->orWhereNotIn('role', $adminRoles);
            });
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new SpaResetPasswordNotification((string) $token));
    }

    public function isStorefrontSuspended(): bool
    {
        return ! $this->is_admin && $this->suspended_at !== null;
    }
}
