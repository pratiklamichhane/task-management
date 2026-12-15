<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import IssueDetail from '../../Components/IssueDetail.vue';

defineProps({ issue: Object, options: Object });
</script>

<template>
    <AppLayout>
        <Head :title="`${issue.identifier} ${issue.title}`" />
        <IssueDetail :issue="issue" :options="options" />
    </AppLayout>
</template>
