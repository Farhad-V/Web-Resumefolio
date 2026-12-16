<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Resume;
use App\Models\ResumeDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Ramsey\Uuid\Uuid;
use Tests\Concerns\AuthenticatesAccounts;
use Tests\TestCase;

class ResumePresentationTest extends TestCase
{
    use AuthenticatesAccounts, DatabaseTransactions;

    public function test_template_and_sections_are_saved_without_changing_content_and_old_clients_preserve_them(): void
    {
        $user = User::factory()->create();
        $profile = Profile::query()->where('owner_id', $user->id)->sole();
        $entry = ['id' => (string) Uuid::uuid7(), 'text' => 'Independent experience'];
        $this->signedIn($user)->post('/resumes', ['title' => 'Designer', 'locale' => 'en', 'expectedSourceVersion' => (int) $profile->version, 'selectedEntryIds' => []])->assertRedirect();
        $resume = Resume::query()->where('owner_id', $user->id)->sole();
        $url = '/resumes/'.Uuid::fromBytes($resume->id).'/drafts/en';
        $presentation = ['template' => 'sidebar', 'sections' => [['entryId' => $entry['id'], 'heading' => 'Studio North', 'kind' => 'experience', 'artifactIds' => [], 'youtubeIds' => []]]];
        $this->patchJson($url, ['expectedVersion' => 1, 'entries' => [$entry], 'presentation' => $presentation])->assertRedirect();
        $draft = ResumeDraft::query()->where('resume_id', $resume->id)->sole();
        $this->assertEquals($presentation, $draft->content_json['presentation']);
        $this->assertSame([$entry], $draft->content_json['entries']);
        $this->patchJson($url, ['expectedVersion' => 2, 'entries' => [$entry]])->assertRedirect();
        $this->assertEquals($presentation, $draft->fresh()->content_json['presentation']);
        $this->patchJson($url, ['expectedVersion' => 2, 'entries' => [$entry], 'presentation' => ['template' => 'formal', 'sections' => []]])->assertConflict();
        $this->patchJson($url, ['expectedVersion' => 3, 'entries' => [$entry], 'presentation' => ['template' => 'remote-url', 'sections' => []]])->assertUnprocessable();
        $presentation['sections'][0]['artifactIds'] = [(string) Uuid::uuid7()];
        $this->patchJson($url, ['expectedVersion' => 3, 'entries' => [$entry], 'presentation' => $presentation])->assertUnprocessable();
        $presentation['sections'][0]['artifactIds'] = [];
        $presentation['sections'][0]['entryId'] = strtoupper($entry['id']);
        $this->patchJson($url, ['expectedVersion' => 3, 'entries' => [$entry], 'presentation' => $presentation])
            ->assertUnprocessable()->assertJsonValidationErrors('presentation.sections.0.entryId');
        $presentation['sections'][0]['entryId'] = $entry['id'];
        $presentation['sections'][0]['artifactIds'] = ['AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA'];
        $presentation['sections'][0]['youtubeIds'] = ['BBBBBBBB-BBBB-4BBB-8BBB-BBBBBBBBBBBB'];
        $this->patchJson($url, ['expectedVersion' => 3, 'entries' => [$entry], 'presentation' => $presentation])
            ->assertUnprocessable()->assertJsonValidationErrors(['presentation.sections.0.artifactIds.0', 'presentation.sections.0.youtubeIds.0']);
        $this->assertSame(3, (int) $draft->fresh()->version);
        $this->assertSame('sidebar', $draft->fresh()->content_json['presentation']['template']);
    }
}
