<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import EventLog, { type TickLogRow } from './components/EventLog.vue';
import RuleToggles, { type RuleToggleState } from './components/RuleToggles.vue';
import ScenarioBar from './components/ScenarioBar.vue';
import SpendMeter from './components/SpendMeter.vue';
import {
  PRICING,
  type BreakerRules,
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

const scenarios: Scenario[] = (PRICING as { scenarios?: Scenario[] }).scenarios ?? [];
const activeScenarioId = ref<ScenarioId>(
  (scenarios[0]?.id ?? 'runaway_loop') as ScenarioId,
);
const running = ref(false);
const speed = ref<1 | 2 | 4>(1);
const currency = ref<'USD' | 'ZAR'>('USD');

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
  if (key.includes('token') || key.includes('spike') || key.includes('expensive')) {
    return {
      model_id: PRICING.models[PRICING.models.length - 1]?.id ?? modelId,
      input_tokens: 25000,
      output_tokens: 8000,
      prompt_hash: `big-${tick}`,
      status_code: 200,
    };
  }
  if (key.includes('velocity') || key.includes('burst') || key.includes('rpm')) {
    return {
      model_id: modelId,
      input_tokens: 2000,
      output_tokens: 600,
      prompt_hash: `vel-${tick}`,
      status_code: 200,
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
  const tickInput = buildTickForScenario(activeScenarioId.value, simState.value.tick);
  const prevEventsCount = simState.value.trip_events.length;
  const next = stepSimulation(simState.value, tickInput, effectiveRules.value);
  simState.value = next;

  const newEvent =
    next.trip_events.length > prevEventsCount
      ? next.trip_events[next.trip_events.length - 1]
      : undefined;

  logRows.value.push({
    tick: next.tick,
    model_id: tickInput.model_id,
    status_code: tickInput.status_code,
    call_usd: calculateCallUsd(
      tickInput.model_id,
      tickInput.input_tokens,
      tickInput.output_tokens,
    ),
    tripped: next.tripped,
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
}

function cycleSpeed() {
  speed.value = speed.value === 1 ? 2 : speed.value === 2 ? 4 : 1;
}

function toggleCurrency() {
  currency.value = currency.value === 'USD' ? 'ZAR' : 'USD';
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
    <div class="top-row">
      <div class="brand">
        <h1>Agent Circuit Breaker</h1>
        <span class="subtitle">Live Cost &amp; Loop Simulator</span>
      </div>
      <button type="button" class="download-btn" @click="downloadPolicy">
        Download breaker-policy.json
      </button>
    </div>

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

    <SpendMeter
      :unguarded="simState.unguarded"
      :protected-totals="simState.protected"
      :saved-usd="simState.saved_usd"
      :saved-zar="simState.saved_zar"
      :currency="currency"
      @toggle-currency="toggleCurrency"
    />

    <div class="grid-two">
      <RuleToggles v-model:rules="rules" v-model:enabled="enabled" />
      <EventLog :rows="logRows" :trip-events="simState.trip_events" />
    </div>
  </main>
</template>

<style scoped>
.app-shell {
  min-height: 100vh;
  width: 100%;
  box-sizing: border-box;
  max-width: 1160px;
  margin: 0 auto;
  padding: 1.5rem 1.25rem 2.5rem;
  display: flex;
  flex-direction: column;
  gap: 1.15rem;
  overflow-x: hidden;
  color: #f8fafc;
  background:
    radial-gradient(circle at 15% 0%, rgba(56, 189, 248, 0.08), transparent 40%),
    radial-gradient(circle at 85% 10%, rgba(74, 222, 128, 0.06), transparent 35%);
}
.top-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.9rem;
  padding-bottom: 0.25rem;
}
.brand {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}
.brand h1 {
  margin: 0;
  font-size: clamp(1.25rem, 2.5vw, 1.6rem);
  font-weight: 700;
  letter-spacing: -0.02em;
  color: #f8fafc;
}
.subtitle {
  font-size: 0.85rem;
  color: #94a3b8;
}
.download-btn {
  padding: 0.55rem 1rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #052e16;
  background: linear-gradient(135deg, #4ade80, #22c55e);
  border: 1px solid rgba(74, 222, 128, 0.5);
  border-radius: 8px;
  cursor: pointer;
  transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
  box-shadow: 0 2px 10px rgba(34, 197, 94, 0.2);
}
.download-btn:hover {
  filter: brightness(1.08);
  transform: translateY(-1px);
  box-shadow: 0 4px 14px rgba(34, 197, 94, 0.3);
}
.download-btn:active {
  transform: translateY(0);
}
.grid-two {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr);
  gap: 1.15rem;
  align-items: start;
}
@media (max-width: 860px) {
  .grid-two {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 600px) {
  .app-shell {
    padding: 1rem 0.85rem 2rem;
    gap: 0.9rem;
  }
  .download-btn {
    width: 100%;
    text-align: center;
  }
}
</style>
