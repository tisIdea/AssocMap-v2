<?php

namespace App\Jobs;

use App\Services\Project\ApprovalReviews;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class ExtractApprovalReview implements ShouldQueue
{
    use Queueable;

    public int $tries = 20;

    public bool $failOnTimeout = true;

    public function __construct(public string $reviewId, public string $attempt) {}

    public function handle(ApprovalReviews $reviews): void
    {
        try {
            if (! $reviews->extract($this->reviewId, $this->attempt)) {
                $this->release(10);
            }
        } catch (Throwable) {
            $reviews->extractionFailed($this->reviewId, $this->attempt);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(ApprovalReviews::class)->extractionFailed($this->reviewId, $this->attempt);
    }
}
