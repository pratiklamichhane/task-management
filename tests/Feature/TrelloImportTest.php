<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Attachment;
use App\Models\Checklist;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\User;
use App\Services\Trello\TrelloAttachmentFetcher;
use App\Services\Trello\TrelloImporter;
use App\Services\WorkspaceSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TrelloImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_board_import_is_idempotent_and_keeps_timestamps(): void
    {
        $path = base_path('tests/fixtures/bug-tracking.json');
        $this->assertFileExists($path);

        Http::fake(fn () => Http::response('no', 403));
        Http::preventStrayRequests();

        $workspace = app(WorkspaceSetup::class)->workspace('Workspace');
        $admin = User::factory()->create(['email' => 'admin@localhost', 'username' => 'admin']);
        app(WorkspaceSetup::class)->addMember($workspace, $admin, WorkspaceRole::Admin);

        $importer = app(TrelloImporter::class);
        $first = $importer->import($path, $workspace, null, []);

        $this->assertSame(80, $first['cards_in_file']);
        $this->assertSame(80, $first['cards_imported']);
        $this->assertSame(0, $first['cards_failed'], json_encode($first['failed']));
        $this->assertSame(33, $first['comments_imported']);
        $this->assertSame(60, $first['attachments_unavailable']);
        $this->assertSame(0, $first['attachments_downloaded']);
        $this->assertSame('BT Bug Tracking', $first['project']);
        $this->assertCount(4, $first['members_unmapped']);

        $issue = Issue::query()->where('trello_card_id', '6b1c267b73a891ea85c1e7db')->firstOrFail();
        $this->assertSame('BT-1', $issue->identifier);
        $this->assertNotSame('6b1c267b73a891ea85c1e7db', (string) $issue->id);
        $this->assertSame('2026-12-11 16:36:11', $issue->created_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNotNull($issue->trello_url);

        $comment = Comment::query()->where('trello_action_id', '6b1ed91ceebe3efd1811b046')->firstOrFail();
        $this->assertSame('2026-12-13 17:42:52', $comment->created_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(0, Issue::query()->where('priority', '!=', 'none')->count());
        $this->assertTrue(Issue::query()->whereHas('category', fn ($query) => $query->where('name', 'Bug'))->exists());

        $second = $importer->import($path, $workspace, null, []);
        $this->assertSame(0, $second['cards_imported']);
        $this->assertSame(80, $second['cards_already_imported']);
        $this->assertSame(0, $second['comments_imported']);
        $this->assertSame(33, $second['comments_already_imported']);
        $this->assertSame(80, Issue::withTrashed()->count());
    }

    public function test_synthetic_board_imports_checklists_and_a_downloaded_file(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        config([
            'tracker.trello.key' => 'test-key',
            'tracker.trello.token' => 'secret-token',
        ]);

        Http::fake(function ($request) use ($png) {
            if (str_contains($request->url(), 'avatar')) {
                return Http::response('no', 403);
            }

            return Http::response($png, 200, ['Content-Type' => 'image/png']);
        });

        $workspace = app(WorkspaceSetup::class)->workspace('Workspace');
        $admin = User::factory()->create(['email' => 'admin@localhost']);
        app(WorkspaceSetup::class)->addMember($workspace, $admin, WorkspaceRole::Admin);

        $report = app(TrelloImporter::class)->import(
            base_path('tests/fixtures/checklist-board.json'),
            $workspace,
            null,
            ['ada' => 'ada@localhost'],
        );

        $this->assertSame(1, $report['cards_imported']);
        $this->assertSame(1, $report['checklists_imported']);
        $this->assertSame(1, $report['checklist_items_imported']);
        $this->assertSame(1, $report['comments_imported']);
        $this->assertSame(1, $report['attachments_downloaded']);
        $this->assertSame(1, $report['members_matched']);
        $this->assertSame('Bug', Issue::query()->with('category')->firstOrFail()->category->name);
        $this->assertSame('QA', Checklist::query()->firstOrFail()->title);
        $this->assertSame('stored', Attachment::query()->firstOrFail()->download_status);
        $this->assertStringNotContainsString('secret-token', (string) Attachment::query()->first()->source_url);
        $this->assertSame('2024-01-03 12:00:00', Comment::query()->firstOrFail()->created_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_attachment_errors_do_not_include_the_token(): void
    {
        config([
            'tracker.trello.key' => 'test-key',
            'tracker.trello.token' => 'secret-token',
        ]);
        Http::fake(function () {
            throw new ConnectionException('timed out secret-token');
        });

        $result = app(TrelloAttachmentFetcher::class)->fetch(
            'https://trello.com/1/cards/c/attachments/a/download/shot.png?token=secret-token',
        );

        $this->assertSame('failed', $result['status']);
        $this->assertStringNotContainsString('secret-token', $result['error']);
        $this->assertStringNotContainsString('token=', $result['source_url']);
    }
}
