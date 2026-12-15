<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import Avatar from './Avatar.vue';
import Editor from './Editor.vue';
import Icon from './Icon.vue';
import IssuePick from './IssuePick.vue';
import MenuSelect from './MenuSelect.vue';

const props = defineProps({
    issue: Object,
    options: Object,
    embedded: { type: Boolean, default: false },
});

const title = ref(props.issue.title);
const editing = ref(false);
const dirty = ref(false);
const description = ref(props.issue.description || '');
const copied = ref(false);
const lightbox = ref(null);
const comment = useForm({ body: '' });
const relation = useForm({ identifier: '', type: 'related' });
const linkedTitle = ref('');
const checklist = useForm({ title: '', items: [''] });
const commentKey = ref(0);

function patch(fields) {
    router.patch(`/issues/${props.issue.identifier}`, fields, { preserveScroll: true });
}

function saveTitle() {
    if (title.value && title.value !== props.issue.title) patch({ title: title.value });
}

function saveDescription() {
    if (dirty.value) patch({ description: description.value || null });
    editing.value = false;
    dirty.value = false;
}

function copyLink() {
    navigator.clipboard.writeText(`${window.location.origin}/issues/${props.issue.identifier}`);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 1200);
}

function back() {
    if (props.embedded) {
        router.get('/inbox');
        return;
    }
    if (window.history.length > 1) window.history.back();
    else router.visit('/issues');
}

function upload(files) {
    const list = [...files].filter(Boolean);
    if (!list.length || !props.issue.can.update) return;
    list.forEach((file) => {
        const data = new FormData();
        data.append('file', file);
        router.post(`/issues/${props.issue.identifier}/attachments`, data, { preserveScroll: true, forceFormData: true });
    });
}

function clipboardImages(event) {
    const items = [...(event.clipboardData?.items || [])];
    const images = items
        .filter((item) => item.kind === 'file' && item.type.startsWith('image/'))
        .map((item) => item.getAsFile())
        .filter(Boolean);
    if (images.length) return images;
    return [...(event.clipboardData?.files || [])].filter((file) => file.type.startsWith('image/'));
}

function namedImage(file) {
    if (/\.[a-z0-9]+$/i.test(file.name || '')) return file;
    const ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
    return new File([file], `pasted-image.${ext}`, { type: file.type || 'image/png' });
}

function onPaste(event) {
    const files = clipboardImages(event);
    if (!files.length) return;
    event.preventDefault();
    event.stopPropagation();
    upload(files.map(namedImage));
}

function picked(event) {
    upload(event.target.files);
    event.target.value = '';
}

onMounted(() => window.addEventListener('paste', onPaste, true));
onBeforeUnmount(() => window.removeEventListener('paste', onPaste, true));

function sendComment() {
    comment.post(`/issues/${props.issue.identifier}/comments`, {
        preserveScroll: true,
        onSuccess: () => {
            comment.reset();
            commentKey.value += 1;
        },
    });
}

function onMarkdownImage(event) {
    const image = event.target.closest('.md img');
    if (image?.src) lightbox.value = image.src;
}

function onDescriptionClick(event) {
    if (event.target.closest('img, a')) return;
    if (props.issue.can.update) editing.value = true;
}

function priorityColor(value) {
    return { urgent: '#e5484d', high: '#f76b15', medium: '#f5a524', low: '#4ea7fc' }[value] || 'var(--color-muted)';
}
</script>

