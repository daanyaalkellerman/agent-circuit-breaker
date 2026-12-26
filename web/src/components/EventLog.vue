<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney, type Currency } from '../data/pricing';
import type { TripEvent } from '../engine/simulator';

export interface TickLogRow {
  tick: number;
  model_id: string;
  status_code: number;
  call_usd: number;
  tripped?: boolean;
  blocked?: boolean;
  reason?: string;
}

const props = defineProps<{
  rows: TickLogRow[];
  tripEvents: TripEvent[];
  currency: Currency;
}>();

function fmt(usd: number): string {
  return formatMoney(usd, props.currency);
}

const visibleRows = computed(() => props.rows.slice(-40));
const tripTickSet = computed(() => new Set(props.tripEvents.map((e) => e.tick)));

function isTripRow(row: TickLogRow): boolean {
  return Boolean(row.reason) || tripTickSet.value.has(row.tick);
}

function isBlockedRow(row: TickLogRow): boolean {
  return !isTripRow(row) && Boolean(row.blocked || row.tripped);
}

function badgeLabel(row: TickLogRow): string {
  if (isTripRow(row)) return 'TRIPPED';
  if (isBlockedRow(row)) return 'BLOCKED';
  return 'OK';
}

function badgeClass(row: TickLogRow): string {
  if (isTripRow(row)) return 'badge-tripped';
  if (isBlockedRow(row)) return 'badge-blocked';
  return 'badge-ok';
}
</script>

<template>
  <section class="event-log">
    <div class="log-header">
      <h2 class="title">Event Log</h2>
      <span class="meta mono">Last 40 ticks • {{ rows.length }} total</span>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Tick</th>
            <th>Model</th>
            <th>HTTP</th>
            <th class="right">Cost</th>
            <th>State</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in visibleRows"
            :key="row.tick"
            :class="{
              'row-trip': isTripRow(row),
              'row-blocked': isBlockedRow(row),
            }"
          >
            <td class="mono tick-cell">#{{ row.tick }}</td>
            <td class="mono model-cell" :title="row.model_id">{{ row.model_id }}</td>
            <td
              class="mono status-num"
              :class="row.status_code >= 400 ? 'http-err' : 'http-ok'"
            >
              {{ row.status_code }}
            </td>
            <td class="mono right cost-cell">
              <template v-if="isTripRow(row) || isBlockedRow(row)">
                <span class="avoided">{{ fmt(row.call_usd) }}</span>
                <span class="billed">{{ fmt(0) }}</span>
              </template>
              <template v-else>
                {{ fmt(row.call_usd) }}
              </template>
            </td>
            <td class="state-cell">
              <span class="status-badge" :class="badgeClass(row)">
                {{ badgeLabel(row) }}
              </span>
              <span v-if="row.reason" class="reason-text mono">{{ row.reason }}</span>
            </td>
          </tr>
          <tr v-if="visibleRows.length === 0">
            <td colspan="5" class="empty">No ticks recorded yet. Press Run to start simulation.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.event-log {
  padding: 1rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 10px;
  min-width: 0;
}
.log-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.7rem;
}
.title {
  margin: 0;
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.06em;
}
.meta {
  font-size: 0.7rem;
  color: var(--text-muted);
}
.table-wrap {
  width: 100%;
  max-height: 320px;
  overflow: auto;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface-2);
}
table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.78rem;
  color: var(--text);
}
th,
td {
  padding: 0.5rem 0.65rem;
  text-align: left;
  border-bottom: 1px solid #1a212c;
  vertical-align: middle;
}
th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: #0f141b;
  color: var(--text-muted);
  font-weight: 600;
  font-size: 0.68rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}
.right {
  text-align: right;
}
.tick-cell {
  color: var(--text-muted);
  white-space: nowrap;
}
.model-cell {
  max-width: 160px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text-strong);
}
.status-num {
  white-space: nowrap;
}
.http-ok {
  color: var(--text-muted);
}
.http-err {
  color: var(--amber);
}
.cost-cell {
  white-space: nowrap;
}
.avoided {
  color: var(--text-muted);
  text-decoration: line-through;
  margin-right: 0.4rem;
  font-size: 0.72rem;
}
.billed {
  color: var(--emerald);
  font-weight: 600;
}
.state-cell {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
  white-space: nowrap;
}
.status-badge {
  display: inline-block;
  padding: 0.1rem 0.45rem;
  border-radius: 999px;
  font-size: 0.66rem;
  font-weight: 700;
  letter-spacing: 0.04em;
}
.badge-ok {
  background: var(--emerald-bg);
  color: var(--emerald);
  border: 1px solid var(--emerald-border);
}
.badge-tripped {
  background: rgba(248, 113, 113, 0.2);
  color: #fecaca;
  border: 1px solid var(--coral-border);
}
.badge-blocked {
  background: var(--amber-bg);
  color: #fde68a;
  border: 1px solid var(--amber-border);
}
.reason-text {
  font-size: 0.68rem;
  color: var(--coral);
}
tbody tr:hover {
  background: rgba(255, 255, 255, 0.02);
}
tr.row-trip {
  background: rgba(248, 113, 113, 0.11);
  box-shadow: inset 3px 0 0 var(--coral);
}
tr.row-blocked {
  opacity: 0.82;
}
.empty {
  text-align: center;
  color: var(--text-muted);
  padding: 1.75rem 1rem;
}
</style>
