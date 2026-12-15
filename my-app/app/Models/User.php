<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'plan_type' => 'string',
            'monitors_count' => 'integer',
        ];
    }

    /**
     * Get the plan associated with the user.
     */
    public function plan(): \App\Models\Plan
    {
        return $this->belongsTo(Plan::class, 'plan_type', 'name');
    }

    /**
     * Get the monitors for the user.
     */
    public function monitors(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Monitor::class, 'user_id');
    }

    /**
     * Check if the user has exceeded their max monitors quota.
     *
     * @return bool
     */
    public function isExceededMaxMonitors(int $currentCount): bool
    {
        $max = $this->plan?->max_monitors ?? 0;

        return $currentCount >= $max && $max > 0;
    }

    /**
     * Check if the check interval is allowed for the user's plan.
     *
     * @param int $intervalMinutes
     * @return bool
     */
    public function isIntervalAllowed(int $intervalMinutes): bool
    {
        $plan = $this->plan();

        if (!$plan) {
            return true;
        }

        return $plan->isIntervalAllowed($intervalMinutes);
    }
}
