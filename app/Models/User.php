<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'locale', 'avatar', 'google_id', 'apple_id'])]
#[Hidden(['password', 'remember_token', 'email_verification_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_verification_sent_at' => 'datetime',
            'banned_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function quoteRequests(): HasMany
    {
        return $this->hasMany(QuoteRequest::class);
    }

    public function exchangeQuoteRequests(): HasMany
    {
        return $this->hasMany(ExchangeQuoteRequest::class);
    }

    /** Set only for UserRole::ORGANIZATION. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Set only for UserRole::WRITER. */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(Writer::class);
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::CUSTOMER;
    }

    public function isOrganization(): bool
    {
        return $this->role === UserRole::ORGANIZATION;
    }

    public function isWriter(): bool
    {
        return $this->role === UserRole::WRITER;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    /**
     * banned_at is deliberately not fillable, so no mass assignment can forge
     * or clear a ban.
     */
    public function ban(): void
    {
        $this->forceFill(['banned_at' => now()])->save();
    }

    public function unban(): void
    {
        $this->forceFill(['banned_at' => null])->save();
    }

    /**
     * The two letters that stand in for a face. mb_* throughout: names here are
     * as often Armenian as Latin. Falls back to the email, so it is never blank.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $letters = match (count($words)) {
            0 => mb_substr(trim($this->email ?? ''), 0, 1),
            1 => mb_substr($words[0], 0, 1),
            default => mb_substr($words[0], 0, 1).mb_substr(end($words), 0, 1),
        };

        return mb_strtoupper($letters) ?: '-';
    }

    /** A fresh verification credential, replacing any outstanding one. */
    public function issueEmailVerificationToken(): string
    {
        $token = Str::random(64);

        $this->forceFill([
            'email_verification_token' => hash('sha256', $token),
            'email_verification_sent_at' => now(),
        ])->save();

        return $token;
    }
}
