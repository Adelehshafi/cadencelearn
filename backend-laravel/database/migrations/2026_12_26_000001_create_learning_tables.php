<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->unsignedBigInteger('session_price');
            $table->timestamps();
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['course_id', 'student_id']);
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            // [{"at": seconds, "term": "...", "text": "..."}], the source of every assistant citation.
            $table->json('segments');
            $table->timestamps();
        });

        Schema::create('instructor_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
            $table->unique(['instructor_id', 'starts_at']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            // The slot a live booking occupies. Cancelling sets it to NULL, and because NULLs do
            // not collide, this one unique rule allows many old bookings but only one live one.
            $table->foreignId('active_slot_id')->nullable()->unique()->constrained('instructor_availabilities')->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('refunded')->default(0);
            $table->string('status', 16);
            $table->string('idempotency_key', 64);
            $table->char('request_hash', 64);
            $table->timestamps();
            $table->unique(['student_id', 'idempotency_key']);
            $table->index(['student_id', 'status', 'starts_at']);
            $table->index(['instructor_id', 'status', 'starts_at']);
        });

        Schema::create('classroom_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('meeting_id', 64)->unique();
            $table->string('record_id', 128)->nullable();
            $table->dateTime('recorded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('course_files', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploader_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('extension', 8);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('chunk_count');
            $table->string('path')->nullable();
            $table->string('mime', 128)->nullable();
            $table->char('sha256', 64)->nullable();
            $table->dateTime('ready_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('template', 48);
            $table->json('tokens');
            $table->dateTime('send_at');
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('provider_message_id', 64)->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->index(['status', 'send_at']);
        });
    }

    public function down(): void
    {
        foreach (['notification_jobs', 'course_files', 'classroom_sessions', 'bookings', 'instructor_availabilities', 'lessons', 'enrollments', 'courses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
