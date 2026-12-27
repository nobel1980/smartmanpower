<?php

use App\Support\Database\TenantMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends TenantMigration
{
    public function up(): void
    {
        // 1. Stored exchange rates
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->decimal('rate', 18, 8);
            $table->date('effective_date');
            $table->string('source', 64)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('exchange_rates');

        Schema::table('exchange_rates', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'base_currency', 'quote_currency', 'effective_date'],
                'exchange_rates_tenant_pair_date_unique'
            );
            $table->foreign(['tenant_id', 'created_by'], 'exchange_rates_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_positive_check CHECK (rate > 0)');
        DB::statement("ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_base_ccy_check CHECK (base_currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_quote_ccy_check CHECK (quote_currency ~ '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_diff_ccy_check CHECK (base_currency <> quote_currency)');

        // 2. Candidate receivables
        Schema::create('candidate_receivables', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('receivable_code', 40);
            $table->uuid('candidate_id');
            $table->uuid('application_id')->nullable();
            $table->decimal('total_amount', 18, 4);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->decimal('refunded_amount', 18, 4)->default(0);
            $table->char('currency', 3);
            $table->string('status', 20)->default('open');
            $table->timestamp('revenue_recognized_at')->nullable();
            $table->uuid('journal_entry_id');
            $table->uuid('recognition_journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('candidate_receivables');

        Schema::table('candidate_receivables', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'receivable_code'], 'cand_recv_tenant_code_unique');
            $table->index(['tenant_id', 'candidate_id'], 'cand_recv_tenant_candidate_idx');
            $table->index(['tenant_id', 'status'], 'cand_recv_tenant_status_idx');

            $table->foreign(['tenant_id', 'candidate_id'], 'cand_recv_tenant_candidate_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidates')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'application_id'], 'cand_recv_tenant_app_fk')
                ->references(['tenant_id', 'id'])
                ->on('applications')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'journal_entry_id'], 'cand_recv_tenant_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'recognition_journal_entry_id'], 'cand_recv_tenant_rec_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by'], 'cand_recv_tenant_created_by_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE candidate_receivables ADD CONSTRAINT cand_recv_total_pos_check CHECK (total_amount > 0)');
        DB::statement('ALTER TABLE candidate_receivables ADD CONSTRAINT cand_recv_paid_nonneg_check CHECK (paid_amount >= 0)');
        DB::statement('ALTER TABLE candidate_receivables ADD CONSTRAINT cand_recv_refunded_nonneg_check CHECK (refunded_amount >= 0)');
        DB::statement("ALTER TABLE candidate_receivables ADD CONSTRAINT cand_recv_ccy_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE candidate_receivables ADD CONSTRAINT cand_recv_status_check CHECK (status IN ('open', 'partial', 'paid', 'refunded', 'cancelled'))");

        // 3. Payment schedule items
        Schema::create('payment_schedule_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('candidate_receivable_id');
            $table->unsignedSmallInteger('installment_no');
            $table->string('label', 120);
            $table->string('stage_code', 64)->nullable();
            $table->date('due_date');
            $table->decimal('amount', 18, 4);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->string('status', 20)->default('pending');
            $table->timestamps();
        });

        $this->enableTenantRls('payment_schedule_items');

        Schema::table('payment_schedule_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'candidate_receivable_id', 'installment_no'],
                'pay_sched_tenant_recv_no_unique'
            );
            $table->foreign(['tenant_id', 'candidate_receivable_id'], 'pay_sched_tenant_recv_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidate_receivables')
                ->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE payment_schedule_items ADD CONSTRAINT pay_sched_amount_pos_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE payment_schedule_items ADD CONSTRAINT pay_sched_paid_bounds_check CHECK (paid_amount >= 0 AND paid_amount <= amount)');
        DB::statement("ALTER TABLE payment_schedule_items ADD CONSTRAINT pay_sched_status_check CHECK (status IN ('pending', 'partial', 'paid', 'cancelled'))");

        // 4. Candidate receipts
        Schema::create('candidate_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('receipt_no', 40);
            $table->uuid('candidate_receivable_id');
            $table->uuid('payment_schedule_item_id')->nullable();
            $table->date('receipt_date');
            $table->decimal('amount', 18, 4);
            $table->char('currency', 3);
            $table->decimal('paid_amount', 18, 4);
            $table->char('paid_currency', 3);
            $table->uuid('exchange_rate_id')->nullable();
            $table->decimal('applied_rate', 18, 8)->nullable();
            $table->string('payment_method', 24);
            $table->uuid('deposit_account_id');
            $table->string('reference_no', 120)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('journal_entry_id');
            $table->uuid('received_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('candidate_receipts');

        Schema::table('candidate_receipts', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'receipt_no'], 'cand_rcpt_tenant_no_unique');
            $table->index(['tenant_id', 'candidate_receivable_id'], 'cand_rcpt_tenant_recv_idx');

            $table->foreign(['tenant_id', 'candidate_receivable_id'], 'cand_rcpt_tenant_recv_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidate_receivables')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'payment_schedule_item_id'], 'cand_rcpt_tenant_sched_fk')
                ->references(['tenant_id', 'id'])
                ->on('payment_schedule_items')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'exchange_rate_id'], 'cand_rcpt_tenant_fx_fk')
                ->references(['tenant_id', 'id'])
                ->on('exchange_rates')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'deposit_account_id'], 'cand_rcpt_tenant_acc_fk')
                ->references(['tenant_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'journal_entry_id'], 'cand_rcpt_tenant_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'received_by'], 'cand_rcpt_tenant_user_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE candidate_receipts ADD CONSTRAINT cand_rcpt_amount_pos_check CHECK (amount > 0 AND paid_amount > 0)');
        DB::statement("ALTER TABLE candidate_receipts ADD CONSTRAINT cand_rcpt_ccy_check CHECK (currency ~ '^[A-Z]{3}$' AND paid_currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE candidate_receipts ADD CONSTRAINT cand_rcpt_method_check CHECK (payment_method IN ('cash', 'bank', 'mobile_banking', 'cheque'))");

        // 5. Candidate refunds
        Schema::create('candidate_refunds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('refund_no', 40);
            $table->uuid('candidate_receivable_id');
            $table->uuid('processing_task_id')->nullable();
            $table->date('refund_date');
            $table->decimal('amount', 18, 4);
            $table->char('currency', 3);
            $table->string('reason_type', 32);
            $table->string('reason', 500);
            $table->uuid('payout_account_id');
            $table->string('status', 20)->default('pending');
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('candidate_refunds');

        Schema::table('candidate_refunds', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'refund_no'], 'cand_ref_tenant_no_unique');
            $table->index(['tenant_id', 'candidate_receivable_id', 'status'], 'cand_ref_tenant_recv_status_idx');

            $table->foreign(['tenant_id', 'candidate_receivable_id'], 'cand_ref_tenant_recv_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidate_receivables')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'processing_task_id'], 'cand_ref_tenant_proc_fk')
                ->references(['tenant_id', 'id'])
                ->on('processing_tasks')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'payout_account_id'], 'cand_ref_tenant_acc_fk')
                ->references(['tenant_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'journal_entry_id'], 'cand_ref_tenant_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'approved_by'], 'cand_ref_tenant_approved_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by'], 'cand_ref_tenant_created_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE candidate_refunds ADD CONSTRAINT cand_ref_amount_pos_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE candidate_refunds ADD CONSTRAINT cand_ref_ccy_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE candidate_refunds ADD CONSTRAINT cand_ref_reason_type_check CHECK (reason_type IN ('visa_failed', 'medical_unfit', 'candidate_withdrew', 'other'))");
        DB::statement("ALTER TABLE candidate_refunds ADD CONSTRAINT cand_ref_status_check CHECK (status IN ('pending', 'approved', 'paid', 'rejected'))");

        // 6. Commission rules
        Schema::create('commission_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->uuid('sub_agent_id')->nullable();
            $table->uuid('demand_id')->nullable();
            $table->string('calculation_type', 20);
            $table->decimal('fixed_amount', 18, 4)->nullable();
            $table->decimal('percent_rate', 7, 4)->nullable();
            $table->char('currency', 3);
            $table->string('trigger_stage_code', 64)->nullable();
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('commission_rules');

        Schema::table('commission_rules', function (Blueprint $table): void {
            $table->index(
                ['tenant_id', 'is_active', 'calculation_type', 'trigger_stage_code'],
                'comm_rules_tenant_active_type_stage_idx'
            );
            $table->foreign(['tenant_id', 'sub_agent_id'], 'comm_rules_tenant_agent_fk')
                ->references(['tenant_id', 'id'])
                ->on('sub_agents')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'demand_id'], 'comm_rules_tenant_demand_fk')
                ->references(['tenant_id', 'id'])
                ->on('demands')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by'], 'comm_rules_tenant_created_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE commission_rules ADD CONSTRAINT comm_rules_calc_type_check CHECK (calculation_type IN ('fixed', 'percent', 'per_stage'))");
        DB::statement("ALTER TABLE commission_rules ADD CONSTRAINT comm_rules_ccy_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE commission_rules ADD CONSTRAINT comm_rules_fixed_pos_check CHECK (fixed_amount IS NULL OR fixed_amount > 0)');
        DB::statement('ALTER TABLE commission_rules ADD CONSTRAINT comm_rules_percent_bounds_check CHECK (percent_rate IS NULL OR (percent_rate > 0 AND percent_rate <= 100))');

        // 7. Accrued commissions
        Schema::create('commissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('commission_code', 40);
            $table->uuid('sub_agent_id');
            $table->uuid('candidate_id');
            $table->uuid('application_id')->nullable();
            $table->uuid('commission_rule_id')->nullable();
            $table->string('stage_code', 64)->nullable();
            $table->decimal('amount', 18, 4);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->char('currency', 3);
            $table->string('status', 20)->default('accrued');
            $table->uuid('accrual_journal_entry_id');
            $table->uuid('reversal_journal_entry_id')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('commissions');

        Schema::table('commissions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'commission_code'], 'commissions_tenant_code_unique');
            $table->index(['tenant_id', 'sub_agent_id', 'status'], 'commissions_tenant_agent_status_idx');

            $table->foreign(['tenant_id', 'sub_agent_id'], 'commissions_tenant_agent_fk')
                ->references(['tenant_id', 'id'])
                ->on('sub_agents')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'candidate_id'], 'commissions_tenant_candidate_fk')
                ->references(['tenant_id', 'id'])
                ->on('candidates')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'application_id'], 'commissions_tenant_app_fk')
                ->references(['tenant_id', 'id'])
                ->on('applications')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'commission_rule_id'], 'commissions_tenant_rule_fk')
                ->references(['tenant_id', 'id'])
                ->on('commission_rules')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'accrual_journal_entry_id'], 'commissions_tenant_acc_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'reversal_journal_entry_id'], 'commissions_tenant_rev_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by'], 'commissions_tenant_created_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX commissions_tenant_app_rule_stage_unique ON commissions (tenant_id, application_id, commission_rule_id, stage_code) WHERE application_id IS NOT NULL AND commission_rule_id IS NOT NULL AND stage_code IS NOT NULL AND status <> 'reversed'");
        DB::statement('ALTER TABLE commissions ADD CONSTRAINT commissions_amount_pos_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE commissions ADD CONSTRAINT commissions_paid_bounds_check CHECK (paid_amount >= 0 AND paid_amount <= amount)');
        DB::statement("ALTER TABLE commissions ADD CONSTRAINT commissions_ccy_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE commissions ADD CONSTRAINT commissions_status_check CHECK (status IN ('accrued', 'partial', 'paid', 'reversed'))");

        // 8. Commission payouts
        Schema::create('commission_payouts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('payout_no', 40);
            $table->uuid('sub_agent_id');
            $table->date('payout_date');
            $table->decimal('total_amount', 18, 4);
            $table->char('currency', 3);
            $table->decimal('paid_amount', 18, 4);
            $table->char('paid_currency', 3);
            $table->uuid('exchange_rate_id')->nullable();
            $table->decimal('applied_rate', 18, 8)->nullable();
            $table->string('payment_method', 24);
            $table->uuid('payout_account_id');
            $table->string('reference_no', 120)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('journal_entry_id');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        $this->enableTenantRls('commission_payouts');

        Schema::table('commission_payouts', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'payout_no'], 'comm_payouts_tenant_no_unique');
            $table->index(['tenant_id', 'sub_agent_id'], 'comm_payouts_tenant_agent_idx');

            $table->foreign(['tenant_id', 'sub_agent_id'], 'comm_payouts_tenant_agent_fk')
                ->references(['tenant_id', 'id'])
                ->on('sub_agents')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'exchange_rate_id'], 'comm_payouts_tenant_fx_fk')
                ->references(['tenant_id', 'id'])
                ->on('exchange_rates')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'payout_account_id'], 'comm_payouts_tenant_acc_fk')
                ->references(['tenant_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'journal_entry_id'], 'comm_payouts_tenant_je_fk')
                ->references(['tenant_id', 'id'])
                ->on('journal_entries')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by'], 'comm_payouts_tenant_created_fk')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE commission_payouts ADD CONSTRAINT comm_payouts_amount_pos_check CHECK (total_amount > 0 AND paid_amount > 0)');
        DB::statement("ALTER TABLE commission_payouts ADD CONSTRAINT comm_payouts_ccy_check CHECK (currency ~ '^[A-Z]{3}$' AND paid_currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE commission_payouts ADD CONSTRAINT comm_payouts_method_check CHECK (payment_method IN ('cash', 'bank', 'mobile_banking', 'cheque'))");

        // 9. Commission payout items pivot
        Schema::create('commission_payout_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('commission_payout_id');
            $table->uuid('commission_id');
            $table->decimal('amount', 18, 4);
            $table->timestamps();
        });

        $this->enableTenantRls('commission_payout_items');

        Schema::table('commission_payout_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'commission_payout_id', 'commission_id'],
                'comm_payout_items_tenant_pair_unique'
            );
            $table->foreign(['tenant_id', 'commission_payout_id'], 'comm_payout_items_tenant_payout_fk')
                ->references(['tenant_id', 'id'])
                ->on('commission_payouts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'commission_id'], 'comm_payout_items_tenant_comm_fk')
                ->references(['tenant_id', 'id'])
                ->on('commissions')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE commission_payout_items ADD CONSTRAINT comm_payout_items_amount_pos_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_payout_items');
        Schema::dropIfExists('commission_payouts');
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('candidate_refunds');
        Schema::dropIfExists('candidate_receipts');
        Schema::dropIfExists('payment_schedule_items');
        Schema::dropIfExists('candidate_receivables');
        Schema::dropIfExists('exchange_rates');
    }
};
