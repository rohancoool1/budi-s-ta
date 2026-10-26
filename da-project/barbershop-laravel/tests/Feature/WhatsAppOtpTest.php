<?php

namespace Tests\Feature;

use App\Mail\CustomerVerificationMail;
use App\Models\Customer;
use App\Models\CustomerVerificationCode;
use App\Services\CustomerOtpSender;
use App\Services\CustomerVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WhatsAppOtpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['customer_verification.fonnte_token' => 'dummy-token-for-tests',
            'customer_verification.email_mailer' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => 'test@example.test']);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['api.fonnte.com/send' => Http::response(['status' => true, 'id' => ['queued-1']], 200)]);
    }

    public static function phoneFormats(): array
    {
        return [['081234567890'], ['6281234567890'], ['+6281234567890'], ['+62 812-3456-7890']];
    }

    #[DataProvider('phoneFormats')]
    public function test_bb05_bb07_fonnte_receives_normalized_target_and_raw_token(string $phone): void
    {
        $this->post(route('customer.register.store'), $this->registration(['phone' => $phone]))
            ->assertSessionHasNoErrors()->assertRedirect(route('customer.verification.notice'));
        Http::assertSent(fn ($request) => $request->url() === 'https://api.fonnte.com/send'
            && $request->method() === 'POST' && $request->hasHeader('Authorization', 'dummy-token-for-tests')
            && $request['target'] === '6281234567890' && $request['countryCode'] === '0'
            && $request['connectOnly'] === true && preg_match('/[0-9]{6}/', $request['message']));
        Http::assertSentCount(1);
        $customer = Customer::firstOrFail();
        $record = CustomerVerificationCode::where('channel', 'phone')->firstOrFail();
        $this->assertSame('+6281234567890', $customer->phone);
        $this->assertNotNull($record->sent_at);
        $this->assertNull($customer->phone_verified_at);
        $this->assertTrue(Hash::check($this->phoneCode(), $record->code_hash));
        Mail::assertSent(CustomerVerificationMail::class, 1);
    }

    public static function channelOrders(): array
    {
        return [['email', 'phone'], ['phone', 'email']];
    }

    #[DataProvider('channelOrders')]
    public function test_bb08_bb09_bb10_both_channels_are_required_in_either_order(string $first, string $second): void
    {
        $customer = $this->register();
        $codes = ['email' => Mail::sent(CustomerVerificationMail::class)->last()->code, 'phone' => $this->phoneCode()];
        $this->verify($first, $codes[$first])->assertRedirect(route('customer.verification.notice'));
        $this->assertFalse($customer->fresh()->hasVerifiedContacts());
        $this->get(route('customer.dashboard'))->assertRedirect(route('customer.verification.notice'));
        $this->verify($second, $codes[$second])->assertRedirect(route('customer.dashboard'));
        $this->assertTrue($customer->fresh()->hasVerifiedContacts());
        $this->get(route('customer.dashboard'))->assertOk();
    }

    public static function failedResponses(): array
    {
        return [
            'provider rejection' => [200, ['status' => false, 'reason' => 'device disconnected']],
            'unauthorized' => [401, ['status' => false]],
            'rate limited' => [429, ['status' => false]],
            'server error' => [500, ['status' => true, 'id' => ['one']]],
            'not boolean' => [200, ['status' => 'true', 'id' => ['one']]],
            'missing id' => [200, ['status' => true]],
            'empty id' => [200, ['status' => true, 'id' => ['']]],
            'multiple ids' => [200, ['status' => true, 'id' => ['one', 'two']]],
            'malformed json' => [200, '<html>gateway error</html>'],
            'redirect' => [302, ['status' => true, 'id' => ['one']]],
        ];
    }

    #[DataProvider('failedResponses')]
    public function test_bb17_provider_failure_keeps_account_and_invalidates_phone_challenge(int $status, mixed $body): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['api.fonnte.com/send' => Http::response($body, $status)]);
        $this->post(route('customer.register.store'), $this->registration())
            ->assertRedirect(route('customer.verification.notice'))->assertSessionHasErrors('phone_code');
        $customer = Customer::firstOrFail();
        $this->assertNull($customer->phone_verified_at);
        $this->assertFalse($customer->hasVerifiedContacts());
        $record = CustomerVerificationCode::where('channel', 'phone')->firstOrFail();
        $this->assertSame('', $record->code_hash);
        $this->assertNull($record->sent_at);
        $this->assertTrue($record->expires_at->lte(now()));
        Http::assertSentCount(1);
        Mail::assertSent(CustomerVerificationMail::class, 1);
    }

    public function test_bb17_timeout_is_not_retried_and_does_not_expose_provider_error(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('sensitive upstream body with dummy-token-for-tests');
        });
        $this->post(route('customer.register.store'), $this->registration())->assertSessionHasErrors('phone_code');
        $this->assertSame(1, $calls);
        $this->assertStringNotContainsString('dummy-token-for-tests', session('errors')->first('phone_code'));
        $this->assertNull(Customer::firstOrFail()->phone_verified_at);
    }

    public function test_bb17_missing_token_does_not_make_an_http_request_but_email_still_sends(): void
    {
        config(['customer_verification.fonnte_token' => '']);
        $this->post(route('customer.register.store'), $this->registration())->assertSessionHasErrors('phone_code');
        Http::assertNothingSent();
        Mail::assertSent(CustomerVerificationMail::class, 1);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseMissing('customer_verification_codes', ['channel' => 'phone']);
    }

    public function test_bb11_phone_locks_after_five_wrong_attempts(): void
    {
        $customer = $this->register();
        $valid = $this->phoneCode();
        for ($i = 0; $i < 5; $i++) {
            $this->verify('phone', '000000')->assertSessionHasErrors('phone_code');
        }
        $this->verify('phone', $valid)->assertSessionHasErrors('phone_code');
        $this->assertSame(5, CustomerVerificationCode::where('channel', 'phone')->firstOrFail()->attempts);
        $this->assertNull($customer->fresh()->phone_verified_at);
    }

    public function test_bb12_phone_code_expires_at_exact_ten_minute_boundary(): void
    {
        $customer = $this->register();
        $code = $this->phoneCode();
        $this->travel(10)->minutes();
        $this->verify('phone', $code)->assertSessionHasErrors('phone_code');
        $this->assertNull($customer->fresh()->phone_verified_at);
    }

    public function test_bb13_phone_code_is_consumed_and_cannot_verify_another_account(): void
    {
        $customer = $this->register();
        $code = $this->phoneCode();
        $other = Customer::create($this->registration(['email' => 'other@example.test', 'phone' => '+6289999999999']));
        $this->actingAs($other, 'customer');
        $this->verify('phone', $code)->assertSessionHasErrors('phone_code');
        $this->assertNull($other->fresh()->phone_verified_at);
        $this->actingAs($customer, 'customer');
        $this->verify('phone', $code)->assertSessionHasNoErrors();
        $this->verify('phone', $code)->assertSessionHasErrors('phone_code');
        $record = CustomerVerificationCode::where('customer_id', $customer->id)->where('channel', 'phone')->firstOrFail();
        $this->assertNotNull($record->consumed_at);
        $this->assertSame('', $record->code_hash);
    }

    public function test_bb14_bb15_phone_resend_cooldown_and_replacement(): void
    {
        $this->register();
        $old = $this->phoneCode();
        $this->post(route('customer.verification.send', ['channel' => 'phone']))->assertSessionHasErrors('phone_code');
        Http::assertSentCount(1);
        $this->travel(61)->seconds();
        $this->post(route('customer.verification.send', ['channel' => 'phone']))->assertSessionHasNoErrors();
        Http::assertSentCount(2);
        $new = $this->phoneCode();
        $this->assertNotSame($old, $new);
        $this->verify('phone', $old)->assertSessionHasErrors('phone_code');
        $this->verify('phone', $new)->assertSessionHasNoErrors();
    }

    public function test_bb16_account_and_destination_hourly_limits_do_not_reset_with_new_challenges(): void
    {
        $customer = $this->register();
        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->post(route('customer.verification.send', ['channel' => 'phone']))->assertSessionHasNoErrors();
        }
        $this->travel(61)->seconds();
        $this->post(route('customer.verification.send', ['channel' => 'phone']))->assertSessionHasErrors('phone_code');
        Http::assertSentCount(5);
        $other = Customer::create($this->registration(['email' => 'same-destination@example.test', 'phone' => $customer->phone]));
        $this->actingAs($other, 'customer')->post(route('customer.verification.send', ['channel' => 'phone']))
            ->assertSessionHasErrors('phone_code');
        Http::assertSentCount(5);
        $this->post(route('customer.verification.send', ['channel' => 'email']))->assertSessionHasNoErrors();
    }

    public function test_bb19_old_phone_code_is_deleted_after_contact_change_and_password_is_required(): void
    {
        $customer = $this->register();
        $old = $this->phoneCode();
        $this->verify('email', Mail::sent(CustomerVerificationMail::class)->last()->code)->assertSessionHasNoErrors();
        $data = ['email' => $customer->email, 'phone' => '081299999999'];
        foreach (['', 'wrong'] as $password) {
            $this->patch(route('customer.verification.contacts'), [...$data, 'current_password' => $password])
                ->assertSessionHasErrors('current_password');
        }
        $this->assertSame('+6281234567890', $customer->fresh()->phone);
        $this->patch(route('customer.verification.contacts'), [...$data, 'current_password' => 'ValidPass123'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($customer->fresh()->email_verified_at);
        $this->assertNull($customer->fresh()->phone_verified_at);
        $this->assertDatabaseMissing('customer_verification_codes', ['customer_id' => $customer->id, 'channel' => 'phone']);
        $this->verify('phone', $old)->assertSessionHasErrors('phone_code');
        $this->post(route('customer.verification.send', ['channel' => 'phone']))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request['target'] === '6281299999999');
        $this->verify('phone', $this->phoneCode())->assertRedirect(route('customer.dashboard'));
    }

    public function test_bb20_old_email_verified_account_is_sent_to_phone_verification(): void
    {
        $customer = Customer::create($this->registration());
        $customer->forceFill(['email_verified_at' => now()])->save();
        $verifiedAt = $customer->email_verified_at->toDateTimeString();
        $this->post(route('customer.login.store'), ['email' => $customer->email, 'password' => 'ValidPass123'])
            ->assertRedirect(route('customer.verification.notice'));
        $this->assertSame($verifiedAt, $customer->fresh()->email_verified_at->toDateTimeString());
        $this->get(route('customer.verification.notice'))->assertOk()->assertSee('phone_code')
            ->assertDontSee('name="email_code"', false);
    }

    private function registration(array $extra = []): array
    {
        return [...['name' => 'Pelanggan WhatsApp', 'email' => 'wa@example.test', 'phone' => '081234567890',
            'password' => 'ValidPass123', 'password_confirmation' => 'ValidPass123'], ...$extra];
    }

    private function register(): Customer
    {
        $this->post(route('customer.register.store'), $this->registration())->assertSessionHasNoErrors();
        return Customer::firstOrFail();
    }

    private function phoneCode(): string
    {
        preg_match('/[0-9]{6}/', Http::recorded()->last()[0]['message'], $matches);
        return $matches[0];
    }

    private function verify(string $channel, string $code)
    {
        return $this->post(route('customer.verification.verify', ['channel' => $channel]), [$channel.'_code' => $code]);
    }
}
