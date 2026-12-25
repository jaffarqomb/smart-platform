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
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            // Restricted: a client or Account Manager with projects cannot be deleted (section 3).
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('account_manager_user_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('budget_model', 20);
            $table->date('deadline');
            $table->string('status', 20)->default('active');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
