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
  padding: 0.85rem 1rem;
  background: rgba(18, 22, 31, 0.85);
  border: 1px solid rgba(148, 163, 184, 0.14);
  border-radius: 12px;
  backdrop-filter: blur(8px);
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.25);
}
.scenarios,
.controls {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
.btn {
  padding: 0.5rem 0.9rem;
  font-size: 0.84rem;
  font-weight: 500;
  color: #cbd5e1;
  background: #1a2130;
  border: 1px solid rgba(148, 163, 184, 0.18);
  border-radius: 8px;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.1s ease;
}
.btn:hover {
  background: #232c3f;
  border-color: rgba(148, 163, 184, 0.35);
}
.btn:active {
  transform: scale(0.98);
}
.scenario-btn.active {
  color: #ffffff;
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  border-color: #60a5fa;
  box-shadow: 0 2px 10px rgba(37, 99, 235, 0.35);
}
.btn.primary {
  color: #082f49;
  background: linear-gradient(135deg, #38bdf8, #0ea5e9);
  border-color: #7dd3fc;
  font-weight: 600;
  min-width: 4.5rem;
}
.btn.primary:hover {
  filter: brightness(1.06);
}
.btn.speed {
  min-width: 3.25rem;
  font-variant-numeric: tabular-nums;
}
@media (max-width: 640px) {
  .scenario-bar {
    flex-direction: column;
    align-items: stretch;
  }
  .scenarios,
  .controls {
    width: 100%;
  }
  .controls .btn {
    flex: 1;
    text-align: center;
  }
}
</style>
