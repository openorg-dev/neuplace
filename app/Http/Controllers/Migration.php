<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessInitialGmail;
use App\Models\GoogleToken;
use App\Services\GoogleService;
use Google\Client;
use Google\Service\Gmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class Migration extends Controller
{
    public function index(GoogleService $googleService)
    {

        $authUrl = $googleService->getAuthUrl();

        return view('migration/index', [
            'authUrl' => $authUrl,
        ]);
    }

    // Callback
    // Callback function for Google OAuth
    // public function auth()
    // {
    //   $code = request('code');

    //   $client = new Client();

    //   $client->setAccessType('offline');
    //   $client->setApprovalPrompt('force');

    //   $client->setClientID(env('GOOGLE_CLIENT_ID'));
    //   $client->setClientSecret(env('GOOGLE_CLIENT_SECRET'));
    //   $client->setRedirectUri(env('GOOGLE_REDIRECT_URI'));
    //   $client->setScopes([
    //     Gmail::GMAIL_SETTINGS_BASIC,
    //     Gmail::GMAIL_READONLY
    //   ]);

    //   $tokenData = $client->fetchAccessTokenWithAuthCode($code);

    //   if (isset($tokenData['error'])) {
    //     return response()->json([
    //       'error' => 'Access token could not be fetched.',
    //       'message' => $tokenData['error_description'] ?? $tokenData['error'],
    //       'details' => $tokenData,
    //     ], 400);
    //   }

    //   $accessToken = $tokenData['access_token'];
    //   $refreshToken = $tokenData['refresh_token'] ?? null;
    //   $expiresIn = $tokenData['expires_in'] ?? 3600;

    //   // Save or update token
    //   GoogleToken::updateOrCreate(
    //     ['user_id' => Auth::id()],
    //     [
    //       'access_token' => $accessToken,
    //       'refresh_token' => $refreshToken,
    //       'expires_at' => now()->addSeconds($expiresIn)
    //     ]
    //   );

    //   return redirect()->route('listSources');
    // }

    public function auth(GoogleService $googleService)
    {
        try {
            if (request('state') !== session('oauth_state')) {
                throw new \RuntimeException('Invalid state parameter');
            }

            $code = request('code');

            $tokenData = $googleService->exchangeCodeForToken($code);

            $googleService->saveTokens(
                Auth::id(),
                $tokenData['access_token'],
                $tokenData['refresh_token'] ?? null,
                $tokenData['expires_in'] ?? 3600
            );

            return redirect()->route('migration.listing');

        } catch (\Exception $e) {
            Log::error('Google auth failed: '.$e->getMessage());

            return redirect()->route('migration.start')->withErrors([
                'message' => 'Could not connect to your Google account. Please try again.',
            ]);
        }
    }

    public function init()
    {
        Log::debug('gmail sync dispatched');
        ProcessInitialGmail::dispatch(Auth::user());
        echo 'asddd';
    }
}
