<?php

namespace App\Services\Membership;

use App\Mail\MemberClaimVerificationMail;
use App\Models\Member;
use App\Models\MemberClaimToken;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberClaimService
{
    public const GENERIC_MESSAGE = 'If those details match a membership, a verification message has been sent to that email. Open the link to choose a password. If you already have an account, sign in.';

    public function __construct(
        private AuditLogger $audit,
        private MemberRegistrar $members,
    ) {}

    /**
     * @return 'sent'|'assisted'|'throttled'
     */
    public function lookup(string $name, string $dateOfBirth, string $email, string $rateKey): string
    {
        $limit = max(1, (int) config('membership.claim_lookup_per_minute', 5));
        $key = 'membership-claim:'.$rateKey;

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return 'throttled';
        }

        RateLimiter::hit($key, 60);

        $normalised = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);
        $dob = $this->date($dateOfBirth);
        $email = mb_strtolower(trim($email));

        if ($normalised === '' || $dob === null || $email === '') {
            return 'assisted';
        }

        $matches = Member::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($normalised)])
            ->whereDate('date_of_birth', $dob)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('erased_at')
            ->get();

        if ($matches->count() !== 1) {
            return 'assisted';
        }

        /** @var Member $member */
        $member = $matches->first();

        if ($member->user_id !== null || $member->hasSharedEmail() || ! config('membership.mail_enabled')) {
            return 'assisted';
        }

        $issued = $this->issue($member);
        Mail::to($member->email)->send(new MemberClaimVerificationMail(
            $member->name,
            $issued['token'],
            $issued['code'],
        ));
        $this->audit->record(null, 'member.claim_sent', $member);

        return 'sent';
    }

    /**
     * Create a single-use claim link for an administrator to pass on.
     * Nothing is emailed.
     *
     * @return array{token: string, code: string, url: string}
     */
    public function issueForAdministrator(Member $member, User $actor): array
    {
        if ($member->user_id !== null) {
            throw ValidationException::withMessages([
                'claim_url' => __('This member already has an account.'),
            ]);
        }

        $issued = $this->issue($member);
        $this->audit->record($actor, 'member.claim_link_created', $member);

        return [
            'token' => $issued['token'],
            'code' => $issued['code'],
            'url' => route('membership.claim.verify', ['token' => $issued['token']]),
        ];
    }

    /**
     * @return array{token: string, code: string}
     */
    public function issue(Member $member): array
    {
        MemberClaimToken::query()
            ->where('member_id', $member->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $token = Str::random(64);
        $code = Str::upper(Str::random(8));

        MemberClaimToken::query()->create([
            'member_id' => $member->id,
            'token_hash' => $this->hash($token),
            'code_hash' => $this->hash($code),
            'expires_at' => now()->addMinutes((int) config('membership.claim_ttl_minutes', 60)),
            'purpose' => 'claim',
        ]);

        return ['token' => $token, 'code' => $code];
    }

    public function consumeToken(string $plain): ?Member
    {
        return DB::transaction(function () use ($plain) {
            $token = MemberClaimToken::query()
                ->where('token_hash', $this->hash($plain))
                ->lockForUpdate()
                ->first();

            if ($token === null || ! $token->isUsable()) {
                return null;
            }

            $token->forceFill(['consumed_at' => now()])->save();

            return $token->member;
        });
    }

    public function consumeCode(string $code): ?Member
    {
        $code = Str::upper(trim($code));

        return DB::transaction(function () use ($code) {
            $token = MemberClaimToken::query()
                ->where('code_hash', $this->hash($code))
                ->whereNull('consumed_at')
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                return null;
            }

            if (! $token->isUsable() || $token->attempt_count >= (int) config('membership.claim_code_attempts', 5)) {
                $token->forceFill(['consumed_at' => now()])->save();

                return null;
            }

            $token->forceFill([
                'consumed_at' => now(),
            ])->save();

            return $token->member;
        });
    }

    public function recordFailedCode(string $code): void
    {
        $token = MemberClaimToken::query()
            ->where('code_hash', $this->hash(Str::upper(trim($code))))
            ->whereNull('consumed_at')
            ->first();

        if ($token === null) {
            return;
        }

        $token->attempt_count++;

        if ($token->attempt_count >= (int) config('membership.claim_code_attempts', 5)) {
            $token->consumed_at = now();
        }

        $token->save();
    }

    public function peekToken(string $plain): ?Member
    {
        $token = MemberClaimToken::query()->where('token_hash', $this->hash($plain))->first();

        if ($token === null || ! $token->isUsable() || $token->member->user_id !== null) {
            return null;
        }

        return $token->member;
    }

    public function createAccount(Member $member, string $password, string $plainToken): User
    {
        return DB::transaction(function () use ($member, $password, $plainToken) {
            $consumed = $this->consumeToken($plainToken);

            if ($consumed === null || (int) $consumed->id !== (int) $member->id) {
                throw ValidationException::withMessages([
                    'account' => __('This verification link can no longer be used.'),
                ]);
            }

            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($member->user_id !== null) {
                throw ValidationException::withMessages([
                    'account' => __('This membership is already linked. Sign in instead.'),
                ]);
            }

            if (! filled($member->email)) {
                throw ValidationException::withMessages([
                    'account' => __('This membership needs an administrator to continue.'),
                ]);
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($member->email)])->exists()) {
                throw ValidationException::withMessages([
                    'account' => __('An account already uses that email. Sign in to link it.'),
                ]);
            }

            $user = User::query()->create([
                'name' => $member->name,
                'email' => $member->email,
                'password' => $password,
                'email_verified_at' => now(),
                'privacy_policy_accepted_at' => now(),
                'privacy_policy_version' => config('gdpr.policy_version'),
            ]);

            $roleId = DB::table('roles')->where('name', 'member')->value('id');
            if ($roleId) {
                $user->roles()->sync([$roleId]);
            }

            $this->members->linkUser($member, $user, $user, 'Email possession verified by claim token.');

            return $user;
        });
    }

    public function createAccountForVerifiedMember(Member $member, string $password): User
    {
        return DB::transaction(function () use ($member, $password) {
            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($member->user_id !== null) {
                throw ValidationException::withMessages([
                    'account' => __('This membership is already linked. Sign in instead.'),
                ]);
            }

            if (! filled($member->email)) {
                throw ValidationException::withMessages([
                    'account' => __('This membership needs an administrator to continue.'),
                ]);
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($member->email)])->exists()) {
                throw ValidationException::withMessages([
                    'account' => __('An account already uses that email. Sign in to link it.'),
                ]);
            }

            $user = User::query()->create([
                'name' => $member->name,
                'email' => $member->email,
                'password' => $password,
                'email_verified_at' => now(),
                'privacy_policy_accepted_at' => now(),
                'privacy_policy_version' => config('gdpr.policy_version'),
            ]);

            $roleId = DB::table('roles')->where('name', 'member')->value('id');
            if ($roleId) {
                $user->roles()->sync([$roleId]);
            }

            $this->members->linkUser($member, $user, $user, 'Email possession verified by claim code.');

            return $user;
        });
    }

    public function linkAuthenticatedAccount(Member $member, User $user, string $plainToken): Member
    {
        return DB::transaction(function () use ($member, $user, $plainToken) {
            $consumed = $this->consumeToken($plainToken);

            if ($consumed === null || (int) $consumed->id !== (int) $member->id) {
                throw ValidationException::withMessages([
                    'account' => __('This verification link can no longer be used.'),
                ]);
            }

            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($member->user_id !== null && (int) $member->user_id !== (int) $user->id) {
                throw ValidationException::withMessages([
                    'account' => __('This membership is already linked. Sign in instead.'),
                ]);
            }

            if ($member->user_id !== null) {
                return $member;
            }

            return $this->members->linkUser($member, $user, $user, 'Email possession verified by claim token while signed in.');
        });
    }

    public function linkVerifiedMember(Member $member, User $user): Member
    {
        return DB::transaction(function () use ($member, $user) {
            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($member->user_id !== null && (int) $member->user_id !== (int) $user->id) {
                throw ValidationException::withMessages([
                    'account' => __('This membership is already linked. Sign in instead.'),
                ]);
            }

            if ($member->user_id !== null) {
                return $member;
            }

            return $this->members->linkUser($member, $user, $user, 'Email possession verified by claim code while signed in.');
        });
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    private function date(string $value): ?string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
