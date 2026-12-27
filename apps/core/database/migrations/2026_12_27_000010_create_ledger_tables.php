<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 32);
            $table->string('name', 255);
            $table->string('type', 24);
            $table->string('normal_balance', 8);
            $table->uuid('parent_id')->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('accounts');

        Schema::table('accounts', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'code'], 'accounts_tenant_code_unique');
            $table->index(['tenant_id', 'type', 'is_active'], 'accounts_tenant_type_active_idx');

            $table->foreign(['tenant_id', 'parent_id'], 'accounts_tenant_parent_fk')
                ->references(['tenant_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (type IN ('asset', 'liability', 'equity', 'revenue', 'expense'))");
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_normal_balance_check CHECK (normal_balance IN ('debit', 'credit'))");
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_currency_check CHECK (currency IS NULL OR currency ~ '^[A-Z]{3}$')");

        Schema::create('fiscal_periods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 64);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 16)->default('open');
            $table->uuid('locked_by')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->text('lock_reason')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('fiscal_periods');

        Schema::table('fiscal_periods', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'name'], 'fiscal_periods_tenant_name_unique');
            $table->index(['tenant_id', 'status', 'start_date', 'end_date'], 'fiscal_periods_tenant_status_dates_idx');

            $table->foreign(['tenant_id', 'locked_by'], 'fiscal_periods_tenant_locked_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fiscal_periods ADD CONSTRAINT fiscal_periods_date_range_check CHECK (end_date >= start_date)');
        DB::statement("ALTER TABLE fiscal_periods ADD CONSTRAINT fiscal_periods_status_check CHECK (status IN ('open', 'locked'))");

        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('entry_no', 40);
            $table->date('entry_date');
            $table->string('description', 500);
            $table->string('reference_type', 80)->nullable();
            $table->uuid('reference_id')->nullable();
            $table->uuid('reverses_entry_id')->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->uuid('posted_by')->nullable();
            $table->timestamp('posted_at');
            $table->timestamp('created_at')->useCurrent();
        });

        $this->enableTenantRls('journal_entries');

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'entry_no'], 'journal_entries_tenant_entry_no_unique');
            $table->index(['tenant_id', 'entry_date'], 'journal_entries_tenant_date_idx');
            $table->index(['tenant_id', 'reference_type', 'reference_id'], 'journal_entries_tenant_ref_idx');

            $table->foreign(['tenant_id', 'reverses_entry_id'], 'journal_entries_tenant_reverses_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'posted_by'], 'journal_entries_tenant_posted_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX journal_entries_tenant_reverses_unique ON journal_entries (tenant_id, reverses_entry_id) WHERE reverses_entry_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX journal_entries_tenant_idempotency_unique ON journal_entries (tenant_id, idempotency_key) WHERE idempotency_key IS NOT NULL');

        $this->makeAppendOnly('journal_entries');

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('journal_entry_id');
            $table->uuid('account_id');
            $table->char('currency', 3);
            $table->decimal('debit', 18, 4)->default(0);
            $table->decimal('credit', 18, 4)->default(0);
            $table->string('memo', 255)->nullable();
            $table->unsignedSmallInteger('line_no');
            $table->timestamp('created_at')->useCurrent();
        });

        $this->enableTenantRls('journal_lines');

        Schema::table('journal_lines', function (Blueprint $table): void {
            $table->index(['tenant_id', 'journal_entry_id'], 'journal_lines_tenant_entry_idx');
            $table->index(['tenant_id', 'account_id', 'currency'], 'journal_lines_tenant_account_ccy_idx');

            $table->foreign(['tenant_id', 'journal_entry_id'], 'journal_lines_tenant_entry_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'account_id'], 'journal_lines_tenant_account_fk')
                ->references(['tenant_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_non_negative_check CHECK (debit >= 0 AND credit >= 0)');
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_single_sided_check CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))');
        DB::statement("ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_currency_check CHECK (currency ~ '^[A-Z]{3}$')");

        $this->makeAppendOnly('journal_lines');
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('fiscal_periods');
        Schema::dropIfExists('accounts');
    }
};
