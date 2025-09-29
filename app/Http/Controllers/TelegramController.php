<?php

namespace App\Http\Controllers;

use App\Services\TelegramAuthService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class TelegramController extends Controller
{
    public function __construct(
        private TelegramAuthService $telegramAuthService
    ) {}

    /**
     * Show Telegram authentication page
     */
    public function index(): Response
    {
        $user = Auth::user();
        $telegramAccount = $user->telegramAccount;

        return Inertia::render('Telegram/Index', [
            'telegramAccount' => $telegramAccount,
            'isAuthenticated' => $user->hasTelegramAccount(),
            'channels' => $telegramAccount?->channels ?? [],
        ]);
    }

    /**
     * Start Telegram authentication process
     */
    public function startAuth(): JsonResponse
    {
        $user = Auth::user();
        $result = $this->telegramAuthService->startAuth($user);

        return response()->json($result);
    }

    /**
     * Send phone number for verification
     */
    public function sendPhone(Request $request): JsonResponse
    {
        $request->validate([
            'phone_number' => 'required|string',
            'session_file' => 'required|string',
        ]);

        $user = Auth::user();
        $result = $this->telegramAuthService->sendPhoneNumber(
            $user,
            $request->phone_number,
            $request->session_file
        );

        return response()->json($result);
    }

    /**
     * Complete authentication with verification code
     */
    public function verifyCode(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string',
            'session_file' => 'required|string',
            'phone_number' => 'required|string',
        ]);

        $user = Auth::user();
        $result = $this->telegramAuthService->completeAuth(
            $user,
            $request->code,
            $request->session_file,
            $request->phone_number
        );

        return response()->json($result);
    }

    /**
     * Handle 2FA password
     */
    public function verify2FA(Request $request): JsonResponse
    {
        $request->validate([
            'password' => 'required|string',
            'session_file' => 'required|string',
        ]);

        $user = Auth::user();
        $result = $this->telegramAuthService->handle2FA(
            $user,
            $request->password,
            $request->session_file
        );

        return response()->json($result);
    }

    /**
     * Refresh user channels
     */
    public function refreshChannels(): JsonResponse
    {
        $user = Auth::user();

        if (!$user->hasTelegramAccount()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Telegram account connected'
            ], 400);
        }

        $channels = $this->telegramAuthService->getUserChannels($user->telegramAccount);

        return response()->json([
            'status' => 'success',
            'channels' => $channels
        ]);
    }

    /**
     * Check channel access
     */
    public function checkChannel(Request $request): JsonResponse
    {
        $request->validate([
            'channel_id' => 'required|integer',
        ]);

        $user = Auth::user();

        if (!$user->hasTelegramAccount()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Telegram account connected'
            ], 400);
        }

        $canAccess = $this->telegramAuthService->canAccessChannel(
            $user->telegramAccount,
            $request->channel_id
        );

        return response()->json([
            'status' => 'success',
            'can_access' => $canAccess
        ]);
    }

    /**
     * Search for channels by name or username
     */
    public function searchChannels(Request $request): JsonResponse
    {
        $request->validate([
            'query' => 'required|string|min:3',
        ]);

        $user = Auth::user();

        if (!$user->hasTelegramAccount()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Telegram account connected'
            ], 400);
        }
        $channels = $this->telegramAuthService->searchChannels(
            $user->telegramAccount,
            $request->input('query')
        );

        return response()->json([
            'status' => 'success',
            'channels' => $channels
        ]);
    }

    /**
     * Join a channel by username or invite link
     */
    public function joinChannel(Request $request): JsonResponse
    {
        $request->validate([
            'channel_identifier' => 'required|string',
        ]);

        $user = Auth::user();

        if (!$user->hasTelegramAccount()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Telegram account connected'
            ], 400);
        }

        $result = $this->telegramAuthService->joinChannel(
            $user->telegramAccount,
            $request->channel_identifier
        );

        return response()->json($result);
    }

    /**
     * Get messages from a specific channel
     */
    public function getChannelMessages(Request $request): JsonResponse
    {
        $request->validate([
            'channel_id' => 'required|integer',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $user = Auth::user();

        if (!$user->hasTelegramAccount()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Telegram account connected'
            ], 400);
        }

        $messages = $this->telegramAuthService->getChannelMessages(
            $user->telegramAccount,
            $request->channel_id,
            $request->limit ?? 50
        );
        return response()->json([
            'status' => 'success',
            'messages' => $messages
        ]);
    }

    /**
     * Disconnect Telegram account
     */
    public function disconnect(): JsonResponse
    {
        $user = Auth::user();

        if (!$user->hasTelegramAccount()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Telegram account connected'
            ], 400);
        }

        $success = $this->telegramAuthService->disconnect($user->telegramAccount);

        if ($success) {
            return response()->json([
                'status' => 'success',
                'message' => 'Telegram account disconnected successfully'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Failed to disconnect Telegram account'
        ], 500);
    }
}
