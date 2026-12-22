<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Kirim pesan teks lewat gateway WhatsApp yang sama dengan webstore (WA_API_URL / WA_API_KEY). */
class WhatsAppClient
{
    public function configured(): bool
    {
        return (bool) (config('services.whatsapp.api_url') && config('services.whatsapp.api_key'));
    }

    /** @return bool true bila gateway menerima pesan */
    public function send(string $to, string $message): bool
    {
        if (! $this->configured()) {
            Log::warning('WhatsApp skipped: WA_API_URL / WA_API_KEY belum diisi.');

            return false;
        }

        try {
            $response = Http::withHeaders(['Authorization' => config('services.whatsapp.api_key')])
                ->timeout(15)
                ->post(config('services.whatsapp.api_url'), [
                    'recipient_type' => 'individual',
                    'to' => $to,
                    'type' => 'text',
                    'text' => ['body' => $message],
                ]);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp send failed', ['to' => $to, 'error' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('WhatsApp send rejected', ['to' => $to, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

            return false;
        }

        return true;
    }
}
