<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_ai_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_report_id')->constrained()->cascadeOnDelete();
            $table->text('summary')->nullable();
            $table->json('issues')->nullable();
            $table->json('improvement_suggestions')->nullable();
            $table->timestamps();

            $table->index(['work_report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_ai_results');
    }
};
