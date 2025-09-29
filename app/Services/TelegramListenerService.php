<?php

namespace App\Services;

use App\Models\TelegramAccount;
use danog\MadelineProto\API;
use danog\MadelineProto\EventHandler;
use danog\MadelineProto\Logger;
use danog\MadelineProto\Settings;
use Illuminate\Support\Facades\Log;

class TelegramListenerService extends EventHandler
{
    private $api;
    private $telegramAccount;
    private $monitoredChannels = [];

    public function __construct(TelegramAccount $telegramAccount)
    {
        $this->telegramAccount = $telegramAccount;
        
        $settings = new Settings;
        $settings->setAppInfo(config('telegram.settings.app_info'));
        $settings->getLogger()->setLevel(Logger::LEVEL_VERBOSE);
        $settings->getUpdates()->setHandleUpdates(true);
        
        $this->api = new API($telegramAccount->getSessionPath(), $settings);
        $this->api->start();
        
        // Set monitored channels from user's accessible channels
        $this->monitoredChannels = array_keys($telegramAccount->channels ?? []);
        
        parent::__construct();
    }

    /**
     * Handle new channel messages
     */
    public function onUpdateNewChannelMessage(array $update): \Generator
    {
        $message = $update['message'];
        $channelId = $message['peer_id']['channel_id'] ?? null;
        
        // Check if this is a channel we're monitoring
        if ($channelId && in_array($channelId, $this->monitoredChannels)) {
            yield $this->handleChannelMessage($message);
        }
    }

    /**
     * Handle channel message and detect trading signals
     */
    private function handleChannelMessage(array $message): \Generator
    {
        $text = $message['message'] ?? '';
        $channelId = $message['peer_id']['channel_id'];
        
        Log::info('New channel message', [
            'channel_id' => $channelId,
            'user_id' => $this->telegramAccount->user_id,
            'message' => substr($text, 0, 100) // Log first 100 chars
        ]);
        
        // Process trading signals similar to your Python code
        if ($this->isTradingSignal($text)) {
            yield $this->processTradingSignal($text, $channelId);
        }
    }

    /**
     * Check if message is a trading signal
     */
    private function isTradingSignal(string $message): bool
    {
        // Pattern matching similar to your Python code
        $pairPattern = '/([A-Z]{6}(?:-OTCq)?)/';
        $directionPattern = '/(PUT|CALL)/i';
        $durationPattern = '/(M1|M5)/';
        
        return preg_match($pairPattern, $message) && 
               preg_match($directionPattern, $message) && 
               preg_match($durationPattern, $message);
    }

    /**
     * Process detected trading signal
     */
    private function processTradingSignal(string $message, int $channelId): \Generator
    {
        // Extract trading signal data
        preg_match('/([A-Z]{6}(?:-OTCq)?)/', $message, $pairMatches);
        preg_match('/(PUT|CALL)/i', $message, $directionMatches);
        preg_match('/(M1|M5)/', $message, $durationMatches);
        
        $signal = [
            'pair' => $pairMatches[1] ?? '',
            'direction' => strtolower($directionMatches[1] ?? ''),
            'duration' => $durationMatches[1] ?? '',
            'channel_id' => $channelId,
            'user_id' => $this->telegramAccount->user_id,
            'message' => $message,
            'timestamp' => now()
        ];
        
        Log::info('Trading signal detected', $signal);
        
        // Here you can:
        // 1. Store the signal in database
        // 2. Trigger your trading logic
        // 3. Send notifications
        // 4. Broadcast to websockets
        
        // Example: Store in database
        \DB::table('trading_signals')->insert([
            'user_id' => $signal['user_id'],
            'pair' => $signal['pair'],
            'direction' => $signal['direction'],
            'duration' => $signal['duration'],
            'channel_id' => $signal['channel_id'],
            'message' => $signal['message'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        yield $signal;
    }

    /**
     * Start listening for messages
     */
    public function startListening(): void
    {
        Log::info('Starting Telegram listener', [
            'user_id' => $this->telegramAccount->user_id,
            'channels' => $this->monitoredChannels
        ]);
        
        $this->api->loop();
    }

    /**
     * Stop listening
     */
    public function stopListening(): void
    {
        Log::info('Stopping Telegram listener', [
            'user_id' => $this->telegramAccount->user_id
        ]);
        
        $this->api->stop();
    }
}
