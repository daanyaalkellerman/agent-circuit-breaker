<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import EventLog, { type TickLogRow } from './components/EventLog.vue';
import RuleToggles, { type RuleToggleState } from './components/RuleToggles.vue';
import ScenarioBar from './components/ScenarioBar.vue';
import type { SpendPoint } from './components/SpendChart.vue';
import SpendMeter from './components/SpendMeter.vue';
import {
  PRICING,
  SCENARIOS,
  type BreakerRules,
  type Currency,
  type Scenario,
  type ScenarioId,
  type ScenarioTickTemplate,
} from './data/pricing';
import {
  calculateCallUsd,
  createInitialState,
  stepSimulation,
  type SimulatorState,
} from './engine/simulator';

const scenarios: Scenario[] = SCENARIOS;
const activeScenarioId = ref<ScenarioId>(
  (scenarios[0]?.id ?? 'runaway_loop') as ScenarioId,
);
const running = ref(false);
const speed = ref<1 | 2 | 4>(1);
const currency = ref<Currency>('ZAR');

const rules = ref<BreakerRules>({
  max_rpm: 30,
  max_identical_prompts: 3,
  max_consecutive_errors: 3,
  max_session_usd: 2.0,
  max_single_call_usd: 0.5,
});

const enabled = ref<RuleToggleState>({
  loop: true,
  velocity: true,
  maxTokens: true,
  errorStorm: true,
  downgrade: true,
});

const simState = ref<SimulatorState>(createInitialState());
const logRows = ref<TickLogRow[]>([]);
const chartPoints = ref<SpendPoint[]>([]);

const latestTripEvent = computed(() =>
  simState.value.trip_events[simState.value.trip_events.length - 1],
);

const blockedCalls = computed(() =>
  Math.max(0, simState.value.unguarded.calls - simState.value.protected.calls),
);

const effectiveRules = computed<BreakerRules>(() => ({
  max_identical_prompts: enabled.value.loop
    ? rules.value.max_identical_prompts
    : Number.MAX_SAFE_INTEGER,
  max_session_usd: enabled.value.velocity
    ? rules.value.max_session_usd
    : Number.MAX_SAFE_INTEGER,
  max_rpm: enabled.value.maxTokens
    ? rules.value.max_rpm
    : Number.MAX_SAFE_INTEGER,
  max_consecutive_errors: enabled.value.errorStorm
    ? rules.value.max_consecutive_errors
    : Number.MAX_SAFE_INTEGER,
  max_single_call_usd: enabled.value.downgrade
    ? rules.value.max_single_call_usd
    : Number.MAX_SAFE_INTEGER,
}));

let timerId: number | null = null;

function stopLoop() {
  if (timerId !== null) {
    window.clearInterval(timerId);
    timerId = null;
  }
}

function buildTickForScenario(id: ScenarioId, tick: number): ScenarioTickTemplate {
  const matched = scenarios.find((s) => s.id === id);
  if (matched) {
    return { ...matched.tick_template };
  }

  const modelId = PRICING.models[0]?.id ?? 'gpt-4o';
  const key = String(id).toLowerCase();
  if (key.includes('error')) {
    return {
      model_id: modelId,
      input_tokens: 800,
      output_tokens: 100,
      prompt_hash: `err-${tick}`,
      status_code: 500,
    };
  }
  return {
    model_id: modelId,
    input_tokens: 1500,
    output_tokens: 500,
    prompt_hash: 'loop-same-hash',
    status_code: 200,
  };
}

function tickOnce() {
  const prevTripped = simState.value.tripped;
  const tickInput = buildTickForScenario(activeScenarioId.value, simState.value.tick);
  const prevEventsCount = simState.value.trip_events.length;
  const next = stepSimulation(simState.value, tickInput, effectiveRules.value);
  simState.value = next;

  const newEvent =
    next.trip_events.length > prevEventsCount
      ? next.trip_events[next.trip_events.length - 1]
      : undefined;

  chartPoints.value.push({
    tick: next.tick,
    unguardedUsd: next.unguarded.usd,
    protectedUsd: next.protected.usd,
    unguardedZar: next.unguarded.zar,
    protectedZar: next.protected.zar,
  });

  logRows.value.push({
    tick: next.tick,
    model_id: tickInput.model_id,
    status_code: tickInput.status_code,
    call_usd: calculateCallUsd(
      tickInput.model_id,
      tickInput.input_tokens,
      tickInput.output_tokens,
    ),
    tripped: next.tripped && !prevTripped,
    blocked: prevTripped,
    reason: newEvent?.reason,
  });
}

function startLoop() {
  stopLoop();
  const intervalMs = Math.max(150, Math.round(800 / speed.value));
  timerId = window.setInterval(tickOnce, intervalMs);
}

watch([running, speed], ([isRunning]) => {
  if (isRunning) {
    startLoop();
  } else {
    stopLoop();
  }
});

onUnmounted(stopLoop);

function selectScenario(id: ScenarioId) {
  activeScenarioId.value = id;
  resetSimulation();
}

function toggleRun() {
  running.value = !running.value;
}

function resetSimulation() {
  running.value = false;
  simState.value = createInitialState();
  logRows.value = [];
  chartPoints.value = [];
}

function cycleSpeed() {
  speed.value = speed.value === 1 ? 2 : speed.value === 2 ? 4 : 1;
}

function setCurrency(next: Currency) {
  currency.value = next;
}

