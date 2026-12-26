<script setup lang="ts">
import type { Scenario, ScenarioId } from '../data/pricing';

defineProps<{
  scenarios: Scenario[];
  activeScenarioId: ScenarioId;
  running: boolean;
  speed: 1 | 2 | 4;
}>();

const emit = defineEmits<{
  (e: 'select', id: ScenarioId): void;
  (e: 'toggle-run'): void;
  (e: 'reset'): void;
  (e: 'cycle-speed'): void;
}>();
</script>

<template>
  <header class="scenario-bar">
    <div class="scenarios">
      <button
        v-for="s in scenarios"
        :key="s.id"
        type="button"
        class="btn scenario-btn"
        :class="{ active: s.id === activeScenarioId }"
        @click="emit('select', s.id)"
      >
        {{ s.name }}
      </button>
    </div>
    <div class="controls">
      <button type="button" class="btn primary" @click="emit('toggle-run')">
        {{ running ? 'Pause' : 'Run' }}
      </button>
      <button type="button" class="btn" @click="emit('reset')">Reset</button>
      <button type="button" class="btn speed" @click="emit('cycle-speed')">
        {{ speed }}x
      </button>
    </div>
  </header>
</template>

<style scoped>
.scenario-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  background: #12151c;
  border: 1px solid #232834;
  border-radius: 8px;
}
.scenarios,
.controls {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
.btn {
  padding: 0.45rem 0.85rem;
  font-size: 0.85rem;
  font-weight: 500;
  color: #cbd5e1;
  background: #1b202b;
  border: 1px solid #2d3546;
  border-radius: 6px;
  cursor: pointer;
}
.btn:hover {
  background: #232a38;
}
.scenario-btn.active {
  color: #f8fafc;
  background: #2563eb;
  border-color: #3b82f6;
}
.btn.primary {
  color: #0b0f17;
  background: #38bdf8;
  border-color: #38bdf8;
  font-weight: 600;
}
.btn.speed {
  min-width: 3rem;
  font-variant-numeric: tabular-nums;
}
</style>
