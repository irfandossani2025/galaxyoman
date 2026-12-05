<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('chart_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('type');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained();
            $table->string('kind');
            $table->decimal('quantity', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->decimal('unit_cost_omr', 12, 3);
            $table->string('reference');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['inventory_item_id', 'created_at']);
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number')->unique();
            $table->string('name');
            $table->string('department')->nullable();
            $table->string('job_title')->nullable();
            $table->date('hire_date');
            $table->string('status')->default('active');
            $table->decimal('basic_salary_omr', 12, 3);
            $table->decimal('allowances_omr', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->date('work_date');
            $table->string('status');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->string('type');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique();
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained();
            $table->foreignId('employee_id')->constrained();
            $table->decimal('basic_omr', 12, 3);
            $table->decimal('allowances_omr', 12, 3);
            $table->decimal('deductions_omr', 12, 3)->default(0);
            $table->decimal('net_omr', 12, 3);
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        // Existing sample stock becomes an opening ledger movement on upgrade.
        foreach (DB::table('inventory_items')->where('quantity', '>', 0)->get() as $item) {
            DB::table('inventory_movements')->insert([
                'inventory_item_id' => $item->id, 'kind' => 'opening',
                'quantity' => $item->quantity, 'balance_after' => $item->quantity,
                'unit_cost_omr' => $item->unit_cost_omr,
                'reference' => 'OPEN-'.$item->sku, 'notes' => 'Opening balance from pilot inventory',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['payroll_lines', 'payroll_runs', 'leave_requests', 'attendance_records', 'employees', 'inventory_movements'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('posted_at');
        });
        Schema::dropIfExists('chart_accounts');
    }
};
