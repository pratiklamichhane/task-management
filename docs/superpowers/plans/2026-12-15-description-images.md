# Images in descriptions — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Upload/paste/drop multiple images into the issue description and comment editor.
**Architecture:** Unlinked image attachments (`issue_id` null) uploaded via `POST /images`, claimed by the issue on save; sanitizer allows only local attachment `<img>`.
**Tech Stack:** Laravel 13, Inertia v3 + Vue 3, Tiptap 3.
**Spec:** `docs/superpowers/specs/2026-12-15-description-images-design.md`

## Global Constraints
- Image types: png, jpg, jpeg, webp, gif. Size cap: `tracker.attachments.max_kb`.
- Route throttled with existing `throttle:uploads`.
- Allowed `<img>` src: exactly `/attachments/{digits}`.

## Review Focus
- Paste of non-image clipboard content → editor's normal paste, no upload.
- Image in a project the viewer can't see, after claim → 403.
- `<img src="https://evil/x.png" onerror=…>` in saved HTML → stripped.
- Description that is only an image → still renders (rich-HTML detection).
- Another user's unclaimed image id pasted into my description → not claimed.

---

### Task 1: Backend upload, claim, view policy, sanitizer
**Files:** migration `database/migrations/2026_12_15_000000_make_attachment_issue_nullable.php`;
`app/Services/AttachmentStore.php`, `app/Policies/AttachmentPolicy.php`, `app/Services/Markdown.php`,
`app/Services/IssueWriter.php`, `app/Services/CommentWriter.php`, `app/Http/Controllers/AttachmentController.php`,
`routes/web.php`; Test: `tests/Feature/DescriptionImageTest.php`

**Produces:** `POST /images` (name `images.store`, field `image`) → JSON `{id:int, url:string}`;
`AttachmentStore::storeImage(User, UploadedFile): Attachment`;
`AttachmentStore::claim(User, Issue, ?string $html, ?Comment = null): void`.

- [ ] Tests: upload returns url and unlinked row; non-image rejected 422; member creating issue with that `<img>` claims it (issue_id set); outsider-project member gets 403 viewing after claim; other user's image not claimed; sanitizer strips external img and keeps `/attachments/N`; image-only description renders `<img`.
- [ ] Run → fail. Implement. Run → pass. Commit.

### Task 2: Editor
**Files:** `resources/js/Components/Editor.vue`, `resources/css/app.css`, `package.json`
- [ ] `npm i @tiptap/extension-image`; Image button (hidden multi file input), `handlePaste`/`handleDrop` for image files, "Uploading N…" indicator, alert on failure; `.md img { max-width: 100% }`.
- [ ] `npm run build`; verify in browser at task-management.test. Commit.
