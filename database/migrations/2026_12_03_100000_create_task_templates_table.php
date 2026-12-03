<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Szablony zadań (WF-10) — np. „Wynieść śmieci co tydzień, rotacyjnie”.
     */
    public function up(): void
    {
        Schema::create('task_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flat_id')->constrained('flats')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            // 'none' = jednorazowe, 'daily' = codziennie, 'weekly' = co tydzień, 'monthly' = co miesiąc
            $table->string('recurrence')->default('weekly');
            // true = osoba odpowiedzialna zmienia się kolejno między mieszkańcami
            $table->boolean('rotate_assignees')->default(true);
            $table->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_templates');
    }
};
