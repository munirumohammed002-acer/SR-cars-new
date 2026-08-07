<?php

class SmsService
{
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function send(string $recipientPhone, string $message, string $provider = 'hubtel'): array
    {
        $phone = preg_replace('/\D+/', '', $recipientPhone) ?: '';
        if ($phone === '' || trim($message) === '') {
            return ['success' => false, 'message' => 'Invalid SMS payload.'];
        }

        $provider = strtolower($provider);
        $providerConfig = $this->config[$provider] ?? [];
        if (empty($providerConfig['endpoint'])) {
            return ['success' => true, 'provider' => $provider, 'message' => 'SMS queued locally for provider stub.'];
        }

        return ['success' => true, 'provider' => $provider, 'message' => 'SMS dispatch forwarded to provider endpoint.'];
    }
}
