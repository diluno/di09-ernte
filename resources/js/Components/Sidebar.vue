<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import WeekBars from '@/Components/WeekBars.vue';
import Icon from '@/Components/Icon.vue';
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

const NAV = computed(() => [
  { id: 'overview', href: '/overview', label: 'Overview', icon: 'home', count: null },
  { id: 'projects', href: '/projects', label: 'Projects', icon: 'briefcase', count: sidebar.value.nav_counts.projects },
  { id: 'timer',    href: '/timer',    label: 'Timer',    icon: 'clock', count: sidebar.value.today_hours ? fmtHours(sidebar.value.today_hours) : null },
  { id: 'clients',  href: '/clients',  label: 'Clients',  icon: 'users', count: sidebar.value.nav_counts.clients },
  { id: 'invoices', href: '/invoices', label: 'Invoices', icon: 'receipt', count: null },
  { id: 'estimates', href: '/estimates', label: 'Estimates', icon: 'edit', count: null },
  { id: 'documents', href: '/documents', label: 'Documents', icon: 'file', count: null },
  { id: 'recurring', href: '/recurring-invoices', label: 'Recurring', icon: 'repeat', count: null },
  { id: 'receipts', href: '/receipts', label: 'Receipts', icon: 'note', count: sidebar.value.nav_counts.receipts },
  { id: 'bank', href: '/bank', label: 'Bank', icon: 'wallet', count: null },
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
      <Link
        v-for="n in NAV" :key="n.id"
        :href="n.href"
        class="nav-item"
        :aria-current="isActive(n.href) ? 'page' : undefined"
      >
        <Icon :name="n.icon" class="glyph" />
        <span style="flex: 1">{{ n.label }}</span>
        <span v-if="n.count !== null && n.count !== undefined" class="count">{{ n.count }}</span>
      </Link>
    </nav>

    <div class="side-section">Pinned</div>
    <div v-if="sidebar.pinned.length === 0" class="side-empty">No pinned projects</div>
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

    <div class="side-week">
      <div class="side-section">This week</div>
      <div class="week-total">{{ weekTotal }}<span class="of"> / 40 h</span></div>
      <WeekBars :hours="sidebar.week_hours" />
    </div>
  </aside>
</template>
