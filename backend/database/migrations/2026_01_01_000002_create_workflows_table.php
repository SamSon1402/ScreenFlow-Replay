<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('recording_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('target_url')->nullable();                   // detected from first navigate
            $table->unsignedTinyInteger('overall_confidence')->default(0); // 0-100
            $table->unsignedTinyInteger('ambiguous_count')->default(0);
            $table->unsignedSmallInteger('step_count')->default(0);
            $table->decimal('parse_cost_usd', 8, 4)->default(0);
            $table->unsignedInteger('parse_duration_ms')->default(0);
            $table->json('model_usage')->nullable();                    // {tier => calls} for billing
            $table->boolean('replay_safe')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('recording_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflows');
    }
};
