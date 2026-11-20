<?php

namespace App\Models;

use Database\Factories\PriceCheckerDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A price checker screen on the shop floor (Spec 06 section 34). The device has no login: it opens
 * its own secret link, shown to the administrator as a QR code. The link works until a new one is
 * issued or the device is switched off. Only the hash is used for lookup; the encrypted copy exists
 * so the QR code can be shown again.
 *
 * @property Carbon|null $activated_at
 * @property Carbon|null $last_seen_at
 */
#[Fillable(['name', 'location', 'is_active', 'created_by'])]
class PriceCheckerDevice extends Model
{
    /** @use HasFactory<PriceCheckerDeviceFactory> */
    use HasFactory;

    /** A device that has not called for this long is shown as offline. */
    public const ONLINE_MINUTES = 12;

    /** Minimum time between two "last seen" writes of one device. */
    private const SEEN_EVERY_SECONDS = 60;

    protected $hidden = ['token', 'token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $device): void {
            if (blank($device->token_hash)) {
                $device->issueToken(false);
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The switched-on device a link belongs to, or null.
     */
    public static function findActiveByToken(string $token): ?self
    {
        if (preg_match('/^[A-Za-z0-9]{32}$/', $token) !== 1) {
            return null;
        }

        return static::query()->where('token_hash', static::hashToken($token))->where('is_active', true)->first();
    }

    /**
     * Give the device a new secret link; the old link and QR code stop working at once.
     */
    public function issueToken(bool $save = true): string
    {
        $token = Str::random(32);

        $this->forceFill([
            'token' => $token,
            'token_hash' => static::hashToken($token),
            'activated_at' => null,
            'last_seen_at' => null,
            'last_ip' => null,
        ]);

        if ($save) {
            $this->save();
        }

        return $token;
    }

    public function url(): string
    {
        return route('price-checker.show', ['token' => $this->token]);
    }

    /**
     * Record a call from the device (first call = activation); written at most once a minute.
     */
    public function markSeen(?string $ip): void
    {
        if ($this->last_seen_at !== null && $this->last_seen_at->diffInSeconds(now()) < self::SEEN_EVERY_SECONDS) {
            return;
        }

        $this->forceFill([
            'activated_at' => $this->activated_at ?? now(),
            'last_seen_at' => now(),
            'last_ip' => $ip,
        ])->save();
    }

    /**
     * off = switched off, waiting = link never opened, online / offline by the last call.
     */
    public function status(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->activated_at === null => 'waiting',
            $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(self::ONLINE_MINUTES)) => 'online',
            default => 'offline',
        };
    }
}
