<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Models\TenantNotification;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Mail\DocumentExpiryReminderMail;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function docHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeDocUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

function makeSamplePng(): string
{
    $image = imagecreatetruecolor(360, 220);
    $bg = (int) imagecolorallocate($image, 235, 240, 248);
    imagefill($image, 0, 0, $bg);
    $ink = (int) imagecolorallocate($image, 25, 45, 80);
    imagestring($image, 4, 24, 30, 'SAMPLE PASSPORT', $ink);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

function makeSamplePdf(): string
{
    $pdf = new FPDF;
    $pdf->AddPage();
    $pdf->SetFont('Helvetica', 'B', 14);
    $pdf->Cell(0, 10, 'Sample Recruitment Document', 0, 1);

    return (string) $pdf->Output('S');
}

it('presigns, uploads to S3, finalizes, scans clean, and downloads watermarked PNG and PDF', function (): void {
    Storage::fake('s3');

    $tenant = Tenant::factory()->create(['slug' => 'doc-flow']);
    $admin = makeDocUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = docHost($tenant->slug);

    $candidate = app(TenantContext::class)->runAs(
        $tenant,
        fn (): Candidate => Candidate::factory()->create(['tenant_id' => $tenant->id])
    );

    Sanctum::actingAs($admin);

    // 1. PNG upload lifecycle.
    $pngBytes = makeSamplePng();
    $presignRes = postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/presign", [
        'document_type' => DocumentTypeCatalog::PASSPORT,
        'title' => 'Passport Bio Page',
        'document_number' => 'P99887766',
        'original_name' => 'passport.png',
        'mime_type' => 'image/png',
        'size_bytes' => strlen($pngBytes),
        'issued_at' => now()->subYear()->toDateString(),
        'expires_at' => now()->addMonths(6)->toDateString(),
    ])->assertCreated();

    $docId = (string) $presignRes->json('data.id');
    $fileId = (string) $presignRes->json('data.file.id');
    expect($presignRes->json('upload.url'))->toBeString()->toBeTruthy()
        ->and($presignRes->json('data.document_number_last4'))->toBe('7766')
        ->and($presignRes->json('data'))->not->toHaveKey('document_number')
        ->and($presignRes->json('data.file.upload_status'))->toBe(StoredFile::UPLOAD_PENDING);

    $expectedKey = "tenants/{$tenant->id}/documents/{$fileId}";

    // Finalizing before upload must fail cleanly with 422.
    postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$docId}/finalize")
        ->assertUnprocessable();

    // Simulate direct browser PUT to S3.
    Storage::disk('s3')->put($expectedKey, $pngBytes);

    $finalizeRes = postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$docId}/finalize")
        ->assertOk();

    expect($finalizeRes->json('data.file.upload_status'))->toBe(StoredFile::UPLOAD_UPLOADED)
        ->and($finalizeRes->json('data.file.scan_status'))->toBe(StoredFile::SCAN_CLEAN)
        ->and($finalizeRes->json('data.can_download'))->toBeTrue();

    // Verify stored key matches architecture convention.
    $storedFile = app(TenantContext::class)->runAs(
        $tenant,
        fn (): ?StoredFile => StoredFile::query()->find($fileId)
    );
    expect($storedFile?->storage_key)->toBe($expectedKey)
        ->and(strlen((string) $storedFile?->sha256))->toBe(64);

    // Watermarked PNG download.
    $dlPng = get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$docId}/download")
        ->assertOk()
        ->assertHeader('X-Watermark-Applied', 'true')
        ->assertHeader('Cache-Control', 'no-store, private');

    $downloadedPngBytes = $dlPng->getContent();
    expect($downloadedPngBytes)->not->toBe($pngBytes)
        ->and(str_starts_with((string) $downloadedPngBytes, "\x89PNG"))->toBeTrue();

    // Verify viewed + downloaded audit logs were recorded without exposing raw document number.
    $logs = app(TenantContext::class)->runAs(
        $tenant,
        fn () => AuditLog::query()->where('auditable_id', $docId)->get()
    );
    expect($logs->pluck('event')->all())->toContain('uploaded', 'viewed', 'downloaded');
    expect(json_encode($logs->toArray()))->not->toContain('P99887766');

    // 2. PDF upload + watermarked download.
    $pdfBytes = makeSamplePdf();
    $pdfPresign = postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/presign", [
        'document_type' => DocumentTypeCatalog::CV,
        'original_name' => 'candidate-cv.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => strlen($pdfBytes),
    ])->assertCreated();

    $pdfDocId = (string) $pdfPresign->json('data.id');
    $pdfFileId = (string) $pdfPresign->json('data.file.id');
    Storage::disk('s3')->put("tenants/{$tenant->id}/documents/{$pdfFileId}", $pdfBytes);

    postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$pdfDocId}/finalize")
        ->assertOk()
        ->assertJsonPath('data.file.scan_status', StoredFile::SCAN_CLEAN);

    $dlPdf = get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$pdfDocId}/download")
        ->assertOk()
        ->assertHeader('X-Watermark-Applied', 'true');
    expect(str_starts_with((string) $dlPdf->getContent(), '%PDF-'))->toBeTrue();
});

