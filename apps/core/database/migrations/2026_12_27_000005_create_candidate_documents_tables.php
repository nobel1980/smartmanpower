<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('disk', 32)->default('s3');
            $table->string('storage_key', 512);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->nullable();
            $table->string('upload_status', 24)->default('pending_upload');
            $table->string('scan_status', 24)->default('pending');
            $table->string('scan_engine', 64)->nullable();
            $table->string('scan_message', 500)->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->uuid('uploaded_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('files');

        Schema::table('files', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'storage_key']);
            $table->index(['tenant_id', 'scan_status']);

            $table->foreign(['tenant_id', 'uploaded_by'], 'files_tenant_uploaded_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('candidate_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('candidate_id');
            $table->uuid('file_id');
            $table->string('document_type', 48);
            $table->string('title', 255)->nullable();
            $table->text('document_number_encrypted')->nullable();
            $table->char('document_number_last4', 4)->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('verification_status', 24)->default('pending');
            $table->uuid('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('last_expiry_reminded_at')->nullable();
            $table->smallInteger('last_expiry_reminder_days')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $this->enableTenantRls('candidate_documents');

        Schema::table('candidate_documents', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'file_id']);
            $table->index(['tenant_id', 'candidate_id']);
            $table->index(['tenant_id', 'document_type']);
            $table->index(['tenant_id', 'expires_at']);
            $table->index(['tenant_id', 'verification_status']);

            $table->foreign(['tenant_id', 'candidate_id'], 'candidate_documents_tenant_candidate_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidates')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'file_id'], 'candidate_documents_tenant_file_fk')
                ->references(['tenant_id', 'id'])
                ->on('files')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'verified_by'], 'candidate_documents_tenant_verified_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'created_by'], 'candidate_documents_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('type', 80);
            $table->string('channel', 24)->default('in_app');
            $table->string('title', 255);
            $table->text('body');
            $table->jsonb('data')->default('{}');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('notifications');

        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(['tenant_id', 'user_id', 'read_at']);
            $table->index(['tenant_id', 'type']);

            $table->foreign(['tenant_id', 'user_id'], 'notifications_tenant_user_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('candidate_documents');
        Schema::dropIfExists('files');
    }
};
