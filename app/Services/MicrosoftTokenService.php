<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class MicrosoftTokenService
{
    public function getAccessToken($tenantId, $clientId, $clientSecret)
    {
        $url = "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token";

        $response = Http::asForm()->post($url, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]);

        if (!$response->successful()) {
            throw new \Exception('Token generation failed');
        }

        return $response->json()['access_token'];
    }
}
