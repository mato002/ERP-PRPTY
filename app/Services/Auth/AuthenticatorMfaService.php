<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AuthenticatorMfaService
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function newSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    public function provisioningUri(User $user, string $secret): string
    {
        $issuer = rawurlencode((string) config('app.name', 'Property ERP'));
        $account = rawurlencode((string) $user->email);

        return "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30";
    }

    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($code) !== 6) {
            return false;
        }

        $key = $this->base32Decode($secret);
        if ($key === '') {
            return false;
        }

        $counter = intdiv($timestamp ?? time(), 30);
        for ($offset = -1; $offset <= 1; $offset++) {
            $step = $counter + $offset;
            $message = pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff);
            $hash = hash_hmac('sha1', $message, $key, true);
            $index = ord($hash[19]) & 0x0f;
            $binary = ((ord($hash[$index]) & 0x7f) << 24)
                | ((ord($hash[$index + 1]) & 0xff) << 16)
                | ((ord($hash[$index + 2]) & 0xff) << 8)
                | (ord($hash[$index + 3]) & 0xff);
            $expected = str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
            if (hash_equals($expected, $code)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Plain recovery codes; show them only once. */
    public function enable(User $user, string $secret): array
    {
        $codes = collect(range(1, 10))
            ->map(fn () => strtoupper(bin2hex(random_bytes(5))))
            ->all();

        $user->forceFill([
            'mfa_secret' => Crypt::encryptString($secret),
            'mfa_enabled_at' => now(),
            'mfa_recovery_codes' => array_map(fn (string $code) => Hash::make($code), $codes),
        ])->save();

        return $codes;
    }

    public function secretFor(User $user): ?string
    {
        if (! $user->mfa_secret) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $user->mfa_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    public function consumeRecoveryCode(User $user, string $candidate): bool
    {
        $candidate = strtoupper(preg_replace('/[^a-f0-9]/i', '', $candidate) ?? '');
        if (strlen($candidate) !== 10) {
            return false;
        }

        return DB::transaction(function () use ($user, $candidate): bool {
            $locked = User::query()->lockForUpdate()->find($user->id);
            if (! $locked) {
                return false;
            }

            $codes = (array) ($locked->mfa_recovery_codes ?? []);
            foreach ($codes as $index => $hash) {
                if (is_string($hash) && Hash::check($candidate, $hash)) {
                    unset($codes[$index]);
                    $locked->forceFill(['mfa_recovery_codes' => array_values($codes)])->save();

                    return true;
                }
            }

            return false;
        });
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, 10))
            ->map(fn () => strtoupper(bin2hex(random_bytes(5))))
            ->all();
        $user->forceFill(['mfa_recovery_codes' => array_map(fn (string $code) => Hash::make($code), $codes)])->save();

        return $codes;
    }

    private function base32Encode(string $value): string
    {
        $bits = '';
        foreach (str_split($value) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $encoded .= self::BASE32[bindec($chunk)];
        }

        return $encoded;
    }

    private function base32Decode(string $value): string
    {
        $bits = '';
        foreach (str_split(strtoupper(str_replace('=', '', $value))) as $char) {
            $position = strpos(self::BASE32, $char);
            if ($position === false) {
                return '';
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
    }
}
