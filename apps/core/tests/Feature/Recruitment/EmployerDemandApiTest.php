<?php

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\DemandPosition;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Models\EmployerContact;
use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

function demHost(string $slug): string
{
    return "http://{$slug}.smartmanpower.test";
}

function makeDemUser(Tenant $tenant, string $roleName): User
{
    app(SeedTenantRoles::class)->execute($tenant);

    return app(TenantContext::class)->runAs($tenant, function () use ($tenant, $roleName): User {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roleName);

        return $user;
    });
}

function makeDemandLetterPng(): string
{
    $image = imagecreatetruecolor(360, 220);
    $bg = (int) imagecolorallocate($image, 245, 247, 250);
    imagefill($image, 0, 0, $bg);
    $ink = (int) imagecolorallocate($image, 20, 40, 80);
    imagestring($image, 4, 24, 30, 'DEMAND LETTER', $ink);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

it('manages employers with nested contacts and prevents deletion when demands exist', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'emp-crud']);
    $admin = makeDemUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $host = demHost($tenant->slug);

    Sanctum::actingAs($admin);

    $create = postJson("{$host}/api/v1/employers", [
        'company_name' => 'Gulf Star Contracting',
        'country' => 'Saudi Arabia',
        'city' => 'Riyadh',
        'industry' => 'Construction',
        'contacts' => [
            ['name' => 'Tariq Mansoor', 'designation' => 'HR Manager', 'email' => 'tariq@gulfstar.example', 'is_primary' => true],
        ],
    ])->assertCreated();

    $employerId = (string) $create->json('data.id');
    expect($create->json('data.contacts'))->toHaveCount(1)
        ->and($create->json('data.contacts.0.name'))->toBe('Tariq Mansoor');

    // Update employer and replace contacts.
    putJson("{$host}/api/v1/employers/{$employerId}", [
        'city' => 'Jeddah',
        'contacts' => [
            ['name' => 'Nasser Saleh', 'email' => 'nasser@gulfstar.example', 'is_primary' => true],
            ['name' => 'Omar Zaid', 'phone' => '+966509998888', 'is_primary' => false],
        ],
    ])->assertOk()
        ->assertJsonPath('data.city', 'Jeddah')
        ->assertJsonCount(2, 'data.contacts');

    // Attach a demand -> deleting employer must fail with 422.
    postJson("{$host}/api/v1/demands", [
        'employer_id' => $employerId,
        'title' => 'Jeddah Project Crew',
        'destination_country' => 'Saudi Arabia',
        'status' => Demand::STATUS_OPEN,
        'positions' => [
            ['trade' => 'Welder', 'quantity' => 12, 'salary_amount' => '1850.7500', 'salary_currency' => 'SAR'],
        ],
    ])->assertCreated();

    deleteJson("{$host}/api/v1/employers/{$employerId}")->assertUnprocessable();

    // Employer without demands can be deleted cleanly.
    $deletableId = (string) postJson("{$host}/api/v1/employers", [
        'company_name' => 'Temp Co',
        'country' => 'Oman',
    ])->assertCreated()->json('data.id');

    deleteJson("{$host}/api/v1/employers/{$deletableId}")->assertNoContent();
});

