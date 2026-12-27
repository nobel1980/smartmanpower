<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::table('pipeline_stages', function (Blueprint $table): void {
            $table->string('color', 24)->nullable()->after('is_terminal');
            $table->boolean('is_rejection')->default(false)->after('color');
        });

        Schema::create('stage_transitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pipeline_definition_id');
            $table->uuid('from_stage_id');
            $table->uuid('to_stage_id');
            $table->jsonb('required_fields')->default('[]');
            $table->jsonb('required_documents')->default('[]');
            $table->boolean('require_verified_documents')->default(false);
            $table->jsonb('allowed_roles')->default('[]');
            $table->jsonb('auto_tasks')->default('[]');
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->enableTenantRls('stage_transitions');

        Schema::table('stage_transitions', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'pipeline_definition_id', 'from_stage_id', 'to_stage_id'],
                'stage_transitions_unique_edge'
            );

            $table->foreign(['tenant_id', 'pipeline_definition_id'], 'stage_transitions_tenant_def_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_definitions')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'from_stage_id'], 'stage_transitions_tenant_from_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'to_stage_id'], 'stage_transitions_tenant_to_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->cascadeOnDelete();
        });

        Schema::create('applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('application_code', 32);
            $table->uuid('candidate_id');
            $table->uuid('demand_id');
            $table->uuid('demand_position_id');
            $table->uuid('pipeline_definition_id');
            $table->uuid('current_stage_id');
            $table->uuid('branch_id')->nullable();
            $table->uuid('assigned_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('stage_entered_at');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('applications');

        Schema::table('applications', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'application_code']);
            $table->index(['tenant_id', 'pipeline_definition_id', 'current_stage_id'], 'applications_tenant_def_stage_idx');
            $table->index(['tenant_id', 'demand_id']);
            $table->index(['tenant_id', 'demand_position_id']);
            $table->index(['tenant_id', 'candidate_id']);

            $table->foreign(['tenant_id', 'candidate_id'], 'applications_tenant_candidate_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidates')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'demand_id'], 'applications_tenant_demand_fk')
                ->references(['tenant_id', 'id'])
                ->on('demands')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'demand_position_id'], 'applications_tenant_position_fk')
                ->references(['tenant_id', 'id'])
                ->on('demand_positions')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'pipeline_definition_id'], 'applications_tenant_pipeline_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_definitions')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'current_stage_id'], 'applications_tenant_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'branch_id'], 'applications_tenant_branch_fk')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'assigned_to'], 'applications_tenant_assigned_to_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'applications_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::connection($this->getConnection())->statement(
            'CREATE UNIQUE INDEX applications_tenant_candidate_position_unique ON applications (tenant_id, candidate_id, demand_position_id) WHERE deleted_at IS NULL'
        );

        Schema::create('application_stage_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('application_id');
            $table->uuid('from_stage_id')->nullable();
            $table->uuid('to_stage_id');
            $table->uuid('transition_id')->nullable();
            $table->uuid('moved_by')->nullable();
            $table->text('note')->nullable();
            $table->jsonb('auto_tasks_created')->default('[]');
            $table->timestamp('moved_at');
            $table->timestamps();
        });

        $this->enableTenantRls('application_stage_history');

        Schema::table('application_stage_history', function (Blueprint $table): void {
            $table->index(['tenant_id', 'application_id', 'moved_at'], 'app_stage_history_tenant_app_moved_idx');

            $table->foreign(['tenant_id', 'application_id'], 'app_stage_history_tenant_app_fk')
                ->references(['tenant_id', 'id'])
                ->on('applications')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'from_stage_id'], 'app_stage_history_tenant_from_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'to_stage_id'], 'app_stage_history_tenant_to_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'moved_by'], 'app_stage_history_tenant_moved_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('application_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('application_id');
            $table->uuid('stage_id')->nullable();
            $table->string('title', 255);
            $table->string('category', 64)->nullable();
            $table->string('assigned_role', 64)->nullable();
            $table->string('status', 24)->default('open');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('application_tasks');

        Schema::table('application_tasks', function (Blueprint $table): void {
            $table->index(['tenant_id', 'application_id', 'status'], 'app_tasks_tenant_app_status_idx');

            $table->foreign(['tenant_id', 'application_id'], 'app_tasks_tenant_app_fk')
                ->references(['tenant_id', 'id'])
                ->on('applications')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'stage_id'], 'app_tasks_tenant_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'app_tasks_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_tasks');
        Schema::dropIfExists('application_stage_history');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('stage_transitions');

        Schema::table('pipeline_stages', function (Blueprint $table): void {
            $table->dropColumn(['color', 'is_rejection']);
        });
    }
};
