<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::create('employers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('employer_code', 32);
            $table->string('company_name');
            $table->string('country', 80);
            $table->string('city', 100)->nullable();
            $table->string('industry', 120)->nullable();
            $table->string('license_number', 100)->nullable();
            $table->string('website', 255)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('employers');

        Schema::table('employers', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'employer_code']);
            $table->index(['tenant_id', 'country']);
            $table->index(['tenant_id', 'is_active']);

            $table->foreign(['tenant_id', 'created_by'], 'employers_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('employer_contacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('employer_id');
            $table->string('name');
            $table->string('designation', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        $this->enableTenantRls('employer_contacts');

        Schema::table('employer_contacts', function (Blueprint $table): void {
            $table->index(['tenant_id', 'employer_id']);

            $table->foreign(['tenant_id', 'employer_id'], 'employer_contacts_tenant_employer_fk')
                ->references(['tenant_id', 'id'])
                ->on('employers')
                ->cascadeOnDelete();
        });

        Schema::create('demands', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('demand_code', 32);
            $table->uuid('employer_id');
            $table->uuid('branch_id')->nullable();
            $table->string('title');
            $table->string('destination_country', 80);
            $table->string('status', 24)->default('draft');
            $table->date('deadline')->nullable();
            $table->uuid('demand_letter_file_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('demands');

        Schema::table('demands', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'demand_code']);
            $table->index(['tenant_id', 'employer_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'destination_country']);
            $table->index(['tenant_id', 'deadline']);

            $table->foreign(['tenant_id', 'employer_id'], 'demands_tenant_employer_fk')
                ->references(['tenant_id', 'id'])
                ->on('employers')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'branch_id'], 'demands_tenant_branch_fk')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'demand_letter_file_id'], 'demands_tenant_letter_file_fk')
                ->references(['tenant_id', 'id'])
                ->on('files')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'demands_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('demand_positions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('demand_id');
            $table->string('trade', 120);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('filled_quantity')->default(0);
            $table->decimal('salary_amount', 18, 4);
            $table->char('salary_currency', 3);
            $table->string('gender_requirement', 16)->default('any');
            $table->unsignedSmallInteger('min_age')->nullable();
            $table->unsignedSmallInteger('max_age')->nullable();
            $table->unsignedSmallInteger('min_experience_years')->nullable();
            $table->string('education_requirement', 100)->nullable();
            $table->boolean('food_provided')->default(false);
            $table->boolean('accommodation_provided')->default(false);
            $table->boolean('overtime_provided')->default(false);
            $table->date('deadline')->nullable();
            $table->text('requirements_notes')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('demand_positions');

        Schema::table('demand_positions', function (Blueprint $table): void {
            $table->index(['tenant_id', 'demand_id']);
            $table->index(['tenant_id', 'trade']);

            $table->foreign(['tenant_id', 'demand_id'], 'demand_positions_tenant_demand_fk')
                ->references(['tenant_id', 'id'])
                ->on('demands')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_positions');
        Schema::dropIfExists('demands');
        Schema::dropIfExists('employer_contacts');
        Schema::dropIfExists('employers');
    }
};
