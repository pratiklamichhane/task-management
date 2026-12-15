<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('workspace_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['team_id', 'user_id']);
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('prefix', 12);
            $table->text('description')->nullable();
            $table->string('icon', 16)->default('•');
            $table->string('color', 16)->default('#5e6ad2');
            $table->string('status')->default('active');
            $table->foreignId('lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();
            $table->string('trello_board_id')->nullable()->unique();
            $table->string('trello_url')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'prefix']);
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['project_id', 'user_id']);
        });

        Schema::create('project_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
        });

        Schema::create('issue_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category');
            $table->string('color', 16)->default('#6e7781');
            $table->unsignedInteger('position');
            $table->string('trello_list_id')->nullable()->index();
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('issue_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 16)->default('#6e7781');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 16)->default('#6e7781');
            $table->string('trello_label_id')->nullable()->unique();
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('identifier');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('status_id')->constrained('issue_statuses')->restrictOnDelete();
            $table->string('priority')->default('none');
            $table->foreignId('category_id')->nullable()->constrained('issue_categories')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('issues')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->double('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->string('trello_card_id')->nullable()->unique();
            $table->string('trello_board_id')->nullable()->index();
            $table->text('trello_url')->nullable();
            $table->text('trello_short_url')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['project_id', 'number']);
            $table->unique('identifier');
            $table->index(['workspace_id', 'status_id']);
            $table->index('assignee_id');
            $table->index(['project_id', 'position']);
        });

        Schema::create('issue_identifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->string('identifier')->unique();
            $table->timestamps();
        });

        Schema::create('issue_label', function (Blueprint $table) {
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->primary(['issue_id', 'label_id']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->string('trello_action_id')->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['issue_id', 'created_at']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk')->default('local');
            $table->string('path')->nullable();
            $table->string('original_name');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->text('source_url')->nullable();
            $table->string('trello_attachment_id')->nullable()->unique();
            $table->string('download_status');
            $table->text('download_error')->nullable();
            $table->timestamps();
            $table->index('issue_id');
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issue_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('release_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->text('body');
            $table->json('meta')->nullable();
            $table->string('trello_action_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['issue_id', 'created_at']);
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('issue_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_issue_id')->constrained('issues')->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['issue_id', 'related_issue_id', 'type']);
        });

        Schema::create('checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedInteger('position')->default(0);
            $table->string('trello_checklist_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_id')->constrained()->cascadeOnDelete();
            $table->string('content');
            $table->boolean('completed')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trello_item_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('version');
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('planned');
            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'version']);
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreign('release_id')->references('id')->on('releases')->nullOnDelete();
        });

        Schema::create('release_issue', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issue_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('layout')->default('list');
            $table->json('filters');
            $table->timestamps();
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role');
            $table->string('token', 80)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('import_records', function (Blueprint $table) {
            $table->id();
            $table->string('source');
            $table->string('source_type');
            $table->string('source_id');
            $table->string('status');
            $table->nullableMorphs('local');
            $table->text('message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['source', 'source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_records');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('saved_views');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('release_issue');
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['release_id']);
        });
        Schema::dropIfExists('releases');
        Schema::dropIfExists('checklist_items');
        Schema::dropIfExists('checklists');
        Schema::dropIfExists('issue_relations');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('issue_label');
        Schema::dropIfExists('issue_identifiers');
        Schema::dropIfExists('issues');
        Schema::dropIfExists('labels');
        Schema::dropIfExists('issue_categories');
        Schema::dropIfExists('issue_statuses');
        Schema::dropIfExists('project_sequences');
        Schema::dropIfExists('project_user');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('team_user');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('workspace_members');
        Schema::dropIfExists('workspaces');
    }
};
