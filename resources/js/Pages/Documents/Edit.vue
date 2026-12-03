<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import ActionMenu from '@/Components/ActionMenu.vue';
import { useUnsavedGuard } from '@/composables/useUnsavedGuard.js';
import { usePendingAction } from '@/composables/usePendingAction.js';

defineOptions({ layout: AppLayout });

const props = defineProps({
  document: { type: Object, required: true },
  clients:  { type: Array, required: true },
  projects: { type: Array, required: true },
  pdf_url:  { type: String, default: null },
});

// Create and edit share this page: `id` is null until the first save.
const { id, ...fields } = props.document;
const isNew = id === null;
const form = useForm(fields);
useUnsavedGuard(form);

const clientProjects = computed(() => props.projects.filter((p) => p.client_id === form.client_id));
watch(() => form.client_id, () => {
  if (form.project_id && !clientProjects.value.some((p) => p.id === form.project_id)) form.project_id = null;
});

function save() {
  if (form.processing) return;
  // Creating lands on this page again with the new id: remount (unless it failed validation) so `id` is set.
  // Saving keeps the page (and the preview) and makes the saved state the new baseline.
  if (isNew) form.post('/documents', { preserveState: 'errors' });
  else form.patch(`/documents/${id}`, { preserveScroll: true, preserveState: true, onSuccess: () => form.defaults() });
}

// ⌘S / Ctrl+S saves from anywhere on the page, the textarea included.
function onKeydown(event) {
  if ((event.metaKey || event.ctrlKey) && !event.altKey && event.key.toLowerCase() === 's') {
    event.preventDefault();
    save();
  }
}
onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

// ── Live preview ──
// The unsaved form is rendered server-side into the sheet. Two iframes take
// turns: the new render loads (fonts, pagination) in the hidden one, which is
// then shown at the old one's scroll position, so typing never flashes blank.
const frames = [ref(null), ref(null)];
const srcdocs = ref(['', '']);
const active = ref(0);
const previewError = ref(null);
let pendingSwap = null;
let requestNo = 0;
let timer = null;

async function refresh() {
  const no = ++requestNo;
  try {
    const res = await axios.post('/documents/preview', form.data(), { responseType: 'text' });
    if (no !== requestNo) return;
    previewError.value = null;
    const shown = frames[active.value].value;
    const next = 1 - active.value;
    pendingSwap = { next, y: shown?.contentWindow?.scrollY ?? 0 };
    srcdocs.value = next === 0 ? [res.data, srcdocs.value[1]] : [srcdocs.value[0], res.data];
  } catch (error) {
    if (no !== requestNo) return;
    previewError.value = error.response?.status === 422
      ? 'The preview needs a client, a title and a date.'
      : 'The preview could not be rendered.';
  }
}
function onFrameLoad(i) {
  if (!pendingSwap || pendingSwap.next !== i) return;
  const { y } = pendingSwap;
  pendingSwap = null;
  const win = frames[i].value?.contentWindow;
  if (!win) return;
  // The sheet paginates itself once its fonts are in; wait for that before showing it.
  win.document.fonts.ready.then(() => requestAnimationFrame(() => {
    win.scrollTo(0, y);
    active.value = i;
  }));
}
watch(() => form.data(), () => {
  clearTimeout(timer);
  timer = setTimeout(refresh, 600);
}, { deep: true });
onMounted(refresh);
onBeforeUnmount(() => clearTimeout(timer));

// ── Actions ──
const { pending, run: act } = usePendingAction();
function destroy() {
  act('delete', `/documents/${id}`, {}, {
    preserveScroll: false,
    confirm: `Delete “${props.document.title}”? This cannot be undone.`,
  });
}
const menuItems = computed(() => (isNew ? [] : [{ label: 'Delete…', action: destroy, danger: true }]));

const heading = computed(() => form.title || (isNew ? 'New document' : 'Untitled document'));
const clientName = computed(() => props.clients.find((c) => c.id === form.client_id)?.name);
</script>

