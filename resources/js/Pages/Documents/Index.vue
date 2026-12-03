<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { fmtDate, fmtDateTime } from '@/formatters/date.js';
import { rowClick } from '@/composables/useRowLink.js';

defineOptions({ layout: AppLayout });

const props = defineProps({
  documents: { type: Array, required: true },
  clients:   { type: Array, required: true },
  filters:   { type: Object, required: true },
});

const client = ref(props.filters.client ?? '');
function setClient() {
  router.get('/documents', { client: client.value || undefined }, { preserveState: true, preserveScroll: true });
}

const newHref = computed(() => (props.filters.client ? `/documents/new?client=${props.filters.client}` : '/documents/new'));
function plural(n, one, many) { return `${n} ${n === 1 ? one : many}`; }
</script>

<template>
  <Head title="Documents" />

  <div class="page-head">
    <div>
      <div class="crumb">Documents · {{ plural(documents.length, 'document', 'documents') }}</div>
      <h1 class="page-title">Documents</h1>
    </div>
    <div class="page-actions">
      <Link :href="newHref" class="btn primary">+ New document</Link>
    </div>
  </div>

  <div v-if="clients.length > 1" class="filter-row">
    <label class="documents-filter">
      <span class="dim">Client</span>
      <select v-model="client" class="select" aria-label="Filter by client" @change="setClient">
        <option value="">All clients</option>
        <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.name }}</option>
      </select>
    </label>
  </div>

  <div class="table-wrap">
    <table class="table table--docs documents-table">
      <thead>
        <tr>
          <th class="pad-l">Title</th>
          <th style="width: 200px">Client</th>
          <th style="width: 200px">Project</th>
          <th class="num" style="width: 110px">Date</th>
          <th class="num pad-r is-sorted" style="width: 150px">Edited ↓</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="doc in documents" :key="doc.id" class="is-clickable" @click="rowClick($event, `/documents/${doc.id}`)">
          <td class="pad-l subject">
            <Link :href="`/documents/${doc.id}`" class="row-link">{{ doc.title }}</Link>
          </td>
          <td class="trunc" :title="doc.client.name">{{ doc.client.name }}</td>
          <td class="trunc" :class="{ dim: !doc.project }">{{ doc.project?.name ?? '—' }}</td>
          <td class="num">{{ fmtDate(doc.dated_on) }}</td>
          <td class="num pad-r dim">{{ fmtDateTime(doc.updated_at, { short: true }) }}</td>
        </tr>
        <tr v-if="documents.length === 0">
          <td colspan="5" class="is-empty">
            No documents yet. <Link :href="newHref" class="link-ink">Write the first one</Link>.
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
