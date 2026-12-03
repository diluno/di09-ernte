<script setup>
// "Documents" block on the client and project pages: the latest documents,
// a link to start a new one for this client/project, and to the full list.
// Styles: resources/css/pages/documents.css (.documents-section).
import { Link } from '@inertiajs/vue3';
import { fmtDate, fmtDateTime } from '@/formatters/date.js';
import { rowClick } from '@/composables/useRowLink.js';

defineProps({
  documents:   { type: Array, required: true },
  total:       { type: Number, required: true },
  newHref:     { type: String, required: true },
  allHref:     { type: String, default: null },
  showProject: { type: Boolean, default: false },
});
</script>

<template>
  <section class="detail-section documents-section">
    <h2 class="section-title">
      Documents <span v-if="total" class="count">{{ total }}</span>
      <span class="documents-section__links">
        <Link v-if="allHref && total > documents.length" :href="allHref" class="link-ink">All {{ total }} →</Link>
        <Link :href="newHref" class="link-ink">+ New</Link>
      </span>
    </h2>
    <div v-if="documents.length" class="table-wrap detail-table">
      <table class="table table--docs">
        <thead>
          <tr>
            <th>Title</th>
            <th v-if="showProject" style="width: 180px">Project</th>
            <th class="num" style="width: 110px">Date</th>
            <th class="num" style="width: 130px">Edited</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="doc in documents" :key="doc.id" class="is-clickable" @click="rowClick($event, doc.url)">
            <td class="subject"><Link :href="doc.url" class="row-link">{{ doc.title }}</Link></td>
            <td v-if="showProject" class="trunc">{{ doc.project ?? '—' }}</td>
            <td class="num">{{ fmtDate(doc.dated_on) }}</td>
            <td class="num dim">{{ fmtDateTime(doc.updated_at, { short: true }) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-else class="section-empty">No documents yet.</div>
  </section>
</template>
