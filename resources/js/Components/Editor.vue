<script setup>
import { useEditor, EditorContent } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';

const props = defineProps({
    modelValue: { type: String, default: '' },
    initialHtml: { type: String, default: '' },
    placeholder: { type: String, default: 'Add description…' },
});

const emit = defineEmits(['update:modelValue']);

// shortcut: edited descriptions are stored as HTML, so tables in imported markdown are dropped once someone saves an edit

function startingHtml() {
    const current = props.modelValue || '';
    if (/<(p|ul|ol|h[1-3]|blockquote|pre)\b/i.test(current)) return current;
    return props.initialHtml || current || '';
}

const editor = useEditor({
    content: startingHtml(),
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            link: { openOnClick: false, autolink: true },
        }),
        Placeholder.configure({ placeholder: props.placeholder }),
    ],
    editorProps: {
        attributes: { class: 'md' },
    },
    onUpdate: ({ editor: current }) => {
        const html = current.getHTML();
        emit('update:modelValue', html === '<p></p>' ? '' : html);
    },
});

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
        </div>
        <EditorContent :editor="editor" />
    </div>
</template>
