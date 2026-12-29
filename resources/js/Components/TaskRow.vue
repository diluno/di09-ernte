<script setup>
import { computed, nextTick, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import ActionMenu from '@/Components/ActionMenu.vue';
import Icon from '@/Components/Icon.vue';
import { usePendingAction } from '@/composables/usePendingAction.js';
import { fmtHours } from '@/formatters/duration.js';

const props = defineProps({
  task: { type: Object, required: true },
  first: { type: Boolean, default: false },
  last: { type: Boolean, default: false },
});

const emit = defineEmits(['move', 'start']);   // move: -1 = up, 1 = down

const hasBudget = computed(() => props.task.budget_hours > 0);
const pct = computed(() => hasBudget.value
  ? Math.round((props.task.spent_hours / props.task.budget_hours) * 100)
  : 0);
const band = computed(() => pct.value > 100 ? 'over' : pct.value >= 85 ? 'warn' : 'ok');

function toggleDone() {
  router.patch(`/tasks/${props.task.id}`, { done: !props.task.done }, { preserveScroll: true });
}

// ── Edit in place ──
const root = ref(null);
const editing = ref(false);
const form = useForm({ name: '', budget_hours: null });

function edit() {
  form.clearErrors();
  form.name = props.task.name;
  form.budget_hours = props.task.budget_hours || null;
  editing.value = true;
  nextTick(() => root.value?.querySelector('input')?.focus());
}
function close() {
  editing.value = false;
  nextTick(() => root.value?.querySelector('.action-menu button')?.focus());
}
function save() {
  form.patch(`/tasks/${props.task.id}`, { preserveScroll: true, onSuccess: close });
}

const { pending, run } = usePendingAction();
function destroy() {
  const time = props.task.spent_hours > 0 ? ' Its tracked time stays on the project.' : '';
  run('delete', `/tasks/${props.task.id}`, {}, { confirm: `Delete the task "${props.task.name}"?${time}` });
}

const menuItems = computed(() => [
  !props.task.done && { label: 'Start timer', action: () => emit('start') },
  { label: 'Edit', action: edit },
  { label: 'Move up', action: () => emit('move', -1), disabled: props.first },
  { label: 'Move down', action: () => emit('move', 1), disabled: props.last },
  { separator: true },
  { label: 'Delete…', action: destroy, danger: true },
]);
</script>

<template>
  <form v-if="editing" ref="root" class="task-add task-edit" @submit.prevent="save" @keydown.esc.prevent="close">
    <input v-model="form.name" class="input" aria-label="Task name" required maxlength="255" :aria-invalid="!!form.errors.name" />
    <input v-model="form.budget_hours" type="number" min="0" step="1" class="input num" placeholder="Budget h" aria-label="Budget hours (optional)" :aria-invalid="!!form.errors.budget_hours" />
    <button type="submit" class="btn sm" :disabled="form.processing">Save</button>
    <button type="button" class="btn ghost sm" @click="close">Cancel</button>
    <small v-if="Object.keys(form.errors).length" class="error" role="alert">{{ Object.values(form.errors).join(' · ') }}</small>
  </form>
  <div v-else ref="root" class="task-row" :class="{ 'is-done': task.done, 'is-over': hasBudget && band === 'over' }">
    <button
      type="button" class="task-check" :class="{ done: task.done }"
      role="checkbox" :aria-checked="task.done ? 'true' : 'false'" :aria-label="`Task done: ${task.name}`"
      @click="toggleDone"
    ><Icon v-if="task.done" name="check" /></button>
    <div class="task-name" :class="{ done: task.done }">{{ task.name }}</div>
    <div class="task-num">
      {{ fmtHours(task.spent_hours) }}<template v-if="hasBudget"><span class="dim"> / {{ fmtHours(task.budget_hours) }}</span></template>
    </div>
    <div class="task-num task-pct" :class="band">{{ hasBudget ? `${pct}%` : '—' }}</div>
    <div class="task-bar" :class="{ 'is-empty': !hasBudget }" aria-hidden="true">
      <div v-if="hasBudget" class="task-bar-fill" :class="band" :style="{ width: `${Math.min(100, pct)}%` }" />
    </div>
    <ActionMenu size="sm" :items="menuItems" :disabled="pending" :label="`Actions for ${task.name}`" />
  </div>
</template>
