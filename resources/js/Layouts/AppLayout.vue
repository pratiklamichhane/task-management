<script setup>
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Avatar from '../Components/Avatar.vue';
import Editor from '../Components/Editor.vue';
import Icon from '../Components/Icon.vue';
import MenuSelect from '../Components/MenuSelect.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const commandOpen = ref(false);
const createOpen = ref(false);
const helpOpen = ref(false);
const moreOpen = ref(false);
const accountOpen = ref(false);
const logoutOpen = ref(false);
const accountRoot = ref(null);
const query = ref('');
const results = ref(null);
const createMore = ref(false);
const editorKey = ref(0);
let chord = null;
let chordTimer = null;
let searchTimer = null;

const form = useForm({
    title: '',
    description: '',
    project_id: '',
    status_id: '',
    priority: 'none',
    assignee_id: '',
    label_ids: [],
});

const projectName = computed(() => page.props.navProjects?.find((item) => String(item.id) === String(form.project_id))?.name || 'Project');
const statusColor = computed(() => page.props.statuses?.find((item) => String(item.id) === String(form.status_id))?.color);
const statusOptions = computed(() => (page.props.statuses || []).map((status) => ({ value: status.id, label: status.name, color: status.color })));
const priorityOptions = computed(() => (page.props.priorities || []).map((priority) => ({ value: priority.value, label: priority.label })));
const assigneeOptions = computed(() => [
    { value: '', label: 'Assignee' },
    ...(page.props.people || []).map((member) => ({ value: member.id, label: member.name, person: true, initials: member.initials })),
]);
const projectOptions = computed(() => (page.props.navProjects || []).map((project) => ({ value: project.id, label: project.name, color: project.color })));

watch(createOpen, (open) => {
    if (!open) return;
    const projects = page.props.navProjects || [];
    const statuses = page.props.statuses || [];
    form.project_id = form.project_id || projects[0]?.id || '';
    form.status_id = form.status_id || statuses.find((status) => status.name === 'Todo')?.id || statuses[0]?.id || '';
});

