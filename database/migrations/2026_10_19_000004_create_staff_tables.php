<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            // Optional login: a staff record does not require a user account.
            $table->unsignedBigInteger('membership_id')->nullable();
            $table->string('staff_number', 50);
            $table->string('title', 20)->nullable();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('state_of_origin', 100)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('next_of_kin_name')->nullable();
            $table->string('next_of_kin_phone', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'staff_number']);
            $table->unique(['school_id', 'id']);
            $table->index(['school_id', 'last_name', 'first_name']);
            $table->foreign(['school_id', 'membership_id'])->references(['school_id', 'id'])->on('school_memberships');
        });

        Schema::create('staff_employments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('staff_profile_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('staff_category_id')->nullable();
            $table->string('job_title', 120);
            $table->string('employment_type', 20)->default('full_time'); // full_time|part_time|contract|volunteer
            $table->string('status', 20)->default('active'); // active|suspended|resigned|terminated|retired
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('current_marker')->nullable()->unique();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('staff_profiles');
            $table->foreign(['school_id', 'department_id'])->references(['school_id', 'id'])->on('departments');
            $table->foreign(['school_id', 'staff_category_id'])->references(['school_id', 'id'])->on('staff_categories');
        });

        Schema::create('staff_qualifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('staff_profile_id');
            $table->string('title', 150);
            $table->string('institution', 150)->nullable();
            $table->unsignedSmallInteger('year_obtained')->nullable();
            $table->timestamps();
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('staff_profiles');
        });

        Schema::create('staff_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('staff_profile_id');
            $table->string('title', 150);
            $table->string('document_type', 40)->default('other');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('staff_profiles');
        });

        Schema::create('staff_class_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('staff_profile_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('class_id');
            $table->unsignedBigInteger('class_arm_id')->nullable();
            $table->string('role', 30)->default('class_teacher');
            $table->timestamps();
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('staff_profiles');
            $table->foreign(['school_id', 'academic_session_id'])->references(['school_id', 'id'])->on('academic_sessions');
            $table->foreign(['school_id', 'class_id'])->references(['school_id', 'id'])->on('classes');
            $table->foreign(['school_id', 'class_id', 'class_arm_id'])->references(['school_id', 'class_id', 'id'])->on('class_arms');
        });

        Schema::create('staff_subject_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('staff_profile_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('class_id');
            $table->timestamps();
            $table->unique(['staff_profile_id', 'academic_session_id', 'subject_id', 'class_id'], 'staff_subject_unique');
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('staff_profiles');
            $table->foreign(['school_id', 'academic_session_id'])->references(['school_id', 'id'])->on('academic_sessions');
            $table->foreign(['school_id', 'subject_id'])->references(['school_id', 'id'])->on('subjects');
            $table->foreign(['school_id', 'class_id'])->references(['school_id', 'id'])->on('classes');
        });
    }

    public function down(): void
    {
        foreach (['staff_subject_assignments', 'staff_class_assignments', 'staff_documents', 'staff_qualifications', 'staff_employments', 'staff_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
