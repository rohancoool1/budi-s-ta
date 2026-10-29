<?php
// Validate configuration without printing secrets or contacting OTP providers.
$errors = [];
$get = static fn (string $key): string => trim((string) getenv($key));
$require = static function (bool $condition, string $message) use (&$errors): void {
    if (! $condition) { $errors[] = $message; }
};
$domain = $get('DOMAIN');
$require((bool) preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain)
    && ! str_contains($domain, 'isi-domain') && ! str_ends_with($domain, '.test'), 'DOMAIN harus hostname publik, tanpa https/path/port.');
$require($get('APP_ENV') === 'production', 'APP_ENV harus production.');
$require($get('APP_DEBUG') === 'false', 'APP_DEBUG harus false.');
$require($get('APP_URL') === 'https://'.$domain, 'APP_URL harus https://DOMAIN.');
$key = $get('APP_KEY');
$require(str_starts_with($key, 'base64:') && strlen((string) base64_decode(substr($key, 7), true)) === 32, 'APP_KEY harus key AES-256 yang valid.');
foreach (['DB_PASSWORD', 'DB_ROOT_PASSWORD'] as $field) {
    $require(strlen($get($field)) >= 20 && ! in_array($get($field), ['barbershop_secret', 'root_secret'], true), "$field minimal 20 karakter; gunakan hasil setup.sh.");
}
$require($get('DB_PASSWORD') !== $get('DB_ROOT_PASSWORD'), 'Password user database dan root harus berbeda.');
foreach (['ACME_EMAIL', 'ADMIN_EMAIL', 'MAIL_FROM_ADDRESS'] as $field) {
    $v = $get($field);
    $require((bool) filter_var($v, FILTER_VALIDATE_EMAIL) && ! str_contains($v, 'example.com'), "$field harus email yang valid, bukan contoh.");
}
$require(strlen($get('ADMIN_PASSWORD')) >= 12, 'ADMIN_PASSWORD minimal 12 karakter.');
$require($get('MAIL_MAILER') === 'smtp' && $get('CUSTOMER_OTP_MAILER') === 'smtp', 'Mailer OTP production harus smtp.');
foreach (['MAIL_HOST', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'FONNTE_TOKEN'] as $field) {
    $require($get($field) !== '', "$field belum diisi.");
}
$require(in_array($get('MAIL_SCHEME'), ['smtp', 'smtps'], true), 'MAIL_SCHEME harus smtp atau smtps.');
$require(ctype_digit($get('MAIL_PORT')) && (int) $get('MAIL_PORT') > 0 && (int) $get('MAIL_PORT') <= 65535, 'MAIL_PORT tidak valid.');
$require($get('SESSION_SECURE_COOKIE') === 'true', 'SESSION_SECURE_COOKIE harus true.');
$require($get('TRUST_PROXIES') === 'true', 'TRUST_PROXIES harus true untuk jaringan proxy internal paket ini.');
if ($errors) {
    fwrite(STDERR, "Konfigurasi production belum lengkap:\n- ".implode("\n- ", $errors)."\n");
    exit(1);
}
fwrite(STDOUT, "Konfigurasi production valid (koneksi SMTP/Fonnte belum diuji).\n");
