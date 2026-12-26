<script setup lang="ts">
import { formatMoney, type BreakerRules, type Currency } from '../data/pricing';

export interface RuleToggleState {
  loop: boolean;
  velocity: boolean;
  maxTokens: boolean;
  errorStorm: boolean;
  downgrade: boolean;
}

const props = defineProps<{
  rules: BreakerRules;
  enabled: RuleToggleState;
  currency: Currency;
}>();

const emit = defineEmits<{
  (e: 'update:rules', value: BreakerRules): void;
  (e: 'update:enabled', value: RuleToggleState): void;
}>();

interface RuleDef {
  enabledKey: keyof RuleToggleState;
  ruleKey: keyof BreakerRules;
  name: string;
  hint: string;
  min: number;
  step: number;
  prefix?: string;
}

const ruleDefs: RuleDef[] = [
  {
    enabledKey: 'loop',
    ruleKey: 'max_identical_prompts',
    name: 'Loop Guard',
    hint: 'max_identical_prompts',
    min: 1,
    step: 1,
  },
  {
    enabledKey: 'velocity',
    ruleKey: 'max_session_usd',
    name: 'Session Budget',
    hint: 'max_session_usd',
    min: 0.1,
    step: 0.5,
    prefix: '$',
  },
  {
    enabledKey: 'maxTokens',
    ruleKey: 'max_rpm',
    name: 'Rate Limit (60 ticks)',
    hint: 'max_rpm',
    min: 1,
    step: 5,
  },
  {
    enabledKey: 'errorStorm',
    ruleKey: 'max_consecutive_errors',
    name: 'Error Storm (4xx/5xx)',
    hint: 'max_consecutive_errors',
    min: 1,
    step: 1,
  },
  {
    enabledKey: 'downgrade',
    ruleKey: 'max_single_call_usd',
    name: 'Single Call Cap',
    hint: 'max_single_call_usd',
    min: 0.01,
    step: 0.1,
    prefix: '$',
  },
];

function moneyEquivalent(def: RuleDef): string | null {
  if (!def.prefix || props.currency !== 'ZAR') return null;
  const zar = formatMoney(props.rules[def.ruleKey], 'ZAR');
  return def.ruleKey === 'max_single_call_usd' ? `≈ ${zar} / call` : `≈ ${zar}`;
}

function toggle(key: keyof RuleToggleState) {
  emit('update:enabled', { ...props.enabled, [key]: !props.enabled[key] });
}

function setRule(key: keyof BreakerRules, raw: string) {
  const num = Number(raw);
  if (!Number.isNaN(num) && num >= 0) {
    emit('update:rules', { ...props.rules, [key]: num });
  }
}
</script>

<template>
  <aside class="rules-panel" aria-label="Breaker rules">
    <div class="panel-header">
      <h2 class="title">Breaker Rules</h2>
      <span class="hint-top">Live policy</span>
    </div>

    <div class="rule-list">
      <div
        v-for="def in ruleDefs"
        :key="def.ruleKey"
        class="rule-row"
        :class="{ disabled: !enabled[def.enabledKey] }"
      >
        <label class="switch" :aria-label="`Toggle ${def.name}`">
          <input
            type="checkbox"
            :checked="enabled[def.enabledKey]"
            @change="toggle(def.enabledKey)"
          />
          <span class="slider"></span>
        </label>

        <div class="rule-text">
          <span class="rule-name">{{ def.name }}</span>
          <span class="rule-field mono">
            {{ def.hint }}
            <span v-if="moneyEquivalent(def)" class="zar-eq">{{ moneyEquivalent(def) }}</span>
          </span>
        </div>

        <div class="num-wrap" :title="def.prefix ? 'Stored in USD for breaker-policy.json' : undefined">
          <span v-if="def.prefix" class="prefix mono">{{ def.prefix }}</span>
          <input
            class="num-input mono"
            type="number"
            :min="def.min"
            :step="def.step"
            :aria-label="def.name"
            :value="rules[def.ruleKey]"
            :disabled="!enabled[def.enabledKey]"
            @input="setRule(def.ruleKey, ($event.target as HTMLInputElement).value)"
          />
        </div>
      </div>
    </div>
  </aside>
</template>

<style scoped>
.rules-panel {
  padding: 1rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 10px;
}
.panel-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.75rem;
}
.title {
  margin: 0;
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.06em;
}
.hint-top {
  font-size: 0.68rem;
  color: var(--text-muted);
}
.rule-list {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.rule-row {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) 4.8rem;
  align-items: center;
  gap: 0.6rem;
  padding: 0.55rem 0.65rem;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: 8px;
  transition: border-color 0.15s ease, opacity 0.15s ease;
}
.rule-row:hover {
  border-color: var(--border-strong);
}
.rule-row.disabled {
  opacity: 0.55;
}
.switch {
  position: relative;
  display: inline-block;
  width: 30px;
  height: 17px;
  flex-shrink: 0;
  cursor: pointer;
}
.switch input {
  position: absolute;
  opacity: 0;
  width: 0;
  height: 0;
}
.slider {
  position: absolute;
  inset: 0;
  background: #263040;
  border: 1px solid var(--border-strong);
  border-radius: 999px;
  transition: background-color 0.15s ease, border-color 0.15s ease;
}
.slider::before {
  content: '';
  position: absolute;
  width: 11px;
  height: 11px;
  left: 2px;
  top: 2px;
  border-radius: 999px;
  background: var(--text-muted);
  transition: transform 0.15s ease, background-color 0.15s ease;
}
.switch input:checked + .slider {
  background: var(--emerald-bg);
  border-color: var(--emerald-border);
}
.switch input:checked + .slider::before {
  transform: translateX(13px);
  background: var(--emerald);
}
.switch input:focus-visible + .slider {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}
.rule-text {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 0.08rem;
}
.rule-name {
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--text-strong);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.rule-field {
  font-size: 0.65rem;
  color: var(--text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.zar-eq {
  display: block;
  margin-top: 0.08rem;
  color: var(--accent);
  font-weight: 600;
}
.num-wrap {
  position: relative;
  display: flex;
  align-items: center;
}
.prefix {
  position: absolute;
  left: 0.45rem;
  font-size: 0.74rem;
  color: var(--text-muted);
  pointer-events: none;
}
.num-input {
  width: 100%;
  padding: 0.3rem 0.42rem;
  background: var(--bg);
  color: var(--text-strong);
  border: 1px solid var(--border-strong);
  border-radius: 6px;
  font-size: 0.78rem;
  text-align: right;
}
.prefix + .num-input {
  padding-left: 1.05rem;
}
.num-input:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
