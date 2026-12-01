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
use RuntimeException;
use Throwable;

class SendAccountMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public string $recipient,
        public string $heading,
        public string $messageText,
        public ?string $link = null,
    ) {}

    public static function deliver(string $recipient, string $heading, string $text, ?string $link = null): void
    {
        $dispatch = static function () use ($recipient, $heading, $text, $link): void {
            try {
                Bus::dispatch(new self($recipient, $heading, $text, $link));
            } catch (Throwable) {
                rescue(fn () => Log::warning('Account mail could not be queued or delivered.'), report: false);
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

    public function handle(): void
    {
        try {
            $mailer = config('mail.default');
            if ($this->link && in_array(config("mail.mailers.{$mailer}.transport"), ['log', 'failover', 'roundrobin'], true)) {
                throw new RuntimeException('Use a direct mail transport for account links.');
            }
            Mail::to($this->recipient)->send(new AccountMessage($this->heading, $this->messageText, $this->link));
        } catch (Throwable) {
            throw new RuntimeException('Account mail transport failed.');
        }
    }
}