it('quarantines infected uploads, blocks download (423) and blocks verification (422)', function (): void {
    Storage::fake('s3');

    $tenant = Tenant::factory()->create(['slug' => 'doc-virus']);
    $admin = makeDocUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = docHost($tenant->slug);

    $candidate = app(TenantContext::class)->runAs(
        $tenant,
        fn (): Candidate => Candidate::factory()->create(['tenant_id' => $tenant->id])
    );

    Sanctum::actingAs($admin);

    // Use the non-triggering test marker recognized by StubVirusScanner so host
    // antivirus real-time protection does not delete the Storage::fake temp file mid-test.
    $eicar = 'EICAR-TEST-SIGNATURE';
    $presign = postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/presign", [
        'document_type' => DocumentTypeCatalog::OTHER,
        'original_name' => 'bad.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => strlen($eicar),
    ])->assertCreated();

    $docId = (string) $presign->json('data.id');
    $fileId = (string) $presign->json('data.file.id');
    Storage::disk('s3')->put("tenants/{$tenant->id}/documents/{$fileId}", $eicar);

    postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$docId}/finalize")
        ->assertOk()
        ->assertJsonPath('data.file.scan_status', StoredFile::SCAN_INFECTED)
        ->assertJsonPath('data.can_download', false);

    get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$docId}/download")
        ->assertStatus(423);

    patchJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$docId}/verify", [
        'status' => CandidateDocument::STATUS_VERIFIED,
    ])->assertUnprocessable();

    $quarantineLog = app(TenantContext::class)->runAs(
        $tenant,
        fn () => AuditLog::query()->where('auditable_id', $fileId)->where('event', 'quarantined')->first()
    );
    expect($quarantineLog)->not->toBeNull();
});

