<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::create('sub_agents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code', 32);
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('district', 100)->nullable();
            $table->uuid('branch_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->enableTenantRls('sub_agents');

        Schema::table('sub_agents', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'code']);
            $table->foreign(['tenant_id', 'branch_id'], 'sub_agents_tenant_branch_fk')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
        });

        Schema::create('candidates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('candidate_code', 32);
            $table->uuid('branch_id')->nullable();
            $table->uuid('sub_agent_id')->nullable();
            $table->uuid('created_by')->nullable();

            // Personal info
            $table->string('full_name');
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 16)->nullable();
            $table->string('marital_status', 24)->nullable();
            $table->string('nationality', 64)->default('Bangladeshi');
            $table->string('religion', 32)->nullable();
            $table->string('education_level', 64)->nullable();
            $table->string('primary_trade', 120)->nullable();

            // Contact
            $table->string('phone', 32);
            $table->string('phone_normalized', 32);
            $table->string('alternate_phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('district', 100)->nullable();
            $table->text('address')->nullable();

            // Field-level encrypted PII + HMAC blind indexes
            $table->text('passport_no_encrypted')->nullable();
            $table->char('passport_no_bidx', 64)->nullable();
            $table->char('passport_no_last4', 4)->nullable();
            $table->date('passport_expiry_date')->nullable();

            $table->text('national_id_encrypted')->nullable();
            $table->char('national_id_bidx', 64)->nullable();
            $table->char('national_id_last4', 4)->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('candidates');

        Schema::table('candidates', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'candidate_code']);
            $table->index(['tenant_id', 'phone_normalized']);
            $table->index(['tenant_id', 'national_id_bidx']);
            $table->index(['tenant_id', 'branch_id']);
            $table->index(['tenant_id', 'sub_agent_id']);
            $table->index(['tenant_id', 'primary_trade']);
            $table->index(['tenant_id', 'created_at']);

            $table->foreign(['tenant_id', 'branch_id'], 'candidates_tenant_branch_fk')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'sub_agent_id'], 'candidates_tenant_sub_agent_fk')
                ->references(['tenant_id', 'id'])
                ->on('sub_agents')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'candidates_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::connection($this->getConnection())->statement(
            'CREATE UNIQUE INDEX candidates_tenant_passport_bidx_unique ON candidates (tenant_id, passport_no_bidx) WHERE passport_no_bidx IS NOT NULL AND deleted_at IS NULL'
        );

        Schema::create('candidate_skills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('candidate_id');
            $table->string('name', 120);
            $table->string('level', 32)->nullable();
            $table->unsignedSmallInteger('years_of_experience')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('candidate_skills');

        Schema::table('candidate_skills', function (Blueprint $table): void {
            $table->index(['tenant_id', 'candidate_id']);
            $table->foreign(['tenant_id', 'candidate_id'], 'candidate_skills_tenant_candidate_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidates')
                ->cascadeOnDelete();
        });

        Schema::create('candidate_experiences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('candidate_id');
            $table->string('job_title', 150);
            $table->string('employer_name', 150)->nullable();
            $table->string('country', 80)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('candidate_experiences');

        Schema::table('candidate_experiences', function (Blueprint $table): void {
            $table->index(['tenant_id', 'candidate_id']);
            $table->foreign(['tenant_id', 'candidate_id'], 'candidate_experiences_tenant_candidate_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidates')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_experiences');
        Schema::dropIfExists('candidate_skills');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('sub_agents');
    }
};
