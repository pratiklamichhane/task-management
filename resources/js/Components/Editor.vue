<script setup>
import { useEditor, EditorContent } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';
import Image from '@tiptap/extension-image';
import { ref } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    initialHtml: { type: String, default: '' },
    placeholder: { type: String, default: 'Add description…' },
});

const emit = defineEmits(['update:modelValue']);

// shortcut: edited descriptions are stored as HTML, so tables in imported markdown are dropped once someone saves an edit

function startingHtml() {
    const current = props.modelValue || '';
    if (/<(p|ul|ol|h[1-3]|blockquote|pre|img)\b/i.test(current)) return current;
    return props.initialHtml || current || '';
}

// Same <img> in the saved HTML; in the editor each image gets a × that removes it.
const RemovableImage = Image.extend({
    addNodeView() {
        return ({ node, getPos, editor: current }) => {
            const dom = document.createElement('span');
            dom.className = 'editor-image';
            const img = document.createElement('img');
            img.src = node.attrs.src;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'editor-image-remove';
            remove.title = 'Remove image';
            remove.setAttribute('aria-label', 'Remove image');
            remove.textContent = '×';
            remove.addEventListener('mousedown', (event) => event.preventDefault());
            remove.addEventListener('click', () => {
                const pos = getPos();
                if (typeof pos === 'number') current.chain().focus().deleteRange({ from: pos, to: pos + node.nodeSize }).run();
            });
            dom.append(img, remove);
            return { dom };
        };
    },
});

const editor = useEditor({
    content: startingHtml(),
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            link: { openOnClick: false, autolink: true },
        }),
        Placeholder.configure({ placeholder: props.placeholder }),
        RemovableImage,
    ],
    editorProps: {
        attributes: { class: 'md' },
        handlePaste: (view, event) => insertImages(event.clipboardData?.files),
        handleDrop: (view, event, slice, moved) => {
            if (moved) return false;
            const pos = view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos;
            return insertImages(event.dataTransfer?.files, pos);
        },
    },
    onUpdate: ({ editor: current }) => {
        const html = current.getHTML();
        emit('update:modelValue', html === '<p></p>' ? '' : html);
    },
});

const uploading = ref(0);
const fileInput = ref(null);

async function uploadImage(file) {
    const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
    const body = new FormData();
    body.append('image', file);
    const response = await fetch('/images', {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
    });
    if (response.status === 413) throw new Error(`${file.name} is larger than the server's upload limit.`);
    const json = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(json.errors?.image?.[0] || json.message || `Upload failed (${response.status})`);
    return json.url;
}

// Returns true when it took the files, so the editor skips its own paste/drop handling.
function insertImages(fileList, pos) {
    const files = [...(fileList || [])].filter((file) => file.type.startsWith('image/'));
    if (!files.length) return false;

    uploading.value += files.length;
    Promise.allSettled(files.map(uploadImage)).then((results) => {
        uploading.value -= files.length;
        const nodes = results.filter((r) => r.status === 'fulfilled').map((r) => ({ type: 'image', attrs: { src: r.value } }));
        const failed = results.filter((r) => r.status === 'rejected');
        if (nodes.length && editor.value) {
            const chain = editor.value.chain().focus();
            (pos == null ? chain.insertContent(nodes) : chain.insertContentAt(pos, nodes)).run();
        }
        if (failed.length) window.alert(failed.map((r) => r.reason.message).join('\n'));
    });

    return true;
}

function pickImages(event) {
    insertImages(event.target.files);
    event.target.value = '';
}

function run(command) {
    command();
}

function setLink() {
    const previous = editor.value?.getAttributes('link').href || '';
    const url = window.prompt('Link URL', previous || 'https://');
    if (url === null || !editor.value) return;
    if (url === '') editor.value.chain().focus().unsetLink().run();
    else editor.value.chain().focus().setLink({ href: url }).run();
}

const tools = [
    { label: 'B', title: 'Bold', active: 'bold', run: () => editor.value.chain().focus().toggleBold().run() },
    { label: 'I', title: 'Italic', active: 'italic', run: () => editor.value.chain().focus().toggleItalic().run() },
    { label: 'S', title: 'Strike', active: 'strike', run: () => editor.value.chain().focus().toggleStrike().run() },
    { label: 'H', title: 'Heading', active: 'heading', run: () => editor.value.chain().focus().toggleHeading({ level: 2 }).run() },
    { label: '•', title: 'List', active: 'bulletList', run: () => editor.value.chain().focus().toggleBulletList().run() },
    { label: '1.', title: 'Numbered list', active: 'orderedList', run: () => editor.value.chain().focus().toggleOrderedList().run() },
    { label: '“', title: 'Quote', active: 'blockquote', run: () => editor.value.chain().focus().toggleBlockquote().run() },
    { label: '</>', title: 'Code', active: 'code', run: () => editor.value.chain().focus().toggleCode().run() },
];
</script>

<template>
    <div class="editor">
        <div class="editor-bar">
            <button
                v-for="tool in tools"
                :key="tool.title"
                type="button"
                class="editor-btn"
                :class="{ on: editor?.isActive(tool.active) }"
                :title="tool.title"
                @mousedown.prevent
                @click="run(tool.run)"
            >{{ tool.label }}</button>
            <span class="editor-sep" />
            <button type="button" class="editor-btn" title="Link" :class="{ on: editor?.isActive('link') }" @mousedown.prevent @click="setLink">Link</button>
            <button type="button" class="editor-btn" title="Add images (or paste / drop them)" @mousedown.prevent @click="fileInput.click()">Image</button>
            <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple hidden @change="pickImages" />
            <span v-if="uploading" class="editor-uploading">Uploading {{ uploading }}…</span>
        </div>
        <EditorContent :editor="editor" />
    </div>
</template>
