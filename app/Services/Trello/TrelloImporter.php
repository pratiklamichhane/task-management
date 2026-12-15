<?php

namespace App\Services\Trello;

use App\Enums\Priority;
use App\Models\Activity;
use App\Models\Attachment;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Comment;
use App\Models\ImportRecord;
use App\Models\Issue;
use App\Models\IssueCategory;
use App\Models\IssueStatus;
use App\Models\Label;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\AttachmentStore;
use App\Services\IssueWriter;
use App\Services\WorkspaceSetup;
use App\Support\Identifier;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TrelloImporter
{
    /** @var array<string, string> */
    private const CATEGORY_BY_LABEL = [
        'bug' => 'Bug',
        'feature' => 'Feature',
        'improvement' => 'Improvement',
        'task' => 'Task',
        'technical debt' => 'Technical Debt',
        'documentation' => 'Documentation',
        'research' => 'Research',
        'support' => 'Support',
    ];

    public function __construct(
        private WorkspaceSetup $setup,
        private IssueWriter $issues,
        private AttachmentStore $attachments,
        private TrelloAttachmentFetcher $fetcher,
        private ActivityLogger $activity,
    ) {}

    /**
     * @param  array<string, string>  $emailMap  trello username => email
     * @return array<string, mixed>
     */
    public function import(string $path, Workspace $workspace, ?string $prefix, array $emailMap): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Trello export not found: '.$path);
        }

        $board = json_decode((string) file_get_contents($path), true);
        if (! is_array($board) || empty($board['id']) || ! isset($board['cards'], $board['lists'])) {
            throw new RuntimeException('File is not a Trello board export: '.$path);
        }

        $report = $this->blankReport($board, $path);
        $admin = $this->actor($workspace);

        $project = Project::query()->where('trello_board_id', $board['id'])->first();
        if (! $project) {
            [$icon, $name] = $this->splitName((string) $board['name']);
            $project = $this->setup->createProject($workspace, [
                'name' => $name,
                'prefix' => $this->uniquePrefix($workspace, $prefix ?: Identifier::prefixFromName($name)),
                'description' => $board['desc'] ?? null,
                'icon' => $icon,
                'color' => '#5e6ad2',
                'trello_board_id' => $board['id'],
                'trello_url' => $board['url'] ?? null,
            ]);
            $report['projects_created'] = 1;
        }

        $report['project'] = $project->prefix.' '.$project->name;

        $users = $this->importMembers($board, $workspace, $project, $emailMap, $report);
        $statuses = $this->importLists($board, $workspace, $report);
        $labels = $this->importLabels($board, $workspace, $report);
        $this->importCards($board, $project, $admin, $users, $statuses, $labels, $report);
        $this->importActions($board, $users, $statuses, $labels, $report);
        $this->limitations($board, $report);

        $logPath = 'imports/trello-'.$board['id'].'-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($logPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $report['log'] = $logPath;

        return $report;
    }

    /**
     * @param  array<string, mixed>  $board
     * @return array<string, mixed>
     */
    private function blankReport(array $board, string $path): array
    {
        return [
            'file' => $path,
            'board_id' => $board['id'],
            'board_name' => $board['name'] ?? '',
            'boards' => 1,
            'project' => null,
            'projects_created' => 0,
            'cards_in_file' => count($board['cards']),
            'cards_imported' => 0,
            'cards_already_imported' => 0,
            'cards_failed' => 0,
            'comments_in_file' => 0,
            'comments_imported' => 0,
            'comments_already_imported' => 0,
            'labels_imported' => 0,
            'labels_already_imported' => 0,
            'checklists_in_file' => count($board['checklists'] ?? []),
            'checklists_imported' => 0,
            'checklist_items_imported' => 0,
            'attachments_in_file' => 0,
            'attachments_downloaded' => 0,
            'attachments_unavailable' => 0,
            'attachments_failed' => 0,
            'attachments_already_stored' => 0,
            'members_in_file' => count($board['members'] ?? []),
            'members_matched' => 0,
            'members_unmapped' => [],
            'failed' => [],
            'skipped' => [],
            'limitations' => [],
        ];
    }

    private function actor(Workspace $workspace): User
    {
        $admin = $workspace->members()->wherePivot('role', 'admin')->first();
        if (! $admin) {
            throw new RuntimeException('Import needs a workspace administrator. Run php artisan tracker:install first.');
        }

        return $admin;
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, string>  $emailMap
     * @param  array<string, mixed>  $report
     * @return array<string, User>
     */
    private function importMembers(array $board, Workspace $workspace, Project $project, array $emailMap, array &$report): array
    {
        $roles = [];
        foreach ($board['memberships'] ?? [] as $membership) {
            $roles[$membership['idMember']] = $membership['memberType'] ?? 'normal';
        }

        $users = [];
        $lead = null;

        foreach ($board['members'] ?? [] as $member) {
            $username = strtolower((string) ($member['username'] ?? ''));
            $user = User::query()->where('trello_member_id', $member['id'])->first();
            $matched = false;

            if (! $user && isset($emailMap[$username])) {
                $user = User::query()->where('email', $emailMap[$username])->first();
                $matched = true;
            }

            if ($user) {
                $user->forceFill([
                    'trello_member_id' => $member['id'],
                    'trello_username' => $member['username'] ?? null,
                    'username' => $user->username ?: $this->uniqueUsername($username),
                ])->save();
                if ($matched || ! str_ends_with((string) $user->email, '@members.invalid')) {
                    $report['members_matched']++;
                    $matched = true;
                }
            } else {
                $email = $emailMap[$username] ?? ($username.'@members.invalid');
                $matched = isset($emailMap[$username]);
                $user = User::query()->create([
                    'name' => $member['fullName'] ?? $member['username'] ?? 'Trello member',
                    'username' => $this->uniqueUsername($username ?: 'member'),
                    'email' => $email,
                    'password' => null,
                    'trello_member_id' => $member['id'],
                    'trello_username' => $member['username'] ?? null,
                ]);
                if ($matched) {
                    $report['members_matched']++;
                }
            }

            if (! $matched) {
                $report['members_unmapped'][] = [
                    'username' => $member['username'] ?? null,
                    'name' => $member['fullName'] ?? null,
                    'email' => $user->email,
                    'reason' => 'Export has no email. Pass --map='.($member['username'] ?? 'username').':person@example.com and set a password before this person can sign in.',
                ];
            }

            if (! $workspace->members()->where('users.id', $user->id)->exists()) {
                $workspace->members()->attach($user->id, ['role' => 'member']);
            }

            $project->members()->syncWithoutDetaching([$user->id]);
            $users[$member['id']] = $user;

            if (($roles[$member['id']] ?? '') === 'admin') {
                $lead = $user;
            }

            $this->remember('member', $member['id'], 'imported', $user);
            $this->fetchAvatar($member, $user, $report);
        }

        if ($lead && ! $project->lead_id) {
            $project->update(['lead_id' => $lead->id]);
        }

        return $users;
    }

    /**
     * @param  array<string, mixed>  $member
     * @param  array<string, mixed>  $report
     */
    private function fetchAvatar(array $member, User $user, array &$report): void
    {
        $url = $member['avatarUrl'] ?? null;
        if (! $url || $user->avatar_path) {
            return;
        }

        try {
            $response = Http::timeout(15)->withOptions(['http_errors' => false])->get($url);
        } catch (Throwable) {
            $report['limitations'][] = 'Avatar for '.$user->name.' could not be downloaded.';

            return;
        }

        if (! $response->successful()) {
            $report['limitations'][] = 'Avatar for '.$user->name.' returned HTTP '.$response->status().' and was not stored.';

            return;
        }

        $mime = $response->header('Content-Type') ?? '';
        if (! str_starts_with($mime, 'image/')) {
            $report['limitations'][] = 'Avatar for '.$user->name.' was not an image.';

            return;
        }

        $extension = match (true) {
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'gif') => 'gif',
            default => 'jpg',
        };
        $path = 'avatars/'.$user->id.'-'.Str::uuid().'.'.$extension;
        Storage::disk(config('tracker.attachments.disk'))->put($path, $response->body());
        $user->update(['avatar_path' => $path]);
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>  $report
     * @return array<string, IssueStatus>
     */
    private function importLists(array $board, Workspace $workspace, array &$report): array
    {
        $map = [];
        foreach ($board['lists'] as $list) {
            $name = $this->canonical((string) $list['name']);
            $status = IssueStatus::query()->firstOrCreate(
                ['workspace_id' => $workspace->id, 'name' => $name],
                [
                    'category' => $this->categoryFor($name),
                    'color' => $this->colorFor($name),
                    'position' => (int) round(((float) $list['pos']) * 100),
                ],
            );
            $status->fill([
                'trello_list_id' => $list['id'],
                'position' => (int) round(((float) $list['pos']) * 100),
                'category' => $status->wasRecentlyCreated ? $this->categoryFor($name) : $status->category,
            ])->save();
            $map[$list['id']] = $status;
            $this->remember('list', $list['id'], 'imported', $status);
        }

        $max = (int) $workspace->statuses()->max('position');
        foreach ($workspace->statuses()->whereNull('trello_list_id')->orderBy('position')->get() as $status) {
            $max += 10;
            $status->update(['position' => $max]);
        }

        $report['lists'] = count($map);

        return $map;
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>  $report
     * @return array<string, Label>
     */
    private function importLabels(array $board, Workspace $workspace, array &$report): array
    {
        $map = [];
        foreach ($board['labels'] ?? [] as $label) {
            $existing = Label::query()->where('trello_label_id', $label['id'])->first();
            if ($existing) {
                $map[$label['id']] = $existing;
                $report['labels_already_imported']++;

                continue;
            }

            $name = trim((string) ($label['name'] ?? ''));
            if ($name === '') {
                $name = Str::headline(str_replace('_', ' ', (string) ($label['color'] ?? 'label')));
            }
            $name = $this->uniqueLabelName($workspace, $name);
            $created = $workspace->labels()->create([
                'name' => $name,
                'color' => $this->trelloColor((string) ($label['color'] ?? '')),
                'trello_label_id' => $label['id'],
            ]);
            $map[$label['id']] = $created;
            $report['labels_imported']++;
            $this->remember('label', $label['id'], 'imported', $created);
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, User>  $users
     * @param  array<string, IssueStatus>  $statuses
     * @param  array<string, Label>  $labels
     * @param  array<string, mixed>  $report
     */
    private function importCards(array $board, Project $project, User $admin, array $users, array $statuses, array $labels, array &$report): void
    {
        $createdAt = [];
        foreach ($board['actions'] as $action) {
            if (($action['type'] ?? '') === 'createCard') {
                $cardId = $action['data']['card']['id'] ?? null;
                if ($cardId) {
                    $createdAt[$cardId] = $action['date'];
                }
            }
        }

        $cards = $board['cards'];
        usort($cards, function (array $a, array $b) use ($createdAt) {
            $left = $createdAt[$a['id']] ?? ($a['dateLastActivity'] ?? '');
            $right = $createdAt[$b['id']] ?? ($b['dateLastActivity'] ?? '');

            return [$left, $a['id']] <=> [$right, $b['id']];
        });

        $defaultStatus = $project->workspace->statuses()->where('name', 'Todo')->first()
            ?? $project->workspace->statuses()->first();

        foreach ($cards as $card) {
            $report['attachments_in_file'] += count($card['attachments'] ?? []);
            $existing = Issue::withTrashed()->where('trello_card_id', $card['id'])->first();
            if ($existing) {
                $report['cards_already_imported']++;
                $this->importAttachments($existing, $card, $users, $report);
                $this->importChecklists($board, $existing, $card, $report);

                continue;
            }

            try {
                $when = isset($createdAt[$card['id']])
                    ? Carbon::parse($createdAt[$card['id']])
                    : Carbon::parse($card['dateLastActivity'] ?? now());
                if (! isset($createdAt[$card['id']])) {
                    $report['limitations'][] = 'Card '.$card['id'].' has no createCard action. created_at uses dateLastActivity.';
                }

                $status = $statuses[$card['idList']] ?? $defaultStatus;
                $memberIds = $card['idMembers'] ?? [];
                // shortcut: one assignee; extra Trello members stay in the activity log if a later export has more than one.
                $assignee = isset($memberIds[0]) ? ($users[$memberIds[0]] ?? null) : null;
                $reporter = $users[$card['idMemberCreator']] ?? null;
                $labelModels = collect($card['idLabels'] ?? [])
                    ->map(fn ($id) => $labels[$id] ?? null)
                    ->filter();

                $issue = $this->issues->create($admin, [
                    'project_id' => $project->id,
                    'title' => $card['name'] ?: 'Untitled',
                    'description' => $card['desc'] ?: null,
                    'status_id' => $status->id,
                    'priority' => Priority::None->value,
                    'category_id' => $this->categoryId($project->workspace, $labelModels),
                    'assignee_id' => $assignee?->id,
                    'reporter_id' => $reporter?->id,
                    'position' => (float) ($card['pos'] ?? 0),
                    'label_ids' => $labelModels->pluck('id')->all(),
                    'updated_at' => isset($card['dateLastActivity']) ? Carbon::parse($card['dateLastActivity']) : $when,
                ], silent: true, at: $when);

                $issue->forceFill([
                    'trello_card_id' => $card['id'],
                    'trello_board_id' => $board['id'],
                    'trello_url' => $card['url'] ?? null,
                    'trello_short_url' => $card['shortUrl'] ?? null,
                    'archived_at' => ! empty($card['closed'])
                        ? Carbon::parse($card['dateClosed'] ?? $card['dateLastActivity'] ?? $when)
                        : null,
                ])->save();

                $this->remember('card', $card['id'], 'imported', $issue);
                $report['cards_imported']++;
                $this->importAttachments($issue, $card, $users, $report);
                $this->importChecklists($board, $issue, $card, $report);
            } catch (Throwable $e) {
                $report['cards_failed']++;
                $report['failed'][] = [
                    'id' => $card['id'],
                    'name' => $card['name'] ?? '',
                    'error' => $e->getMessage(),
                ];
                $this->remember('card', $card['id'], 'failed', null, $e->getMessage());
            }
        }
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, User>  $users
     * @param  array<string, mixed>  $report
     */
    private function importAttachments(Issue $issue, array $card, array $users, array &$report): void
    {
        foreach ($card['attachments'] ?? [] as $attachment) {
            $id = (string) $attachment['id'];
            $current = Attachment::query()->where('trello_attachment_id', $id)->first();
            if ($current && $current->download_status === 'stored') {
                $report['attachments_already_stored']++;

                continue;
            }

            $fetched = $this->fetcher->fetch((string) ($attachment['url'] ?? ''));
            $result = [
                'status' => $fetched['status'],
                'error' => $fetched['error'] ?? null,
                'source_url' => $fetched['source_url'],
            ];

            if (($fetched['status'] ?? '') === 'downloaded' && isset($fetched['tmp'])) {
                $contents = (string) file_get_contents($fetched['tmp']);
                @unlink($fetched['tmp']);
                $stored = $this->attachments->storeBytes(
                    $issue,
                    (string) ($attachment['name'] ?? 'file'),
                    $contents,
                    $fetched['mime'] ?? null,
                );
                $result = array_merge($result, $stored);
                $result['source_url'] = $fetched['source_url'];
            }

            $actor = isset($attachment['idMember']) ? ($users[$attachment['idMember']] ?? null) : null;
            $when = isset($attachment['date']) ? Carbon::parse($attachment['date']) : null;

            if ($current) {
                $current->update([
                    'path' => $result['path'] ?? $current->path,
                    'mime' => $result['mime'] ?? $current->mime,
                    'size' => $result['size'] ?? $current->size,
                    'download_status' => $result['status'],
                    'download_error' => $result['error'] ?? null,
                    'source_url' => $result['source_url'],
                ]);
                $saved = $current;
            } else {
                $saved = $this->attachments->fromImport(
                    $issue,
                    (string) ($attachment['name'] ?? 'file'),
                    $result,
                    $id,
                    $actor,
                    $when,
                );
            }

            $bucket = match ($saved->download_status) {
                'stored' => 'attachments_downloaded',
                'unavailable' => 'attachments_unavailable',
                default => 'attachments_failed',
            };
            $report[$bucket]++;
            $this->remember('attachment', $id, $saved->download_status, $saved, $saved->download_error);
        }
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $report
     */
    private function importChecklists(array $board, Issue $issue, array $card, array &$report): void
    {
        $wanted = array_flip($card['idChecklists'] ?? []);
        foreach ($board['checklists'] ?? [] as $list) {
            if (($list['idCard'] ?? null) !== $card['id'] && ! isset($wanted[$list['id']])) {
                continue;
            }
            if (Checklist::query()->where('trello_checklist_id', $list['id'])->exists()) {
                continue;
            }

            $checklist = Checklist::query()->create([
                'issue_id' => $issue->id,
                'title' => $list['name'] ?: 'Checklist',
                'position' => (int) ($list['pos'] ?? 0),
                'trello_checklist_id' => $list['id'],
            ]);
            $report['checklists_imported']++;

            foreach ($list['checkItems'] ?? [] as $item) {
                ChecklistItem::query()->create([
                    'checklist_id' => $checklist->id,
                    'content' => $item['name'] ?: 'Item',
                    'completed' => ($item['state'] ?? '') === 'complete',
                    'position' => (int) ($item['pos'] ?? 0),
                    'trello_item_id' => $item['id'] ?? null,
                ]);
                $report['checklist_items_imported']++;
            }

            $this->remember('checklist', $list['id'], 'imported', $checklist);
        }
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, User>  $users
     * @param  array<string, IssueStatus>  $statuses
     * @param  array<string, Label>  $labels
     * @param  array<string, mixed>  $report
     */
    private function importActions(array $board, array $users, array $statuses, array $labels, array &$report): void
    {
        $actions = $board['actions'];
        usort($actions, fn (array $a, array $b) => ($a['date'] ?? '') <=> ($b['date'] ?? ''));
        $names = [];
        foreach ($statuses as $listId => $status) {
            $names[$listId] = $status->name;
        }

        foreach ($actions as $action) {
            $type = $action['type'] ?? 'unknown';
            if ($type === 'commentCard') {
                $report['comments_in_file']++;
            }

            $id = (string) ($action['id'] ?? '');
            try {
                $this->importAction($action, $id, $type, $users, $names, $labels, $report);
            } catch (Throwable $e) {
                $report['failed'][] = [
                    'id' => $id,
                    'name' => $type,
                    'error' => $e->getMessage(),
                ];
                if ($id !== '') {
                    $this->remember('action', $id, 'failed', null, $e->getMessage());
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  array<string, User>  $users
     * @param  array<string, string>  $names
     * @param  array<string, Label>  $labels
     * @param  array<string, mixed>  $report
     */
    private function importAction(array $action, string $id, string $type, array $users, array $names, array $labels, array &$report): void
    {
        if ($id !== '' && ImportRecord::query()->where('source', 'trello')->where('source_id', $id)->where('source_type', 'action')->exists()) {
            if ($type === 'commentCard') {
                $report['comments_already_imported']++;
            }

            return;
        }

        $cardId = $action['data']['card']['id'] ?? null;
        $issue = $cardId ? Issue::withTrashed()->where('trello_card_id', $cardId)->first() : null;
        [$user, $name] = $this->actorFrom($action, $users);
        $when = isset($action['date']) ? Carbon::parse($action['date']) : now();

        if ($type === 'commentCard' && $issue) {
            $comment = new Comment([
                'issue_id' => $issue->id,
                'user_id' => $user?->id,
                'body' => (string) ($action['data']['text'] ?? ''),
                'trello_action_id' => $id,
            ]);
            $comment->created_at = $when;
            $comment->updated_at = $when;
            $comment->save();
            $report['comments_imported']++;
            $this->remember('action', $id, 'imported', $comment);

            return;
        }

        $sentence = $issue ? $this->sentence($action, $issue, $name, $names, $labels) : null;
        if ($sentence && $issue && ! isset($sentence['skip'])) {
            if (! Activity::query()->where('trello_action_id', $id)->exists()) {
                $this->activity->onIssue($user, $issue, $sentence['type'], $sentence['body'], $sentence['meta'], $when, $id);
            }
            $this->remember('action', $id, 'imported', $issue, $sentence['body']);

            return;
        }

        $reason = $sentence['skip'] ?? $this->skipReason($action);
        $report['skipped'][] = ['id' => $id, 'type' => $type, 'reason' => $reason];
        if ($id !== '') {
            $this->remember('action', $id, 'skipped', null, $reason);
        }
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  array<string, User>  $users
     * @return array{0: ?User, 1: string}
     */
    private function actorFrom(array $action, array $users): array
    {
        $id = $action['idMemberCreator'] ?? null;
        $user = $id ? ($users[$id] ?? null) : null;
        $name = $user?->name ?? ($action['memberCreator']['fullName'] ?? 'Someone');

        return [$user, $name];
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  array<string, string>  $listNames
     * @param  array<string, Label>  $labels
     * @return array{type: string, body: string, meta: array<string, mixed>}|array{skip: string}|null
     */
    private function sentence(array $action, Issue $issue, string $name, array $listNames, array $labels): ?array
    {
        $type = $action['type'] ?? '';
        $data = $action['data'] ?? [];

        if ($type === 'createCard') {
            return ['type' => 'created', 'body' => $name.' created '.$issue->identifier.'.', 'meta' => []];
        }

        if ($type === 'updateCard') {
            $old = $data['old'] ?? [];
            $meaningful = array_values(array_diff(array_keys($old), ['pos']));
            if ($meaningful === []) {
                return ['skip' => 'Position-only update. Order is stored on the issue, not as timeline text.'];
            }
            if (isset($old['idList'])) {
                $from = $listNames[$old['idList']] ?? 'a previous list';
                $toId = $data['card']['idList'] ?? ($data['listAfter']['id'] ?? null);
                $to = $toId ? ($listNames[$toId] ?? ($data['listAfter']['name'] ?? 'another list')) : ($data['listAfter']['name'] ?? 'another list');
                $to = $this->canonical($to);

                return ['type' => 'status', 'body' => $name.' changed status from '.$this->canonical($from).' to '.$to.'.', 'meta' => []];
            }
            if (isset($old['name'])) {
                return ['type' => 'title', 'body' => $name.' changed the title.', 'meta' => ['from' => $old['name']]];
            }
            if (array_key_exists('desc', $old)) {
                return ['type' => 'description', 'body' => $name.' updated the description.', 'meta' => []];
            }
            if (array_key_exists('closed', $old)) {
                $body = $old['closed']
                    ? $name.' restored '.$issue->identifier.'.'
                    : $name.' archived '.$issue->identifier.'.';

                return ['type' => 'archived', 'body' => $body, 'meta' => []];
            }
            if (isset($old['idLabels'])) {
                $ids = $data['card']['idLabels'] ?? $old['idLabels'];
                $labelNames = collect($ids)->map(fn ($id) => $labels[$id]->name ?? null)->filter()->implode(', ');

                return [
                    'type' => 'labels',
                    'body' => $name.' updated labels'.($labelNames ? ' ('.$labelNames.')' : '').'.',
                    'meta' => ['note' => 'This Trello export repeats the same label ids on both sides of the change.'],
                ];
            }

            return ['skip' => 'Unsupported card field update: '.implode(', ', $meaningful).'.'];
        }

        if ($type === 'addMemberToCard' || $type === 'removeMemberFromCard') {
            $memberName = $data['member']['name'] ?? 'a member';
            $verb = $type === 'addMemberToCard' ? 'added' : 'removed';

            return ['type' => 'assignee', 'body' => $name.' '.$verb.' '.$memberName.'.', 'meta' => []];
        }

        if ($type === 'addAttachmentToCard') {
            $file = $data['attachment']['name'] ?? 'a file';

            return ['type' => 'attachment', 'body' => $name.' attached '.$file.'.', 'meta' => []];
        }

        if ($type === 'deleteAttachmentFromCard') {
            return [
                'type' => 'attachment',
                'body' => $name.' removed an attachment in Trello before this export, so the file is not included.',
                'meta' => [],
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function skipReason(array $action): string
    {
        return match ($action['type'] ?? '') {
            'createList', 'updateList' => 'List change was applied to workflow statuses.',
            'updateBoard', 'addMemberToBoard', 'addToOrganizationBoard', 'createBoard', 'unconfirmedBoardInvitation' => 'Board membership or settings change. The export has no extra fields to apply.',
            'commentCard' => 'Comment was not attached to an imported card.',
            default => 'No tracker equivalent for action type '.($action['type'] ?? 'unknown').'.',
        };
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>  $report
     */
    private function limitations(array $board, array &$report): void
    {
        $withDue = collect($board['cards'])->contains(fn ($card) => ! empty($card['due']));
        if (! $withDue) {
            $report['limitations'][] = 'No card in this export has a due date.';
        }
        $report['limitations'][] = 'The export has no priority field. Imported issues use priority None.';
        if (($report['checklists_in_file'] ?? 0) === 0) {
            $report['limitations'][] = 'This export contains no checklists.';
        }
        $report['limitations'][] = 'Trello label-change actions in this file do not include a real before/after diff. Current labels come from each card.';
        $report['limitations'][] = 'Issue identifiers are new sequences on the destination project. Trello card ids are stored separately and are not used as issue ids.';
        if ($report['members_unmapped'] !== []) {
            $report['limitations'][] = 'Member emails are not in the export. Unmapped people cannot sign in until an administrator sets an email and password.';
        }
        if (($report['attachments_unavailable'] ?? 0) > 0 && ! config('tracker.trello.token')) {
            $report['limitations'][] = 'Attachment bytes are not in the JSON. A direct request without a token is rejected by Trello, so files were recorded as unavailable instead of skipped.';
        }
    }

    private function remember(string $type, string $id, string $status, ?object $local = null, ?string $message = null): void
    {
        ImportRecord::query()->updateOrCreate(
            ['source' => 'trello', 'source_type' => $type, 'source_id' => $id],
            [
                'status' => $status,
                'local_type' => $local ? $local::class : null,
                'local_id' => $local->id ?? null,
                'message' => $message,
            ],
        );
    }

    private function canonical(string $name): string
    {
        return match (strtolower(trim($name))) {
            'to do', 'todo' => 'Todo',
            'in progress' => 'In Progress',
            'in review' => 'In Review',
            'done' => 'Done',
            'backlog' => 'Backlog',
            'blocked' => 'Blocked',
            'cancelled', 'canceled' => 'Cancelled',
            default => trim($name),
        };
    }

    private function categoryFor(string $name): string
    {
        return match (strtolower($name)) {
            'done' => 'completed',
            'skipped', 'cancelled', 'canceled' => 'cancelled',
            'to do', 'todo', 'backlog', 'discussion' => 'unstarted',
            default => 'started',
        };
    }

    private function colorFor(string $name): string
    {
        $palette = ['#6e7781', '#f5a524', '#5e6ad2', '#30a46c', '#e5484d', '#12a594', '#8e4ec6'];

        return $palette[abs(crc32($name)) % count($palette)];
    }

    private function trelloColor(string $color): string
    {
        return match (explode('_', $color)[0]) {
            'green' => '#30a46c',
            'yellow' => '#f5a524',
            'orange' => '#f76b15',
            'red' => '#e5484d',
            'purple' => '#8e4ec6',
            'blue' => '#0091ff',
            'sky' => '#0ea5e9',
            'pink' => '#e93d82',
            'lime' => '#99d52a',
            'black' => '#1f2328',
            default => '#6e7781',
        };
    }

    /**
     * @param  Collection<int, Label>  $labels
     */
    private function categoryId(Workspace $workspace, $labels): ?int
    {
        foreach (self::CATEGORY_BY_LABEL as $needle => $categoryName) {
            foreach ($labels as $label) {
                if (strtolower($label->name) === $needle) {
                    return IssueCategory::query()
                        ->where('workspace_id', $workspace->id)
                        ->where('name', $categoryName)
                        ->value('id');
                }
            }
        }

        return IssueCategory::query()
            ->where('workspace_id', $workspace->id)
            ->where('name', 'Task')
            ->value('id');
    }

    private function uniquePrefix(Workspace $workspace, string $prefix): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($prefix)) ?? '', 0, 12));
        if (strlen($prefix) < 2) {
            $prefix = 'PRJ';
        }
        $candidate = $prefix;
        $i = 2;
        while ($workspace->projects()->where('prefix', $candidate)->exists()) {
            $candidate = substr($prefix, 0, 8).$i;
            $i++;
        }

        return $candidate;
    }

    private function uniqueUsername(string $username): string
    {
        $base = $username !== '' ? $username : 'member';
        $candidate = $base;
        $i = 2;
        while (User::query()->where('username', $candidate)->exists()) {
            $candidate = $base.$i;
            $i++;
        }

        return $candidate;
    }

    private function uniqueLabelName(Workspace $workspace, string $name): string
    {
        $candidate = $name;
        $i = 2;
        while ($workspace->labels()->where('name', $candidate)->exists()) {
            $candidate = $name.' '.$i;
            $i++;
        }

        return $candidate;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        if (preg_match('/^(\p{Extended_Pictographic}(?:\x{FE0F})?)\s+(.+)$/u', $name, $matches)) {
            return [$matches[1], trim($matches[2])];
        }

        return ['•', $name];
    }
}
