<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class MicrosoftMailService
{
    public function send($accessToken, $from, $to, $subject, $body)
    {
        $url = "https://graph.microsoft.com/v1.0/users/{$from}/sendMail";

        $response = Http::withToken($accessToken)->post($url, [
            "message" => [
                "subject" => $subject,
                "body" => [
                    "contentType" => "HTML",
                    "content" => $body
                ],
                "toRecipients" => [
                    [
                        "emailAddress" => [
                            "address" => $to
                        ]
                    ]
                ]
            ]
        ]);

        if (!$response->successful()) {
            throw new \Exception('Mail sending failed: ' . $response->body());
        }

        return true;
    }

    public function sendWithAttachment($accessToken, $from, $to, $subject, $body, $attachments = [])
    {
        $url = "https://graph.microsoft.com/v1.0/users/{$from}/sendMail";

        $response = Http::withToken($accessToken)->post($url, [
            "message" => [
                "subject" => $subject,
                "body" => [
                    "contentType" => "HTML",
                    "content" => $body
                ],
                "toRecipients" => [
                    [
                        "emailAddress" => [
                            "address" => $to
                        ]
                    ]
                ],
                "attachments" => $attachments
            ]
        ]);

        if (!$response->successful()) {
            throw new \Exception('Mail sending failed: ' . $response->body());
        }

        return true;
    }
}
