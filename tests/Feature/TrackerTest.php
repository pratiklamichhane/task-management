<?php

namespace Tests\Feature;

use App\Enums\StatusCategory;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\IssueWriter;
use App\Services\Markdown;
use App\Services\WorkspaceSetup;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Broadcasting\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesTracker;
use Tests\TestCase;

class TrackerTest extends TestCase
{
    use CreatesTracker, RefreshDatabase;

    public function test_guests_are_sent_to_login_and_bad_passwords_are_rejected(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk();

        ['admin' => $admin] = $this->tracker();

        $this->post('/login', ['email' => $admin->email, 'password' => 'nope'])
            ->assertSessionHasErrors('email');

        $locked = User::factory()->create([
            'email' => 'locked@localhost',
            'password' => null,
        ]);
        $this->post('/login', ['email' => $locked->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/');
    }

    public function test_project_members_can_create_issues(): void
    {
        ['admin' => $admin, 'member' => $member, 'project' => $project, 'status' => $status, 'workspace' => $workspace] = $this->tracker();

        $this->actingAs($member)->post('/issues', [
            'project_id' => $project->id,
            'title' => 'From a member',
            'status_id' => $status->id,
        ])->assertRedirect('/issues/BT-1');

        $other = app(WorkspaceSetup::class)->createProject($workspace, ['name' => 'Private', 'prefix' => 'PR'], $admin);
        $this->actingAs($member)->post('/issues', [
            'project_id' => $other->id,
            'title' => 'Not my project',
            'status_id' => $status->id,
        ])->assertForbidden();
    }

    public function test_members_cannot_delete_issues_or_open_another_project(): void
    {
        ['admin' => $admin, 'member' => $member, 'project' => $project, 'status' => $status, 'workspace' => $workspace] = $this->tracker();
        $issue = app(IssueWriter::class)->create($admin, [
            'project_id' => $project->id,
            'title' => 'Visible',
            'status_id' => $status->id,
        ]);

        $other = app(WorkspaceSetup::class)->createProject($workspace, [
            'name' => 'Private',
            'prefix' => 'PR',
        ], $admin);
        $hidden = app(IssueWriter::class)->create($admin, [
            'project_id' => $other->id,
            'title' => 'Hidden',
            'status_id' => $status->id,
        ]);

        $this->actingAs($member)->delete('/issues/'.$issue->identifier)->assertForbidden();
        $this->actingAs($member)->get('/issues/'.$hidden->identifier)->assertForbidden();
        $this->actingAs($admin)->delete('/issues/'.$issue->identifier)->assertRedirect();
        $this->assertSoftDeleted($issue);
    }

    public function test_issue_crud_comments_filters_and_numbering(): void
    {
        ['admin' => $admin, 'member' => $member, 'project' => $project, 'status' => $status, 'workspace' => $workspace] = $this->tracker();
        $done = IssueStatus::query()->where('workspace_id', $workspace->id)->where('name', 'Done')->firstOrFail();

        $this->actingAs($admin)->post('/issues', [
            'project_id' => $project->id,
            'title' => 'First',
            'status_id' => $status->id,
            'assignee_id' => $member->id,
            'priority' => 'high',
        ])->assertRedirect('/issues/BT-1');

        $this->actingAs($admin)->patch('/issues/BT-1', [
            'status_id' => $done->id,
        ])->assertRedirect();

        $this->actingAs($member)->post('/issues/BT-1/comments', [
            'body' => 'Looks good @admin',
        ])->assertRedirect();

        $this->assertDatabaseHas('comments', ['body' => 'Looks good @admin']);
        $issue = Issue::query()->where('identifier', 'BT-1')->firstOrFail();
        $this->assertSame($done->id, $issue->status_id);
        $this->assertSame($member->id, $issue->assignee_id);

        $this->actingAs($admin)->post('/issues', [
            'project_id' => $project->id,
            'title' => 'Second',
            'status_id' => $status->id,
        ])->assertRedirect('/issues/BT-2');

        $this->actingAs($admin)->delete('/issues/BT-2')->assertRedirect();
        $this->actingAs($admin)->post('/issues', [
            'project_id' => $project->id,
            'title' => 'Third',
            'status_id' => $status->id,
        ])->assertRedirect('/issues/BT-3');
        $this->assertNotNull(Issue::withTrashed()->where('identifier', 'BT-2')->firstOrFail()->deleted_at);

        $this->actingAs($admin)->get('/issues?status='.$status->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Issues/Index')->where('issues.total', 1));

        $this->actingAs($admin)->post('/saved-views', [
            'name' => 'Open bugs',
            'layout' => 'list',
            'filters' => ['status' => $status->id, 'priority' => 'high'],
        ])->assertRedirect();
        $this->assertDatabaseHas('saved_views', ['name' => 'Open bugs']);

        $other = app(WorkspaceSetup::class)->createProject($workspace, [
            'name' => 'API',
            'prefix' => 'API',
        ], $admin);
        $this->actingAs($admin)->patch('/issues/BT-3', [
            'project_id' => $other->id,
        ])->assertRedirect();
        $this->actingAs($admin)->get('/issues/BT-3')->assertOk()
            ->assertInertia(fn ($page) => $page->where('issue.identifier', 'API-1'));
    }

    public function test_uploads_are_private_and_reject_unknown_types(): void
    {
        Storage::fake('local');
        ['admin' => $admin, 'project' => $project, 'status' => $status] = $this->tracker();
        $issue = app(IssueWriter::class)->create($admin, [
            'project_id' => $project->id,
            'title' => 'File',
            'status_id' => $status->id,
        ]);

        $this->actingAs($admin)->post('/issues/'.$issue->identifier.'/attachments', [
            'file' => UploadedFile::fake()->create('notes.txt', 2, 'text/plain'),
        ])->assertRedirect();

        $attachment = $issue->attachments()->firstOrFail();
        $this->assertSame('stored', $attachment->download_status);

        auth()->logout();
        $this->get('/attachments/'.$attachment->id)->assertRedirect('/login');
        $this->actingAs($admin)->get('/attachments/'.$attachment->id)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($admin)->post('/issues/'.$issue->identifier.'/attachments', [
            'file' => UploadedFile::fake()->create('evil.exe', 2, 'application/octet-stream'),
        ])->assertSessionHasErrors('file');
    }

    public function test_publishing_a_release_does_not_close_issues(): void
    {
        ['admin' => $admin, 'member' => $member, 'project' => $project, 'status' => $status, 'workspace' => $workspace] = $this->tracker();
        $done = IssueStatus::query()->where('workspace_id', $workspace->id)->where('name', 'Done')->firstOrFail();
        $writer = app(IssueWriter::class);
        $open = $writer->create($admin, [
            'project_id' => $project->id,
            'title' => 'Still open',
            'status_id' => $status->id,
        ]);
        $closed = $writer->create($admin, [
            'project_id' => $project->id,
            'title' => 'Already done',
            'status_id' => $done->id,
            'category_id' => $workspace->categories()->where('name', 'Bug')->value('id'),
        ]);

        $this->actingAs($member)->post('/releases', [
            'project_id' => $project->id,
            'version' => '1.0',
        ])->assertForbidden();

        $this->actingAs($admin)->post('/releases', [
            'project_id' => $project->id,
            'version' => '1.0',
        ])->assertRedirect();

        $release = $project->releases()->firstOrFail();
        $this->actingAs($admin)->post('/issues/'.$closed->identifier.'/release', ['release_id' => $release->id]);
        $this->actingAs($admin)->post('/issues/'.$open->identifier.'/release', ['release_id' => $release->id]);
        $this->actingAs($admin)->post('/releases/'.$release->id.'/publish')->assertRedirect();

        $this->assertSame($status->id, $open->refresh()->status_id);
        $this->assertSame($done->id, $closed->refresh()->status_id);
        $this->assertSame(StatusCategory::Completed, $closed->refresh()->load('status')->status->category);
        $release->refresh();
        $this->assertSame('released', $release->status->value);
        $this->assertStringContainsString($closed->identifier, (string) $release->notes);
        $this->assertStringNotContainsString($open->identifier, (string) $release->notes);
        $this->assertSame(1, $member->notifications()->count());
    }

    public function test_workspace_channel_rejects_outsiders(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);
        $this->app->forgetInstance(BroadcastManager::class);
        $this->app->forgetInstance(Factory::class);
        Broadcast::clearResolvedInstances();
        require base_path('routes/channels.php');

        ['admin' => $admin, 'workspace' => $workspace] = $this->tracker();
        $outsider = User::factory()->create();

        $this->actingAs($admin)->post('/broadcasting/auth', [
            'channel_name' => 'private-workspace.'.$workspace->id,
            'socket_id' => '1234.5678',
        ])->assertOk();

        $this->actingAs($outsider)->post('/broadcasting/auth', [
            'channel_name' => 'private-workspace.'.$workspace->id,
            'socket_id' => '1234.5678',
        ])->assertForbidden();
    }

    public function test_project_lead_comes_from_the_form(): void
    {
        ['admin' => $admin, 'member' => $member] = $this->tracker();

        $this->actingAs($admin)->post('/projects', [
            'name' => 'API',
            'prefix' => 'API',
            'lead_id' => $member->id,
        ])->assertRedirect('/projects/API');

        $this->assertSame($member->id, Project::query()->where('prefix', 'API')->firstOrFail()->lead_id);
    }

    public function test_markdown_strips_html(): void
    {
        $html = app(Markdown::class)->toHtml("<script>alert(1)</script>\n\n**hi**");

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('<strong>hi</strong>', $html);

        $rich = app(Markdown::class)->toHtml('<p onclick="alert(1)">Hi <script>x</script><strong>there</strong></p>');
        $this->assertStringNotContainsString('<script>', $rich);
        $this->assertStringNotContainsString('onclick', $rich);
        $this->assertStringContainsString('<strong>there</strong>', $rich);
    }

    public function test_inbox_opens_the_issue_from_a_notification(): void
    {
        ['admin' => $admin, 'member' => $member, 'project' => $project, 'status' => $status] = $this->tracker();

        $this->actingAs($admin)->post('/issues', [
            'project_id' => $project->id,
            'title' => 'Broken chart',
            'status_id' => $status->id,
            'assignee_id' => $member->id,
            'priority' => 'none',
        ])->assertRedirect();

        $this->actingAs($member)->get('/inbox')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Inbox/Index')
                ->has('notes', 1)
                ->where('issue.identifier', 'BT-1'));
    }
}
