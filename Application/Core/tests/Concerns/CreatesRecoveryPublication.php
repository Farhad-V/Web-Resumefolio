<?php

namespace Tests\Concerns;

use App\Models\Resume;
use App\Models\User;
use App\Services\StorageCapacity;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

trait CreatesRecoveryPublication
{
    private function recoveryPublication(bool $fake = true): array
    {
        if ($fake) {
            Storage::fake('local');
        }
        app()->instance(StorageCapacity::class, new class extends StorageCapacity
        {
            public function snapshot(): array
            {
                return ['free' => 80 * 1024 ** 3, 'total' => 100 * 1024 ** 3];
            }
        });
        $owner = User::factory()->create();
        $this->signedIn($owner);
        $this->post('/resumes', ['title' => 'Synthetic recovery acceptance', 'locale' => 'en', 'expectedSourceVersion' => 1, 'selectedEntryIds' => []])->assertRedirect();
        $resume = (string) Uuid::fromBytes(Resume::query()->where('owner_id', $owner->id)->sole()->id);
        $draft = '/resumes/'.$resume.'/drafts/en';
        $this->patch($draft, ['expectedVersion' => 1, 'entries' => [['id' => (string) Uuid::uuid7(), 'text' => 'Retain exact synthetic publication content.']]])->assertRedirect();
        $this->putJson($draft.'/pdf-downloads', ['expectedVersion' => 1, 'expectedDraftVersion' => 2, 'mode' => 'generated'])->assertOk();
        $review = $this->getJson($draft.'/publication')->assertOk()->json('candidate');
        $publication = $this->postJson($draft.'/publications', ['operationId' => (string) Uuid::uuid7(), 'reviewToken' => $review['reviewToken'],
            'confirmed' => true, 'displayName' => 'Synthetic Recovery Person', 'contactMethod' => 'recovery@fixture.invalid'])->assertCreated()->json('publication.id');

        return ['owner' => $owner, 'resume' => $resume, 'publication' => $publication, 'path' => '/resumes/'.$resume.'/publications/'.$publication];
    }
}
