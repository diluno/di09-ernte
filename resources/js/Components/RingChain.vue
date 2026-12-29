<script setup>
// A row of overlapping rings, after the dividers of diluno.com. It fills the width it is given.
// Without `value` it is a plain divider; with `value` (0–100) it is a bar: that share of
// the rings is drawn in the current colour, the rest in the line colour.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
  size:  { type: Number, default: 14 },   // ring diameter in px
  step:  { type: Number, default: 7 },    // rough distance between two rings; evened out to fit
  value: { type: Number, default: null },
});

const el = ref(null);
const width = ref(0);
let observer = null;
onMounted(() => {
  width.value = el.value.clientWidth;
  observer = new ResizeObserver(([entry]) => { width.value = Math.floor(entry.contentRect.width); });
  observer.observe(el.value);
});
onBeforeUnmount(() => observer?.disconnect());

const ring = (x, r) => `M${x.toFixed(2)},${r + 0.5}a${r},${r} 0 1,0 ${2 * r},0a${r},${r} 0 1,0 ${-2 * r},0`;

const paths = computed(() => {
  const span = width.value - props.size;
  if (span <= 0) return { on: '', off: '' };
  const n = Math.max(2, Math.round(span / props.step) + 1);
  const r = (props.size - 1) / 2;
  const rings = Array.from({ length: n }, (_, i) => ring(0.5 + (i * span) / (n - 1), r));
  if (props.value === null) return { on: rings.join(''), off: '' };
  // Anything above zero shows at least one ring, and only 100% shows all of them.
  const share = Math.max(0, Math.min(100, props.value)) / 100;
  let on = Math.round(share * n);
  if (share > 0) on = Math.max(1, on);
  if (share < 1) on = Math.min(n - 1, on);
  return { on: rings.slice(0, on).join(''), off: rings.slice(on).join('') };
});
</script>

<template>
  <span ref="el" class="ring-chain" :style="{ height: `${size}px` }" aria-hidden="true">
    <svg :width="width" :height="size" fill="none" stroke="currentColor" focusable="false">
      <path v-if="paths.off" :d="paths.off" class="ring-chain__off" />
      <path :d="paths.on" />
    </svg>
  </span>
</template>
