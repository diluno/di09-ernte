<script setup>
import { computed } from 'vue';
import RingStack from '@/Components/RingStack.vue';
import Icon from '@/Components/Icon.vue';
import { fmtMoney } from '@/formatters/money.js';

const props = defineProps({
  year:    { type: Number, required: true },
  minYear: { type: Number, required: true },
  maxYear: { type: Number, required: true },
  months:  { type: Array,  required: true }, // [{ label, open, paid }]
});
const emit = defineEmits(['update:year']);

// Each month is a pile of rings, like coins: paid first, open on top. One ring is a round
// amount, chosen so the best month of the year still fits the pile.
const MAX_RINGS = 24;

function ringUnit(max) {
  for (let pow = 100; ; pow *= 10) {
    for (const c of [1, 2, 2.5, 5]) {
      if (Math.ceil(max / (c * pow)) <= MAX_RINGS) return c * pow;
    }
  }
}

const maxTotal = computed(() => Math.max(0, ...props.months.map((m) => m.open + m.paid)));
const unit = computed(() => ringUnit(maxTotal.value));
// Any amount shows at least one ring; the total is rounded once, so paid + open never drift.
function split(m) {
  const total = m.open + m.paid;
  if (total <= 0) return { paid: 0, open: 0 };
  const all = Math.max(1, Math.round(total / unit.value));
  let open = m.open > 0 ? Math.max(1, Math.round(m.open / unit.value)) : 0;
  open = Math.min(open, m.paid > 0 ? Math.max(all - 1, 0) : all);
  return { paid: m.paid > 0 ? Math.max(all - open, 1) : 0, open };
}

// Monthly aggregates on a chart: whole francs.
const fmt = (v) => v ? fmtMoney(v, { whole: true }) : '—';

const now = new Date();
const currentIdx = computed(() => props.year === now.getFullYear() ? now.getMonth() : -1);

const cells = computed(() => props.months.map((m, i) => ({
  label: m.label,
  ...split(m),
  total: fmt(m.open + m.paid),
  title: `${m.label} ${props.year}: paid ${fmt(m.paid)} · open ${fmt(m.open)}`,
  current: i === currentIdx.value,
})));

const yearTotal = computed(() => fmt(props.months.reduce((a, m) => a + m.open + m.paid, 0)));

const canPrev = computed(() => props.year > props.minYear);
const canNext = computed(() => props.year < props.maxYear);
function prev() { if (canPrev.value) emit('update:year', props.year - 1); }
function next() { if (canNext.value) emit('update:year', props.year + 1); }
</script>

<template>
  <section class="ibc" :aria-label="`Monthly invoiced amounts for ${year}`">
    <div v-for="c in cells" :key="c.label" class="ibc__month" :class="{ 'is-current': c.current }" :title="c.title">
      <span class="sr-only">{{ c.title }}</span>
      <span class="ibc__label" aria-hidden="true">{{ c.label }}</span>
      <RingStack class="ibc__field" :count="c.paid" :open="c.open" :max="MAX_RINGS" :width="48" :ring="13" :step="4" />
      <span class="ibc__total" aria-hidden="true">{{ c.total }}</span>
    </div>

    <div class="ibc__legend">
      <div class="ibc__nav">
        <button class="btn sm" :disabled="!canPrev" aria-label="Previous year" @click="prev"><Icon name="arrow-left" /></button>
        <span class="ibc__year" aria-live="polite">{{ year }}</span>
        <button class="btn sm" :disabled="!canNext" aria-label="Next year" @click="next"><Icon name="arrow-right" /></button>
      </div>
      <span class="ibc__key"><span class="ibc__sw ibc__sw--paid" />Paid</span>
      <span class="ibc__key"><span class="ibc__sw ibc__sw--open" />Open</span>
      <span class="ibc__unit">1 ring = {{ fmtMoney(unit, { whole: true }) }}</span>
      <span class="ibc__sum">Σ {{ yearTotal }}</span>
    </div>
  </section>
</template>

<style scoped>
.ibc {
  display: grid;
  grid-template-columns: repeat(12, 1fr) 132px;
  padding: 20px var(--gutter) 18px;
  border-bottom: 1px solid var(--rule);
  background: var(--paper);
}
.ibc__month {
  position: relative;
  display: flex; flex-direction: column; gap: 8px;
}
.ibc__label {
  font-size: 12px;
  color: var(--ink-3);
}
.ibc__month.is-current .ibc__label { color: var(--ink); font-weight: 600; }
.ibc__total { font-variant-numeric: tabular-nums; font-size: 12px; color: var(--ink); }

.ibc__legend {
  display: flex; flex-direction: column; justify-content: flex-end; gap: 8px;
  font-size: 12px; color: var(--ink-2);
}
.ibc__nav { display: flex; align-items: center; gap: 6px; margin-bottom: 4px; }
.ibc__nav .btn { padding: 3px 6px; }
.ibc__year { font-variant-numeric: tabular-nums; font-size: 12px; color: var(--ink); letter-spacing: 0; }
.ibc__key { display: flex; align-items: center; gap: 8px; }
.ibc__sw { width: 16px; height: 8px; display: inline-block; border: 1px solid var(--ink); border-radius: 50%; }
.ibc__sw--open { background: var(--amber-fill); }
.ibc__unit { color: var(--ink-3); }
.ibc__sum { font-variant-numeric: tabular-nums; font-size: 12px; color: var(--ink); letter-spacing: 0; text-transform: none; margin-top: 4px; }

/* Below the desktop reference width the months keep a legible minimum and the
   strip scrolls sideways instead of overlapping its totals. */
@media (max-width: 1279px) {
  .ibc { grid-template-columns: repeat(12, minmax(62px, 1fr)) 132px; overflow-x: auto; flex-shrink: 0; }
}
</style>
