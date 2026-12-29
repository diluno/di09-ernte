<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import WeekBars from '@/Components/WeekBars.vue';
import { fmtHours } from '@/formatters/duration.js';
import { glyphClass } from '@/formatters/glyph.js';

// Narrow windows: the sidebar is an off-canvas drawer and `open` reflects its state.
// Any link click inside it asks the layout to close it (also for the current page,
// where the URL does not change).
defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['navigate']);
function onClick(e) {
  if (e.target instanceof Element && e.target.closest('a')) emit('navigate');
}

const page = usePage();
const sidebar = computed(() => page.props.sidebar ?? { nav_counts: {}, pinned: [], week_hours: [0,0,0,0,0,0,0], today_hours: 0 });

// Grouped by what you come for: the day, the work, the money.
const NAV = computed(() => [
  { id: 'day', label: null, items: [
    { href: '/overview', label: 'Overview' },
    { href: '/timer',    label: 'Timer', count: sidebar.value.today_hours ? fmtHours(sidebar.value.today_hours) : null },
  ] },
  { id: 'work', label: 'Work', items: [
    { href: '/projects',  label: 'Projects', count: sidebar.value.nav_counts.projects },
    { href: '/clients',   label: 'Clients', count: sidebar.value.nav_counts.clients },
    { href: '/documents', label: 'Documents' },
  ] },
  { id: 'money', label: 'Money', items: [
    { href: '/estimates', label: 'Estimates' },
    { href: '/invoices',  label: 'Invoices' },
    { href: '/recurring-invoices', label: 'Recurring' },
    { href: '/receipts',  label: 'Receipts', count: sidebar.value.nav_counts.receipts },
    { href: '/bank',      label: 'Bank' },
  ] },
]);

const current = computed(() => page.url);
const isActive = (href) => current.value.startsWith(href);

// Recent: last 5 visited entities, kept in localStorage. Tracked by visiting a project or client page (see Show pages).
const recent = ref([]);
function readRecent() {
  try { recent.value = JSON.parse(localStorage.getItem('ernte.recent') ?? '[]'); }
  catch { recent.value = []; }
}
onMounted(readRecent);
watch(current, readRecent);

const weekTotal = computed(() => sidebar.value.week_hours.reduce((a, h) => a + h, 0).toFixed(1));
</script>

<template>
  <aside id="app-nav" class="sidebar" :class="{ 'is-open': open }" aria-label="Navigation" @click="onClick">
    <nav>
      <div v-for="g in NAV" :key="g.id" class="nav-group" :role="g.label ? 'group' : undefined" :aria-label="g.label ?? undefined">
        <div v-if="g.label" class="side-section" aria-hidden="true">{{ g.label }}</div>
        <Link
          v-for="n in g.items" :key="n.href"
          :href="n.href"
          class="nav-item"
          :aria-current="isActive(n.href) ? 'page' : undefined"
        >
          <span>{{ n.label }}</span>
          <span v-if="n.count !== null && n.count !== undefined" class="count">{{ n.count }}</span>
        </Link>
      </div>
    </nav>

    <div v-if="sidebar.pinned.length" class="side-section">Pinned</div>
    <Link
      v-for="p in sidebar.pinned" :key="p.id"
      :href="`/projects/${p.code}`"
      class="pin-row"
    >
      <span class="tone-dot" :class="glyphClass(p.client_id ?? p.id)" aria-hidden="true" />
      <span class="cell-trunc" style="flex: 1">{{ p.name }}</span>
    </Link>

    <template v-if="recent.length">
      <div class="side-section">Recent</div>
      <Link
        v-for="r in recent" :key="r.url"
        :href="r.url"
        class="pin-row muted"
      ><span class="cell-trunc" style="flex: 1">{{ r.label }}</span></Link>
    </template>

    <!-- Phones only: the topbar has no room for it there. -->
    <Link href="/settings" class="nav-item side-settings" :aria-current="isActive('/settings') ? 'page' : undefined">Settings</Link>

    <div class="side-week">
      <div class="side-section">This week</div>
      <div class="week-total">{{ weekTotal }}<span class="of"> / 40 h</span></div>
      <WeekBars :hours="sidebar.week_hours" />
    </div>
  </aside>
</template>
