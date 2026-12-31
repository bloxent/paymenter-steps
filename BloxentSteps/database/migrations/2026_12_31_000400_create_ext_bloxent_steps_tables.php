<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bloxent_steps_tracks', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->json('products')->nullable();
            $table->json('steps');
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('shows_time')->default(true);
            $table->boolean('counts_later')->default(true);
            $table->boolean('is_on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_steps_works', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('track_id')->nullable()->constrained('ext_bloxent_steps_tracks')->nullOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 10)->default('ours')->index();
            $table->string('language', 12)->nullable();
            $table->dateTime('due_at')->nullable()->index();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->unsignedSmallInteger('days_given')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bloxent_steps_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_id')->constrained('ext_bloxent_steps_works')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort');
            $table->string('step', 26)->nullable()->index();
            $table->string('kind', 10);
            $table->json('is');
            $table->longText('answers')->nullable();
            $table->unsignedSmallInteger('rounds')->default(0);
            $table->dateTime('began_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('minutes')->default(0);
            $table->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('ext_bloxent_steps_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_id')->constrained('ext_bloxent_steps_works')->cascadeOnDelete();
            $table->foreignId('mark_id')->nullable()->constrained('ext_bloxent_steps_marks')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('who', 10);
            $table->text('text')->nullable();
            $table->json('files')->nullable();
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['lines', 'marks', 'works', 'tracks'] as $one) {
            Schema::dropIfExists("ext_bloxent_steps_$one");
        }
    }
};
