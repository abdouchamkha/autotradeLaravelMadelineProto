<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramAccount extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'phone_number',
        'username',
        'first_name',
        'last_name',
        'session_file',
        'channels',
        'is_authenticated',
        'last_sync_at',
    ];

    protected $casts = [
        'channels' => 'array',
        'is_authenticated' => 'boolean',
        'last_sync_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getSessionPath(): string
    {
        return config('telegram.session_path') . '/' . $this->session_file;
    }

    public function hasChannel(int $channelId): bool
    {
        return in_array($channelId, $this->channels ?? []);
    }

    public function addChannel(int $channelId, array $channelInfo = []): void
    {
        $channels = $this->channels ?? [];
        
        if (!$this->hasChannel($channelId)) {
            $channels[$channelId] = $channelInfo;
            $this->update(['channels' => $channels]);
        }
    }

    public function removeChannel(int $channelId): void
    {
        $channels = $this->channels ?? [];
        
        if (isset($channels[$channelId])) {
            unset($channels[$channelId]);
            $this->update(['channels' => $channels]);
        }
    }
}
