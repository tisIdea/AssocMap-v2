<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class MembershipEmailProof
{
    public const APPLICATION = 'application_email';

    public const REPLACEMENT = 'activation_email';

    public function __construct(private Session $session) {}

    public function send(string $purpose, string $context, string $email): void
    {
        $email = Str::lower(trim($email));
        $key = 'membership-mailbox:'.hash('sha256', $email);
        if (! Cache::add($key.':cooldown', true, 60)) {
            throw new TooManyRequestsHttpException(60);
        }
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);

        $code = (string) random_int(10000000, 99999999);
        $this->session->put($purpose, [
            'context' => $context, 'email' => $email, 'hash' => Hash::make($code),
            'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
        ]);
        $action = $purpose === self::APPLICATION ? 'submit your membership application' : 'request administrator review of your new sign-in email';
        SendAccountMail::deliver($email, 'Verify your email for AssocMap',
            "Your code is {$code}. Use it within 10 minutes to {$action}. Do not share it. If you did not request it, ignore this message.", sensitive: true);
    }

    public function verify(string $purpose, string $context, string $email, string $code): void
    {
        $proof = $this->matching($purpose, $context, $email);
        if (! isset($proof['hash']) || $proof['attempts'] >= 5 || ! Hash::check($code, $proof['hash'])) {
            if (isset($proof['hash'])) {
                $this->session->increment($purpose.'.attempts');
            }
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Use the latest code or request a new one.']);
        }
        $this->session->put($purpose, [
            'context' => $context, 'email' => $proof['email'], 'verified' => true,
            'expires' => now()->addMinutes(30)->timestamp,
        ]);
    }

    public function requireVerified(string $purpose, string $context, string $email): void
    {
        if (empty($this->matching($purpose, $context, $email)['verified'])) {
            throw ValidationException::withMessages(['email' => 'Verify this email address before continuing.']);
        }
    }

    private function matching(string $purpose, string $context, string $email): array
    {
        $proof = $this->session->get($purpose);
        if (! $proof || $proof['context'] !== $context || $proof['email'] !== Str::lower(trim($email))
            || $proof['expires'] <= now()->timestamp) {
            return [];
        }

        return $proof;
    }
}
