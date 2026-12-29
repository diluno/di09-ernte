import axios from 'axios';
import { computed, onUnmounted, ref, shallowRef, toRaw } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

// Shared across every useTimer() consumer (topbar chip + timer hero) so a stop or
// discard in flight disables the controls everywhere.
const pending = ref(false);

// A description saved from the hero, shown until the server sends the running entry again.
const saved = shallowRef(null);   // { entry, text }
const saveFailed = ref(false);
let saving = Promise.resolve();

/**
 * Resolves once every description on its way has reached the server. Anything that
 * stops or replaces the running timer waits for it, so the page it gets back
 * already carries the text.
 */
export function descriptionSaved() {
  return saving;
}

/** Start a timer (the server stops the running one). */
export async function startTimer(projectId, options = {}) {
  await descriptionSaved();
  router.post('/timer/start', { project_id: projectId }, { preserveScroll: true, ...options });
}

async function post(url) {
  if (pending.value) return;
  pending.value = true;
  await descriptionSaved();
  router.post(url, {}, {
    preserveScroll: true,
    onFinish: () => { pending.value = false; },
  });
}

/**
 * Reactive elapsed-seconds reader for the running timer.
 *
 * Reads `running_entry` from Inertia shared props on every page.
 * Display-only — server is authoritative for the actual entry duration.
 * `pending` is true while a stop/discard request is in flight.
 */
export function useTimer() {
  const page = usePage();
  const tick = ref(Date.now());

  const interval = setInterval(() => { tick.value = Date.now(); }, 1000);
  onUnmounted(() => clearInterval(interval));

  const running = computed(() => {
    const entry = page.props.running_entry || null;
    return entry && saved.value?.entry === toRaw(entry)
      ? { ...entry, description: saved.value.text }
      : entry;
  });

  const elapsedSeconds = computed(() => {
    if (!running.value) return 0;
    const started = new Date(running.value.started_at).getTime();
    return Math.max(0, Math.floor((tick.value - started) / 1000));
  });

  // Saved by entry id, so a late request can never land on the next timer.
  function saveDescription(text) {
    if (!running.value) return;
    if (text === (running.value.description ?? '') && !saveFailed.value) return;
    const { id } = running.value;
    saved.value = { entry: toRaw(page.props.running_entry), text };
    saving = saving
      .then(() => axios.patch(`/entries/${id}`, { description: text }))
      .then(() => { saveFailed.value = false; }, () => { saveFailed.value = true; });
  }

  function stop() { post('/timer/stop'); }
  function discard() {
    if (pending.value) return;
    if (!window.confirm('Discard the running timer? The tracked time will be lost.')) return;
    post('/timer/discard');
  }

  return { running, elapsedSeconds, stop, discard, pending, saveDescription, saveFailed };
}
