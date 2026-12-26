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
  padding: 1rem 1.1rem;
  background: rgba(18, 22, 31, 0.85);
  border: 1px solid rgba(148, 163, 184, 0.14);
  border-radius: 12px;
  backdrop-filter: blur(8px);
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.25);
}
.header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.85rem;
}
.heading {
  font-size: 0.82rem;
  font-weight: 600;
  color: #94a3b8;
  text-transform: uppercase;
  letter-spacing: 0.06em;
}
.pill {
  padding: 0.28rem 0.75rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: #e2e8f0;
  background: #1e293b;
  border: 1px solid rgba(148, 163, 184, 0.25);
  border-radius: 999px;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease;
}
.pill:hover {
  background: #334155;
  border-color: rgba(148, 163, 184, 0.45);
}
.cards {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.85rem;
}
.card {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  padding: 0.9rem 1rem;
  background: rgba(11, 14, 20, 0.85);
  border: 1px solid rgba(148, 163, 184, 0.12);
  border-radius: 10px;
  transition: border-color 0.15s ease;
}
.card.saved {
  border-color: rgba(74, 222, 128, 0.28);
  background: linear-gradient(145deg, rgba(11, 14, 20, 0.9), rgba(20, 83, 45, 0.18));
}
.label {
  font-size: 0.78rem;
  color: #94a3b8;
}
.value {
  font-size: clamp(1.1rem, 2.2vw, 1.35rem);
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
  font-size: clamp(1.25rem, 2.6vw, 1.55rem);
  color: #4ade80;
}
.sub {
  font-size: 0.75rem;
  color: #64748b;
}
@media (max-width: 640px) {
  .cards {
    grid-template-columns: 1fr;
    gap: 0.65rem;
  }
}
</style>
