<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RelationController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeamController;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Comment;
use App\Models\Invitation;
use App\Models\IssueRelation;
use App\Models\SavedView;
use App\Models\Team;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login');
    Route::get('/invite/{token}', [InvitationController::class, 'show'])->name('invite.show');
    Route::post('/invite/{token}', [InvitationController::class, 'accept'])->name('invite.accept');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', fn () => redirect()->route('inbox'));

    Route::get('/inbox', [IssueController::class, 'inbox'])->name('inbox');
    Route::get('/my-issues', [IssueController::class, 'index'])->name('my-issues')->defaults('preset', 'mine');
    Route::get('/issues', [IssueController::class, 'index'])->name('issues.index');
    Route::get('/board', [IssueController::class, 'board'])->name('board');
    Route::get('/issues/by-release', [IssueController::class, 'byRelease'])->name('issues.by-release');
    Route::post('/issues', [IssueController::class, 'store'])->name('issues.store');
    Route::get('/issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
    Route::patch('/issues/{issue}', [IssueController::class, 'update'])->name('issues.update');
    Route::delete('/issues/{issue}', [IssueController::class, 'destroy'])->name('issues.destroy');

    Route::post('/issues/{issue}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::patch('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

    Route::post('/issues/{issue}/attachments', [AttachmentController::class, 'store'])->middleware('throttle:uploads')->name('attachments.store');
    Route::post('/images', [AttachmentController::class, 'storeImage'])->middleware('throttle:uploads')->name('images.store');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
    Route::get('/avatars/{user}', [AttachmentController::class, 'avatar'])->name('avatars.show');

    Route::post('/issues/{issue}/relations', [RelationController::class, 'store'])->name('relations.store');
    Route::delete('/relations/{relation}', [RelationController::class, 'destroy'])->name('relations.destroy');
    Route::post('/issues/{issue}/release', [ReleaseController::class, 'assign'])->name('issues.release');

    Route::post('/issues/{issue}/checklists', [ChecklistController::class, 'store'])->name('checklists.store');
    Route::patch('/checklist-items/{item}', [ChecklistController::class, 'toggle'])->name('checklist-items.update');
    Route::delete('/checklists/{checklist}', [ChecklistController::class, 'destroy'])->name('checklists.destroy');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [IssueController::class, 'project'])->name('projects.show');
    Route::get('/projects/{project}/board', [IssueController::class, 'board'])->name('projects.board');
    Route::patch('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::get('/releases', [ReleaseController::class, 'index'])->name('releases.index');
    Route::post('/releases', [ReleaseController::class, 'store'])->name('releases.store');
    Route::get('/releases/{release}', [ReleaseController::class, 'show'])->name('releases.show');
    Route::patch('/releases/{release}', [ReleaseController::class, 'update'])->name('releases.update');
    Route::post('/releases/{release}/publish', [ReleaseController::class, 'publish'])->name('releases.publish');
    Route::post('/releases/{release}/notes', [ReleaseController::class, 'notes'])->name('releases.notes');

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity');
    Route::get('/search', SearchController::class)->middleware('throttle:search')->name('search');
    Route::post('/notifications/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('/members', [MemberController::class, 'index'])->name('members.index');
    Route::get('/members/{member:username}', [MemberController::class, 'show'])->name('members.show');
    Route::patch('/members/{member:username}', [MemberController::class, 'update'])->name('members.update');

    Route::post('/invitations', [InvitationController::class, 'store'])->name('invitations.store');
    Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

    Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
    Route::patch('/teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    Route::delete('/teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/statuses', [SettingsController::class, 'storeStatus'])->name('settings.statuses.store');
    Route::post('/settings/statuses/order', [SettingsController::class, 'reorderStatuses'])->name('settings.statuses.order');
    Route::post('/settings/categories', [SettingsController::class, 'storeCategory'])->name('settings.categories.store');
    Route::patch('/settings/categories/{category}', [SettingsController::class, 'updateCategory'])->name('settings.categories.update');
    Route::post('/settings/labels', [SettingsController::class, 'storeLabel'])->name('settings.labels.store');
    Route::delete('/settings/labels/{label}', [SettingsController::class, 'destroyLabel'])->name('settings.labels.destroy');

    Route::post('/saved-views', [SavedViewController::class, 'store'])->name('saved-views.store');
    Route::delete('/saved-views/{savedView}', [SavedViewController::class, 'destroy'])->name('saved-views.destroy');
});

// Explicit bindings for parameters that are not the model name.
Route::model('comment', Comment::class);
Route::model('relation', IssueRelation::class);
Route::model('item', ChecklistItem::class);
Route::model('checklist', Checklist::class);
Route::model('invitation', Invitation::class);
Route::model('team', Team::class);
Route::model('savedView', SavedView::class);