it('enforces per-role document sensitivity access, verify, and delete permissions', function (): void {
    Storage::fake('s3');

    $tenant = Tenant::factory()->create(['slug' => 'doc-rbac']);
    $host = docHost($tenant->slug);

    $admin = makeDocUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $officer = makeDocUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $fieldAgent = makeDocUser($tenant, RoleCatalog::FIELD_AGENT);
    $accountant = makeDocUser($tenant, RoleCatalog::ACCOUNTANT);

    $candidate = app(TenantContext::class)->runAs(
        $tenant,
        fn (): Candidate => Candidate::factory()->create(['tenant_id' => $tenant->id])
    );

    $pngBytes = makeSamplePng();

    $seedDoc = function (string $type) use ($tenant, $candidate, $pngBytes, $admin): CandidateDocument {
        return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $candidate, $pngBytes, $admin, $type): CandidateDocument {
            $file = StoredFile::factory()->create([
                'tenant_id' => $tenant->id,
                'original_name' => "{$type}.png",
                'mime_type' => 'image/png',
                'size_bytes' => strlen($pngBytes),
                'uploaded_by' => $admin->id,
            ]);
            Storage::disk('s3')->put($file->storage_key, $pngBytes);

            return CandidateDocument::factory()->create([
                'tenant_id' => $tenant->id,
                'candidate_id' => $candidate->id,
                'file_id' => $file->id,
                'document_type' => $type,
                'created_by' => $admin->id,
            ]);
        });
    };

    $passportDoc = $seedDoc(DocumentTypeCatalog::PASSPORT);
    $medicalDoc = $seedDoc(DocumentTypeCatalog::GAMCA_MEDICAL);
    $visaDoc = $seedDoc(DocumentTypeCatalog::VISA);

    // Accountant has zero document permissions.
    Sanctum::actingAs($accountant);
    getJson("{$host}/api/v1/candidates/{$candidate->id}/documents")->assertForbidden();
    getJson("{$host}/api/v1/documents/expiring")->assertForbidden();
    get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$passportDoc->id}/download")->assertForbidden();

    // Field Agent can see passport, cannot see/download GAMCA medical or visa, cannot verify or delete.
    Sanctum::actingAs($fieldAgent);
    $agentList = getJson("{$host}/api/v1/candidates/{$candidate->id}/documents")->assertOk();
    /** @var list<array<string, mixed>> $agentDocs */
    $agentDocs = $agentList->json('data');
    expect(array_column($agentDocs, 'document_type'))->toBe([DocumentTypeCatalog::PASSPORT]);
    get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$medicalDoc->id}/download")->assertForbidden();
    get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$visaDoc->id}/download")->assertForbidden();
    postJson("{$host}/api/v1/candidates/{$candidate->id}/documents/presign", [
        'document_type' => DocumentTypeCatalog::GAMCA_MEDICAL,
        'original_name' => 'med.png',
        'mime_type' => 'image/png',
        'size_bytes' => strlen($pngBytes),
    ])->assertForbidden();
    patchJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$passportDoc->id}/verify", [
        'status' => CandidateDocument::STATUS_VERIFIED,
    ])->assertForbidden();

    // Processing Officer can view/download GAMCA medical and verify/reject, but cannot delete.
    Sanctum::actingAs($officer);
    $officerList = getJson("{$host}/api/v1/candidates/{$candidate->id}/documents")->assertOk();
    expect($officerList->json('data'))->toHaveCount(3);
    get("{$host}/api/v1/candidates/{$candidate->id}/documents/{$medicalDoc->id}/download")->assertOk();
    patchJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$medicalDoc->id}/verify", [
        'status' => CandidateDocument::STATUS_VERIFIED,
    ])->assertOk()->assertJsonPath('data.verification_status', CandidateDocument::STATUS_VERIFIED);
    patchJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$visaDoc->id}/verify", [
        'status' => CandidateDocument::STATUS_REJECTED,
        'rejection_reason' => 'Blurry scan',
    ])->assertOk()->assertJsonPath('data.rejection_reason', 'Blurry scan');
    deleteJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$passportDoc->id}")->assertForbidden();

    // Agency Admin can delete.
    Sanctum::actingAs($admin);
    deleteJson("{$host}/api/v1/candidates/{$candidate->id}/documents/{$passportDoc->id}")->assertNoContent();
});

it('dispatches idempotent expiry reminders without leaking PII and tracks expiring endpoint', function (): void {
    Mail::fake();
    Storage::fake('s3');

    $tenant = Tenant::factory()->create(['slug' => 'doc-expiry']);
    $admin = makeDocUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $officer = makeDocUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $fieldAgent = makeDocUser($tenant, RoleCatalog::FIELD_AGENT);
    $host = docHost($tenant->slug);

    $doc = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin): CandidateDocument {
        $cand = Candidate::factory()->create(['tenant_id' => $tenant->id, 'full_name' => 'Expiry Candidate']);
        $file = StoredFile::factory()->create(['tenant_id' => $tenant->id, 'uploaded_by' => $admin->id]);

        return CandidateDocument::factory()->create([
            'tenant_id' => $tenant->id,
            'candidate_id' => $cand->id,
            'file_id' => $file->id,
            'document_type' => DocumentTypeCatalog::PASSPORT,
            'document_number_encrypted' => 'SECRET-DOC-9999',
            'document_number_last4' => '9999',
            'expires_at' => now()->addDays(10)->toDateString(),
            'created_by' => $admin->id,
        ]);
    });

    Sanctum::actingAs($admin);
    getJson("{$host}/api/v1/documents/expiring?days=30")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.expiry_status', 'expiring_soon');

    // First scheduler run notifies Agency Admin + Processing Officer (not Field Agent).
    Artisan::call('documents:send-expiry-reminders');

    Mail::assertSent(DocumentExpiryReminderMail::class, 2);
    Mail::assertSent(DocumentExpiryReminderMail::class, fn (DocumentExpiryReminderMail $mail): bool => $mail->hasTo($admin->email));
    Mail::assertSent(DocumentExpiryReminderMail::class, fn (DocumentExpiryReminderMail $mail): bool => $mail->hasTo($officer->email));
    Mail::assertNotSent(DocumentExpiryReminderMail::class, fn (DocumentExpiryReminderMail $mail): bool => $mail->hasTo($fieldAgent->email));

    $notifications = app(TenantContext::class)->runAs(
        $tenant,
        fn () => TenantNotification::query()->get()
    );
    expect($notifications)->toHaveCount(2)
        ->and(json_encode($notifications->toArray()))->not->toContain('SECRET-DOC-9999');

    $refreshed = app(TenantContext::class)->runAs(
        $tenant,
        fn (): ?CandidateDocument => CandidateDocument::query()->find($doc->id)
    );
    expect($refreshed?->last_expiry_reminder_days)->toBe(14);

    // Second run on the same day is idempotent: zero new emails or notifications.
    Artisan::call('documents:send-expiry-reminders');
    Mail::assertSent(DocumentExpiryReminderMail::class, 2);
    expect(app(TenantContext::class)->runAs($tenant, fn (): int => TenantNotification::query()->count()))->toBe(2);
});

