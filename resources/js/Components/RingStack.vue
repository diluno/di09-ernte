<script setup>
// A pile of flat rings, one per unit, growing from the bottom: the invoice chart and the
// week in the sidebar. `open` rings lie on top of the `count` settled ones, filled amber.
import { computed } from 'vue';

const props = defineProps({
  count:  { type: Number, default: 0 },
  open:   { type: Number, default: 0 },
  max:    { type: Number, required: true },  // the most rings a pile can have: sets the height
  width:  { type: Number, default: 44 },
  ring:   { type: Number, default: 12 },     // height of one flat ring
  step:   { type: Number, default: 4 },
});

const height = computed(() => (props.max - 1) * props.step + props.ring);
const rings = computed(() => Array.from({ length: props.count + props.open }, (_, i) => ({
  y: height.value - props.ring / 2 - i * props.step,
  open: i >= props.count,
})));
</script>

<template>
  <svg class="ring-stack" :width="width" :height="height" stroke="currentColor" fill="none" aria-hidden="true" focusable="false">
    <ellipse
      v-for="(r, i) in rings" :key="i"
      :cx="width / 2" :cy="r.y" :rx="width / 2 - 0.5" :ry="ring / 2 - 0.5"
      :class="{ 'is-open': r.open }"
    />
  </svg>
</template>
