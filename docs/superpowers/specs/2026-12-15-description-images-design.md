# Images in issue descriptions and comments

## Why
Bug reports need screenshots inline. Today the editor has no image support and the
new-issue modal cannot attach files because the issue does not exist yet.

## Goals
- Image button (multi-select), paste, and drag-drop in the shared `Editor.vue`
  (new-issue modal, issue description, comments).
- Multiple images per description.

## Non-goals
- Resizing/captions, non-image files inline, cleanup of abandoned uploads.

## Approaches
1. **Unlinked upload, claim on save (picked).** `POST /images` stores an attachment
   with `issue_id = null`; editor inserts `<img src="/attachments/{id}">`. Saving an
   issue/comment links the uploader's unclaimed images to that issue.
   Works in the new-issue modal; access ends up project-scoped.
2. Hold files client-side until the issue exists, upload after create. More JS state,
   breaks paste-then-reload, only helps the modal.
3. Base64 `data:` images in the HTML. Bloats rows, sanitizer already blocks `data:`.

## Design
- Migration: `attachments.issue_id` nullable.
- `AttachmentStore::storeImage(User, UploadedFile)` and
  `AttachmentStore::claim(User, Issue, ?string $html, ?Comment)`; claim runs in
  `IssueWriter::create/update` and `CommentWriter::create/update`.
- `AttachmentPolicy::view`: unlinked → same workspace as the uploader.
- Sanitizer: allow `<img>` only with `src="/attachments/{id}"` (relative), rebuilt
  with no other attributes. `isRichHtml` recognises `<img>`.
- Frontend: `@tiptap/extension-image` (new dependency), fetch upload with the
  XSRF cookie pattern from `IssuePick.vue`, "Uploading N…" indicator.

## Known ceiling
Unclaimed uploads stay on disk (`ponytail:` note in code); add a scheduled prune if
storage matters.
