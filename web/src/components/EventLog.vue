<script setup lang="ts">
import { computed } from 'vue';
import type { TripEvent } from '../engine/simulator';

export interface TickLogRow {
  tick: number;
  model_id: string;
  status_code: number;
  call_usd: number;
  tripped?: boolean;
  reason?: string;
}

const props = defineProps<{
  rows: TickLogRow[];
  tripEvents: TripEvent[];
}>();

const visibleRows = computed(() => props.rows.slice(-40));
const tripTickSet = computed(() => new Set(props.tripEvents.map((e) => e.tick)));
</script>

<template>
  <section class="event-log">
    <h2 class="title">Event Log (Last 40 Ticks)</h2>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Tick</th>
            <th>Model</th>
            <th>Status</th>
            <th>Cost</th>
            <th>State</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in visibleRows"
            :key="row.tick"
            :class="{ tripped: row.tripped || tripTickSet.has(row.tick) }"
          >
            <td class="num">#{{ row.tick }}</td>
            <td>{{ row.model_id }}</td>
            <td class="num">{{ row.status_code }}</td>
            <td class="num">${{ row.call_usd.toFixed(4) }}</td>
            <td>{{ row.reason ?? (row.tripped ? 'TRIPPED' : 'OK') }}</td>
          </tr>
          <tr v-if="visibleRows.length === 0">
            <td colspan="5" class="empty">No ticks recorded yet.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.event-log {
  padding: 1rem 1.1rem;
  background: rgba(18, 22, 31, 0.85);
  border: 1px solid rgba(148, 163, 184, 0.14);
  border-radius: 12px;
  backdrop-filter: blur(8px);
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.25);
  min-width: 0;
}
.title {
  margin: 0 0 0.75rem;
  font-size: 0.82rem;
  font-weight: 600;
  color: #94a3b8;
  text-transform: uppercase;
  letter-spacing: 0.06em;
}
.table-wrap {
  max-height: 310px;
  overflow-x: auto;
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
  border: 1px solid rgba(148, 163, 184, 0.12);
  border-radius: 8px;
  background: rgba(11, 14, 20, 0.75);
}
table {
  width: 100%;
  min-width: 440px;
  border-collapse: collapse;
  font-size: 0.82rem;
  color: #cbd5e1;
}
th,
td {
  padding: 0.55rem 0.7rem;
  text-align: left;
  border-bottom: 1px solid rgba(148, 163, 184, 0.08);
  white-space: nowrap;
}
th {
  position: sticky;
  top: 0;
  z-index: 1;
  background: #0f141e;
  color: #94a3b8;
  font-weight: 600;
  font-size: 0.76rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
tbody tr:hover {
  background: rgba(148, 163, 184, 0.04);
}
.num {
  font-variant-numeric: tabular-nums;
}
tr.tripped {
  background: rgba(239, 68, 68, 0.14);
  color: #fecaca;
  font-weight: 600;
}
.empty {
  text-align: center;
  color: #64748b;
  padding: 1.5rem;
}
</style>
