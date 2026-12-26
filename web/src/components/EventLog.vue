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
            <td class="model-cell">{{ row.model_id }}</td>
            <td class="num">{{ row.status_code }}</td>
            <td class="num">${{ row.call_usd.toFixed(4) }}</td>
            <td class="state-cell">
              <span
                class="status-badge"
                :class="row.tripped || tripTickSet.has(row.tick) ? 'badge-tripped' : 'badge-ok'"
              >
                {{ row.tripped || tripTickSet.has(row.tick) ? 'TRIPPED' : 'OK' }}
              </span>
              <span v-if="row.reason" class="reason-text">{{ row.reason }}</span>
            </td>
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
  width: 100%;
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
  border-collapse: collapse;
  font-size: 0.82rem;
  color: #cbd5e1;
}
th,
td {
  padding: 0.55rem 0.65rem;
  text-align: left;
  border-bottom: 1px solid rgba(148, 163, 184, 0.08);
  vertical-align: top;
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
  white-space: nowrap;
}
.model-cell {
  max-width: 130px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.state-cell {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
  min-width: 110px;
  white-space: normal;
  word-break: break-word;
}
.status-badge {
  display: inline-block;
  padding: 0.12rem 0.45rem;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.03em;
}
.badge-ok {
  background: rgba(34, 197, 94, 0.16);
  color: #4ade80;
  border: 1px solid rgba(74, 222, 128, 0.3);
}
.badge-tripped {
  background: rgba(239, 68, 68, 0.22);
  color: #fca5a5;
  border: 1px solid rgba(248, 113, 113, 0.35);
}
.reason-text {
  font-size: 0.78rem;
  color: #fecaca;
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
