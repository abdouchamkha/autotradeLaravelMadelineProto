<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Telegram API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for Telegram MTProto API access. Get these values from
    | https://my.telegram.org/apps
    |
    */

    'api_id' => env('TELEGRAM_API_ID'),
    'api_hash' => env('TELEGRAM_API_HASH'),
    
    /*
    |--------------------------------------------------------------------------
    | Bot Token (Optional)
    |--------------------------------------------------------------------------
    |
    | Bot token from @BotFather - only needed for bot operations
    |
    */
    
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    
    /*
    |--------------------------------------------------------------------------
    | Session Storage
    |--------------------------------------------------------------------------
    |
    | Directory where user Telegram sessions will be stored
    |
    */
    
    'session_path' => storage_path('app/telegram_sessions'),
    
    /*
    |--------------------------------------------------------------------------
    | Default Channel Monitoring
    |--------------------------------------------------------------------------
    |
    | Default channels to monitor for trading signals
    |
    */
    
    'default_channels' => [
        // Add default channel IDs here
        // -1002526280469,
    ],
    
    /*
    |--------------------------------------------------------------------------
    | Session Settings
    |--------------------------------------------------------------------------
    |
    | MadelineProto session settings
    |
    */
    
    'settings' => [
        'app_info' => [
            'api_id' => env('TELEGRAM_API_ID'),
            'api_hash' => env('TELEGRAM_API_HASH'),
        ],
        'logger' => [
            'logger' => \danog\MadelineProto\Logger::ECHO_LOGGER,
            'logger_level' => \danog\MadelineProto\Logger::LEVEL_VERBOSE,
        ],
        'peer' => [
            'full_fetch' => true,
        ],
        'updates' => [
            'handle_updates' => true,
        ],
    ],
];
