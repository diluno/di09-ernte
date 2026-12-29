import axios from 'axios';
import { computed, onUnmounted, ref, shallowRef, toRaw } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

// Shared across every useTimer() consumer (topbar chip + timer hero) so a stop or
// discard in flight disables the controls everywhere.
const pending = ref(false);

// Changes made in the hero, shown until the server sends the running entry again.
const changed = shallowRef(null);   // { entry, fields }
const failedId = ref(null);         // the entry whose last save failed
let unsent = { id: null, data: {} };
let saving = Promise.resolve();

/**
 * Resolves once every change on its way has reached the server. Anything that stops
 * or replaces the running timer waits for it, so the page it gets back already
 * carries the change.
 */
export function timerSaved() {
  return saving;
}

/** Start a timer (the server stops the running one). */
export async function startTimer(projectId, options = {}) {
  await timerSaved();
  router.post('/timer/start', { project_id: projectId }, { preserveScroll: true, ...options });
}

async function post(url) {
  if (pending.value) return;
  pending.value = true;
  await timerSaved();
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
    return entry && changed.value?.entry === toRaw(entry)
      ? { ...entry, ...changed.value.fields }
      : entry;
  });

  const elapsedSeconds = computed(() => {
    if (!running.value) return 0;
    const started = new Date(running.value.started_at).getTime();
    return Math.max(0, Math.floor((tick.value - started) / 1000));
  });

  const saveFailed = computed(() => !!running.value && failedId.value === running.value.id);

  // `data` goes to the server, `fields` is the same change as the page shows it. Saved by
  // entry id, so a late request can never land on the next timer; what failed is sent
  // again with the next change.
  function save(data, fields) {
    const { id } = running.value;
    const entry = toRaw(page.props.running_entry);
    changed.value = { entry, fields: { ...(changed.value?.entry === entry ? changed.value.fields : {}), ...fields } };
    if (unsent.id !== id) unsent = { id, data: {} };
    const batch = unsent.data;
    Object.assign(batch, data);
    saving = saving.then(async () => {
      const body = { ...batch };
      if (!Object.keys(body).length) return;
      try {
        await axios.patch(`/entries/${id}`, body);
        for (const key of Object.keys(body)) if (batch[key] === body[key]) delete batch[key];
        if (failedId.value === id) failedId.value = null;
      } catch {
        failedId.value = id;
      }
    });
  }

  function saveDescription(text) {
    if (!running.value) return;
    if (text === (running.value.description ?? '') && !saveFailed.value) return;
    save({ description: text }, { description: text });
  }

  /** `task` is { id, name } or null. */
  function saveTask(task) {
    if (!running.value) return;
    save({ task_id: task?.id ?? null }, { task: task ? { id: task.id, name: task.name } : null });
  }

  function stop() { post('/timer/stop'); }
  function discard() {
    if (pending.value) return;
    if (!window.confirm('Discard the running timer? The tracked time will be lost.')) return;
    post('/timer/discard');
  }

  return { running, elapsedSeconds, stop, discard, pending, saveDescription, saveTask, saveFailed };
}
