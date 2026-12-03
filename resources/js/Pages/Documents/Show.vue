<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import ActionMenu from '@/Components/ActionMenu.vue';
import { fmtDate, fmtDateTime } from '@/formatters/date.js';
import { usePendingAction } from '@/composables/usePendingAction.js';

defineOptions({ layout: AppLayout });

const props = defineProps({
  document:    { type: Object, required: true },
  preview_url: { type: String, required: true },
  pdf_url:     { type: String, required: true },
});

const { pending, run: act } = usePendingAction();
function destroy() {
  act('delete', `/documents/${props.document.id}`, {}, {
    preserveScroll: false,
    confirm: `Delete “${props.document.title}”? This cannot be undone.`,
  });
}
const menuItems = computed(() => [{ label: 'Delete…', action: destroy, danger: true }]);
</script>

<template>
  <Head :title="document.title" />

  <div class="page-head">
    <div>
      <div class="crumb">
        <Link href="/documents">Documents</Link><span>/</span><span>{{ document.client.name }}</span>
      </div>
      <h1 class="page-title"><span>{{ document.title }}</span></h1>
    </div>
    <div class="page-actions">
      <a :href="pdf_url" class="btn"><Icon name="download" />PDF</a>
      <Link :href="`/documents/${document.id}/edit`" class="btn primary"><Icon name="edit" />Edit</Link>
      <ActionMenu :items="menuItems" :disabled="pending" />
    </div>
  </div>

  <div class="invoice-page">
    <div class="invoice-doc-wrap">
      <iframe :src="preview_url" title="Document" class="invoice-sheet"></iframe>
    </div>

    <aside class="invoice-side">
      <section>
        <h3 class="section-title">Document</h3>
        <div class="side-row grid"><span class="dim">Client</span><Link :href="`/clients/${document.client.id}`" class="link-ink">{{ document.client.name }}</Link></div>
        <div class="side-row grid">
          <span class="dim">Project</span>
          <Link v-if="document.project" :href="`/projects/${document.project.code}`" class="link-ink">{{ document.project.name }}</Link>
          <span v-else class="dim">—</span>
        </div>
        <div class="side-row grid"><span class="dim">Date</span><span>{{ fmtDate(document.dated_on) }}</span></div>
        <div class="side-row grid"><span class="dim">Layout</span><span>{{ document.cover ? 'Cover page' : (document.show_address ? 'Letterhead' : 'Letterhead, no address') }}</span></div>
        <div v-if="document.subtitle && document.cover" class="side-row grid"><span class="dim">Subtitle</span><span>{{ document.subtitle }}</span></div>
      </section>
      <section>
        <div class="side-row meta">Edited {{ fmtDateTime(document.updated_at, { short: true }) }}</div>
      </section>
    </aside>
  </div>
</template>
