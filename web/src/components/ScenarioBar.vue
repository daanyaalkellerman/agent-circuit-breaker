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

function failureTag(s: Scenario): string {
  if (s.id === 'runaway_loop') return 'identical loop';
  if (s.id === 'jan1_price_hike') return '2x rate spike';
  if (s.id === 'retry_storm') return '429 retry storm';
  return s.description;
}
</script>

<template>
  <section class="scenario-bar" aria-label="Simulation controls">
    <div class="tabs" role="tablist" aria-label="Scenario presets">
      <button
        v-for="s in scenarios"
        :key="s.id"
        type="button"
        role="tab"
        :aria-selected="s.id === activeScenarioId"
        class="tab"
        :class="{ active: s.id === activeScenarioId }"
        @click="emit('select', s.id)"
      >
        <span class="tab-name">{{ s.name }}</span>
        <span class="tab-sub mono">{{ s.model_id }} • {{ failureTag(s) }}</span>
      </button>
    </div>

    <div class="controls">
      <button
        type="button"
        class="ctrl-btn"
        :class="running ? 'pause-btn' : 'run-btn'"
        @click="emit('toggle-run')"
      >
        {{ running ? 'Pause' : 'Run' }}
      </button>
      <button type="button" class="ctrl-btn reset-btn" @click="emit('reset')">
        Reset
      </button>
      <button
        type="button"
        class="ctrl-btn speed-btn mono"
        :title="`Playback speed: ${speed}x (click to cycle)`"
        @click="emit('cycle-speed')"
      >
        {{ speed }}x
      </button>
    </div>
  </section>
</template>

<style scoped>
.scenario-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: stretch;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.65rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 10px;
}
.tabs {
  flex: 1 1 380px;
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.35rem;
  padding: 3px;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: 8px;
}
.tab {
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.18rem;
  padding: 0.45rem 0.65rem;
  text-align: left;
  background: transparent;
  border: 1px solid transparent;
  border-radius: 6px;
  color: var(--text-muted);
  cursor: pointer;
  transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}
.tab:hover {
  color: var(--text-strong);
  background: rgba(255, 255, 255, 0.03);
}
.tab.active {
  color: var(--text-strong);
  background: #17202b;
  border-color: var(--border-strong);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04);
}
.tab-name {
  font-size: 0.8rem;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 100%;
}
.tab-sub {
  font-size: 0.66rem;
  color: var(--text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 100%;
}
.tab.active .tab-sub {
  color: var(--accent);
}
.controls {
  display: flex;
  align-items: center;
  gap: 0.45rem;
}
.ctrl-btn {
  height: 100%;
  min-height: 2.6rem;
  padding: 0 0.9rem;
  font-size: 0.8rem;
  font-weight: 600;
  border-radius: 7px;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease, filter 0.15s ease;
}
.run-btn {
  min-width: 4.75rem;
  color: #022c22;
  background: var(--emerald);
  border: 1px solid var(--emerald);
}
.run-btn:hover {
  filter: brightness(1.08);
}
.pause-btn {
  min-width: 4.75rem;
  color: #fef3c7;
  background: var(--amber-bg);
  border: 1px solid var(--amber-border);
}
.pause-btn:hover {
  background: rgba(251, 191, 36, 0.18);
}
.reset-btn {
  color: var(--text);
  background: var(--surface-2);
  border: 1px solid var(--border-strong);
}
.reset-btn:hover {
  color: var(--text-strong);
  background: var(--surface-hover);
}
.speed-btn {
  min-width: 3rem;
  color: var(--accent);
  background: var(--accent-bg);
  border: 1px solid var(--accent-border);
}
.speed-btn:hover {
  background: rgba(56, 189, 248, 0.2);
}
@media (max-width: 720px) {
  .tabs {
    grid-template-columns: 1fr;
  }
  .controls {
    width: 100%;
  }
  .ctrl-btn {
    flex: 1;
  }
}
</style>
