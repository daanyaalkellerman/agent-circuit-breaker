import {
  PRICING,
  type BreakerRules,
  type ModelPricing,
  type ScenarioTickTemplate,
} from '../data/pricing';

export type TripReason =
  | 'max_rpm'
  | 'max_identical_prompts'
  | 'max_consecutive_errors'
  | 'max_session_usd'
  | 'max_single_call_usd';

export interface TripEvent {
  tick: number;
  reason: TripReason;
  detail: string;
}

export interface CostTotals {
  usd: number;
  zar: number;
  calls: number;
  tokens_in: number;
  tokens_out: number;
}

export interface SimulatorState {
  tick: number;
  tripped: boolean;
  trip_events: TripEvent[];
  unguarded: CostTotals;
  protected: CostTotals;
  saved_usd: number;
  saved_zar: number;
  recent_ticks: number[];
  last_prompt_hash: string | null;
  identical_prompt_streak: number;
  consecutive_errors: number;
}

export function usdToZar(usd: number, rate: number = PRICING.usd_to_zar_snapshot): number {
  return Number((usd * rate).toFixed(4));
}

export function findModelPricing(modelId: string): ModelPricing | undefined {
  return PRICING.models.find((m) => m.id === modelId);
}

export function calculateCallUsd(
  modelId: string,
  inputTokens: number,
  outputTokens: number,
): number {
  const model = findModelPricing(modelId);
  if (!model) return 0;
  const inputCost = (inputTokens / 1_000_000) * model.input_per_1m;
  const outputCost = (outputTokens / 1_000_000) * model.output_per_1m;
  return Number((inputCost + outputCost).toFixed(6));
}

export function createInitialState(): SimulatorState {
  return {
    tick: 0,
    tripped: false,
    trip_events: [],
    unguarded: { usd: 0, zar: 0, calls: 0, tokens_in: 0, tokens_out: 0 },
    protected: { usd: 0, zar: 0, calls: 0, tokens_in: 0, tokens_out: 0 },
    saved_usd: 0,
    saved_zar: 0,
    recent_ticks: [],
    last_prompt_hash: null,
    identical_prompt_streak: 0,
    consecutive_errors: 0,
  };
}

export function evaluateBreakerRules(
  state: SimulatorState,
  callUsd: number,
  promptHash: string,
  statusCode: number,
  rules: BreakerRules,
): TripReason | null {
  if (callUsd > rules.max_single_call_usd) {
    return 'max_single_call_usd';
  }
  if (state.protected.usd + callUsd > rules.max_session_usd) {
    return 'max_session_usd';
  }

  const nextRpmCount = state.recent_ticks.length + 1;
  if (nextRpmCount > rules.max_rpm) {
    return 'max_rpm';
  }

  const nextStreak = state.last_prompt_hash === promptHash ? state.identical_prompt_streak + 1 : 1;
  if (nextStreak > rules.max_identical_prompts) {
    return 'max_identical_prompts';
  }

  const nextErrors = statusCode >= 400 ? state.consecutive_errors + 1 : 0;
  if (nextErrors >= rules.max_consecutive_errors) {
    return 'max_consecutive_errors';
  }

  return null;
}

export function stepSimulation(
  prev: SimulatorState,
  tickInput: ScenarioTickTemplate,
  rules: BreakerRules,
): SimulatorState {
  const nextTick = prev.tick + 1;
  const callUsd = calculateCallUsd(
    tickInput.model_id,
    tickInput.input_tokens,
    tickInput.output_tokens,
  );

  const unguardedUsd = Number((prev.unguarded.usd + callUsd).toFixed(6));
  const unguarded: CostTotals = {
    usd: unguardedUsd,
    zar: usdToZar(unguardedUsd),
    calls: prev.unguarded.calls + 1,
    tokens_in: prev.unguarded.tokens_in + tickInput.input_tokens,
    tokens_out: prev.unguarded.tokens_out + tickInput.output_tokens,
  };

  if (prev.tripped) {
    const savedUsd = Number((unguarded.usd - prev.protected.usd).toFixed(6));
    return {
      ...prev,
      tick: nextTick,
      unguarded,
      saved_usd: savedUsd,
      saved_zar: usdToZar(savedUsd),
    };
  }

  const tripReason = evaluateBreakerRules(
    prev,
    callUsd,
    tickInput.prompt_hash,
    tickInput.status_code,
    rules,
  );

  if (tripReason !== null) {
    const tripEvent: TripEvent = {
      tick: nextTick,
      reason: tripReason,
      detail: `Tripped ${tripReason} at tick ${nextTick}`,
    };
    const savedUsd = Number((unguarded.usd - prev.protected.usd).toFixed(6));
    return {
      ...prev,
      tick: nextTick,
      tripped: true,
      trip_events: [...prev.trip_events, tripEvent],
      unguarded,
      saved_usd: savedUsd,
      saved_zar: usdToZar(savedUsd),
    };
  }

  const protectedUsd = Number((prev.protected.usd + callUsd).toFixed(6));
  const protectedTotals: CostTotals = {
    usd: protectedUsd,
    zar: usdToZar(protectedUsd),
    calls: prev.protected.calls + 1,
    tokens_in: prev.protected.tokens_in + tickInput.input_tokens,
    tokens_out: prev.protected.tokens_out + tickInput.output_tokens,
  };

  const recentTicks = [...prev.recent_ticks, nextTick].slice(-60);
  const identicalStreak =
    prev.last_prompt_hash === tickInput.prompt_hash ? prev.identical_prompt_streak + 1 : 1;
  const consecutiveErrors = tickInput.status_code >= 400 ? prev.consecutive_errors + 1 : 0;
  const savedUsd = Number((unguarded.usd - protectedTotals.usd).toFixed(6));

  return {
    tick: nextTick,
    tripped: false,
    trip_events: prev.trip_events,
    unguarded,
    protected: protectedTotals,
    saved_usd: savedUsd,
    saved_zar: usdToZar(savedUsd),
    recent_ticks: recentTicks,
    last_prompt_hash: tickInput.prompt_hash,
    identical_prompt_streak: identicalStreak,
    consecutive_errors: consecutiveErrors,
  };
}
