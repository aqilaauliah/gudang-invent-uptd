<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\ResetPasswordCode;
use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    /**
     * Display the password reset request view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    /**
     * Send a password reset code to the user's email.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'username' => 'required|string',
        ]);

        $username = strtolower(trim($request->input('username')));
        $user = User::where('username', $username)->first();

        if ($user) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            PasswordResetCode::where('email', $user->email)->delete();

            PasswordResetCode::create([
                'email' => $user->email,
                'code' => Hash::make($code),
                'expires_at' => now()->addMinutes(15),
                'attempts' => 0,
            ]);

            Mail::to($user->email)->send(new ResetPasswordCode($code, $user->name));
        }

        $request->session()->put('password_reset_email', $user?->email);
        $request->session()->forget('password_reset_verified');

        $status = $user
            ? 'Kode OTP sudah dikirim ke alamat email '.$this->maskEmail($user->email).'.'
            : 'Jika username terdaftar, kode verifikasi telah dikirim ke email yang terhubung dengan akun.';

        return redirect()->route('password.reset')->with(
            'status',
            $status
        );
    }

    private function maskEmail(string $email): string
    {
        [$localPart, $domain] = explode('@', $email, 2);

        if (strlen($localPart) <= 3) {
            $maskedLocalPart = substr($localPart, 0, 1).'****';
        } else {
            $maskedLocalPart = substr($localPart, 0, 2)
                .str_repeat('*', max(1, strlen($localPart) - 3))
                .substr($localPart, -1);
        }

        return $maskedLocalPart.'@'.$domain;
    }

    /**
     * Display the code verification / password reset form.
     */
    public function showResetForm(Request $request): Response
    {
        $email = $request->session()->get('password_reset_email');

        return Inertia::render('Auth/ResetPassword', [
            'status' => $request->session()->get('status'),
            'verified' => $email !== null
                && $request->session()->get('password_reset_verified') === $email,
        ]);
    }

    /**
     * Verify the reset code before allowing a password reset.
     *
     * @throws ValidationException
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => 'required|string|size:6',
        ]);

        $email = $request->session()->get('password_reset_email');

        if (! $email) {
            throw ValidationException::withMessages([
                'code' => 'Kode tidak valid atau kedaluwarsa. Silakan minta kode baru.',
            ]);
        }

        $record = PasswordResetCode::where('email', $email)->latest()->first();

        if (! $record) {
            throw ValidationException::withMessages([
                'code' => 'Kode tidak valid. Silakan minta kode baru.',
            ]);
        }

        if ($record->expires_at->isPast()) {
            $record->delete();

            throw ValidationException::withMessages([
                'code' => 'Kode sudah kedaluwarsa. Silakan minta kode baru.',
            ]);
        }

        if ($record->attempts >= 5) {
            throw ValidationException::withMessages([
                'code' => 'Terlalu banyak percobaan. Silakan minta kode baru.',
            ]);
        }

        if (! Hash::check($request->code, $record->code)) {
            $record->increment('attempts');

            throw ValidationException::withMessages([
                'code' => 'Kode tidak valid.',
            ]);
        }

        $request->session()->put('password_reset_verified', $email);

        return redirect()->route('password.reset');
    }

    /**
     * Reset the user's password after the code has been verified.
     *
     * @throws ValidationException
     */
    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $email = $request->session()->get('password_reset_email');

        if (! $email || $request->session()->get('password_reset_verified') !== $email) {
            throw ValidationException::withMessages([
                'password' => 'Verifikasi kode terlebih dahulu.',
            ]);
        }

        $record = PasswordResetCode::where('email', $email)->latest()->first();

        if (! $record) {
            throw ValidationException::withMessages([
                'password' => 'Kode tidak valid. Silakan minta kode baru.',
            ]);
        }

        if ($record->expires_at->isPast()) {
            $record->delete();

            throw ValidationException::withMessages([
                'password' => 'Kode sudah kedaluwarsa. Silakan minta kode baru.',
            ]);
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'password' => 'Pengguna tidak ditemukan.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
        ])->save();

        $record->delete();
        $request->session()->forget(['password_reset_email', 'password_reset_verified']);

        return redirect()->route('login')->with('status', 'Kata sandi berhasil direset. Silakan masuk dengan kata sandi baru.');
    }
}
