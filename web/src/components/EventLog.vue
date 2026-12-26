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
  padding: 0.9rem 1rem;
  background: #12151c;
  border: 1px solid #232834;
  border-radius: 8px;
}
.title {
  margin: 0 0 0.65rem;
  font-size: 0.9rem;
  color: #94a3b8;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}
.table-wrap {
  max-height: 280px;
  overflow-y: auto;
  border: 1px solid #1e2430;
  border-radius: 6px;
}
table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.82rem;
  color: #cbd5e1;
}
th,
td {
  padding: 0.45rem 0.6rem;
  text-align: left;
  border-bottom: 1px solid #1e2430;
}
th {
  position: sticky;
  top: 0;
  background: #0f131a;
  color: #94a3b8;
  font-weight: 600;
}
.num {
  font-variant-numeric: tabular-nums;
}
tr.tripped {
  background: rgba(239, 68, 68, 0.16);
  color: #fecaca;
  font-weight: 600;
}
.empty {
  text-align: center;
  color: #64748b;
  padding: 1.25rem;
}
</style>
