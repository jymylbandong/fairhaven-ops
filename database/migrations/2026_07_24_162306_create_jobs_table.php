<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->unique();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            // Lead technician: not derivable from timesheets (a scheduled job can have
            // an assignee with zero hours logged yet) — see docs/findings.md #1.
            $table->foreignId('lead_technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->string('job_type');
            $table->text('description')->nullable();
            $table->string('status');
            $table->date('date_booked');
            $table->date('date_completed')->nullable();
            $table->decimal('amount_ex_gst', 10, 2)->nullable();
            // Provenance notes from import-time data-cleaning decisions (e.g. an address
            // correction) — see docs/findings.md #4.
            $table->text('import_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};