it('isolates files, candidate_documents, and notifications across tenants via HTTP and raw SQL', function (): void {
    Mail::fake();
    Storage::fake('s3');

    $tenantA = Tenant::factory()->create(['slug' => 'doc-alpha']);
    $tenantB = Tenant::factory()->create(['slug' => 'doc-beta']);

    $adminA = makeDocUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeDocUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $seededA = app(TenantContext::class)->runAs($tenantA, function () use ($tenantA, $adminA): array {
        $cand = Candidate::factory()->create(['tenant_id' => $tenantA->id]);
        $file = StoredFile::factory()->create(['tenant_id' => $tenantA->id, 'uploaded_by' => $adminA->id]);
        Storage::disk('s3')->put($file->storage_key, makeSamplePng());
        $doc = CandidateDocument::factory()->create([
            'tenant_id' => $tenantA->id,
            'candidate_id' => $cand->id,
            'file_id' => $file->id,
            'expires_at' => now()->addDays(5)->toDateString(),
            'created_by' => $adminA->id,
        ]);
        TenantNotification::query()->create([
            'tenant_id' => $tenantA->id,
            'user_id' => $adminA->id,
            'type' => 'document_expiry_reminder',
            'channel' => 'in_app',
            'title' => 'Alpha reminder',
            'body' => 'Alpha only',
            'data' => [],
        ]);

        return ['candidate' => $cand, 'document' => $doc, 'file' => $file];
    });

    // HTTP isolation: Tenant B cannot access Tenant A's documents or expiring feed.
    Sanctum::actingAs($adminB);
    $hostB = docHost($tenantB->slug);
    $candAId = $seededA['candidate']->id;
    $docAId = $seededA['document']->id;

    getJson("{$hostB}/api/v1/candidates/{$candAId}/documents")->assertNotFound();
    postJson("{$hostB}/api/v1/candidates/{$candAId}/documents/presign", [
        'document_type' => DocumentTypeCatalog::PASSPORT,
        'original_name' => 'stolen.png',
        'mime_type' => 'image/png',
        'size_bytes' => 100,
    ])->assertNotFound();
    postJson("{$hostB}/api/v1/candidates/{$candAId}/documents/{$docAId}/finalize")->assertNotFound();
    patchJson("{$hostB}/api/v1/candidates/{$candAId}/documents/{$docAId}/verify", [
        'status' => CandidateDocument::STATUS_VERIFIED,
    ])->assertNotFound();
    get("{$hostB}/api/v1/candidates/{$candAId}/documents/{$docAId}/download")->assertNotFound();
    deleteJson("{$hostB}/api/v1/candidates/{$candAId}/documents/{$docAId}")->assertNotFound();
    getJson("{$hostB}/api/v1/documents/expiring?days=60")->assertOk()->assertJsonCount(0, 'data');

    // Raw SQL RLS isolation under app_runtime (NOBYPASSRLS).
    $countsInB = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        /** @var object{c: int|string} $filesRow */
        $filesRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM files');
        /** @var object{c: int|string} $docsRow */
        $docsRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM candidate_documents');
        /** @var object{c: int|string} $notifRow */
        $notifRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM notifications');

        return [
            'files' => (int) $filesRow->c,
            'docs' => (int) $docsRow->c,
            'notifications' => (int) $notifRow->c,
        ];
    });

    expect($countsInB)->toBe(['files' => 0, 'docs' => 0, 'notifications' => 0]);

    // Scheduler isolation: Tenant A reminders never notify Tenant B admin.
    Artisan::call('documents:send-expiry-reminders');
    Mail::assertNotSent(DocumentExpiryReminderMail::class, fn (DocumentExpiryReminderMail $mail): bool => $mail->hasTo($adminB->email));
})->group('tenant-leakage');
