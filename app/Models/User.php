<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'client_id',
    'name',
    'email',
    'password',
    'role',
    'status',
    'phone',
    'address',
    'avatar',
])]
#[Hidden([
    'password',
    'remember_token',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /**
     * Memeriksa apakah user adalah Admin Utama toko (Primary Admin).
     */
    public function isPrimaryAdmin(): bool
    {
        if ($this->role !== 'admin_rental' || ! $this->client_id) {
            return false;
        }

        if ($this->client?->primary_admin_id) {
            return (int) $this->client->primary_admin_id === (int) $this->id;
        }

        $firstAdminId = static::where('role', 'admin_rental')
            ->where('client_id', $this->client_id)
            ->oldest('id')
            ->value('id');

        return (int) $firstAdminId === (int) $this->id;
    }

    /**
     * Memeriksa apakah user adalah Admin Staf toko.
     */
    public function isStaffAdmin(): bool
    {
        return $this->role === 'admin_rental' && ! $this->isPrimaryAdmin();
    }

    /**
     * Daftar notifikasi milik user ini.
     */
    public function customNotifications()
    {
        return $this->hasMany(Notification::class)->latest();
    }

    public const WALKIN_EMAIL_DOMAIN = 'walkin.rentalbase.local';

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? storage_url($this->avatar) : null;
    }

    public function isWalkinPlaceholderEmail(): bool
    {
        return is_string($this->email) && str_ends_with(strtolower($this->email), '@' . self::WALKIN_EMAIL_DOMAIN);
    }

    public function getDisplayEmailAttribute(): string
    {
        if (empty($this->email) || $this->isWalkinPlaceholderEmail()) {
            return '- (Pelanggan Walk-in)';
        }

        return $this->email;
    }

    public function chatConversations()
    {
        return $this->hasMany(ChatConversation::class, 'customer_id');
    }

    public function chatMessages()
    {
        return $this->hasMany(ChatMessage::class, 'sender_id');
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }
}
