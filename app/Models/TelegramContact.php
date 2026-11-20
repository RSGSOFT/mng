<?php

namespace App\Models;

use App\Enums\TelegramRegistrationState;
use App\Enums\UserType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Telegram person the bot has seen (Spec 04 section 17), identified by Telegram user id only;
 * names are display data and never used for matching. Linked to a CRM user (staff or portal, by
 * the Telegram id of their TelegramLink) and to at most one customer contact (one company at a time).
 */
#[Fillable(['telegram_user_id', 'first_name', 'last_name', 'username', 'language_code', 'is_bot', 'phone', 'user_id', 'contact_id', 'locale', 'registration_state', 'phone_verified_at', 'registered_at', 'assistant_blocked_at'])]
class TelegramContact extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['registration_state' => 'none'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'integer',
            'is_bot' => 'boolean',
            'registration_state' => TelegramRegistrationState::class,
            'phone_verified_at' => 'immutable_datetime',
            'registered_at' => 'immutable_datetime',
            'assistant_blocked_at' => 'immutable_datetime',
        ];
    }

    /** Linked to one of our employees: the assistant never answers them in a group. */
    public function isEmployee(): bool
    {
        return $this->user_id !== null && $this->user?->type === UserType::Internal;
    }

    /** May talk to the assistant in a private chat: language chosen and a matching phone verified. */
    public function mayChatPrivately(): bool
    {
        return $this->registration_state === TelegramRegistrationState::Registered
            && $this->phone_verified_at !== null
            && $this->assistant_blocked_at === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return HasMany<TelegramChatMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TelegramChatMember::class);
    }

    public function fullName(): string
    {
        $name = trim(((string) $this->first_name).' '.((string) $this->last_name));

        return $name !== '' ? $name : ($this->username ? '@'.$this->username : 'Telegram '.$this->telegram_user_id);
    }
}
