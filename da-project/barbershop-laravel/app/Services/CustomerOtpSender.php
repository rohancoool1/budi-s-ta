<?php

namespace App\Services;

use App\Mail\CustomerVerificationMail;
use App\Support\CustomerContact;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class CustomerOtpSender
{
    public function assertConfigured(string $channel): void
    {
        abort_unless(in_array($channel, ['email', 'phone'], true), 404);
        if ($channel === 'phone') {
            if (trim((string) config('customer_verification.fonnte_token')) === '') {
                throw new RuntimeException('WhatsApp OTP requires a Fonnte device token.');
            }
            return;
        }
        $mailer = config('customer_verification.email_mailer');
        // Never silently treat a log/array delivery as verification email.
        if (config("mail.mailers.{$mailer}.transport") !== 'smtp'
            || ! config("mail.mailers.{$mailer}.host") || ! config('mail.from.address')) {
            throw new RuntimeException('OTP email requires an SMTP mailer.');
        }
    }

    public function send(string $channel, string $destination, string $code): void
    {
        $this->assertConfigured($channel);
        $minutes = (int) config('customer_verification.expires_minutes');
        if ($channel === 'email') {
            Mail::mailer(config('customer_verification.email_mailer'))
                ->to($destination)->send(new CustomerVerificationMail($code, $minutes));
            return;
        }
        $destination = CustomerContact::normalizePhone($destination);
        if (! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $destination)) {
            throw new RuntimeException('Invalid WhatsApp destination.');
        }
        $response = Http::asForm()->acceptJson()->withHeaders([
            'Authorization' => trim((string) config('customer_verification.fonnte_token')),
        ])->timeout(15)->connectTimeout(5)->withoutRedirecting()
            ->post('https://api.fonnte.com/send', [
                'target' => substr($destination, 1),
                'message' => config('app.name').' — Kode verifikasi nomor WhatsApp Anda: '.$code
                    .'. Berlaku '.$minutes.' menit. Jangan bagikan kode ini kepada siapa pun.',
                'countryCode' => '0',
                'connectOnly' => true,
            ]);
        $ids = $response->json('id');
        if (! $response->successful() || $response->json('status') !== true
            || ! is_array($ids) || count($ids) !== 1
            || ! (is_string($ids[0] ?? null) || is_int($ids[0] ?? null))
            || trim((string) ($ids[0] ?? '')) === '') {
            throw new RuntimeException('Fonnte did not accept the OTP request.');
        }
        // Provider acceptance is not delivery or contact verification.
    }
}
