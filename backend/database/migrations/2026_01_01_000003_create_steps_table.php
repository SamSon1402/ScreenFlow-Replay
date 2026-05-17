<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('steps', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ordinal');                    // 1-based position
            $table->string('action', 16);                               // StepAction enum
            $table->string('label');                                    // human label
            $table->string('selector')->nullable();                     // CSS / xpath / accessibility
            $table->json('target_box')->nullable();                     // {x, y, w, h} on the frame
            $table->json('value')->nullable();                          // typed text, selected option, etc
            $table->unsignedInteger('frame_ms')->nullable();            // ms into the recording

            // Confidence breakdown — kept as columns (not JSON) so we can query/index on each axis.
            $table->unsignedTinyInteger('conf_element')->default(0);    // can we find this element again?
            $table->unsignedTinyInteger('conf_action')->default(0);     // is this really a click vs hover?
            $table->unsignedTinyInteger('conf_value')->default(0);      // did we extract the typed text right?
            $table->unsignedTinyInteger('conf_safety')->default(0);     // is this safe to replay headlessly?
            $table->unsignedTinyInteger('conf_overall')->default(0);

            $table->boolean('needs_review')->default(false);
            $table->text('ambiguity_reason')->nullable();
            $table->json('reasoning')->nullable();                      // model's chain-of-thought for the step
            $table->string('resolved_by_tier', 16)->nullable();         // which ModelTier handled this step

            $table->timestamps();

            $table->index(['workflow_id', 'ordinal']);
            $table->index(['workflow_id', 'needs_review']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('steps');
    }
};
