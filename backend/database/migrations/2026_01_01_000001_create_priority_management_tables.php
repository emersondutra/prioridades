<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('priority_statuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('slug', 80);
            $table->boolean('is_closed')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['team_id', 'slug']);
        });

        Schema::create('concessionaires', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('acronym', 30);
            $table->string('cnpj', 18);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['team_id', 'cnpj']);
            $table->index(['team_id', 'name']);
        });

        Schema::create('reporting_directorates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('acronym', 30);
            $table->string('name');
            $table->timestamps();
            $table->unique(['team_id', 'acronym']);
        });

        Schema::create('advisors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reporting_directorate_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['reporting_directorate_id', 'name']);
        });

        Schema::create('priority_processes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('process_number', 80);
            $table->string('subject');
            $table->text('description')->nullable();
            $table->string('responsible')->nullable();
            $table->string('responsible_management')->nullable();
            $table->string('responsible_collaborator')->nullable();
            $table->text('impediments')->nullable();
            $table->foreignId('status_id')->constrained('priority_statuses')->restrictOnDelete();
            $table->text('justification')->nullable();
            $table->date('due_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('reporting_directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'process_number']);
            $table->index(['team_id', 'due_date']);
            $table->index(['team_id', 'status_id']);
        });

        Schema::create('priority_process_concessionaire', function (Blueprint $table): void {
            $table->foreignId('priority_process_id')->constrained('priority_processes')->cascadeOnDelete();
            $table->foreignId('concessionaire_id')->constrained()->cascadeOnDelete();
            $table->primary(['priority_process_id', 'concessionaire_id']);
        });

        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->dateTimeTz('meeting_at');
            $table->string('title');
            $table->text('agenda')->nullable();
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['team_id', 'meeting_at']);
        });

        Schema::create('meeting_priority_process', function (Blueprint $table): void {
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('priority_process_id')->constrained('priority_processes')->cascadeOnDelete();
            $table->primary(['meeting_id', 'priority_process_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('auditable_type', 80);
            $table->unsignedBigInteger('auditable_id');
            $table->string('action', 30);
            $table->json('changes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['team_id', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('alert_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('lead_days')->default(1);
            $table->unsignedSmallInteger('frequency_hours')->default(24);
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
        });

        Schema::create('alert_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('priority_process_id')->constrained('priority_processes')->cascadeOnDelete();
            $table->string('alert_key', 160);
            $table->string('message');
            $table->date('due_date');
            $table->timestampTz('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'alert_key']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_notifications');
        Schema::dropIfExists('alert_preferences');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('meeting_priority_process');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('priority_process_concessionaire');
        Schema::dropIfExists('priority_processes');
        Schema::dropIfExists('advisors');
        Schema::dropIfExists('reporting_directorates');
        Schema::dropIfExists('concessionaires');
        Schema::dropIfExists('priority_statuses');
    }
};

