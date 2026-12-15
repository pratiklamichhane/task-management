<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Issue;
use App\Services\Markdown;
use App\Services\WorkspaceSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesTracker;
use Tests\TestCase;

class DescriptionImageTest extends TestCase
{
    use CreatesTracker, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_member_uploads_an_image_and_the_new_issue_claims_it(): void
    {
        ['member' => $member, 'project' => $project, 'status' => $status] = $this->tracker();

        $response = $this->actingAs($member)
            ->postJson('/images', ['image' => UploadedFile::fake()->image('shot.png')])
            ->assertCreated()
            ->assertJsonStructure(['id', 'url']);

        $id = $response->json('id');
        $this->assertSame('/attachments/'.$id, $response->json('url'));
        $this->assertNull(Attachment::findOrFail($id)->issue_id);
        $this->actingAs($member)->get('/attachments/'.$id)->assertOk();

        $this->actingAs($member)->post('/issues', [
            'project_id' => $project->id,
            'title' => 'With screenshot',
            'status_id' => $status->id,
            'description' => '<p>See</p><img src="/attachments/'.$id.'">',
        ])->assertRedirect('/issues/BT-1');

        $this->assertSame(Issue::query()->where('identifier', 'BT-1')->value('id'), Attachment::findOrFail($id)->issue_id);
    }

    public function test_non_images_are_rejected(): void
    {
        ['member' => $member] = $this->tracker();

        $this->actingAs($member)
            ->postJson('/images', ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertUnprocessable();
    }

    public function test_claimed_images_follow_project_access_and_others_images_are_not_claimed(): void
    {
        ['admin' => $admin, 'member' => $member, 'project' => $project, 'status' => $status, 'workspace' => $workspace] = $this->tracker();
        $private = app(WorkspaceSetup::class)->createProject($workspace, ['name' => 'Private', 'prefix' => 'PR'], $admin);

        $adminImage = $this->actingAs($admin)->postJson('/images', ['image' => UploadedFile::fake()->image('a.png')])->json('id');
        $memberImage = $this->actingAs($member)->postJson('/images', ['image' => UploadedFile::fake()->image('m.png')])->json('id');

        $this->actingAs($admin)->post('/issues', [
            'project_id' => $private->id,
            'title' => 'Secret',
            'status_id' => $status->id,
            'description' => '<img src="/attachments/'.$adminImage.'"><img src="/attachments/'.$memberImage.'">',
        ])->assertRedirect();

        $this->assertNotNull(Attachment::findOrFail($adminImage)->issue_id);
        $this->assertNull(Attachment::findOrFail($memberImage)->issue_id);
        $this->actingAs($member)->get('/attachments/'.$adminImage)->assertForbidden();
    }

    public function test_comments_claim_images(): void
    {
        ['member' => $member, 'project' => $project, 'status' => $status] = $this->tracker();
        $this->actingAs($member)->post('/issues', ['project_id' => $project->id, 'title' => 'x', 'status_id' => $status->id]);
        $id = $this->actingAs($member)->postJson('/images', ['image' => UploadedFile::fake()->image('c.png')])->json('id');

        $this->actingAs($member)->post('/issues/BT-1/comments', ['body' => '<p>here</p><img src="/attachments/'.$id.'">'])->assertRedirect();

        $attachment = Attachment::findOrFail($id);
        $this->assertNotNull($attachment->issue_id);
        $this->assertNotNull($attachment->comment_id);
    }

    public function test_sanitizer_keeps_only_local_attachment_images(): void
    {
        $markdown = app(Markdown::class);

        $html = $markdown->toHtml('<p>a</p><img src="https://evil.test/x.png" onerror="alert(1)"><img src="/attachments/7" onerror="alert(1)" width="9">');
        $this->assertStringNotContainsString('evil.test', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringContainsString('<img src="/attachments/7" alt="">', $html);

        $this->assertStringContainsString('<img src="/attachments/7" alt="">', $markdown->toHtml('<img src="/attachments/7">'));
    }
}
