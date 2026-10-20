<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additive and data-safe: existing platform admins become owners; existing schools get codes and keep their status. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('platform_role', 30)->nullable()->after('is_platform_admin');
        });
        DB::table('users')->where('is_platform_admin', true)->update(['platform_role' => 'owner']);

        Schema::table('schools', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->unique()->after('slug');
            $table->string('school_type', 30)->nullable()->after('status');
            $table->json('education_levels')->nullable()->after('school_type');
            $table->unsignedBigInteger('primary_membership_id')->nullable()->after('timezone');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->index('status');
        });
        foreach (DB::table('schools')->select('id', 'status')->get() as $s) {
            DB::table('schools')->where('id', $s->id)->update(['code' => 'SCH-'.str_pad((string) $s->id, 4, '0', STR_PAD_LEFT), 'activated_at' => $s->status === 'active' ? now() : null]);
        }
        // Same-school guarantee for the primary administrator where the engine supports adding FKs after the fact.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('schools', function (Blueprint $table) {
                $table->foreign(['id', 'primary_membership_id'], 'schools_primary_membership_fk')->references(['school_id', 'id'])->on('school_memberships');
            });
        }

        Schema::create('school_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['school_id', 'created_at']);
        });

        Schema::create('school_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('old_slug', 80)->unique();
            $table->foreignId('school_id')->constrained();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('school_onboarding_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('step', 40);
            $table->string('status', 20)->default('pending'); // pending|done|failed
            $table->string('message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'step']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('scope', 10)->default('school')->after('id'); // school|platform
            $table->string('outcome', 12)->default('success')->after('action'); // success|failed|denied
            $table->string('actor_role', 40)->nullable()->after('actor_id');
            $table->string('reason')->nullable()->after('summary');
            $table->string('request_id', 40)->nullable();
            $table->index(['scope', 'created_at']);
            $table->index('actor_id');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['scope', 'created_at']);
            $table->dropIndex(['actor_id']);
            $table->dropColumn(['scope', 'outcome', 'actor_role', 'reason', 'request_id']);
        });
        Schema::dropIfExists('school_onboarding_steps');
        Schema::dropIfExists('school_slug_redirects');
        Schema::dropIfExists('school_status_histories');
    }
};
