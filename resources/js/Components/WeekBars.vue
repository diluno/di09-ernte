<script setup>
import RingStack from '@/Components/RingStack.vue';
import { fmtHours } from '@/formatters/duration.js';

defineProps({
  hours:  { type: Array,  required: true },  // 7 numbers, Mon..Sun
});

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const todayIdx = (new Date().getDay() + 6) % 7; // JS: Sun=0..Sat=6 → ISO Mon=0..Sun=6

// One ring per hour, capped at 10. Anything tracked shows at least one.
const MAX = 10;
const rings = (h) => (h ? Math.min(MAX, Math.max(1, Math.round(h))) : 0);
</script>

<template>
  <div class="week-bars">
    <div v-for="(h, i) in hours" :key="i" class="week-day" :class="{ 'is-today': i === todayIdx }" :title="`${DAYS[i]}: ${fmtHours(h)}`">
      <RingStack :count="rings(h)" :max="MAX" :width="24" :ring="9" :step="4" />
      <span aria-hidden="true">{{ DAYS[i][0] }}</span>
    </div>
  </div>
</template>
