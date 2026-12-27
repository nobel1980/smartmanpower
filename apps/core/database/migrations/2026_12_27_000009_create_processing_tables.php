<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::create('processing_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('task_code', 32);
            $table->uuid('application_id');
            $table->string('task_type', 40);
            $table->string('status', 24)->default('pending');
            $table->string('title', 255)->nullable();
            $table->date('scheduled_at')->nullable();
            $table->date('submitted_at')->nullable();
            $table->date('completed_at')->nullable();
            $table->date('expires_at')->nullable();

            // Field-level encrypted sensitive values (never logged, masked in list API).
            $table->text('reference_no_encrypted')->nullable();
            $table->char('reference_no_last4', 4)->nullable();
            $table->text('medical_result_encrypted')->nullable();

            $table->jsonb('metadata')->default('{}');
            $table->uuid('auto_transition_stage_id')->nullable();
            $table->uuid('assigned_to')->nullable();
            $table->uuid('created_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('processing_tasks');

        Schema::table('processing_tasks', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'task_code']);
            $table->index(['tenant_id', 'application_id']);
            $table->index(['tenant_id', 'task_type', 'status']);
            $table->index(['tenant_id', 'expires_at']);

            $table->foreign(['tenant_id', 'application_id'], 'processing_tasks_tenant_app_fk')
                ->references(['tenant_id', 'id'])
                ->on('applications')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'auto_transition_stage_id'], 'processing_tasks_tenant_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'assigned_to'], 'processing_tasks_tenant_assigned_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'processing_tasks_tenant_created_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('processing_task_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('processing_task_id');
            $table->uuid('file_id');
            $table->string('label', 150)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('processing_task_attachments');

        Schema::table('processing_task_attachments', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'processing_task_id', 'file_id'], 'proc_attach_tenant_task_file_unique');
            $table->index(['tenant_id', 'processing_task_id']);

            $table->foreign(['tenant_id', 'processing_task_id'], 'proc_attach_tenant_task_fk')
                ->references(['tenant_id', 'id'])
                ->on('processing_tasks')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'file_id'], 'proc_attach_tenant_file_fk')
                ->references(['tenant_id', 'id'])
                ->on('files')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'proc_attach_tenant_created_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('processing_transition_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pipeline_definition_id');
            $table->string('task_type', 40);
            $table->string('trigger_status', 24);
            $table->uuid('target_stage_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->enableTenantRls('processing_transition_rules');

        Schema::table('processing_transition_rules', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'pipeline_definition_id', 'task_type', 'trigger_status'],
                'proc_rules_tenant_pipe_type_status_unique'
            );

            $table->foreign(['tenant_id', 'pipeline_definition_id'], 'proc_rules_tenant_pipe_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_definitions')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'target_stage_id'], 'proc_rules_tenant_stage_fk')
                ->references(['tenant_id', 'id'])
                ->on('pipeline_stages')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_transition_rules');
        Schema::dropIfExists('processing_task_attachments');
        Schema::dropIfExists('processing_tasks');
    }
};
