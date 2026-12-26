<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney, type Currency } from '../data/pricing';

export interface SpendPoint {
  tick: number;
  unguardedUsd: number;
  protectedUsd: number;
  unguardedZar: number;
  protectedZar: number;
}

const props = defineProps<{
  points: SpendPoint[];
  currency: Currency;
  tripTick: number | null;
  tripReason?: string;
}>();

const W = 640;
const H = 180;
const PAD = { top: 18, right: 16, bottom: 26, left: 68 };
const innerW = W - PAD.left - PAD.right;
const innerH = H - PAD.top - PAD.bottom;

const symbol = computed(() => (props.currency === 'USD' ? '$' : 'R'));

function getUnguardedUsd(p: SpendPoint): number {
  return p.unguardedUsd;
}

function getProtectedUsd(p: SpendPoint): number {
  return p.protectedUsd;
}

const maxTick = computed(() => Math.max(10, props.points[props.points.length - 1]?.tick ?? 10));

const maxVal = computed(() => {
  if (props.points.length === 0) return 1;
  const peak = props.points.reduce(
    (acc, p) => Math.max(acc, getUnguardedUsd(p), getProtectedUsd(p)),
    0,
  );
  return peak > 0 ? peak * 1.12 : 1;
});

function xFor(tick: number): number {
  return PAD.left + (tick / maxTick.value) * innerW;
}

function yFor(val: number): number {
  return PAD.top + innerH - (val / maxVal.value) * innerH;
}

const unguardedPath = computed(() => {
  if (props.points.length === 0) return '';
  const start = `M ${xFor(0).toFixed(1)} ${yFor(0).toFixed(1)}`;
  const rest = props.points.map((p) => `L ${xFor(p.tick).toFixed(1)} ${yFor(getUnguardedUsd(p)).toFixed(1)}`);
  return [start, ...rest].join(' ');
});

const protectedPath = computed(() => {
  if (props.points.length === 0) return '';
  const start = `M ${xFor(0).toFixed(1)} ${yFor(0).toFixed(1)}`;
  const rest = props.points.map((p) => `L ${xFor(p.tick).toFixed(1)} ${yFor(getProtectedUsd(p)).toFixed(1)}`);
  return [start, ...rest].join(' ');
});

const savedAreaPath = computed(() => {
  if (props.points.length === 0) return '';
  const top = [
    `M ${xFor(0).toFixed(1)} ${yFor(0).toFixed(1)}`,
    ...props.points.map((p) => `L ${xFor(p.tick).toFixed(1)} ${yFor(getUnguardedUsd(p)).toFixed(1)}`),
  ];
  const bottom = [
    ...[...props.points]
      .reverse()
      .map((p) => `L ${xFor(p.tick).toFixed(1)} ${yFor(getProtectedUsd(p)).toFixed(1)}`),
    `L ${xFor(0).toFixed(1)} ${yFor(0).toFixed(1)} Z`,
  ];
  return [...top, ...bottom].join(' ');
});

const latestSavedLabel = computed(() => {
  const last = props.points[props.points.length - 1];
  if (!last) return null;
  const saved = Math.max(0, last.unguardedUsd - last.protectedUsd);
  return saved > 0 ? formatMoney(saved, props.currency) : null;
});

const yTicks = computed(() => {
  const top = maxVal.value;
  return [0, 0.5, 1].map((ratio) => {
    const val = top * ratio;
    return { y: yFor(val), label: formatMoney(val, props.currency) };
  });
});

const tripMarker = computed(() => {
  if (props.tripTick === null) return null;
  const pt = props.points.find((p) => p.tick === props.tripTick);
  if (!pt) return null;
  return {
    x: xFor(pt.tick),
    y: yFor(getProtectedUsd(pt)),
    tick: pt.tick,
    protectedLabel: formatMoney(pt.protectedUsd, props.currency),
  };
});

const xMid = computed(() => Math.round(maxTick.value / 2));
</script>

