<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

class SalesUser extends Authenticatable
{
    use HasPushSubscriptions, Notifiable;

    /**
     * `is_approved` is intentionally excluded from mass assignment so approval
     * status can only be mutated explicitly by authorized admin workflows.
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'branch_id',
        'username',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_approved' => 'boolean',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
