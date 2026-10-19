<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('profile_type', 20); // student|staff
            $table->string('title', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'profile_type', 'title']);
            $table->unique(['school_id', 'id']);
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('custom_section_id');
            $table->string('profile_type', 20);
            $table->string('key', 60);
            $table->string('label', 120);
            $table->string('type', 20); // text|textarea|number|date|select|multiselect|checkbox|file
            $table->boolean('is_required')->default(false);
            $table->string('help_text')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'profile_type', 'key']);
            $table->unique(['school_id', 'id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'custom_section_id'])->references(['school_id', 'id'])->on('custom_sections');
        });

        Schema::create('custom_field_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('custom_field_id');
            $table->string('value', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['custom_field_id', 'value']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'custom_field_id'])->references(['school_id', 'id'])->on('custom_fields');
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('custom_field_id');
            $table->unsignedBigInteger('student_id')->nullable();
            $table->unsignedBigInteger('staff_profile_id')->nullable();
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 18, 4)->nullable();
            $table->date('value_date')->nullable();
            $table->json('value_json')->nullable();
            $table->string('file_name')->nullable();
            $table->timestamps();
            $table->unique(['custom_field_id', 'student_id']);
            $table->unique(['custom_field_id', 'staff_profile_id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'custom_field_id'])->references(['school_id', 'id'])->on('custom_fields');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('staff_profiles');
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // students|staff
            $table->string('original_name');
            $table->string('stored_path');
            $table->string('status', 20)->default('previewed'); // previewed|completed|cancelled
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'id']);
        });

        Schema::create('import_errors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('import_batch_id');
            $table->unsignedInteger('row_number');
            $table->json('errors');
            $table->json('raw');
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'import_batch_id'])->references(['school_id', 'id'])->on('import_batches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['import_errors', 'import_batches', 'custom_field_values', 'custom_field_options', 'custom_fields', 'custom_sections'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
