<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AttachmentStore
{
    public function __construct(
        private ActivityLogger $activity,
        private LiveUpdates $live,
    ) {}

    public function storeUpload(User $actor, Issue $issue, UploadedFile $file, ?Comment $comment = null): Attachment
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $this->assertAllowed($mime, $file->getClientOriginalExtension(), $file->getSize());

        $issue->loadMissing('project');
        $path = $this->directory($issue).'/'.$this->filename($file->getClientOriginalName());
        $this->files()->putFileAs($this->directory($issue), $file, basename($path));

        $attachment = $issue->attachments()->create([
            'comment_id' => $comment?->id,
            'user_id' => $actor->id,
            'disk' => $this->diskName(),
            'path' => $path,
            'original_name' => $this->displayName($file->getClientOriginalName()),
            'mime' => $mime,
            'size' => $file->getSize(),
            'download_status' => 'stored',
        ]);

        $this->activity->onIssue(
            $actor,
            $issue,
            'attachment',
            $actor->name.' uploaded '.$attachment->original_name.'.',
        );
        $this->live->issue($actor, $issue, 'attachment.created');

        return $attachment;
    }

    /**
     * Image pasted into an editor before its issue or comment is saved. claim() links it later.
     * ponytail: unclaimed uploads (editor closed without saving) stay on disk; add a scheduled prune if storage matters.
     */
    public function storeImage(User $actor, UploadedFile $file): Attachment
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $this->assertAllowed($mime, $file->getClientOriginalExtension(), $file->getSize());

        $directory = 'attachments/inline/'.$actor->id;
        $path = $directory.'/'.$this->filename($file->getClientOriginalName());
        $this->files()->putFileAs($directory, $file, basename($path));

        return Attachment::query()->create([
            'user_id' => $actor->id,
            'disk' => $this->diskName(),
            'path' => $path,
            'original_name' => $this->displayName($file->getClientOriginalName()),
            'mime' => $mime,
            'size' => $file->getSize(),
            'download_status' => 'stored',
        ]);
    }

    /**
     * Link the actor's unclaimed images referenced in $html to the issue (and comment).
     */
    public function claim(User $actor, Issue $issue, ?string $html, ?Comment $comment = null): void
    {
        if (! $html || ! preg_match_all('#/attachments/(\d+)#', $html, $matches)) {
            return;
        }

        Attachment::query()
            ->whereIn('id', array_map('intval', $matches[1]))
            ->whereNull('issue_id')
            ->where('user_id', $actor->id)
            ->update(['issue_id' => $issue->id, 'comment_id' => $comment?->id]);
    }

    /**
     * @param  array{status: string, path?: string, mime?: string, size?: int, error?: string, source_url?: string}  $result
     */
    public function fromImport(Issue $issue, string $originalName, array $result, ?string $trelloId, ?User $actor, ?\DateTimeInterface $at = null): Attachment
    {
        $attachment = new Attachment([
            'issue_id' => $issue->id,
            'user_id' => $actor?->id,
            'disk' => $this->diskName(),
            'path' => $result['path'] ?? null,
            'original_name' => $this->displayName($originalName),
            'mime' => $result['mime'] ?? null,
            'size' => $result['size'] ?? null,
            'source_url' => $result['source_url'] ?? null,
            'trello_attachment_id' => $trelloId,
            'download_status' => $result['status'],
            'download_error' => $result['error'] ?? null,
        ]);

        if ($at) {
            $attachment->created_at = $at;
            $attachment->updated_at = $at;
        }

        $attachment->save();

        return $attachment;
    }

    public function delete(User $actor, Attachment $attachment): void
    {
        if ($attachment->path) {
            Storage::disk($attachment->disk)->delete($attachment->path);
        }

        $issue = $attachment->loadMissing('issue')->issue;
        $name = $attachment->original_name;
        $attachment->delete();
        $this->activity->onIssue($actor, $issue, 'attachment', $actor->name.' removed '.$name.'.');
        $this->live->issue($actor, $issue, 'attachment.deleted');
    }

    public function inlineResponse(Attachment $attachment): Response
    {
        $disk = Storage::disk($attachment->disk);
        abort_unless($attachment->path && $disk->exists($attachment->path), 404);

        $mime = $attachment->mime ?: 'application/octet-stream';
        $inline = str_starts_with($mime, 'image/') || $mime === 'application/pdf';

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }

    /**
     * @return array{status: string, path?: string, mime?: string, size?: int, error?: string}
     */
    public function storeBytes(Issue $issue, string $originalName, string $contents, ?string $reportedMime = null): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($tmp, $contents);

        try {
            $size = filesize($tmp) ?: 0;
            $mime = mime_content_type($tmp) ?: ($reportedMime ?: 'application/octet-stream');
            $extension = pathinfo($originalName, PATHINFO_EXTENSION) ?: '';
            $this->assertAllowed($mime, $extension, $size);

            $issue->loadMissing('project');
            $filename = $this->filename($originalName);
            $path = $this->directory($issue).'/'.$filename;
            $this->files()->put($path, $contents);

            return [
                'status' => 'stored',
                'path' => $path,
                'mime' => $mime,
                'size' => $size,
            ];
        } catch (ValidationException $e) {
            return [
                'status' => 'failed',
                'error' => collect($e->errors())->flatten()->first() ?? 'File was rejected.',
            ];
        } finally {
            @unlink($tmp);
        }
    }

    public function assertAllowed(string $mime, string $extension, int $size): void
    {
        $max = (int) config('tracker.attachments.max_kb') * 1024;
        $allowedMimes = config('tracker.attachments.mimes');
        $allowedExt = config('tracker.attachments.extensions');
        $extension = strtolower($extension);

        if ($size < 1 || $size > $max) {
            throw ValidationException::withMessages([
                'file' => 'File must be between 1 byte and '.config('tracker.attachments.max_kb').' KB.',
            ]);
        }

        if (! in_array($mime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'file' => 'This file type is not allowed.',
            ]);
        }

        if ($extension !== '' && ! in_array($extension, $allowedExt, true)) {
            throw ValidationException::withMessages([
                'file' => 'This file extension is not allowed.',
            ]);
        }
    }

    private function diskName(): string
    {
        return (string) config('tracker.attachments.disk', 'local');
    }

    private function files(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    private function directory(Issue $issue): string
    {
        return 'attachments/'.$issue->project->prefix.'/'.$issue->number;
    }

    private function filename(string $original): string
    {
        $base = pathinfo($original, PATHINFO_FILENAME);
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $slug = Str::slug($base) ?: 'file';
        $suffix = $extension !== '' ? '.'.$extension : '';

        return Str::uuid()->toString().'-'.$slug.$suffix;
    }

    private function displayName(string $original): string
    {
        $name = basename(str_replace('\\', '/', $original));
        $name = preg_replace('/[^\p{L}\p{N}\s._-]/u', '', $name) ?? 'file';

        return trim($name) !== '' ? trim($name) : 'file';
    }
}
