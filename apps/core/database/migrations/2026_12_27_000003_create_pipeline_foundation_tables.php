<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::create('pipeline_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug', 64);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->enableTenantRls('pipeline_definitions');

        Schema::table('pipeline_definitions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('pipeline_stages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pipeline_definition_id');
            $table->string('name');
            $table->string('code', 64);
            $table->unsignedSmallInteger('position');
            $table->boolean('is_terminal')->default(false);
            $table->timestamps();
        });

        $this->enableTenantRls('pipeline_stages');

        Schema::table('pipeline_stages', function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'pipeline_definition_id'])
                ->references(['tenant_id', 'id'])
                ->on('pipeline_definitions')
                ->cascadeOnDelete();

            $table->unique(['tenant_id', 'pipeline_definition_id', 'code'], 'pipeline_stages_tenant_def_code_unique');
            $table->index(['tenant_id', 'pipeline_definition_id', 'position'], 'pipeline_stages_tenant_def_pos_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pipeline_stages');
        Schema::dropIfExists('pipeline_definitions');
    }
};