<template>
    <div class="issue-screen" @dragover.prevent @drop.prevent="upload($event.dataTransfer.files)">
        <div class="issue-main" @click="onMarkdownImage">
            <div class="mb-3 flex items-center gap-2 text-muted">
                <button class="btn-ghost btn issue-back" :class="{ 'mobile-back': embedded }" type="button" title="Back" @click="back"><Icon name="back" /> Back</button>
                <span v-if="!embedded" class="issue-back-sep" />
                <Link :href="`/projects/${issue.project.prefix}`" class="flex items-center gap-1 hover:text-ink">
                    <span class="dot" :style="{ '--c': issue.project.color }" />
                    {{ issue.project.name }}
                </Link>
                <span>/</span>
                <span class="id">{{ issue.identifier }}</span>
                <button class="btn-ghost btn ml-auto" type="button" @click="copyLink">{{ copied ? 'Copied' : 'Copy' }}</button>
                <a v-if="issue.trello_url" :href="issue.trello_url" class="btn-ghost btn" target="_blank" rel="noreferrer">Trello</a>
            </div>

            <input v-model="title" class="issue-title" :disabled="!issue.can.update" @blur="saveTitle" @keydown.enter.prevent="$event.target.blur()">

            <div v-if="!editing" class="doc md" @click="onDescriptionClick">
                <div v-if="issue.description_html" v-html="issue.description_html" />
                <p v-else class="text-muted">Add description…</p>
            </div>
            <div v-else class="mt-2">
                <Editor v-model="description" :initial-html="issue.description_html" placeholder="Add description…" @update:model-value="dirty = true" />
                <div class="mt-2 flex gap-2">
                    <button class="btn-primary btn" type="button" @click="saveDescription">Save</button>
                    <button class="btn" type="button" @click="editing = false">Cancel</button>
                </div>
            </div>

            <section v-if="issue.children.length || issue.parent || issue.can.update" class="mt-8">
                <h2 class="section-label">Sub-issues</h2>
                <div v-if="issue.parent" class="py-1">
                    Parent
                    <Link :href="`/issues/${issue.parent.identifier}`"><span class="id">{{ issue.parent.identifier }}</span> {{ issue.parent.title }}</Link>
                </div>
                <Link v-for="child in issue.children" :key="child.identifier" :href="`/issues/${child.identifier}`" class="sub-row">
                    <span class="id">{{ child.identifier }}</span>
                    <span class="truncate">{{ child.title }}</span>
                    <span class="text-muted">{{ child.status }}</span>
                </Link>
                <div v-if="issue.can.update" class="mt-2 flex gap-2">
                    <IssuePick
                        class="min-w-0 flex-1"
                        :model-value="issue.parent?.identifier || ''"
                        :label="issue.parent?.title || ''"
                        :except="issue.identifier"
                        placeholder="Search a parent issue"
                        @pick="patch({ parent_identifier: $event.identifier })"
                    />
                    <button v-if="issue.parent" class="btn shrink-0" type="button" @click="patch({ parent_identifier: null })">Clear</button>
                </div>
            </section>

            <section class="mt-8">
                <h2 class="section-label">Attachments</h2>
                <div v-if="issue.attachments.length" class="mt-2 grid gap-2 sm:grid-cols-2">
                    <figure v-for="file in issue.attachments" :key="file.id" class="card overflow-hidden p-2">
                        <button v-if="file.is_image" type="button" class="block w-full" @click="lightbox = file.url">
                            <img :src="file.url" :alt="file.name" class="mx-auto max-h-64 w-auto max-w-full rounded object-contain">
                        </button>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <a v-if="file.url" :href="file.url" class="truncate">{{ file.name }}</a>
                            <span v-else class="truncate">{{ file.name }}</span>
                            <button v-if="issue.can.update && file.status === 'stored'" class="btn-ghost btn" type="button" @click="router.delete(`/attachments/${file.id}`)">Remove</button>
                        </div>
                        <p v-if="file.status !== 'stored'" class="mt-1 text-[12px] text-red-500">{{ file.status }}: {{ file.error }}</p>
                    </figure>
                </div>
                <label v-if="issue.can.update" class="dropzone">
                    Paste an image, or upload
                    <input class="hidden" type="file" accept="image/*" multiple @change="picked">
                </label>
            </section>

            <section v-if="issue.checklists.length || issue.can.update" class="mt-8">
                <h2 class="section-label">Checklists</h2>
                <div v-for="list in issue.checklists" :key="list.id" class="mb-3">
                    <div class="mb-1 flex items-center justify-between">
                        <strong>{{ list.title }}</strong>
                        <button v-if="issue.can.update" class="btn-ghost btn" type="button" @click="router.delete(`/checklists/${list.id}`)">Delete</button>
                    </div>
                    <label v-for="item in list.items" :key="item.id" class="flex items-center gap-2 py-1">
                        <input type="checkbox" :checked="item.completed" @change="router.patch(`/checklist-items/${item.id}`, { completed: $event.target.checked }, { preserveScroll: true })">
                        <span :class="{ 'text-muted line-through': item.completed }">{{ item.content }}</span>
                    </label>
                </div>
                <form v-if="issue.can.update" class="flex gap-2" @submit.prevent="checklist.post(`/issues/${issue.identifier}/checklists`, { preserveScroll: true, onSuccess: () => checklist.reset() })">
                    <input v-model="checklist.title" class="field" placeholder="Checklist title" required>
                    <button class="btn" type="submit">Add</button>
                </form>
            </section>

            <section class="mt-8">
                <h2 class="section-label">Activity</h2>
                <div v-for="entry in issue.activity.filter(item => item.type !== 'comment')" :key="entry.id" class="activity-line">
                    <Avatar :user="entry.user" :size="18" />
                    <span>{{ entry.body }}</span>
                    <span class="ml-auto shrink-0 text-[11px]">{{ entry.created_human }}</span>
                </div>
                <article v-for="note in issue.comments" :key="'c' + note.id" class="comment">
                    <div class="mb-1 flex items-center gap-2">
                        <Avatar :user="note.user" />
                        <span class="font-medium">{{ note.user?.name || 'Unknown' }}</span>
                        <span class="text-[11px] text-muted" :title="note.created_at">{{ note.created_human }}</span>
                        <button v-if="note.can_edit" class="btn-ghost btn ml-auto" type="button" @click="router.delete(`/comments/${note.id}`)">Delete</button>
                    </div>
                    <div class="md" v-html="note.html" />
                </article>
                <form class="comment-box" @submit.prevent="sendComment">
                    <Editor :key="commentKey" v-model="comment.body" placeholder="Comment. Use @username to mention." />
                    <div class="mt-2 flex justify-end">
                        <button class="btn-primary btn" :disabled="comment.processing || !comment.body">Comment</button>
                    </div>
                </form>
            </section>
        </div>

        <aside class="issue-side">
            <div class="side-label">Properties</div>
            <div class="prop"><Icon name="status" /><label>Status</label>
                <MenuSelect plain :disabled="!issue.can.update" :model-value="issue.status?.id" :options="options.statuses.map((status) => ({ value: status.id, label: status.name, color: status.color }))" @update:model-value="patch({ status_id: Number($event) })" />
            </div>
            <div class="prop"><Icon name="priority" :style="{ color: priorityColor(issue.priority) }" /><label>Priority</label>
                <MenuSelect plain :disabled="!issue.can.update" :model-value="issue.priority" :options="options.priorities.map((priority) => ({ value: priority.value, label: priority.label }))" @update:model-value="patch({ priority: $event })" />
            </div>
            <div class="prop"><Icon name="user" /><label>Assignee</label>
                <MenuSelect plain :disabled="!issue.can.update" :model-value="issue.assignee?.id || ''" :options="[{ value: '', label: 'Unassigned' }, ...options.members.map((member) => ({ value: member.id, label: member.name, person: true, initials: member.initials }))]" @update:model-value="patch({ assignee_id: $event || null })" />
            </div>
            <div class="prop"><Icon name="label" /><label>Category</label>
                <MenuSelect plain :disabled="!issue.can.update" :model-value="issue.category?.id || ''" :options="[{ value: '', label: 'None' }, ...options.categories.map((category) => ({ value: category.id, label: category.name, color: category.color }))]" @update:model-value="patch({ category_id: $event || null })" />
            </div>
            <div class="prop"><Icon name="project" /><label>Project</label>
                <MenuSelect plain :disabled="!issue.can.update" :model-value="issue.project.id" :options="options.projects.map((project) => ({ value: project.id, label: project.name, color: project.color }))" @update:model-value="patch({ project_id: Number($event) })" />
            </div>
            <div class="prop"><Icon name="release" /><label>Release</label>
                <MenuSelect plain :disabled="!issue.can.update" :model-value="issue.release?.id || ''" placeholder="Set release" :options="[{ value: '', label: 'Set release' }, ...(options.project_releases || []).map((release) => ({ value: release.id, label: release.version }))]" @update:model-value="router.post(`/issues/${issue.identifier}/release`, { release_id: $event || null }, { preserveScroll: true })" />
            </div>
            <div class="prop"><Icon name="calendar" /><label>Due</label>
                <input class="field" type="date" :value="issue.due_date || ''" :disabled="!issue.can.update" @change="patch({ due_date: $event.target.value || null })">
            </div>
            <div class="prop"><Icon name="user" /><label>Reporter</label><span class="truncate">{{ issue.reporter?.name || 'Unknown' }}</span></div>

            <div class="side-label mt-4">Labels</div>
            <div class="flex flex-wrap gap-1">
                <button
                    v-for="label in options.labels"
                    :key="label.id"
                    class="pill"
                    type="button"
                    :class="{ 'bg-accent-soft text-ink': issue.labels.some(item => item.id === label.id) }"
                    :disabled="!issue.can.update"
                    @click="patch({ label_ids: issue.labels.some(item => item.id === label.id) ? issue.labels.filter(item => item.id !== label.id).map(item => item.id) : [...issue.labels.map(item => item.id), label.id] })"
                >
                    <span class="dot" :style="{ '--c': label.color }" />{{ label.name }}
                </button>
                <span v-if="!options.labels.length" class="text-muted">No labels yet.</span>
            </div>

            <div class="side-label mt-4">Related</div>
            <div v-for="link in issue.relations" :key="link.id + link.direction" class="related-row">
                <span class="text-muted">{{ link.type }}</span>
                <Link :href="`/issues/${link.identifier}`" class="min-w-0 truncate"><span class="id">{{ link.identifier }}</span> {{ link.title }}</Link>
                <button v-if="issue.can.update && link.direction === 'out'" class="btn-ghost btn" type="button" @click="router.delete(`/relations/${link.id}`)">
                    <Icon name="close" :size="12" />
                </button>
            </div>
            <form v-if="issue.can.update" class="mt-2 grid gap-2" @submit.prevent="relation.post(`/issues/${issue.identifier}/relations`, { preserveScroll: true, onSuccess: () => { relation.reset(); linkedTitle = ''; } })">
                <IssuePick v-model="relation.identifier" :label="linkedTitle" :except="issue.identifier" placeholder="Search an issue" @pick="linkedTitle = $event.title" />
                <div class="flex gap-2">
                    <MenuSelect v-model="relation.type" class="min-w-0 flex-1" :options="[{ value: 'related', label: 'Related' }, { value: 'blocks', label: 'Blocks' }, { value: 'duplicate', label: 'Duplicate' }]" />
                    <button class="btn shrink-0" :disabled="!relation.identifier">Link</button>
                </div>
            </form>
            <p v-if="relation.errors.identifier" class="mt-1 text-red-500">{{ relation.errors.identifier }}</p>

            <div class="mt-4 flex gap-2">
                <button class="btn" type="button" @click="patch({ archived: !issue.archived_at })">{{ issue.archived_at ? 'Restore' : 'Archive' }}</button>
                <button v-if="issue.can.delete" class="btn" type="button" @click="router.delete(`/issues/${issue.identifier}`)">Delete</button>
            </div>
        </aside>

        <div v-if="lightbox" class="modal-backdrop" @click="lightbox = null">
            <img :src="lightbox" alt="" class="max-h-[80vh] max-w-full rounded-lg">
        </div>
    </div>
</template>
