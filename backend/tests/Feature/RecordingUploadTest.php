<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RecordingStatus;
use App\Jobs\ParseRecordingJob;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RecordingUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_upload_a_recording_and_it_queues_the_parse(): void
    {
        Bus::fake();
        Storage::fake('s3');

        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/recordings', [
            'recording' => UploadedFile::fake()->create('clip.mp4', 1024, 'video/mp4'),
            'name'      => 'Acme PO walkthrough',
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure(['id', 'status']);

        $recording = Recording::query()->latest()->first();
        $this->assertSame(RecordingStatus::Queued, $recording->status);
        $this->assertSame($user->id, $recording->user_id);

        Storage::disk('s3')->assertExists($recording->storage_path);
        Bus::assertDispatched(ParseRecordingJob::class, fn ($job) => $job->recording->id === $recording->id);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/recordings', [
            'recording' => UploadedFile::fake()->create('clip.mp4', 1024, 'video/mp4'),
        ]);

        $response->assertStatus(401);
    }

    public function test_unsupported_mime_type_is_rejected_with_a_helpful_message(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/v1/recordings', [
            'recording' => UploadedFile::fake()->create('not-a-video.txt', 10, 'text/plain'),
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['recording']);
    }
}