it('creates demands with NUMERIC(18,4) salaries, filters, updates status, and handles demand letters', function (): void {
    Storage::fake('s3');

    $tenant = Tenant::factory()->create(['slug' => 'dem-flow']);
    $recruiter = makeDemUser($tenant, RoleCatalog::RECRUITER);
    $host = demHost($tenant->slug);

    $employer = app(TenantContext::class)->runAs(
        $tenant,
        fn (): Employer => Employer::factory()->create(['tenant_id' => $tenant->id, 'company_name' => 'Qatar Build LLC'])
    );

    Sanctum::actingAs($recruiter);

    $create = postJson("{$host}/api/v1/demands", [
        'employer_id' => $employer->id,
        'title' => 'Doha Stadium Crew',
        'destination_country' => 'Qatar',
        'status' => Demand::STATUS_DRAFT,
        'deadline' => now()->addDays(20)->toDateString(),
        'positions' => [
            [
                'trade' => 'Electrician',
                'quantity' => 15,
                'salary_amount' => '1850.75',
                'salary_currency' => 'qar',
                'gender_requirement' => 'male',
                'min_age' => 22,
                'max_age' => 40,
                'food_provided' => true,
            ],
            [
                'trade' => 'Mason',
                'quantity' => 20,
                'salary_amount' => '1400.1250',
                'salary_currency' => 'QAR',
            ],
        ],
    ])->assertCreated();

    $demandId = (string) $create->json('data.id');
    expect($create->json('data.total_quantity'))->toBe(35)
        ->and($create->json('data.positions.0.salary_amount'))->toBe('1850.7500')
        ->and($create->json('data.positions.0.salary_currency'))->toBe('QAR');

    // Filter by trade and status.
    getJson("{$host}/api/v1/demands?trade=Mason&status=draft")->assertOk()->assertJsonCount(1, 'data');
    getJson("{$host}/api/v1/demands?trade=Mason&status=open")->assertOk()->assertJsonCount(0, 'data');

    // Transition status and verify audit diff.
    patchJson("{$host}/api/v1/demands/{$demandId}/status", [
        'status' => Demand::STATUS_OPEN,
    ])->assertOk()->assertJsonPath('data.status', Demand::STATUS_OPEN);

    $statusLog = app(TenantContext::class)->runAs(
        $tenant,
        fn () => AuditLog::query()->where('auditable_id', $demandId)->where('event', 'status_changed')->first()
    );
    expect($statusLog)->not->toBeNull()
        ->and($statusLog?->before)->toBe(['status' => 'draft'])
        ->and($statusLog?->after)->toBe(['status' => 'open']);

    // Demand letter signed upload -> scan clean -> watermarked download.
    $png = makeDemandLetterPng();
    $presign = postJson("{$host}/api/v1/demands/{$demandId}/letter/presign", [
        'original_name' => 'demand-letter.png',
        'mime_type' => 'image/png',
        'size_bytes' => strlen($png),
    ])->assertCreated();

    $fileId = (string) $presign->json('data.demand_letter.id');
    $expectedKey = "tenants/{$tenant->id}/demands/{$fileId}";
    Storage::disk('s3')->put($expectedKey, $png);

    postJson("{$host}/api/v1/demands/{$demandId}/letter/finalize")
        ->assertOk()
        ->assertJsonPath('data.demand_letter.scan_status', StoredFile::SCAN_CLEAN)
        ->assertJsonPath('data.can_download_letter', true);

    $download = get("{$host}/api/v1/demands/{$demandId}/letter/download")
        ->assertOk()
        ->assertHeader('X-Watermark-Applied', 'true')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($download->getContent())->not->toBe($png);

    // Replacing with an infected payload quarantines and blocks download with 423.
    $bad = 'EICAR-TEST-SIGNATURE';
    $presignBad = postJson("{$host}/api/v1/demands/{$demandId}/letter/presign", [
        'original_name' => 'infected.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => strlen($bad),
    ])->assertCreated();
    $badFileId = (string) $presignBad->json('data.demand_letter.id');
    Storage::disk('s3')->put("tenants/{$tenant->id}/demands/{$badFileId}", $bad);

    postJson("{$host}/api/v1/demands/{$demandId}/letter/finalize")
        ->assertOk()
        ->assertJsonPath('data.demand_letter.scan_status', StoredFile::SCAN_INFECTED)
        ->assertJsonPath('data.can_download_letter', false);

    get("{$host}/api/v1/demands/{$demandId}/letter/download")->assertStatus(423);
});

it('enforces RBAC for employers and demands across agency roles', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'dem-rbac']);
    $host = demHost($tenant->slug);

    $admin = makeDemUser($tenant, RoleCatalog::AGENCY_ADMIN);
    $recruiter = makeDemUser($tenant, RoleCatalog::RECRUITER);
    $officer = makeDemUser($tenant, RoleCatalog::PROCESSING_OFFICER);
    $accountant = makeDemUser($tenant, RoleCatalog::ACCOUNTANT);
    $fieldAgent = makeDemUser($tenant, RoleCatalog::FIELD_AGENT);

    $demand = app(TenantContext::class)->runAs($tenant, function () use ($tenant, $admin): Demand {
        $emp = Employer::factory()->create(['tenant_id' => $tenant->id, 'created_by' => $admin->id]);

        return Demand::factory()->create(['tenant_id' => $tenant->id, 'employer_id' => $emp->id, 'created_by' => $admin->id]);
    });

    Sanctum::actingAs($recruiter);
    getJson("{$host}/api/v1/employers")->assertOk();
    getJson("{$host}/api/v1/demands")->assertOk();
    patchJson("{$host}/api/v1/demands/{$demand->id}/status", ['status' => Demand::STATUS_ON_HOLD])->assertOk();

    foreach ([$officer, $accountant, $fieldAgent] as $blockedUser) {
        Sanctum::actingAs($blockedUser);
        getJson("{$host}/api/v1/employers")->assertForbidden();
        getJson("{$host}/api/v1/demands")->assertForbidden();
        postJson("{$host}/api/v1/employers", ['company_name' => 'No', 'country' => 'UAE'])->assertForbidden();
        patchJson("{$host}/api/v1/demands/{$demand->id}/status", ['status' => Demand::STATUS_CLOSED])->assertForbidden();
    }
});

