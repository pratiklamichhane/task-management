<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Issue;
use App\Services\CommentWriter;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function store(Request $request, Issue $issue, CommentWriter $writer)
    {
        $this->authorize('update', $issue);
        $data = $request->validate(['body' => ['required', 'string', 'max:20000']]);
        $writer->create($request->user(), $issue, $data['body']);

        return back();
    }

    public function update(Request $request, Comment $comment, CommentWriter $writer)
    {
        $this->authorize('update', $comment);
        $data = $request->validate(['body' => ['required', 'string', 'max:20000']]);
        $writer->update($request->user(), $comment, $data['body']);

        return back();
    }

    public function destroy(Request $request, Comment $comment, CommentWriter $writer)
    {
        $this->authorize('delete', $comment);
        $writer->delete($request->user(), $comment);

        return back();
    }
}
