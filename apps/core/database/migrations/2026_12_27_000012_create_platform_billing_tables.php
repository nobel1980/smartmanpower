<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform subscription billing and AI/WhatsApp usage metering tables.
 *
 * Intentionally NOT RLS-scoped: strictly separate from tenant double-entry accounting.
 * Exempted in infra/postgres/checks/rls_coverage.sql and restricted to platform.admin guard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('invoice_no', 40)->unique();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->date('billing_period_start');
            $table->date('billing_period_end');
            $table->char('currency', 3);
            $table->decimal('subtotal_amount', 18, 4);
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->string('status', 20)->default('draft');
            $table->date('due_date');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 40)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'platform_invoices_tenant_status_idx');
            $table->index(['tenant_id', 'billing_period_start', 'billing_period_end'], 'platform_invoices_tenant_period_idx');
        });

        DB::statement('ALTER TABLE platform_invoices ADD CONSTRAINT platform_invoices_period_check CHECK (billing_period_end >= billing_period_start)');
        DB::statement('ALTER TABLE platform_invoices ADD CONSTRAINT platform_invoices_amounts_check CHECK (subtotal_amount >= 0 AND tax_amount >= 0 AND total_amount >= 0 AND paid_amount >= 0)');
        DB::statement("ALTER TABLE platform_invoices ADD CONSTRAINT platform_invoices_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE platform_invoices ADD CONSTRAINT platform_invoices_status_check CHECK (status IN ('draft', 'issued', 'paid', 'past_due', 'void'))");

        Schema::create('platform_invoice_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('platform_invoice_id')->constrained('platform_invoices')->cascadeOnDelete();
            $table->string('line_type', 32);
            $table->string('meter_key', 64)->nullable();
            $table->string('description', 255);
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('amount', 18, 4);
            $table->unsignedSmallInteger('line_no');
            $table->timestamps();

            $table->index(['platform_invoice_id', 'line_no'], 'platform_invoice_lines_inv_no_idx');
        });

        DB::statement("ALTER TABLE platform_invoice_lines ADD CONSTRAINT platform_invoice_lines_type_check CHECK (line_type IN ('subscription', 'usage_overage', 'credit', 'adjustment'))");

        Schema::create('usage_meters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('meter_key', 64);
            $table->char('period_month', 7);
            $table->unsignedBigInteger('used_units')->default(0);
            $table->unsignedBigInteger('quota_limit')->nullable();
            $table->unsignedBigInteger('overage_units')->default(0);
            $table->timestamp('last_recorded_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'meter_key', 'period_month'], 'usage_meters_tenant_meter_period_unique');
            $table->index(['period_month', 'meter_key'], 'usage_meters_period_meter_idx');
        });

        DB::statement("ALTER TABLE usage_meters ADD CONSTRAINT usage_meters_period_check CHECK (period_month ~ '^[0-9]{4}-[0-9]{2}$')");

        Schema::create('usage_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('meter_key', 64);
            $table->char('period_month', 7);
            $table->unsignedBigInteger('units');
            $table->string('idempotency_key', 120)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'meter_key', 'period_month'], 'usage_events_tenant_meter_period_idx');
        });

        DB::statement('CREATE UNIQUE INDEX usage_events_tenant_idempotency_unique ON usage_events (tenant_id, idempotency_key) WHERE idempotency_key IS NOT NULL');
        DB::statement('ALTER TABLE usage_events ADD CONSTRAINT usage_events_units_pos_check CHECK (units > 0)');
        DB::statement("ALTER TABLE usage_events ADD CONSTRAINT usage_events_period_check CHECK (period_month ~ '^[0-9]{4}-[0-9]{2}$')");

        Schema::create('ai_quota_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('meter_key', 64);
            $table->unsignedBigInteger('monthly_limit')->nullable();
            $table->boolean('hard_cap')->default(true);
            $table->decimal('overage_unit_price', 18, 4)->default(0);
            $table->char('currency', 3)->default('BDT');
            $table->unsignedSmallInteger('warn_threshold_pct')->default(80);
            $table->timestamps();

            $table->unique(['tenant_id', 'meter_key'], 'ai_quota_policies_tenant_meter_unique');
        });

        DB::statement('ALTER TABLE ai_quota_policies ADD CONSTRAINT ai_quota_policies_price_check CHECK (overage_unit_price >= 0)');
        DB::statement('ALTER TABLE ai_quota_policies ADD CONSTRAINT ai_quota_policies_warn_check CHECK (warn_threshold_pct >= 1 AND warn_threshold_pct <= 100)');
        DB::statement("ALTER TABLE ai_quota_policies ADD CONSTRAINT ai_quota_policies_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_quota_policies');
        Schema::dropIfExists('usage_events');
        Schema::dropIfExists('usage_meters');
        Schema::dropIfExists('platform_invoice_lines');
        Schema::dropIfExists('platform_invoices');
    }
};
