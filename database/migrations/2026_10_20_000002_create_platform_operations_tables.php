<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('backup_records', function (Blueprint $table) {
            $table->id();
            $table->timestamp('taken_at');
            $table->string('kind', 20)->default('database'); // database|files|full
            $table->string('status', 12)->default('success'); // success|failed
            $table->string('location')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('taken_at');
        });

        Schema::create('platform_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body');
            $table->string('severity', 10)->default('info'); // info|warning|critical
            $table->string('audience', 10)->default('all'); // all|selected
            $table->string('status', 12)->default('draft'); // draft|published|archived
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('platform_announcement_schools', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained('platform_announcements')->cascadeOnDelete();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->primary(['announcement_id', 'school_id']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->string('subject', 150);
            $table->text('description');
            $table->string('category', 20)->default('question'); // question|problem|access|data|other
            $table->string('priority', 10)->default('normal'); // low|normal|high|urgent
            $table->string('status', 15)->default('open'); // open|in_progress|resolved|closed
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->foreign('school_id')->references('id')->on('schools');
            $table->index(['status', 'priority']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('support_ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_side', 10); // school|platform
            $table->string('type', 15); // message|internal_note|status|assignment|created
            $table->boolean('visible_to_school')->default(true);
            $table->text('body')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('support_access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('purpose', 250);
            $table->foreignId('support_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'school_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        foreach (['support_access_grants', 'support_ticket_events', 'support_tickets', 'platform_announcement_schools', 'platform_announcements', 'backup_records', 'platform_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
