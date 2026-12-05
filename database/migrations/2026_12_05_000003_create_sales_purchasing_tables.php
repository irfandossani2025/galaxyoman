<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('customer_id')->constrained();
            $table->date('invoice_date');
            $table->date('due_date');
            $table->decimal('total_omr', 12, 3);
            $table->decimal('paid_omr', 12, 3)->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('sales_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained();
            $table->foreignId('inventory_item_id')->nullable()->constrained();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price_omr', 12, 3);
            $table->decimal('amount_omr', 12, 3);
        });
        Schema::create('suppliers_bills', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->date('bill_date');
            $table->date('due_date');
            $table->decimal('total_omr', 12, 3);
            $table->decimal('paid_omr', 12, 3)->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('supplier_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('suppliers_bill_id')->constrained('suppliers_bills');
            $table->foreignId('inventory_item_id')->nullable()->constrained();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost_omr', 12, 3);
            $table->decimal('amount_omr', 12, 3);
        });
        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained();
            $table->date('paid_on');
            $table->decimal('amount_omr', 12, 3);
            $table->string('reference')->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('suppliers_bill_id')->constrained('suppliers_bills');
            $table->date('paid_on');
            $table->decimal('amount_omr', 12, 3);
            $table->string('reference')->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['supplier_payments', 'invoice_payments', 'supplier_bill_lines', 'suppliers_bills', 'sales_invoice_lines', 'sales_invoices', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