it('isolates employers, contacts, demands, positions, and demand letters across tenants', function (): void {
    Storage::fake('s3');

    $tenantA = Tenant::factory()->create(['slug' => 'dem-alpha']);
    $tenantB = Tenant::factory()->create(['slug' => 'dem-beta']);

    $adminA = makeDemUser($tenantA, RoleCatalog::AGENCY_ADMIN);
    $adminB = makeDemUser($tenantB, RoleCatalog::AGENCY_ADMIN);

    $seededA = app(TenantContext::class)->runAs($tenantA, function () use ($tenantA, $adminA): array {
        $emp = Employer::factory()->create(['tenant_id' => $tenantA->id, 'created_by' => $adminA->id]);
        EmployerContact::factory()->create(['tenant_id' => $tenantA->id, 'employer_id' => $emp->id]);
        $file = StoredFile::factory()->create([
            'tenant_id' => $tenantA->id,
            'storage_key' => "tenants/{$tenantA->id}/demands/00000000-0000-0000-0000-000000000001",
            'uploaded_by' => $adminA->id,
        ]);
        Storage::disk('s3')->put($file->storage_key, makeDemandLetterPng());
        $demand = Demand::factory()->create([
            'tenant_id' => $tenantA->id,
            'employer_id' => $emp->id,
            'demand_letter_file_id' => $file->id,
            'created_by' => $adminA->id,
        ]);
        DemandPosition::factory()->create(['tenant_id' => $tenantA->id, 'demand_id' => $demand->id]);

        return ['employer' => $emp, 'demand' => $demand];
    });

    Sanctum::actingAs($adminB);
    $hostB = demHost($tenantB->slug);
    $empAId = $seededA['employer']->id;
    $demAId = $seededA['demand']->id;

    getJson("{$hostB}/api/v1/employers")->assertOk()->assertJsonCount(0, 'data');
    getJson("{$hostB}/api/v1/employers/{$empAId}")->assertNotFound();
    putJson("{$hostB}/api/v1/employers/{$empAId}", ['company_name' => 'Hijack'])->assertNotFound();
    deleteJson("{$hostB}/api/v1/employers/{$empAId}")->assertNotFound();

    getJson("{$hostB}/api/v1/demands")->assertOk()->assertJsonCount(0, 'data');
    getJson("{$hostB}/api/v1/demands/{$demAId}")->assertNotFound();
    patchJson("{$hostB}/api/v1/demands/{$demAId}/status", ['status' => Demand::STATUS_CANCELLED])->assertNotFound();
    get("{$hostB}/api/v1/demands/{$demAId}/letter/download")->assertNotFound();
    deleteJson("{$hostB}/api/v1/demands/{$demAId}")->assertNotFound();

    $countsInB = DB::connection('pgsql')->transaction(function () use ($tenantB): array {
        DB::connection('pgsql')->selectOne("SELECT set_config('app.current_tenant', ?, true)", [$tenantB->id]);

        /** @var object{c: int|string} $employersRow */
        $employersRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM employers');
        /** @var object{c: int|string} $contactsRow */
        $contactsRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM employer_contacts');
        /** @var object{c: int|string} $demandsRow */
        $demandsRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM demands');
        /** @var object{c: int|string} $positionsRow */
        $positionsRow = DB::connection('pgsql')->selectOne('SELECT count(*) AS c FROM demand_positions');

        return [
            'employers' => (int) $employersRow->c,
            'contacts' => (int) $contactsRow->c,
            'demands' => (int) $demandsRow->c,
            'positions' => (int) $positionsRow->c,
        ];
    });

    expect($countsInB)->toBe([
        'employers' => 0,
        'contacts' => 0,
        'demands' => 0,
        'positions' => 0,
    ]);
})->group('tenant-leakage');
