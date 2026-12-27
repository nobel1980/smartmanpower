<?php

namespace App\Domain\Recruitment\Jobs;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Models\TenantNotification;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Mail\DocumentExpiryReminderMail;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\Contracts\TenantAware;
use App\Support\Tenancy\Middleware\SetTenantForJob;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

final class SendTenantDocumentExpiryRemindersJob implements ShouldQueue, TenantAware
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $tenantId) {}

    public function tenantId(): string
    {
        return $this->tenantId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new SetTenantForJob(app(TenantContext::class))];
    }

    public function handle(TenantContext $tenantContext, AuditLogger $auditLogger): void
    {
        /** @var list<int> $thresholds */
        $thresholds = config('documents.expiry_reminder_days', [60, 30, 14, 7, 1, 0]);
        rsort($thresholds);
        $maxThreshold = $thresholds[0] ?? 60;
        $today = Carbon::today();
        $cutoff = $today->copy()->addDays($maxThreshold)->toDateString();

        $documents = CandidateDocument::query()
            ->with(['candidate', 'file'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $cutoff)
            ->where('verification_status', '!=', CandidateDocument::STATUS_REJECTED)
            ->whereHas('file', function ($query): void {
                $query->where('upload_status', StoredFile::UPLOAD_UPLOADED)
                    ->where('scan_status', '!=', StoredFile::SCAN_INFECTED);
            })
            ->orderBy('expires_at')
            ->get();

        $toRemind = [];
        $bucketMap = [];

        foreach ($documents as $doc) {
            if ($doc->expires_at === null || $doc->candidate === null) {
                continue;
            }

            $daysRemaining = (int) $today->diffInDays($doc->expires_at->copy()->startOfDay(), false);
            $bucket = $this->resolveBucket($daysRemaining, $thresholds);

            if ($bucket === null) {
                continue;
            }

            // Idempotency: skip if we already sent a reminder for this bucket or a more urgent one.
            if ($doc->last_expiry_reminder_days !== null && $doc->last_expiry_reminder_days <= $bucket) {
                continue;
            }

            $toRemind[] = $doc;
            $bucketMap[$doc->id] = [
                'bucket' => $bucket,
                'candidate_code' => $doc->candidate->candidate_code,
                'candidate_name' => $doc->candidate->full_name,
                'document_type' => $doc->document_type,
                'expires_at' => $doc->expires_at->toDateString(),
                'days_remaining' => $daysRemaining,
            ];
        }

        if ($toRemind === []) {
            return;
        }

        $recipients = User::query()
            ->get()
            ->filter(static fn (User $user): bool => $user->can('documents.verify'));

        if ($recipients->isEmpty()) {
            return;
        }

        $tenant = $tenantContext->current();
        $tenantName = $tenant instanceof Tenant ? $tenant->name : 'SmartManpower';

        $mailItems = [];
        foreach ($toRemind as $doc) {
            $entry = $bucketMap[$doc->id];
            $mailItems[] = [
                'candidate_code' => $entry['candidate_code'],
                'candidate_name' => $entry['candidate_name'],
                'document_type' => $entry['document_type'],
                'expires_at' => $entry['expires_at'],
                'days_remaining' => $entry['days_remaining'],
            ];
        }

        $count = count($mailItems);
        $summaryTitle = "{$count} candidate document(s) expiring or expired";
        $summaryBody = implode("\n", array_map(
            static fn (array $item): string => "{$item['candidate_name']} ({$item['candidate_code']}) - {$item['document_type']} expires {$item['expires_at']}",
            $mailItems,
        ));

        foreach ($recipients as $user) {
            TenantNotification::query()->create([
                'tenant_id' => $this->tenantId,
                'user_id' => $user->id,
                'type' => 'document_expiry_reminder',
                'channel' => 'in_app',
                'title' => $summaryTitle,
                'body' => $summaryBody,
                'data' => [
                    'count' => $count,
                    'items' => $mailItems,
                ],
            ]);

            Mail::to($user->email)->send(new DocumentExpiryReminderMail($tenantName, $mailItems));
        }

        $now = now();
        foreach ($toRemind as $doc) {
            $doc->update([
                'last_expiry_reminded_at' => $now,
                'last_expiry_reminder_days' => $bucketMap[$doc->id]['bucket'],
            ]);
        }

        $auditLogger->record(
            event: 'expiry_reminders_sent',
            auditable: null,
            before: null,
            after: [
                'document_count' => $count,
                'recipient_count' => $recipients->count(),
            ],
        );
    }

    /**
     * @param  list<int>  $sortedDescThresholds
     */
    private function resolveBucket(int $daysRemaining, array $sortedDescThresholds): ?int
    {
        if ($daysRemaining <= 0) {
            return 0;
        }

        $matched = null;
        foreach ($sortedDescThresholds as $threshold) {
            if ($daysRemaining <= $threshold) {
                $matched = $threshold;
            }
        }

        return $matched;
    }
}
