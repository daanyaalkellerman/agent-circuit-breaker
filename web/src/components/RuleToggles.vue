<script setup lang="ts">
import type { BreakerRules } from '../data/pricing';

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
}>();

const emit = defineEmits<{
  (e: 'update:rules', value: BreakerRules): void;
  (e: 'update:enabled', value: RuleToggleState): void;
}>();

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
  <section class="rules-panel">
    <h2 class="title">Breaker Rules</h2>
    <div class="rule-list">
      <label class="rule-row">
        <input type="checkbox" :checked="enabled.loop" @change="toggle('loop')" />
        <span class="label">Loop (identical prompts)</span>
        <input
          type="number"
          min="1"
          step="1"
          :value="rules.max_identical_prompts"
          :disabled="!enabled.loop"
          @input="setRule('max_identical_prompts', ($event.target as HTMLInputElement).value)"
        />
      </label>
      <label class="rule-row">
        <input type="checkbox" :checked="enabled.velocity" @change="toggle('velocity')" />
        <span class="label">Velocity ($/5m / session $)</span>
        <input
          type="number"
          min="0.1"
          step="0.5"
          :value="rules.max_session_usd"
          :disabled="!enabled.velocity"
          @input="setRule('max_session_usd', ($event.target as HTMLInputElement).value)"
        />
      </label>
      <label class="rule-row">
        <input type="checkbox" :checked="enabled.maxTokens" @change="toggle('maxTokens')" />
        <span class="label">Max Tokens (RPM cap)</span>
        <input
          type="number"
          min="1"
          step="5"
          :value="rules.max_rpm"
          :disabled="!enabled.maxTokens"
          @input="setRule('max_rpm', ($event.target as HTMLInputElement).value)"
        />
      </label>
      <label class="rule-row">
        <input type="checkbox" :checked="enabled.errorStorm" @change="toggle('errorStorm')" />
        <span class="label">Error Storm (4xx/5xx streak)</span>
        <input
          type="number"
          min="1"
          step="1"
          :value="rules.max_consecutive_errors"
          :disabled="!enabled.errorStorm"
          @input="setRule('max_consecutive_errors', ($event.target as HTMLInputElement).value)"
        />
      </label>
      <label class="rule-row">
        <input type="checkbox" :checked="enabled.downgrade" @change="toggle('downgrade')" />
        <span class="label">Downgrade (max $/call)</span>
        <input
          type="number"
          min="0.01"
          step="0.1"
          :value="rules.max_single_call_usd"
          :disabled="!enabled.downgrade"
          @input="setRule('max_single_call_usd', ($event.target as HTMLInputElement).value)"
        />
      </label>
    </div>
  </section>
</template>

<style scoped>
.rules-panel {
  padding: 0.9rem 1rem;
  background: #12151c;
  border: 1px solid #232834;
  border-radius: 8px;
}
.title {
  margin: 0 0 0.75rem;
  font-size: 0.9rem;
  color: #94a3b8;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}
.rule-list {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
}
.rule-row {
  display: grid;
  grid-template-columns: auto 1fr 5.5rem;
  align-items: center;
  gap: 0.6rem;
  font-size: 0.85rem;
  color: #e2e8f0;
}
.rule-row input[type='number'] {
  padding: 0.25rem 0.4rem;
  background: #0b0e14;
  color: #f8fafc;
  border: 1px solid #2d3546;
  border-radius: 4px;
  font-variant-numeric: tabular-nums;
}
.rule-row input[type='number']:disabled {
  opacity: 0.45;
}
</style>