function downloadPolicy() {
  const policy = {
    rules: rules.value,
    enabled: enabled.value,
    exported_at: new Date().toISOString(),
  };
  const blob = new Blob([JSON.stringify(policy, null, 2)], {
    type: 'application/json',
  });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = 'breaker-policy.json';
  a.click();
  URL.revokeObjectURL(url);
}
</script>

<template>
  <main class="app-shell">
    <header class="top-row">
      <div class="brand">
        <div class="title-line">
          <h1>Agent Circuit Breaker</h1>
          <span class="badge">R0 Browser Simulator • No API Key</span>
        </div>
        <p class="subtitle">
          Emergency brake that blocks runaway AI loops before the API call fires
        </p>
      </div>
      <button type="button" class="download-btn" @click="downloadPolicy">
        Download breaker-policy.json
      </button>
    </header>

    <div class="layout">
      <div class="main-col">
        <ScenarioBar
          :scenarios="scenarios"
          :active-scenario-id="activeScenarioId"
          :running="running"
          :speed="speed"
          @select="selectScenario"
          @toggle-run="toggleRun"
          @reset="resetSimulation"
          @cycle-speed="cycleSpeed"
        />

        <div v-if="simState.tripped && latestTripEvent" class="trip-banner" role="alert">
          <div class="trip-banner-left">
            <span class="trip-dot"></span>
            <div>
              <strong>Circuit breaker tripped</strong>
              <span class="trip-meta">
                Rule <code class="mono">{{ latestTripEvent.reason }}</code> fired at tick
                <code class="mono">#{{ latestTripEvent.tick }}</code>
              </span>
            </div>
          </div>
          <span class="trip-blocked mono">{{ blockedCalls }} calls blocked</span>
        </div>

        <SpendMeter
          :unguarded="simState.unguarded"
          :protected-totals="simState.protected"
          :saved-usd="simState.saved_usd"
          :saved-zar="simState.saved_zar"
          :currency="currency"
          :tripped="simState.tripped"
          :trip-event="latestTripEvent"
          :blocked-calls="blockedCalls"
          :chart-points="chartPoints"
          @set-currency="setCurrency"
        />

        <EventLog :rows="logRows" :trip-events="simState.trip_events" :currency="currency" />
      </div>

      <div class="side-col">
        <RuleToggles v-model:rules="rules" v-model:enabled="enabled" :currency="currency" />
      </div>
    </div>
  </main>
</template>

<style scoped>
.app-shell {
  min-height: 100vh;
  max-width: 1280px;
  margin: 0 auto;
  padding: 1.5rem 1.25rem 2.5rem;
  display: flex;
  flex-direction: column;
  gap: 1.15rem;
}
.top-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.9rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--border);
}
.brand {
  display: flex;
  flex-direction: column;
  gap: 0.28rem;
  min-width: 0;
}
.title-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.65rem;
}
.brand h1 {
  margin: 0;
  font-size: clamp(1.25rem, 2.2vw, 1.5rem);
  font-weight: 700;
  letter-spacing: -0.025em;
  color: var(--text-strong);
}
.badge {
  display: inline-flex;
  align-items: center;
  padding: 0.16rem 0.55rem;
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--text-muted);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 999px;
  white-space: nowrap;
}
.subtitle {
  margin: 0;
  font-size: 0.84rem;
  color: var(--text-muted);
}
.download-btn {
  padding: 0.5rem 0.9rem;
  font-size: 0.8rem;
  font-weight: 600;
  color: var(--accent);
  background: var(--accent-bg);
  border: 1px solid var(--accent-border);
  border-radius: 7px;
  cursor: pointer;
  white-space: nowrap;
  transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.download-btn:hover {
  color: var(--text-strong);
  background: rgba(56, 189, 248, 0.2);
  border-color: var(--accent);
}
.layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 320px;
  gap: 1rem;
  align-items: start;
}
.main-col {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}
.side-col {
  min-width: 0;
  position: sticky;
  top: 1rem;
}
.trip-banner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.65rem;
  padding: 0.65rem 0.9rem;
  background: var(--coral-bg);
  border: 1px solid var(--coral-border);
  border-radius: 8px;
  color: #fecaca;
  font-size: 0.82rem;
}
.trip-banner-left {
  display: flex;
  align-items: center;
  gap: 0.6rem;
}
.trip-dot {
  width: 8px;
  height: 8px;
  border-radius: 999px;
  background: var(--coral);
  box-shadow: 0 0 8px var(--coral);
  flex-shrink: 0;
}
.trip-banner strong {
  color: var(--text-strong);
  margin-right: 0.5rem;
}
.trip-meta {
  color: #fecaca;
}
.trip-meta code {
  padding: 0.08rem 0.35rem;
  background: rgba(9, 12, 16, 0.55);
  border: 1px solid rgba(248, 113, 113, 0.28);
  border-radius: 4px;
  color: var(--coral);
  font-size: 0.74rem;
}
.trip-blocked {
  padding: 0.16rem 0.5rem;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 700;
  color: var(--coral);
  background: rgba(9, 12, 16, 0.55);
  border: 1px solid rgba(248, 113, 113, 0.3);
}
@media (max-width: 960px) {
  .layout {
    grid-template-columns: 1fr;
  }
  .side-col {
    position: static;
  }
}
@media (max-width: 600px) {
  .app-shell {
    padding: 1rem 0.85rem 2rem;
  }
  .download-btn {
    width: 100%;
    text-align: center;
  }
}
</style>
