<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('budget_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            // Hours and BHD are entered separately and never derived from each other (R4.4).
            $table->decimal('base_hours', 5, 2);
            $table->decimal('value_bhd', 12, 3)->nullable();
            // Null for fixed-fee periods, which never roll hours over (R5.5).
            $table->string('unused_hours_policy', 20)->nullable();
            $table->decimal('rollover_cap_hours', 5, 2)->nullable();
            $table->date('rollover_expires_on')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'period_start']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budget_periods');
    }
};
