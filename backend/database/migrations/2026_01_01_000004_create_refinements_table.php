<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refinements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->text('instruction');                            // user's plain-language ask
            $table->string('interpreted_action', 32)->nullable();   // 'skip_step' | 'add_conditional' | 'replace_value' | ...
            $table->json('patch')->nullable();                      // structured diff applied to the workflow
            $table->json('affected_step_ids')->nullable();
            $table->text('llm_response')->nullable();               // what the LLM said back to the user

            $table->string('status', 16)->default('pending');       // pending | applied | rejected
            $table->text('rejection_reason')->nullable();

            $table->timestamps();

            $table->index(['workflow_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refinements');
    }
};
