<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

class EmailService
{
    protected $configService;
    protected $tokenService;
    protected $mailService;

    public function __construct(
        EmailConfigService $configService,
        MicrosoftTokenService $tokenService,
        MicrosoftMailService $mailService
    ) {
        $this->configService = $configService;
        $this->tokenService  = $tokenService;
        $this->mailService   = $mailService;
    }

    /**
     * ✅ MAIN SEND METHOD
     */
    public function send($to, $subject, $html, $attachments = [])
    {
        try {
            $config = $this->configService->getConfig();

            if (!$config || !isset($config['data'])) {
                throw new \Exception('Email config missing');
            }

            $data = $config['data'];

            // Normalize recipients
            $recipients = is_array($to) ? $to : [$to];

            if ($data['auth_type'] === 'microsoft') {
                return $this->sendViaMicrosoft(
                    $recipients,
                    $subject,
                    $html,
                    $data,
                    $attachments // ✅ FIXED
                );
            }

            if ($data['auth_type'] === 'google') {
                return $this->sendViaSMTP(
                    $recipients,
                    $subject,
                    $html,
                    $data,
                    $attachments // ✅ FIXED
                );
            }

            throw new \Exception('Invalid auth_type');
        } catch (\Exception $e) {

            Log::error('EmailService Error: ' . $e->getMessage());

            // 🔥 Fallback Microsoft → SMTP
            try {
                if (isset($data) && $data['auth_type'] === 'microsoft') {

                    Log::warning('Fallback to SMTP triggered');

                    return $this->sendViaSMTP(
                        $recipients,
                        $subject,
                        $html,
                        $data,
                        $attachments // ✅ FIXED
                    );
                }
            } catch (\Exception $fallbackError) {
                Log::error('Fallback Failed: ' . $fallbackError->getMessage());
            }

            return false;
        }
    }

    /**
     * ✅ MICROSOFT GRAPH (WITH ATTACHMENTS)
     */
    private function sendViaMicrosoft($recipients, $subject, $html, $data, $attachments = [])
    {
        $tenantId     = $data['graph_tenant_id'];
        $clientId     = $data['graph_client_id'];
        $clientSecret = $data['graph_client_secret'];
        $fromEmail    = $data['graph_from_email'];

        $token = $this->tokenService->getAccessToken(
            $tenantId,
            $clientId,
            $clientSecret
        );

        $attachmentData = [];

        foreach ($attachments as $file) {
            $attachmentData[] = [
                "@odata.type" => "#microsoft.graph.fileAttachment",
                "name"        => $file['name'],
                "contentType" => $file['mime'],
                "contentBytes" => base64_encode($file['content']),
            ];
        }

        foreach ($recipients as $to) {

            $this->mailService->sendWithAttachment(
                $token,
                $fromEmail,
                $to,
                $subject,
                $html,
                $attachmentData
            );
        }

        return true;
    }

    /**
     * ✅ GOOGLE SMTP (WITH ATTACHMENTS)
     */
    private function sendViaSMTP($recipients, $subject, $html, $data, $attachments = [])
    {
        // Reset mailer (important)
        app()->forgetInstance('mailer');
        app()->forgetInstance('mail.manager');

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp.transport', 'smtp');
        Config::set('mail.mailers.smtp.host', $data['smtp_host']);
        Config::set('mail.mailers.smtp.port', $data['smtp_port']);
        Config::set('mail.mailers.smtp.username', $data['smtp_admin_user']);
        Config::set('mail.mailers.smtp.password', $data['smtp_admin_pass']);
        Config::set('mail.mailers.smtp.encryption', $data['smtp_auth']);

        Config::set('mail.from.address', $data['smtp_admin_user']);
        Config::set('mail.from.name', 'UNIBS');

        foreach ($recipients as $to) {

            Mail::send([], [], function ($message) use ($to, $subject, $html, $data, $attachments) {

                $message->from($data['smtp_admin_user'], 'UNIBS')
                    ->to($to)
                    ->subject($subject)
                    ->html($html);

                foreach ($attachments as $file) {

                    // ✅ RAW CONTENT (optional)
                    if (isset($file['content'])) {
                        $message->attachData(
                            $file['content'],
                            $file['name'],
                            ['mime' => $file['mime']]
                        );
                    }

                    // ✅ FILE PATH (MAIN METHOD)
                    if (isset($file['path']) && file_exists($file['path'])) {
                        $message->attach(
                            $file['path'],
                            [
                                'as' => $file['name'] ?? basename($file['path']),
                                'mime' => $file['mime'] ?? 'application/octet-stream'
                            ]
                        );
                    }
                }
            });
        }

        return true;
    }
}
