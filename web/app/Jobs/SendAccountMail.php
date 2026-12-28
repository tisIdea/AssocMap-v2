<?php

namespace App\Jobs;

use App\Mail\AccountMessage;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SendAccountMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public ?string $buttonLabel = null;

    public ?array $activation = null;

    public ?array $receipt = null;

    public function __construct(
        public string $recipient,
        public string $heading,
        public string $messageText,
        public ?string $link = null,
        public bool $sensitive = false,
    ) {}

    public static function deliver(string $recipient, string $heading, string $text, ?string $link = null, bool $sensitive = false, ?array $activation = null): void
    {
        self::deliverMessage($recipient, new AccountMessage($heading, $text, $link), $sensitive, $activation);
    }

    public static function deliverMessage(string $recipient, AccountMessage $message, bool $sensitive = false, ?array $activation = null): void
    {
        $job = new self($recipient, $message->heading, $message->messageText, $message->link, $sensitive);
        $job->buttonLabel = $message->buttonLabel;
        $job->activation = $activation;
        $job->receipt = $message->receipt;

        $dispatch = static function () use ($job): void {
            try {
                Bus::dispatch($job);
            } catch (Throwable $exception) {
                if ($job->activation) {
                    $job->failed($exception);
                } elseif (! $job->activation) {
                    rescue(fn () => Log::warning('Account mail could not be queued or delivered.'), report: false);
                }
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatch);
        } else {
            $dispatch();
        }
    }

    public static function linkTo(string $route, array $parameters): string
    {
        return rtrim(config('app.url'), '/').route($route, $parameters, absolute: false);
    }

    public function failed(Throwable $exception): void
    {
        if ($this->activation === null) {
            return;
        }

        $updated = DB::table('membership_activations')->where('membership_id', $this->activation['membership_id'])
            ->where('request_id', $this->activation['request_id'])
            ->where('code_hash', $this->activation['code_hash'])->whereNull('delivery_failed_at')
            ->update(['delivery_failed_at' => now()]);
        if ($updated) {
            Log::warning('Membership activation OTP delivery failed', [
                'exception' => $exception::class, 'request_id' => $this->activation['request_id'],
            ]);
        }
    }

    public function handle(): void
    {
        if ($this->activation !== null && ! DB::table('membership_activations')
            ->selectRaw('1')
            ->where('membership_id', $this->activation['membership_id'])->where('request_id', $this->activation['request_id'])->where('code_hash', $this->activation['code_hash'])
            ->whereNull('delivery_failed_at')->where('expires_at', '>', now()->format('Y-m-d H:i:sP'))->exists()) {
            return;
        }

        try {
            $mailer = config('mail.default');
            if (($this->link || ($this->sensitive ?? false)) && in_array(config("mail.mailers.{$mailer}.transport"), ['log', 'failover', 'roundrobin'], true)) {
                throw new RuntimeException('Use a direct mail transport for account verification.');
            }
            Mail::to($this->recipient)->send(new AccountMessage($this->heading, $this->messageText, $this->link, $this->buttonLabel, $this->receipt));
        } catch (Throwable) {
            throw new RuntimeException('Account mail transport failed.');
        }

        if (($this->sensitive ?? false) && $this->receipt === null) {
            rescue(fn () => Log::info('Membership activation code_sent', [
                'email' => Str::substr($this->recipient, 0, 1).'***@***',
            ]), report: false);
        }
    }
}
