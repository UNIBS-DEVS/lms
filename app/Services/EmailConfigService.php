<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class EmailConfigService
{
    protected $apiUrl = 'https://tools.unibs.in/api/LmsClientsSysConfigAPI/UNIBS_LMS';

    public function getConfig()
    {
        $response = Http::get($this->apiUrl);

        if ($response->successful()) {
            return $response->json();
        }

        throw new \Exception('Failed to fetch email config');
    }


    public function sendMail(EmailConfigService $service)
    {
        $config = $service->getConfig();

        // Example: access credentials
        $clientId = $config['client_id'] ?? null;
        $clientSecret = $config['client_secret'] ?? null;

        // Use these to call Microsoft Graph API
    }
}
