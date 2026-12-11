<?php

namespace Tests\Feature\Auth;

use App\Mail\ResetPasswordCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_code_email_uses_inventra_branding(): void
    {
        $mail = new ResetPasswordCode('123456', 'Test User');

        $this->assertSame('Kode Reset Kata Sandi - INVENTRA', $mail->envelope()->subject);
        $this->assertStringContainsString('INVENTRA', $mail->render());
        $this->assertStringNotContainsString('SIGUDIN', $mail->render());
    }

    public function test_reset_code_can_be_requested(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'deku123@gmail.com',
            'username' => 'petugas gudang',
        ]);

        $this->post('/forgot-password', ['username' => 'Petugas Gudang'])
            ->assertRedirect(route('password.reset'))
            ->assertSessionHas('status', 'Kode OTP sudah dikirim ke alamat email de****3@gmail.com.');

        $this->get(route('password.reset'))
            ->assertInertia(fn ($page) => $page
                ->component('Auth/ResetPassword')
                ->where('status', 'Kode OTP sudah dikirim ke alamat email de****3@gmail.com.')
                ->where('verified', false));

        Mail::assertSent(ResetPasswordCode::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email);
        });
    }

    public function test_unknown_username_does_not_send_a_reset_code(): void
    {
        Mail::fake();

        $this->post('/forgot-password', ['username' => 'unknown-user'])
            ->assertRedirect(route('password.reset'))
            ->assertSessionHas('status');

        Mail::assertNothingSent();
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $response = $this->get('/reset-password');

        $response->assertStatus(200);
    }

    public function test_password_can_be_reset_with_valid_code(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['username' => $user->username]);

        $code = null;
        Mail::assertSent(ResetPasswordCode::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        $this->post('/reset-password/verify', [
            'code' => $code,
        ])->assertRedirect(route('password.reset'));

        $this->post('/reset-password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_password_cannot_be_reset_without_verification(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['username' => $user->username]);

        $this->post('/reset-password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors();
    }

    public function test_reset_code_can_only_be_verified_after_requesting_it(): void
    {
        $this->post('/reset-password/verify', [
            'code' => '123456',
        ])->assertSessionHasErrors('code');
    }
}
