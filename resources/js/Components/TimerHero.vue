<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useTimer } from '@/composables/useTimer.js';
import { fmtMoney } from '@/formatters/money.js';
import { fmtTime } from '@/formatters/date.js';
import { fmtClock } from '@/formatters/duration.js';

const props = defineProps({
  tasks: { type: Array, default: () => [] },
  // Another primary action is on screen (the entry form): Stop drops to a secondary button.
  quiet: { type: Boolean, default: false },
});

const { running, elapsedSeconds, stop, discard, pending, saveDescription, saveTask, saveFailed } = useTimer();

const earnings = computed(() => {
  if (!running.value) return 0;
  const rate = running.value.project.rate_rappen / 100;
  return (elapsedSeconds.value / 3600) * rate;
});

const startedAtLocal = computed(() => {
  if (!running.value) return '';
  return fmtTime(running.value.started_at);
});

// The project's open tasks, plus the chosen one if it is done by now.
const taskOptions = computed(() => props.tasks.filter((t) => (
  t.project_id === running.value?.project.id && (!t.done || t.id === running.value?.task?.id)
)));
function pickTask(event) {
  saveTask(props.tasks.find((t) => t.id === Number(event.target.value)) ?? null);
}

// What the time is for: saved shortly after typing stops, and at once on Enter or leaving the field.
const description = ref(running.value?.description ?? '');
const input = ref(null);
let saveTimer = null;

function save() {
  clearTimeout(saveTimer);
  saveDescription(description.value.trim());
}
function onInput() {
  clearTimeout(saveTimer);
  saveTimer = setTimeout(save, 800);
}
onBeforeUnmount(save);

watch(() => running.value?.id, (id) => {
  clearTimeout(saveTimer);
  description.value = running.value?.description ?? '';
  // Just started here: type away. Not on touch, where it would open the keyboard.
  if (id && !description.value && !window.matchMedia('(pointer: coarse)').matches) {
    nextTick(() => requestAnimationFrame(() => input.value?.focus()));
  }
});
</script>

<template>
  <section v-if="running" class="timer-hero" aria-label="Running timer">
    <div class="timer-hero__head">
      <span class="timer-hero__label"><span class="timer-hero__dot" aria-hidden="true" />Running · {{ running.project.name }}</span>
      <span class="timer-hero__since">since {{ startedAtLocal }}</span>
    </div>
    <input
      ref="input"
      v-model="description"
      type="text"
      class="timer-hero__desc"
      maxlength="500"
      autocomplete="off"
      aria-label="Description"
      placeholder="What are you working on?"
      @input="onInput"
      @blur="save"
      @keydown.enter.prevent="$event.target.blur()"
    />
    <select v-if="taskOptions.length" class="select timer-hero__task" aria-label="Task" :value="running.task?.id ?? ''" @change="pickTask">
      <option value="">No task</option>
      <option v-for="t in taskOptions" :key="t.id" :value="t.id">{{ t.name }}</option>
    </select>
    <p v-if="saveFailed" class="error" role="alert">Your last change could not be saved. Press Enter in the description to try again.</p>

    <div class="timer-display" role="timer" aria-live="off">
      {{ fmtClock(elapsedSeconds) }}<span class="ms">:{{ String(elapsedSeconds % 60).padStart(2, '0') }}</span>
    </div>

    <div class="timer-meta">
      <template v-if="running.billable">
        <span>billable · {{ fmtMoney(earnings, { currency: true }) }}</span>
        <span class="ascii-dot">·</span>
        <span>rate {{ fmtMoney(running.project.rate_rappen, { rappen: true, currency: true }) }}/h</span>
      </template>
      <span v-else>non-billable</span>
      <span class="ascii-dot">·</span>
      <span>{{ running.project.code }}</span>
    </div>

    <div class="timer-hero__actions">
      <button type="button" class="btn" :class="{ primary: !quiet }" :disabled="pending" @click="stop">■ Stop</button>
      <button type="button" class="btn ghost" :disabled="pending" @click="discard">Discard</button>
    </div>
  </section>

  <div v-else class="timer-hero is-idle">
    No timer running. Start one from Quick start, or press <span class="kbd">space</span> to pick a project.
  </div>
</template>
