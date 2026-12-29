<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import GenerativeMark from '@/Components/GenerativeMark.vue';
import { fmtMoney } from '@/formatters/money.js';
import { fmtDate, fmtWeekday, toIsoDate } from '@/formatters/date.js';
import { fmtHours } from '@/formatters/duration.js';
import { rowClick } from '@/composables/useRowLink.js';

defineOptions({ layout: AppLayout });

const props = defineProps({
  stats:           { type: Object, required: true },
  invoices:        { type: Array,  required: true },
  estimates:       { type: Array,  required: true },
  estimates_count: { type: Number, required: true },
  unbilled:        { type: Array,  required: true },
  unbilled_count:  { type: Number, required: true },
  receipts:        { type: Array,  required: true },
  receipts_count:  { type: Number, required: true },
  drafts:          { type: Object, required: true },
});

const now = new Date();
const todayLabel = `${fmtWeekday(now)}, ${fmtDate(now)}`;

// The studio's mark, a new one every day. It spells "diluno", so only for that business.
const today = toIsoDate(now);
const page = usePage();
const showMark = computed(() => (page.props.business?.name || '').toLowerCase().includes('diluno'));

// The side column is for loose ends; without any, the lists take the full width.
const hasAside = computed(() => props.receipts.length > 0 || props.drafts.invoices > 0 || props.drafts.estimates > 0);

const tile = (amount) => fmtMoney(amount, { whole: true });
const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
const isLate = (row) => row.days_left !== null && row.days_left < 0;

// "26 days late", "due today", "due in 17 days"
function dueText(row) {
  if (row.days_left === null) return 'no due date';
  if (row.days_left < 0) return `${plural(-row.days_left, 'day', 'days')} late`;
  if (row.days_left === 0) return 'due today';
  return `due in ${plural(row.days_left, 'day', 'days')}`;
}
function validText(row) {
  if (row.days_left === null) return 'no end date';
  if (row.days_left < 0) return `expired ${plural(-row.days_left, 'day', 'days')} ago`;
  if (row.days_left === 0) return 'valid until today';
  return `${plural(row.days_left, 'day', 'days')} left`;
}

// The invoice form with a period that covers all of the project's open time.
const invoiceUrl = (u) => `/invoices/new?client=${u.client_id}&project=${u.project_id}&from=${u.from}&to=${u.to}`;

const documents = computed(() => [
  {
    id: 'invoices', title: 'Open invoices', rows: props.invoices, total: props.stats.outstanding_count,
    all: '/invoices?filter=sent', url: (r) => `/invoices/${r.number}`, kind: 'Invoice',
    dateHead: 'Due', text: dueText, empty: 'Every invoice is paid.',
  },
  {
    id: 'estimates', title: 'Estimates waiting for an answer', rows: props.estimates, total: props.estimates_count,
    all: '/estimates?filter=sent', url: (r) => `/estimates/${r.number}`, kind: 'Estimate',
    dateHead: 'Valid until', text: validText, empty: 'No open estimates.',
  },
]);
</script>

