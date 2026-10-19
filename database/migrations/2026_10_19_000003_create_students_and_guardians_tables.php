<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('admission_number', 50);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->date('admitted_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('state_of_origin', 100)->nullable();
            $table->string('religion', 50)->nullable();
            $table->text('medical_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'admission_number']);
            $table->unique(['school_id', 'id']);
            $table->index(['school_id', 'last_name', 'first_name']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('student_enrolments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('class_arm_id')->nullable();
            $table->string('change_type', 20)->default('admission'); // admission|promotion|transfer|repeat|correction
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            // Equals student_id while this is the student's current placement, otherwise NULL.
            $table->unsignedBigInteger('current_marker')->nullable()->unique();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'academic_session_id', 'class_id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->foreign(['school_id', 'academic_session_id'])->references(['school_id', 'id'])->on('academic_sessions');
            $table->foreign(['school_id', 'class_id'])->references(['school_id', 'id'])->on('classes');
            $table->foreign(['school_id', 'class_id', 'class_arm_id'])->references(['school_id', 'class_id', 'id'])->on('class_arms');
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('title', 20)->nullable();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('gender', 10)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('alt_phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('occupation', 100)->nullable();
            $table->string('address')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'id']);
            $table->index(['school_id', 'last_name', 'first_name']);
            $table->index(['school_id', 'phone']);
            $table->index(['school_id', 'email']);
        });

        Schema::create('student_guardians', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('guardian_id');
            $table->string('relationship', 40);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('can_collect_student')->default(false);
            $table->string('status', 20)->default('active'); // active|inactive
            $table->boolean('limit_exception')->default(false);
            $table->string('exception_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('exception_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
            // One row per pair: re-linking reactivates instead of duplicating.
            $table->unique(['student_id', 'guardian_id']);
            $table->index(['school_id', 'guardian_id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->foreign(['school_id', 'guardian_id'])->references(['school_id', 'id'])->on('guardians');
        });
    }

    public function down(): void
    {
        foreach (['student_guardians', 'guardians', 'student_enrolments', 'students'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