<template>
  <div class="chart-wrap">
    <div class="chart-header">
      <span class="chart-title">Cumulative Spend ({{ symbol }})</span>
      <div class="legend">
        <span class="legend-item">
          <span class="dot unguarded"></span>
          Unguarded
        </span>
        <span class="legend-item">
          <span class="dot protected"></span>
          Protected
        </span>
        <span class="legend-item">
          <span class="swatch saved"></span>
          Saved<template v-if="latestSavedLabel"> ({{ latestSavedLabel }})</template>
        </span>
      </div>
    </div>

    <div v-if="points.length === 0" class="chart-empty">
      <span class="empty-dot"></span>
      <span>Press <strong>Run</strong> to plot live cumulative spend and trip point.</span>
    </div>

    <svg
      v-else
      class="chart-svg"
      :viewBox="`0 0 ${W} ${H}`"
      role="img"
      aria-label="Cumulative spend comparison chart"
    >
      <defs>
        <linearGradient id="savedFill" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="#34d399" stop-opacity="0.24" />
          <stop offset="100%" stop-color="#34d399" stop-opacity="0.04" />
        </linearGradient>
      </defs>

      <!-- Horizontal grid lines -->
      <g class="grid">
        <template v-for="t in yTicks" :key="t.label">
          <line :x1="PAD.left" :y1="t.y" :x2="W - PAD.right" :y2="t.y" stroke="#212834" stroke-width="1" />
          <text :x="PAD.left - 8" :y="t.y + 3.5" text-anchor="end" class="axis-text">{{ t.label }}</text>
        </template>
      </g>

      <!-- X-axis tick labels -->
      <text :x="PAD.left" :y="H - 7" text-anchor="start" class="axis-text">t0</text>
      <text :x="xFor(xMid)" :y="H - 7" text-anchor="middle" class="axis-text">t{{ xMid }}</text>
      <text :x="W - PAD.right" :y="H - 7" text-anchor="end" class="axis-text">t{{ maxTick }}</text>

      <!-- Saved area -->
      <path :d="savedAreaPath" fill="url(#savedFill)" />

      <!-- Lines -->
      <path :d="unguardedPath" fill="none" stroke="#f87171" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
      <path :d="protectedPath" fill="none" stroke="#34d399" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />

      <!-- Trip marker -->
      <g v-if="tripMarker">
        <line
          :x1="tripMarker.x"
          :y1="PAD.top"
          :x2="tripMarker.x"
          :y2="H - PAD.bottom"
          stroke="#f87171"
          stroke-width="1.25"
          stroke-dasharray="3 3"
          opacity="0.85"
        />
        <circle :cx="tripMarker.x" :cy="tripMarker.y" r="4.5" fill="#090c10" stroke="#f87171" stroke-width="2">
          <title>Tripped at tick #{{ tripMarker.tick }} ({{ tripMarker.protectedLabel }})</title>
        </circle>
        <text
          :x="Math.min(Math.max(tripMarker.x + 6, PAD.left + 4), W - PAD.right - 90)"
          :y="PAD.top + 10"
          class="trip-label"
        >
          TRIP t{{ tripMarker.tick }}
        </text>
      </g>
    </svg>
  </div>
</template>

<style scoped>
.chart-wrap {
  margin-top: 0.9rem;
  padding: 0.75rem 0.85rem 0.5rem;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: 8px;
}
.chart-header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.45rem;
}
.chart-title {
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.05em;
}
.legend {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  font-size: 0.72rem;
  color: var(--text-muted);
}
.legend-item {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
}
.dot {
  width: 7px;
  height: 7px;
  border-radius: 999px;
}
.dot.unguarded {
  background: var(--coral);
}
.dot.protected {
  background: var(--emerald);
}
.swatch.saved {
  width: 10px;
  height: 7px;
  border-radius: 2px;
  background: rgba(52, 211, 153, 0.25);
  border: 1px solid rgba(52, 211, 153, 0.45);
}
.chart-empty {
  height: 152px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  font-size: 0.8rem;
  color: var(--text-muted);
  border: 1px dashed var(--border);
  border-radius: 6px;
  margin-bottom: 0.3rem;
}
.empty-dot {
  width: 7px;
  height: 7px;
  border-radius: 999px;
  background: var(--text-muted);
  opacity: 0.6;
}
.chart-empty strong {
  color: var(--text-strong);
}
.chart-svg {
  display: block;
  width: 100%;
  height: auto;
  overflow: visible;
}
.axis-text {
  font-family: var(--mono);
  font-variant-numeric: tabular-nums;
  font-size: 10px;
  fill: var(--text-muted);
}
.trip-label {
  font-family: var(--mono);
  font-variant-numeric: tabular-nums;
  font-size: 9.5px;
  font-weight: 700;
  fill: var(--coral);
}
</style>