<template>
  <Head title="Overview" />

  <div class="page-head overview-head">
    <h1 class="page-title"><span class="sr-only">Overview, </span>{{ todayLabel }}</h1>
    <GenerativeMark v-if="showMark" :seed="today" :width="760" :step="6" class="overview-mark" />
  </div>

  <div class="stats">
    <div class="stat" :class="{ 'is-red': stats.overdue_count > 0 }">
      <div class="label">Overdue</div>
      <div class="val">{{ tile(stats.overdue_amount) }}<span class="unit">CHF</span></div>
      <div class="foot">{{ stats.overdue_count > 0 ? plural(stats.overdue_count, 'invoice', 'invoices') : 'nothing overdue' }}</div>
    </div>
    <div class="stat">
      <div class="label">Outstanding</div>
      <div class="val">{{ tile(stats.outstanding_amount) }}<span class="unit">CHF</span></div>
      <div class="foot">{{ plural(stats.outstanding_count, 'invoice', 'invoices') }}</div>
    </div>
    <div class="stat">
      <div class="label">Unbilled</div>
      <div class="val">{{ tile(stats.unbilled_amount) }}<span class="unit">CHF</span></div>
      <div class="foot">{{ fmtHours(stats.unbilled_hours) }}</div>
    </div>
    <div class="stat">
      <div class="label">This week</div>
      <div class="val">{{ fmtHours(stats.week_hours) }}</div>
      <div class="foot">of 40 h</div>
    </div>
  </div>

  <div class="detail-grid" :class="{ 'is-single': !hasAside }">
    <div class="detail-main">
      <section v-for="s in documents" :key="s.id" class="detail-section">
        <h2 class="section-title">{{ s.title }} <span v-if="s.total" class="count">{{ s.total }}</span></h2>
        <div v-if="s.rows.length" class="table-wrap detail-table">
          <table class="table table--docs table--overview">
            <thead>
              <tr>
                <th style="width: 125px">No.</th>
                <th>Subject</th>
                <th class="num is-wide" style="width: 120px">{{ s.dateHead }}</th>
                <th class="is-wide" style="width: 160px"><span class="sr-only">Time left</span></th>
                <th class="num" style="width: 115px">CHF</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in s.rows" :key="r.id" class="is-clickable" :class="{ 'is-overdue': isLate(r) }" @click="rowClick($event, s.url(r))">
                <td class="code"><Link :href="s.url(r)" class="row-link" :aria-label="`${s.kind} ${r.number}, ${r.client}`">{{ r.number }}</Link></td>
                <td class="overview-subject">
                  <span class="cell-trunc" :title="r.title || r.client">{{ r.title || r.client }}</span>
                  <span v-if="r.title" class="sub cell-trunc" :title="r.client">{{ r.client }}</span>
                  <span class="sub is-narrow" :class="{ 'is-red': isLate(r) }">{{ s.text(r) }}</span>
                </td>
                <td class="num is-wide">{{ fmtDate(r.date) }}</td>
                <td class="dim is-wide" :class="{ 'is-red': isLate(r) }">{{ s.text(r) }}</td>
                <td class="money">{{ fmtMoney(r.total) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="section-empty">{{ s.empty }}</div>
        <Link v-if="s.total > s.rows.length" :href="s.all" class="overview-all link-ink">All {{ s.total }}</Link>
      </section>

      <section class="detail-section">
        <h2 class="section-title">Unbilled time <span v-if="unbilled_count" class="count">{{ plural(unbilled_count, 'project', 'projects') }}</span></h2>
        <div v-if="unbilled.length" class="table-wrap detail-table">
          <table class="table table--docs table--overview">
            <thead>
              <tr>
                <th>Project</th>
                <th class="num is-wide" style="width: 120px">Since</th>
                <th class="num" style="width: 80px">Hours</th>
                <th class="num" style="width: 115px">CHF</th>
                <th class="is-wide" style="width: 110px"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="u in unbilled" :key="u.project_id" class="is-clickable" @click="rowClick($event, `/projects/${u.code}`)">
                <td class="overview-subject">
                  <Link :href="`/projects/${u.code}`" class="row-link cell-trunc" :title="u.name">{{ u.name }}</Link>
                  <span class="sub cell-trunc" :title="u.client">{{ u.client }}</span>
                  <span class="sub is-narrow">since {{ fmtDate(u.from) }}</span>
                </td>
                <td class="num is-wide">{{ fmtDate(u.from) }}</td>
                <td class="num">{{ fmtHours(u.hours) }}</td>
                <td class="money">{{ fmtMoney(u.amount) }}</td>
                <td class="overview-action is-wide"><Link :href="invoiceUrl(u)" class="btn sm" :aria-label="`New invoice for ${u.name}`">+ Invoice</Link></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="section-empty">All time is billed.</div>
        <Link v-if="unbilled_count > unbilled.length" href="/projects" class="overview-all link-ink">All projects</Link>
      </section>
    </div>

    <aside v-if="hasAside" class="detail-side side-sections">
      <section v-if="receipts.length">
        <h2 class="section-title">Receipts to check <span v-if="receipts_count" class="count">{{ receipts_count }}</span></h2>
        <div v-for="r in receipts" :key="r.id" class="side-row">
          <Link :href="`/receipts/${r.id}`" class="link-ink side-row__block cell-trunc" :title="r.label">{{ r.label }}</Link>
          <span class="sub">{{ r.reason }}</span>
        </div>
        <Link v-if="receipts_count > receipts.length" href="/receipts?filter=attention&quarter=all" class="overview-all link-ink">All {{ receipts_count }}</Link>
      </section>

      <section v-if="drafts.invoices || drafts.estimates">
        <h2 class="section-title">Drafts</h2>
        <div v-if="drafts.invoices" class="side-row split"><Link href="/invoices?filter=draft" class="link-ink">Invoices</Link><span>{{ drafts.invoices }}</span></div>
        <div v-if="drafts.estimates" class="side-row split"><Link href="/estimates?filter=draft" class="link-ink">Estimates</Link><span>{{ drafts.estimates }}</span></div>
      </section>
    </aside>
  </div>
</template>