watch(query, (value) => {
    clearTimeout(searchTimer);
    if (!commandOpen.value) return;
    searchTimer = setTimeout(async () => {
        if (!value.trim()) {
            results.value = null;
            return;
        }
        const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
        const response = await fetch(`/search?q=${encodeURIComponent(value)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
        });
        results.value = response.ok ? await response.json() : null;
    }, 120);
});

function closeTop() {
    if (helpOpen.value) helpOpen.value = false;
    else if (createOpen.value) createOpen.value = false;
    else if (commandOpen.value) commandOpen.value = false;
    else moreOpen.value = false;
}

function onKey(event) {
    const tag = document.activeElement?.tagName;
    const typing = tag === 'INPUT' || tag === 'TEXTAREA' || document.activeElement?.isContentEditable;
    if (event.key === 'Escape') {
        closeTop();
        return;
    }
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        commandOpen.value = true;
        return;
    }
    if (typing) return;
    const key = event.key.toLowerCase();
    if (chord === 'g') {
        clearTimeout(chordTimer);
        chord = null;
        if (key === 'i') router.visit('/issues');
        if (key === 'p') router.visit('/projects');
        if (key === 'r') router.visit('/releases');
        return;
    }
    if (key === 'g') {
        chord = 'g';
        chordTimer = setTimeout(() => { chord = null; }, 800);
        return;
    }
    if (key === 'c') {
        event.preventDefault();
        createOpen.value = true;
    }
    if (key === '/') {
        event.preventDefault();
        commandOpen.value = true;
    }
    if (event.key === '?') helpOpen.value = true;
}

function submitIssue() {
    form.transform((data) => ({
        ...data,
        assignee_id: data.assignee_id || null,
        description: data.description || null,
        label_ids: data.label_ids || [],
    })).post('/issues', {
        onSuccess: () => {
            const keep = {
                project_id: form.project_id,
                status_id: form.status_id,
                priority: form.priority,
                assignee_id: form.assignee_id,
            };
            form.reset();
            form.project_id = keep.project_id;
            form.status_id = keep.status_id;
            form.priority = keep.priority;
            form.assignee_id = keep.assignee_id;
            form.label_ids = [];
            editorKey.value += 1;
            if (!createMore.value) createOpen.value = false;
        },
    });
}

function toggleTheme() {
    const root = document.documentElement;
    const dark = root.classList.toggle('dark');
    localStorage.setItem('theme', dark ? 'dark' : 'light');
}

function go(url) {
    commandOpen.value = false;
    moreOpen.value = false;
    query.value = '';
    router.visit(url);
}

async function connectLive() {
    const reverb = page.props.reverb;
    const workspaceId = page.props.workspace?.id;
    if (!reverb?.key || !workspaceId || !user.value) return;
    const [{ default: Echo }, { default: Pusher }] = await Promise.all([
        import('laravel-echo'),
        import('pusher-js'),
    ]);
    window.Pusher = Pusher;
    const echo = new Echo({
        broadcaster: 'reverb',
        key: reverb.key,
        wsHost: reverb.host,
        wsPort: reverb.port,
        wssPort: reverb.port,
        forceTLS: reverb.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });
    echo.private(`workspace.${workspaceId}`).listen('.workspace.updated', (event) => {
        if (event.actor_id === user.value.id) return;
        router.reload({ preserveScroll: true, preserveState: true });
    });
}

function askLogout() {
    accountOpen.value = false;
    moreOpen.value = false;
    logoutOpen.value = true;
}

function onAccountPointer(event) {
    if (accountRoot.value && !accountRoot.value.contains(event.target)) accountOpen.value = false;
}

onMounted(() => {
    window.addEventListener('keydown', onKey);
    document.addEventListener('pointerdown', onAccountPointer);
    connectLive().catch(() => {});
});
onUnmounted(() => {
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('pointerdown', onAccountPointer);
});
provide('openCreate', () => { createOpen.value = true; });

const links = [
    { label: 'Inbox', href: '/inbox', icon: 'inbox' },
    { label: 'My issues', href: '/my-issues', icon: 'user' },
    { label: 'Issues', href: '/issues', icon: 'issues' },
    { label: 'Board', href: '/board', icon: 'board' },
];

const secondary = [
    { label: 'Projects', href: '/projects', icon: 'project' },
    { label: 'Releases', href: '/releases', icon: 'release' },
    { label: 'Activity', href: '/activity', icon: 'activity' },
    { label: 'Members', href: '/members', icon: 'members' },
    { label: 'Teams', href: '/teams', icon: 'team' },
    { label: 'Settings', href: '/settings', icon: 'settings' },
];

function active(href) {
    const path = page.url.split('?')[0];
    if (href === '/issues') return path === '/issues' || /^\/issues\/[A-Z]/.test(path);
    if (href === '/board') return path === '/board' || path.endsWith('/board');
    if (href === '/inbox') return path === '/inbox';
    return path === href || path.startsWith(`${href}/`);
}
</script>

<template>
    <div class="shell">
        <aside class="sidebar">
            <div class="flex items-center gap-2 px-3 py-3">
                <span class="workspace-mark"><img src="/brand/mark.png" alt=""></span>
                <div class="min-w-0 flex-1">
                    <div class="truncate font-medium">{{ page.props.workspace?.name || 'Pixel Loop' }}</div>
                </div>
                <button class="icon-btn" type="button" title="Search" @click="commandOpen = true"><Icon name="search" /></button>
            </div>
            <nav class="flex flex-col gap-0.5 px-2">
                <Link v-for="item in links" :key="item.href" :href="item.href" class="nav-link" :class="{ active: active(item.href) }">
                    <Icon :name="item.icon" />
                    <span>{{ item.label }}</span>
                    <span v-if="item.href === '/inbox' && page.props.unread" class="badge ml-auto">{{ page.props.unread }}</span>
                </Link>
            </nav>
            <div class="nav-label">Projects</div>
            <div class="flex flex-col gap-0.5 px-2">
                <Link v-for="project in page.props.navProjects" :key="project.id" :href="`/projects/${project.prefix}`" class="nav-link" :class="{ active: page.url.startsWith(`/projects/${project.prefix}`) }">
                    <span class="dot" :style="{ '--c': project.color }" />
                    <span class="truncate">{{ project.name }}</span>
                    <span class="id ml-auto">{{ project.prefix }}</span>
                </Link>
            </div>
            <div class="nav-label">Views</div>
            <div class="flex flex-col gap-0.5 px-2">
                <Link href="/issues/by-release" class="nav-link" :class="{ active: active('/issues/by-release') }">
                    <Icon name="view" /> By release
                </Link>
                <Link v-for="view in page.props.savedViews" :key="view.id" :href="(view.layout === 'board' ? '/board' : '/issues') + '?' + new URLSearchParams(view.filters).toString()" class="nav-link">
                    <Icon name="filter" />
                    <span class="truncate">{{ view.name }}</span>
                </Link>
            </div>
            <div class="mt-auto flex flex-col gap-0.5 p-2">
                <Link v-for="item in secondary" :key="item.href" :href="item.href" class="nav-link" :class="{ active: active(item.href) }">
                    <Icon :name="item.icon" /> {{ item.label }}
                </Link>
                <button class="nav-link text-left" type="button" @click="toggleTheme"><Icon name="sun" /> Theme</button>
                <div ref="accountRoot" class="account" :class="{ open: accountOpen }">
                    <button class="account-btn" type="button" @click="accountOpen = !accountOpen">
                        <Avatar :user="user" :size="24" />
                        <span class="min-w-0">
                            <span class="block truncate">{{ user?.name }}</span>
                            <span class="block text-[11px] capitalize text-muted">{{ user?.role }}</span>
                        </span>
                    </button>
                    <div v-if="accountOpen" class="account-menu">
                        <button class="menu-option" type="button" @click="askLogout">Sign out</button>
                    </div>
                </div>
            </div>
        </aside>

        <div class="main">
            <header class="topbar">
                <button class="btn flex-1 justify-start text-muted md:max-w-md" type="button" @click="commandOpen = true">
                    <Icon name="search" /> Search or jump…
                    <span class="ml-auto hidden text-[11px] sm:inline">/</span>
                </button>
                <button class="new-issue btn-primary btn" type="button" @click="createOpen = true"><Icon name="plus" /> New issue</button>
            </header>
            <div v-if="page.props.flash?.success" class="border-b border-line bg-accent-soft px-4 py-2 text-ink">{{ page.props.flash.success }}</div>
            <div class="content">
                <slot />
            </div>
        </div>

        <nav class="tabbar">
            <Link href="/inbox" :class="{ on: active('/inbox') }"><Icon name="inbox" /><span>Inbox</span></Link>
            <Link href="/issues" :class="{ on: active('/issues') }"><Icon name="issues" /><span>Issues</span></Link>
            <button type="button" class="tab-add" @click="createOpen = true"><Icon name="plus" :size="20" /></button>
            <Link href="/board" :class="{ on: active('/board') }"><Icon name="board" /><span>Board</span></Link>
            <button type="button" :class="{ on: moreOpen }" @click="moreOpen = true"><Icon name="more" /><span>More</span></button>
        </nav>

        <div v-if="moreOpen" class="sheet-backdrop" @click.self="moreOpen = false">
            <div class="sheet">
                <div class="sheet-handle" />
                <Link v-for="item in secondary" :key="item.href" :href="item.href" class="nav-link" @click="moreOpen = false">
                    <Icon :name="item.icon" /> {{ item.label }}
                </Link>
                <div class="nav-label">Projects</div>
                <Link v-for="project in page.props.navProjects" :key="project.id" :href="`/projects/${project.prefix}`" class="nav-link" @click="moreOpen = false">
                    <span class="dot" :style="{ '--c': project.color }" /> {{ project.name }}
                </Link>
                <button class="nav-link text-left" type="button" @click="toggleTheme"><Icon name="sun" /> Theme</button>
                <button class="nav-link text-left" type="button" @click="askLogout">Sign out</button>
            </div>
        </div>

        <div v-if="commandOpen" class="modal-backdrop" @click.self="commandOpen = false">
            <div class="modal">
                <input v-model="query" class="field border-0 border-b" placeholder="Search issues, projects, people…" autofocus>
                <div class="max-h-80 overflow-auto py-2">
                    <button v-for="item in [...links, ...secondary]" :key="item.href" class="nav-link mx-2 w-[calc(100%-16px)]" type="button" @click="go(item.href)">
                        <Icon :name="item.icon" /> Go to {{ item.label }}
                    </button>
                    <template v-if="results">
                        <button v-for="issue in results.issues" :key="issue.identifier" class="nav-link mx-2 w-[calc(100%-16px)]" type="button" @click="go('/issues/' + issue.identifier)">
                            <span class="id">{{ issue.identifier }}</span> {{ issue.title }}
                        </button>
                        <button v-for="project in results.projects" :key="project.prefix" class="nav-link mx-2" type="button" @click="go('/projects/' + project.prefix)">{{ project.prefix }} {{ project.name }}</button>
                        <button v-for="release in results.releases" :key="release.id" class="nav-link mx-2" type="button" @click="go('/releases/' + release.id)">{{ release.version }}</button>
                        <button v-for="member in results.members" :key="member.id" class="nav-link mx-2" type="button" @click="go('/members/' + member.username)">{{ member.name }}</button>
                    </template>
                </div>
            </div>
        </div>

        <div v-if="createOpen" class="modal-backdrop" @click.self="createOpen = false">
            <form class="modal create-modal" @submit.prevent="submitIssue">
                <div class="flex items-center gap-2 px-4 pt-3">
                    <span class="pill"><span class="dot" :style="{ '--c': statusColor }" /> {{ projectName }}</span>
                    <span class="text-muted">New issue</span>
                    <button class="icon-btn ml-auto" type="button" @click="createOpen = false"><Icon name="close" /></button>
                </div>
                <input v-model="form.title" class="create-title" placeholder="Issue title" required autofocus>
                <div class="create-editor">
                    <Editor :key="editorKey" v-model="form.description" placeholder="Add description…" />
                </div>
                <div class="chip-row">
                    <div class="chip">
                        <span class="dot" :style="{ '--c': statusColor }" />
                        <MenuSelect v-model="form.status_id" plain :options="statusOptions" placeholder="Status" />
                    </div>
                    <div class="chip">
                        <Icon name="priority" />
                        <MenuSelect v-model="form.priority" plain :options="priorityOptions" placeholder="Priority" />
                    </div>
                    <div class="chip">
                        <Icon name="user" />
                        <MenuSelect v-model="form.assignee_id" plain :options="assigneeOptions" placeholder="Assignee" />
                    </div>
                    <div class="chip">
                        <Icon name="project" />
                        <MenuSelect v-model="form.project_id" plain :options="projectOptions" placeholder="Project" />
                    </div>
                    <details class="chip-menu">
                        <summary class="chip"><Icon name="label" /> Labels</summary>
                        <div class="menu">
                            <label v-for="label in page.props.labels" :key="label.id" class="menu-item">
                                <input v-model="form.label_ids" type="checkbox" :value="label.id">
                                <span class="dot" :style="{ '--c': label.color }" /> {{ label.name }}
                            </label>
                            <p v-if="!page.props.labels?.length" class="px-2 py-2 text-muted">No labels yet.</p>
                        </div>
                    </details>
                </div>
                <p v-if="form.errors.title" class="px-4 text-red-500">{{ form.errors.title }}</p>
                <div class="create-foot">
                    <label class="create-more">
                        <input v-model="createMore" type="checkbox">
                        <span>Create more</span>
                    </label>
                    <button class="btn-primary btn ml-auto" type="submit" :disabled="form.processing">Create issue</button>
                </div>
            </form>
        </div>

        <div v-if="logoutOpen" class="modal-backdrop" @click.self="logoutOpen = false">
            <div class="modal p-4">
                <div class="font-medium">Sign out?</div>
                <p class="mt-1 text-muted">You will need to sign in again.</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button class="btn" type="button" @click="logoutOpen = false">Cancel</button>
                    <button class="btn-primary btn" type="button" @click="router.post('/logout')">Sign out</button>
                </div>
            </div>
        </div>

        <div v-if="helpOpen" class="modal-backdrop" @click.self="helpOpen = false">
            <div class="modal p-4">
                <div class="mb-2 font-medium">Keyboard</div>
                <div class="grid grid-cols-2 gap-y-1 text-muted">
                    <span><kbd>C</kbd> New issue</span>
                    <span><kbd>/</kbd> or <kbd>⌘K</kbd> Search</span>
                    <span><kbd>G</kbd> then <kbd>I</kbd> Issues</span>
                    <span><kbd>G</kbd> then <kbd>P</kbd> Projects</span>
                    <span><kbd>G</kbd> then <kbd>R</kbd> Releases</span>
                    <span><kbd>?</kbd> This help</span>
                    <span><kbd>Esc</kbd> Close</span>
                </div>
            </div>
        </div>
    </div>
    <Head />
</template>
