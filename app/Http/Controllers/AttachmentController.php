<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Issue;
use App\Models\User;
use App\Services\AttachmentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function store(Request $request, Issue $issue, AttachmentStore $store)
    {
        $this->authorize('update', $issue);
        $max = (int) config('tracker.attachments.max_kb');
        $extensions = implode(',', config('tracker.attachments.extensions'));
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$max, 'extensions:'.$extensions],
        ]);

        $store->storeUpload($request->user(), $issue, $data['file']);

        return back();
    }

    public function storeImage(Request $request, AttachmentStore $store)
    {
        $data = $request->validate([
            'image' => ['required', 'file', 'max:'.(int) config('tracker.attachments.max_kb'), 'mimes:png,jpg,jpeg,webp,gif'],
        ]);

        $attachment = $store->storeImage($request->user(), $data['image']);

        return response()->json([
            'id' => $attachment->id,
            'url' => route('attachments.show', $attachment, false),
        ], 201);
    }

    public function show(Request $request, Attachment $attachment, AttachmentStore $store)
    {
        $this->authorize('view', $attachment);

        return $store->inlineResponse($attachment);
    }

    public function destroy(Request $request, Attachment $attachment, AttachmentStore $store)
    {
        $this->authorize('delete', $attachment);
        $store->delete($request->user(), $attachment);

        return back();
    }

    public function avatar(Request $request, User $user)
    {
        $viewer = $request->user();
        abort_unless($viewer && $viewer->workspace()?->id === $user->workspace()?->id, 403);
        $disk = Storage::disk(config('tracker.attachments.disk'));
        abort_unless($user->avatar_path && $disk->exists($user->avatar_path), 404);

        return $disk->response($user->avatar_path, basename($user->avatar_path), [
            'Content-Type' => $disk->mimeType($user->avatar_path) ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