<template>
  <Head :title="isNew ? 'New document' : `Edit ${document.title}`" />

  <div class="page-head">
    <div>
      <div class="crumb">
        <Link href="/documents">Documents</Link>
        <template v-if="clientName"><span>/</span><span>{{ clientName }}</span></template>
        <span>/</span><span>{{ isNew ? 'New' : 'Edit' }}</span>
      </div>
      <h1 class="page-title"><span>{{ heading }}</span></h1>
    </div>
    <div class="page-actions">
      <a v-if="pdf_url" :href="form.isDirty ? undefined : pdf_url" class="btn" :aria-disabled="form.isDirty"
         :class="{ 'is-disabled': form.isDirty }" :title="form.isDirty ? 'Save first: the PDF is made from the saved document' : undefined">
        <Icon name="download" />PDF
      </a>
      <Link v-if="!isNew" :href="`/documents/${id}`" class="btn">View</Link>
      <ActionMenu v-if="menuItems.length" :items="menuItems" :disabled="pending" />
    </div>
  </div>

  <form class="document-editor" @submit.prevent="save">
    <div class="document-form">
      <div class="document-fields">
        <div class="form-grid">
          <label class="field">
            <span>Client</span>
            <select v-model="form.client_id" class="select" required :aria-invalid="!!form.errors.client_id">
              <option :value="null" disabled>Choose a client…</option>
              <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <small v-if="form.errors.client_id" class="error">{{ form.errors.client_id }}</small>
          </label>
          <label class="field">
            <span>Project <span class="dim">optional</span></span>
            <select v-model="form.project_id" class="select" :disabled="!form.client_id" :aria-invalid="!!form.errors.project_id">
              <option :value="null">— none —</option>
              <option v-for="p in clientProjects" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
            <small v-if="form.errors.project_id" class="error">{{ form.errors.project_id }}</small>
          </label>
          <label class="field span-2">
            <span>Title</span>
            <input v-model="form.title" class="input" required maxlength="200" :aria-invalid="!!form.errors.title" />
            <small v-if="form.errors.title" class="error">{{ form.errors.title }}</small>
          </label>
          <label v-if="form.cover" class="field span-2">
            <span>Subtitle <span class="dim">on the cover</span></span>
            <input v-model="form.subtitle" class="input" maxlength="200" :aria-invalid="!!form.errors.subtitle" />
            <small v-if="form.errors.subtitle" class="error">{{ form.errors.subtitle }}</small>
          </label>
          <label class="field">
            <span>Date</span>
            <input v-model="form.dated_on" type="date" class="input" required :aria-invalid="!!form.errors.dated_on" />
            <small v-if="form.errors.dated_on" class="error">{{ form.errors.dated_on }}</small>
          </label>
          <div class="field document-toggles">
            <span>Layout</span>
            <label class="field is-check"><input v-model="form.cover" type="checkbox" /><span>Cover page</span></label>
            <label v-if="!form.cover" class="field is-check"><input v-model="form.show_address" type="checkbox" /><span>Address block</span></label>
          </div>
        </div>
      </div>

      <label class="field document-body-field">
        <span class="document-body-label">
          Text
          <span class="document-hint"><code># Kapitel</code> <code>## Abschnitt</code> <code>**fett**</code> <code>- Liste</code> <code>| Tabelle |</code> <code>\newpage</code></span>
        </span>
        <textarea v-model="form.body" class="textarea document-md" spellcheck="true" :aria-invalid="!!form.errors.body"></textarea>
        <small v-if="form.errors.body" class="error">{{ form.errors.body }}</small>
      </label>

      <div class="form-foot">
        <button type="submit" class="btn primary" :disabled="form.processing">{{ isNew ? 'Create document' : 'Save' }}</button>
        <span class="form-foot__aside">
          <template v-if="form.processing">Saving…</template>
          <template v-else-if="form.isDirty">Unsaved changes · ⌘S</template>
          <template v-else-if="form.recentlySuccessful">Saved</template>
        </span>
      </div>
    </div>

    <div class="invoice-doc-wrap document-preview-wrap">
      <div class="document-preview">
        <iframe v-for="i in [0, 1]" :key="i" :ref="(el) => (frames[i].value = el)" :srcdoc="srcdocs[i]"
                :class="['invoice-sheet', { 'is-hidden': active !== i }]" :aria-hidden="active !== i"
                title="Document preview" @load="onFrameLoad(i)"></iframe>
        <p v-if="previewError" class="document-preview-error">{{ previewError }}</p>
      </div>
    </div>
  </form>
</template>
