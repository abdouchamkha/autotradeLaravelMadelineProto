<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use danog\MadelineProto\API;
use App\Models\TelegramAccount;
use danog\MadelineProto\Logger;
use danog\MadelineProto\Settings;
use danog\MadelineProto\Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use danog\MadelineProto\Settings\AppInfo;

class TelegramAuthService
{
    private $settings;

    public function __construct()
    {
        $this->settings = new Settings;
        $appInfo = new AppInfo();
        $appInfo->setApiId((int) config('telegram.settings.app_info.api_id'));
        $appInfo->setApiHash(config('telegram.settings.app_info.api_hash'));
        $this->settings->setAppInfo($appInfo);
        $this->settings->getLogger()->setLevel(Logger::LEVEL_VERBOSE);

        // Ensure session directory exists
        if (!file_exists(config('telegram.session_path'))) {
            mkdir(config('telegram.session_path'), 0755, true);
        }
    }

    /**
     * Start Telegram authentication process for a user
     */
    public function startAuth(User $user): array
    {
        try {
            $sessionFile = $this->generateSessionFile($user);
            $sessionPath = config('telegram.session_path') . '/' . $sessionFile;

            $api = new API($sessionPath, $this->settings);

            // Check if already logged in
            if ($api->getSelf()) {
                return $this->handleExistingAuth($user, $api, $sessionFile);
            }

            // Start phone number auth
            return [
                'status' => 'phone_required',
                'session_file' => $sessionFile,
                'message' => 'Please provide your phone number to continue'
            ];

        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => 'Failed to initialize Telegram authentication: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Send phone number for authentication
     */
    public function sendPhoneNumber(User $user, string $phoneNumber, string $sessionFile): array
    {
        try {
            $sessionPath = config('telegram.session_path') . '/' . $sessionFile;
            $api = new API($sessionPath, $this->settings);

            $sentCode = $api->phoneLogin($phoneNumber);

            return [
                'status' => 'code_required',
                'session_file' => $sessionFile,
                'phone_number' => $phoneNumber,
                'message' => 'Please enter the verification code sent to your phone'
            ];

        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => 'Failed to send code: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Complete authentication with verification code
     */
    public function completeAuth(User $user, string $code, string $sessionFile, string $phoneNumber): array
    {
        try {
            $sessionPath = config('telegram.session_path') . '/' . $sessionFile;
            $api = new API($sessionPath, $this->settings);

            $authorization = $api->completePhoneLogin($code);

            if (isset($authorization['_']) && $authorization['_'] === 'auth.authorization') {
                return $this->saveUserAuth($user, $api, $sessionFile, $phoneNumber);
            }

            return [
                'status' => 'error',
                'message' => 'Invalid verification code'
            ];

        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => 'Authentication failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Handle 2FA password if required
     */
    public function handle2FA(User $user, string $password, string $sessionFile): array
    {
        try {
            $sessionPath = config('telegram.session_path') . '/' . $sessionFile;
            $api = new API($sessionPath, $this->settings);

            $authorization = $api->complete2FALogin($password);

            if (isset($authorization['_']) && $authorization['_'] === 'auth.authorization') {
                return $this->saveUserAuth($user, $api, $sessionFile);
            }

            return [
                'status' => 'error',
                'message' => 'Invalid 2FA password'
            ];

        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => '2FA authentication failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get user's accessible channels
     */
    public function getUserChannels(TelegramAccount $telegramAccount): array
    {
        try {
            Log::info('Getting channels for Telegram account', [
                'telegram_user_id' => $telegramAccount->telegram_user_id
            ]);

            $api = new API($telegramAccount->getSessionPath(), $this->settings);
            Log::debug('Initialized Telegram API');

            // Get all dialogs using the messages API
            Log::debug('Fetching dialogs from Telegram API');
            try {
                $dialogsResponse = $api->messages->getDialogs();
                $dialogs = $dialogsResponse['dialogs'] ?? [];
                Log::info('Retrieved dialogs from Telegram API', [
                    'dialog_count' => count($dialogs),
                    'response_keys' => array_keys($dialogsResponse)
                ]);
            } catch (Exception $e) {
                Log::error('Failed to get dialogs', ['error' => $e->getMessage()]);
                // Fallback to getFullDialogs
                $dialogs = $api->getFullDialogs();
                Log::info('Retrieved dialogs using fallback method', [
                    'dialog_count' => count($dialogs)
                ]);
            }

            $channels = [];

            foreach ($dialogs as $dialogId => $dialog) {
                // Skip if dialog is not an array or doesn't have the expected structure
                if (!is_array($dialog) || !isset($dialog['peer'])) {
                    continue;
                }

                $peerId = $dialog['peer'];

                // Check if this is a channel/supergroup (negative ID starting with -100)
                if (is_numeric($peerId) && $peerId < 0) {
                    $peerIdStr = (string)$peerId;

                    // Channels/supergroups have IDs starting with -100
                    if (strpos($peerIdStr, '-100') === 0) {
                        try {
                            // Extract the actual channel ID (remove the -100 prefix)
                            $actualChannelId = substr($peerIdStr, 4);

                            Log::debug('Processing channel dialog', [
                                'original_peer_id' => $peerId,
                                'actual_channel_id' => $actualChannelId
                            ]);

                            $peerInfo = $api->getFullInfo($peerId);

                            if ($peerInfo && isset($peerInfo['Chat'])) {
                                $channelInfo = $peerInfo['Chat'];
                                $fullInfo = $peerInfo['full'] ?? [];

                                $channel = [
                                    'id' => $actualChannelId,
                                    'title' => $channelInfo['title'] ?? 'Unknown',
                                    'username' => $channelInfo['username'] ?? null,
                                    'type' => $channelInfo['_'] ?? 'channel',
                                    'participant_count' => $fullInfo['participants_count'] ?? 0,
                                    'access_hash' => $channelInfo['access_hash'] ?? null,
                                    'original_peer_id' => $peerId,
                                ];

                                Log::debug('Retrieved channel info', $channel);
                                $channels[] = $channel;
                            } else {
                                Log::debug('No chat info found for channel', ['peer_id' => $peerId]);
                            }
                        } catch (Exception $e) {
                            Log::warning('Failed to get channel info', [
                                'channel_id' => $peerId,
                                'actual_channel_id' => $actualChannelId,
                                'error' => $e->getMessage()
                            ]);
                            continue;
                        }
                    }
                }
            }

            Log::info('Retrieved channels', [
                'channel_count' => count($channels)
            ]);

            // Update channels in database
            Log::debug('Updating channels in database', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'channel_count' => count($channels)
            ]);

            $telegramAccount->update([
                'channels' => $channels,
                'last_sync_at' => now()
            ]);

            return $channels;

        } catch (Exception $e) {
            Log::error('Failed to get user channels', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Search for channels by name or username
     */
    public function searchChannels(TelegramAccount $telegramAccount, string $query): array
    {
        try {
            Log::info('Starting channel search', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'query' => $query
            ]);

            $api = new API($telegramAccount->getSessionPath(), $this->settings);

            // Ensure API is initialized
            if (!$api->getSelf()) {
                Log::error('API not initialized properly');
                throw new Exception('API not initialized properly');
            }

            Log::debug('API initialized successfully, starting search');

            // Search for public channels/groups using the proper parameter format
            $searchResults = $api->messages->searchGlobal([
                'q' => $query,
                'filter' => ['_' => 'inputMessagesFilterEmpty'],
                'limit' => 20
            ]);
//search log
            Log::debug('Search results', [
                'search_results' => $searchResults
            ]);
            $channels = [];

            // First get all unique chat IDs from the messages
            $chatIds = [];
            if (isset($searchResults['messages'])) {
                foreach ($searchResults['messages'] as $message) {
                    if (isset($message['peer_id']['channel_id'])) {
                        $chatIds[] = $message['peer_id']['channel_id'];
                    }
                }
            }
            $chatIds = array_unique($chatIds);

            // Get full info for each channel
            foreach ($chatIds as $chatId) {
                try {
                    $peerInfo = $api->getFullInfo('channel#' . $chatId);

                    if ($peerInfo && isset($peerInfo['Chat'])) {
                        $channelInfo = $peerInfo['Chat'];
                        $fullInfo = $peerInfo['full'] ?? [];

                        // Only add if it's a channel or supergroup
                        if (in_array($channelInfo['_'], ['channel', 'supergroup'])) {
                            $channels[] = [
                                'id' => $chatId,
                                'title' => $channelInfo['title'] ?? 'Unknown',
                                'username' => $channelInfo['username'] ?? null,
                                'type' => $channelInfo['_'],
                                'participant_count' => $fullInfo['participants_count'] ?? 0,
                                'access_hash' => $channelInfo['access_hash'] ?? null,
                                'is_member' => !empty($channelInfo['left']) ? false : true,
                                'is_private' => empty($channelInfo['username']),
                            ];
                        }
                    }
                } catch (Exception $e) {
                    Log::warning('Failed to get channel info', [
                        'channel_id' => $chatId,
                        'error' => $e->getMessage()
                    ]);
                    continue;
                }
            }

            Log::info('Search completed', [
                'query' => $query,
                'results_count' => count($channels)
            ]);

            return $channels;

        } catch (Exception $e) {
            Log::error('Failed to search channels', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'query' => $query,
                'error' => $e->getMessage()
            ]);
            dd($e->getMessage());
            return [];
        }
    }

    /**
     * Join a channel by username or invite link
     */
    public function joinChannel(TelegramAccount $telegramAccount, string $channelIdentifier): array
    {
        try {
            Log::info('Attempting to join channel', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'channel_identifier' => $channelIdentifier
            ]);

            $api = new API($telegramAccount->getSessionPath(), $this->settings);

            // Check if it's an invite link
            if (strpos($channelIdentifier, 't.me/') !== false || strpos($channelIdentifier, 'telegram.me/') !== false) {
                // Extract the part after the last /
                $parts = explode('/', $channelIdentifier);
                $username = end($parts);

                // Remove + if it's an invite link
                if (strpos($username, '+') === 0) {
                    $inviteHash = substr($username, 1);
                    $result = $api->messages->importChatInvite($inviteHash);
                } else {
                    // It's a username
                    $result = $api->channels->joinChannel([
                        'channel' => $username
                    ]);
                }
            } else {
                // Direct username or channel ID
                $result = $api->channels->joinChannel([
                    'channel' => $channelIdentifier
                ]);
            }

            if (isset($result['_'])) {
                Log::info('Successfully joined channel', [
                    'channel_identifier' => $channelIdentifier,
                    'result_type' => $result['_']
                ]);

                return [
                    'status' => 'success',
                    'message' => 'Successfully joined channel',
                    'channel_info' => $result
                ];
            }

            return [
                'status' => 'error',
                'message' => 'Failed to join channel'
            ];

        } catch (Exception $e) {
            Log::error('Failed to join channel', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'channel_identifier' => $channelIdentifier,
                'error' => $e->getMessage()
            ]);

            return [
                'status' => 'error',
                'message' => 'Failed to join channel: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get messages from a specific channel
     */
    public function getChannelMessages(TelegramAccount $telegramAccount, int $channelId, int $limit = 100): array
    {
        try {
            Log::info('Getting channel messages', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'channel_id' => $channelId,
                'limit' => $limit
            ]);

            $api = new API($telegramAccount->getSessionPath(), $this->settings);

            // Convert channel ID to the format used by Telegram (-100 prefix)
            $peerId = -100 . $channelId;

            $messages = $api->messages->getHistory([
                'peer' => $peerId,
                'limit' => $limit,
                'offset_id' => 0,
                'offset_date' => 0,
                'add_offset' => 0,
                'max_id' => 0,
                'min_id' => 0,
                'hash' => 0
            ]);

            $processedMessages = [];

            if (isset($messages['messages'])) {
                foreach ($messages['messages'] as $message) {
                    if (isset($message['message']) && !empty($message['message'])) {
                        $processedMessages[] = [
                            'id' => $message['id'],
                            'message' => $message['message'],
                            'date' => $message['date'],
                            'from_id' => $message['from_id'] ?? null,
                            'reply_to' => $message['reply_to'] ?? null,
                        ];
                    }
                }
            }

            Log::info('Retrieved channel messages', [
                'channel_id' => $channelId,
                'message_count' => count($processedMessages)
            ]);

            return $processedMessages;

        } catch (Exception $e) {
            Log::error('Failed to get channel messages', [
                'telegram_user_id' => $telegramAccount->telegram_user_id,
                'channel_id' => $channelId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Check if user can access specific channel
     */
    public function canAccessChannel(TelegramAccount $telegramAccount, int $channelId): bool
    {
        try {
            $api = new API($telegramAccount->getSessionPath(), $this->settings);

            // Convert channel ID to the format used by Telegram (-100 prefix)
            $peerId = -100 . $channelId;
            $peerInfo = $api->getFullInfo($peerId);
            $channelInfo = $peerInfo['Chat'] ?? null;

            return $channelInfo && ($channelInfo['_'] === 'channel' || $channelInfo['_'] === 'supergroup');

        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Disconnect Telegram account
     */
    public function disconnect(TelegramAccount $telegramAccount): bool
    {
        try {
            // Delete session files and directory
            $sessionPath = $telegramAccount->getSessionPath();

            // If it's a directory (MadelineProto creates directories for sessions)
            if (is_dir($sessionPath)) {
                $this->deleteDirectory($sessionPath);
            }
            // If it's a file
            elseif (is_file($sessionPath)) {
                unlink($sessionPath);
            }

            // Update database
            $telegramAccount->update([
                'is_authenticated' => false,
                'channels' => null,
                'last_sync_at' => null
            ]);

            return true;

        } catch (Exception $e) {
            return false;
        }
    }

    private function generateSessionFile(User $user): string
    {
        return 'user_' . $user->id . '_' . Str::random(10) . '.madeline';
    }

    /**
     * Recursively delete a directory and all its contents
     */
    private function deleteDirectory(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        $files = array_diff(scandir($dir), ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }

        return rmdir($dir);
    }

    private function handleExistingAuth(User $user, API $api, string $sessionFile): array
    {
        $self = $api->getSelf();

        $telegramAccount = $user->telegramAccount()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'telegram_user_id' => $self['id'],
                'phone_number' => $self['phone'] ?? null,
                'username' => $self['username'] ?? null,
                'first_name' => $self['first_name'] ?? null,
                'last_name' => $self['last_name'] ?? null,
                'session_file' => $sessionFile,
                'is_authenticated' => true,
            ]
        );

        return [
            'status' => 'authenticated',
            'telegram_account' => $telegramAccount,
            'message' => 'Already authenticated with Telegram'
        ];
    }

    private function saveUserAuth(User $user, API $api, string $sessionFile, string $phoneNumber = null): array
    {
        $self = $api->getSelf();

        $telegramAccount = $user->telegramAccount()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'telegram_user_id' => $self['id'],
                'phone_number' => $phoneNumber ?? $self['phone'] ?? null,
                'username' => $self['username'] ?? null,
                'first_name' => $self['first_name'] ?? null,
                'last_name' => $self['last_name'] ?? null,
                'session_file' => $sessionFile,
                'is_authenticated' => true,
            ]
        );

        // Get user channels
        $this->getUserChannels($telegramAccount);

        return [
            'status' => 'authenticated',
            'telegram_account' => $telegramAccount,
            'message' => 'Successfully authenticated with Telegram'
        ];
    }
}
