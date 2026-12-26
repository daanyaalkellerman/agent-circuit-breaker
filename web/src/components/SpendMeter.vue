<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney, PRICING, type Currency } from '../data/pricing';
import type { CostTotals, TripEvent } from '../engine/simulator';
import SpendChart, { type SpendPoint } from './SpendChart.vue';

const props = defineProps<{
  unguarded: CostTotals;
  protectedTotals: CostTotals;
  savedUsd: number;
  savedZar: number;
  currency: Currency;
  tripped: boolean;
  tripEvent?: TripEvent;
  blockedCalls: number;
  chartPoints: SpendPoint[];
}>();

const emit = defineEmits<{
  (e: 'set-currency', value: Currency): void;
}>();

function fmt(usd: number): string {
  return formatMoney(usd, props.currency);
}

const fxRateLabel = computed(() => PRICING.usd_to_zar_snapshot.toFixed(2));

const savedPct = computed(() => {
  if (props.unguarded.usd <= 0 || props.savedUsd <= 0) return null;
  const pct = (props.savedUsd / props.unguarded.usd) * 100;
  return `-${pct.toFixed(1)}%`;
});
</script>

<template>
  <section class="spend-meter" :class="{ 'is-tripped': tripped }">
    <div class="meter-header">
      <div class="header-left">
        <span class="heading">Spend &amp; Circuit State</span>
        <span class="state-pill" :class="tripped ? 'state-open' : 'state-closed'">
          <span class="state-dot"></span>
          <template v-if="tripped">
            OPEN • TRIPPED
            <span v-if="tripEvent" class="pill-detail mono">{{ tripEvent.reason }}</span>
            <span class="pill-detail mono">{{ blockedCalls }} blocked</span>
          </template>
          <template v-else>CLOSED • MONITORING</template>
        </span>
      </div>

      <div class="currency-group">
        <div class="segmented" role="group" aria-label="Display currency">
          <button
            type="button"
            class="seg-btn"
            :class="{ active: currency === 'ZAR' }"
            @click="emit('set-currency', 'ZAR')"
          >
            ZAR
          </button>
          <button
            type="button"
            class="seg-btn"
            :class="{ active: currency === 'USD' }"
            @click="emit('set-currency', 'USD')"
          >
            USD
          </button>
        </div>
        <span class="fx-note mono">Converted at R{{ fxRateLabel }} / $1 USD</span>
      </div>
    </div>

    <div class="cards">
      <div class="card unguarded">
        <span class="label">Unguarded Spend</span>
        <strong class="value mono">{{ fmt(unguarded.usd) }}</strong>
        <span class="sub mono">{{ unguarded.calls }} calls simulated</span>
      </div>

      <div class="card protected">
        <span class="label">Protected Spend</span>
        <strong class="value mono">{{ fmt(protectedTotals.usd) }}</strong>
        <span class="sub mono">{{ protectedTotals.calls }} calls allowed</span>
      </div>

      <div class="card saved">
        <div class="saved-top">
          <span class="label">Total Saved</span>
          <span v-if="savedPct" class="pct-pill mono">{{ savedPct }}</span>
        </div>
        <strong class="value mono">{{ fmt(savedUsd) }}</strong>
        <span class="sub mono">
          {{ blockedCalls > 0 ? `${blockedCalls} runaway calls blocked` : 'Standing by' }}
        </span>
      </div>
    </div>

    <SpendChart
      :points="chartPoints"
      :currency="currency"
      :trip-tick="tripEvent?.tick ?? null"
      :trip-reason="tripEvent?.reason"
    />
  </section>
</template>

<style scoped>
.spend-meter {
  padding: 1rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 10px;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
.spend-meter.is-tripped {
  border-color: var(--coral-border);
  box-shadow: 0 0 0 1px rgba(248, 113, 113, 0.14);
}
.meter-header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 0.65rem;
  margin-bottom: 0.85rem;
}
.header-left {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.6rem;
}
.heading {
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.06em;
}
.state-pill {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.4rem;
  padding: 0.2rem 0.55rem;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.04em;
}
.state-dot {
  width: 6px;
  height: 6px;
  border-radius: 999px;
  flex-shrink: 0;
}
.state-closed {
  color: var(--emerald);
  background: var(--emerald-bg);
  border: 1px solid var(--emerald-border);
}
.state-closed .state-dot {
  background: var(--emerald);
  box-shadow: 0 0 6px var(--emerald);
}
.state-open {
  color: #fecaca;
  background: var(--coral-bg);
  border: 1px solid var(--coral-border);
  box-shadow: 0 0 12px rgba(248, 113, 113, 0.16);
}
.state-open .state-dot {
  background: var(--coral);
  box-shadow: 0 0 6px var(--coral);
}
.pill-detail {
  padding-left: 0.4rem;
  border-left: 1px solid rgba(248, 113, 113, 0.35);
  font-weight: 600;
  color: var(--coral);
  letter-spacing: 0;
}
.currency-group {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.25rem;
}
.fx-note {
  font-size: 0.65rem;
  color: var(--text-muted);
  white-space: nowrap;
}
.segmented {
  display: inline-flex;
  padding: 2px;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: 7px;
}
.seg-btn {
  padding: 0.25rem 0.65rem;
  font-size: 0.72rem;
  font-weight: 600;
  font-family: var(--mono);
  color: var(--text-muted);
  background: transparent;
  border: 0;
  border-radius: 5px;
  cursor: pointer;
  transition: color 0.15s ease, background-color 0.15s ease;
}
.seg-btn:hover {
  color: var(--text-strong);
}
.seg-btn.active {
  color: var(--text-strong);
  background: #1f2937;
}
.cards {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.7rem;
}
.card {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 0.28rem;
  padding: 0.85rem 0.95rem;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: 8px;
}
.card.saved {
  border-color: var(--emerald-border);
  background: linear-gradient(155deg, rgba(13, 17, 23, 0.95), rgba(52, 211, 153, 0.08));
}
.saved-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.4rem;
}
.pct-pill {
  padding: 0.1rem 0.45rem;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 700;
  color: #022c22;
  background: var(--emerald);
}
.label {
  font-size: 0.74rem;
  font-weight: 500;
  color: var(--text-muted);
}
.value {
  font-size: clamp(1.25rem, 2.2vw, 1.55rem);
  font-weight: 700;
  letter-spacing: -0.02em;
  color: var(--text-strong);
}
.unguarded .value {
  color: var(--coral);
}
.protected .value {
  color: var(--emerald);
}
.saved .value {
  color: var(--emerald);
}
.sub {
  font-size: 0.72rem;
  color: var(--text-muted);
}
@media (max-width: 640px) {
  .cards {
    grid-template-columns: 1fr;
  }
}
</style>
