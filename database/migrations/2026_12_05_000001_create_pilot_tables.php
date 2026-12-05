<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code')->unique(); $t->timestamps(); });
        Schema::table('users', function (Blueprint $t) { $t->string('role')->default('customer'); $t->foreignId('customer_id')->nullable()->constrained('customers'); });
        Schema::create('sites', function (Blueprint $t) { $t->id(); $t->foreignId('customer_id')->constrained(); $t->string('name'); $t->string('location')->nullable(); $t->timestamps(); });
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->foreignId('customer_id')->constrained(); $t->foreignId('site_id')->constrained(); $t->string('name'); $t->string('reference')->unique(); $t->string('status')->default('active'); $t->timestamps(); });
        Schema::create('machines', function (Blueprint $t) { $t->id(); $t->foreignId('customer_id')->constrained(); $t->foreignId('site_id')->constrained(); $t->string('asset_tag'); $t->string('make_model')->nullable(); $t->string('serial_number')->nullable(); $t->timestamps(); });
        Schema::create('machine_project', function (Blueprint $t) { $t->foreignId('machine_id')->constrained(); $t->foreignId('project_id')->constrained(); $t->primary(['machine_id','project_id']); });
        Schema::create('hoses', function (Blueprint $t) { $t->id(); $t->foreignId('machine_id')->constrained(); $t->string('assembly_tag'); $t->string('specification'); $t->date('installed_on'); $t->string('status')->default('in_service'); $t->timestamps(); });
        Schema::create('repair_jobs', function (Blueprint $t) { $t->id(); $t->foreignId('project_id')->constrained(); $t->foreignId('machine_id')->constrained(); $t->foreignId('hose_id')->nullable()->constrained(); $t->string('reference')->unique(); $t->text('description'); $t->string('status')->default('requested'); $t->timestamp('completed_at')->nullable(); $t->timestamp('signed_off_at')->nullable(); $t->timestamps(); });
        Schema::create('service_events', function (Blueprint $t) { $t->id(); $t->foreignId('machine_id')->constrained(); $t->foreignId('hose_id')->nullable()->constrained(); $t->foreignId('repair_job_id')->nullable()->constrained(); $t->string('event_type'); $t->text('notes'); $t->date('occurred_on'); $t->timestamps(); });
        Schema::create('quotations', function (Blueprint $t) { $t->id(); $t->foreignId('repair_job_id')->constrained(); $t->string('reference')->unique(); $t->decimal('amount_omr', 12, 3); $t->decimal('vat_omr', 12, 3)->default(0); $t->string('status')->default('pending'); $t->timestamp('approved_at')->nullable(); $t->timestamps(); });
        Schema::create('inventory_items', function (Blueprint $t) { $t->id(); $t->string('sku')->unique(); $t->string('name'); $t->string('unit'); $t->decimal('quantity', 12, 3)->default(0); $t->decimal('unit_cost_omr', 12, 3)->default(0); $t->timestamps(); });
        Schema::create('journal_entries', function (Blueprint $t) { $t->id(); $t->date('entry_date'); $t->string('reference')->unique(); $t->string('memo'); $t->timestamps(); });
        Schema::create('journal_lines', function (Blueprint $t) { $t->id(); $t->foreignId('journal_entry_id')->constrained(); $t->string('account_code'); $t->string('account_name'); $t->decimal('debit_omr', 12, 3)->default(0); $t->decimal('credit_omr', 12, 3)->default(0); });
    }

    public function down(): void
    {
        foreach (['journal_lines','journal_entries','inventory_items','quotations','service_events','repair_jobs','hoses','machine_project','machines','projects','sites'] as $table) Schema::dropIfExists($table);
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
        Schema::dropIfExists('customers');
    }
};
