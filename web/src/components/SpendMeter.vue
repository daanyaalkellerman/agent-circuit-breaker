<script setup lang="ts">
import type { CostTotals } from '../engine/simulator';

const props = defineProps<{
  unguarded: CostTotals;
  protectedTotals: CostTotals;
  savedUsd: number;
  savedZar: number;
  currency: 'USD' | 'ZAR';
}>();

const emit = defineEmits<{
  (e: 'toggle-currency'): void;
}>();

function fmt(usd: number, zar: number): string {
  return props.currency === 'USD' ? `$${usd.toFixed(4)}` : `R${zar.toFixed(2)}`;
}
</script>

<template>
  <section class="spend-meter">
    <div class="header">
      <span class="heading">Spend Comparison</span>
      <button type="button" class="pill" @click="emit('toggle-currency')">
        {{ currency }}
      </button>
    </div>
    <div class="cards">
      <div class="card unguarded">
        <span class="label">Unguarded</span>
        <strong class="value">{{ fmt(unguarded.usd, unguarded.zar) }}</strong>
        <span class="sub">{{ unguarded.calls }} calls</span>
      </div>
      <div class="card protected">
        <span class="label">Protected</span>
        <strong class="value">{{ fmt(protectedTotals.usd, protectedTotals.zar) }}</strong>
        <span class="sub">{{ protectedTotals.calls }} calls</span>
      </div>
      <div class="card saved">
        <span class="label">Saved</span>
        <strong class="value big">{{ fmt(savedUsd, savedZar) }}</strong>
        <span class="sub">Circuit Breaker</span>
      </div>
    </div>
  </section>
</template>

<style scoped>
.spend-meter {
  padding: 0.9rem 1rem;
  background: #12151c;
  border: 1px solid #232834;
  border-radius: 8px;
}
.header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.75rem;
}
.heading {
  font-size: 0.9rem;
  color: #94a3b8;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}
.pill {
  padding: 0.2rem 0.65rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: #e2e8f0;
  background: #1e293b;
  border: 1px solid #334155;
  border-radius: 999px;
  cursor: pointer;
}
.cards {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 0.75rem;
}
.card {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  padding: 0.75rem;
  background: #0b0e14;
  border: 1px solid #1e2430;
  border-radius: 6px;
}
.label {
  font-size: 0.78rem;
  color: #94a3b8;
}
.value {
  font-size: 1.2rem;
  font-variant-numeric: tabular-nums;
  color: #f8fafc;
}
.unguarded .value {
  color: #f87171;
}
.protected .value {
  color: #38bdf8;
}
.saved .value.big {
  font-size: 1.45rem;
  color: #4ade80;
}
.sub {
  font-size: 0.75rem;
  color: #64748b;
}
</style>
