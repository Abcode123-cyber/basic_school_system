<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('active');
            // Equals school_id while this is the current session, otherwise NULL.
            // The unique index guarantees at most one current session per school.
            $table->unsignedBigInteger('current_marker')->nullable()->unique();
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'id']);
        });

        Schema::create('academic_terms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('current_marker')->nullable()->unique();
            $table->timestamps();
            $table->unique(['academic_session_id', 'name']);
            $table->unique(['school_id', 'id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'academic_session_id'])->references(['school_id', 'id'])->on('academic_sessions');
        });

        Schema::create('school_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'id']);
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('school_level_id')->nullable();
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'school_level_id'])->references(['school_id', 'id'])->on('school_levels');
        });

        Schema::create('class_arms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('class_id');
            $table->string('name', 40);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['class_id', 'name']);
            $table->unique(['school_id', 'id']);
            $table->unique(['school_id', 'class_id', 'id']);
            $table->foreign('school_id')->references('id')->on('schools');
            $table->foreign(['school_id', 'class_id'])->references(['school_id', 'id'])->on('classes');
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('name', 100);
            $table->string('code', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'id']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('name', 100);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'id']);
        });

        Schema::create('staff_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->string('name', 100);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->unique(['school_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['staff_categories', 'departments', 'subjects', 'class_arms', 'classes', 'school_levels', 'academic_terms', 'academic_sessions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
