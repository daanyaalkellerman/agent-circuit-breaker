export type Currency = 'USD' | 'ZAR';

export function formatMoney(usdAmount: number, currency: Currency): string {
  const amount =
    currency === 'ZAR' ? usdAmount * PRICING.usd_to_zar_snapshot : usdAmount;
  const abs = Math.abs(amount);
  const decimals = abs > 0 && abs < 0.01 ? 4 : 2;
  const [intPart = '0', fracPart] = abs.toFixed(decimals).split('.');
  const formattedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  const symbol = currency === 'ZAR' ? 'R' : '$';
  const sign = amount < 0 ? '-' : '';
  return fracPart !== undefined
    ? `${sign}${symbol}${formattedInt}.${fracPart}`
    : `${sign}${symbol}${formattedInt}`;
}

export interface ModelPricing {
  id: string;
  provider: string;
  input_per_1m: number;
  output_per_1m: number;
}

export interface PricingCatalog {
  currency: 'USD';
  usd_to_zar_snapshot: number;
  updated_at: string;
  models: ModelPricing[];
}

export const PRICING: PricingCatalog = {
  currency: 'USD',
  usd_to_zar_snapshot: 17.72,
  updated_at: '2026-12-26',
  models: [
    {
      id: 'gemini-3.8-flash-2026',
      provider: 'Google',
      input_per_1m: 0.75,
      output_per_1m: 3.75,
    },
    {
      id: 'gemini-3.8-flash-2027',
      provider: 'Google',
      input_per_1m: 1.5,
      output_per_1m: 7.5,
    },
    {
      id: 'gemini-2.5-flash-lite',
      provider: 'Google',
      input_per_1m: 0.1,
      output_per_1m: 0.4,
    },
    {
      id: 'gpt-6-luna',
      provider: 'OpenAI',
      input_per_1m: 0.1,
      output_per_1m: 0.5,
    },
    {
      id: 'gpt-6.2-sol',
      provider: 'OpenAI',
      input_per_1m: 2.0,
      output_per_1m: 10.0,
    },
    {
      id: 'gpt-6.3-astra',
      provider: 'OpenAI',
      input_per_1m: 8.0,
      output_per_1m: 40.0,
    },
    {
      id: 'claude-haiku-5.5',
      provider: 'Anthropic',
      input_per_1m: 0.1,
      output_per_1m: 0.5,
    },
    {
      id: 'claude-sonnet-5.6',
      provider: 'Anthropic',
      input_per_1m: 2.0,
      output_per_1m: 10.0,
    },
    {
      id: 'claude-fable-5.2',
      provider: 'Anthropic',
      input_per_1m: 8.0,
      output_per_1m: 40.0,
    },
  ],
};

export interface BreakerRules {
  max_rpm: number;
  max_identical_prompts: number;
  max_consecutive_errors: number;
  max_session_usd: number;
  max_single_call_usd: number;
}

export const DEFAULT_RULES: BreakerRules = {
  max_rpm: 30,
  max_identical_prompts: 3,
  max_consecutive_errors: 5,
  max_session_usd: 5.0,
  max_single_call_usd: 1.0,
};

export type ScenarioId = 'runaway_loop' | 'jan1_price_hike' | 'retry_storm';

export interface ScenarioTickTemplate {
  model_id: string;
  input_tokens: number;
  output_tokens: number;
  prompt_hash: string;
  status_code: number;
}

export interface Scenario {
  id: ScenarioId;
  name: string;
  description: string;
  ticks_total: number;
  model_id: string;
  compare_model_id?: string;
  tick_template: ScenarioTickTemplate;
}

export const SCENARIOS: Scenario[] = [
  {
    id: 'runaway_loop',
    name: 'Runaway Loop',
    description: 'Identical prompt repeated in a tight loop on claude-fable-5.2.',
    ticks_total: 40,
    model_id: 'claude-fable-5.2',
    tick_template: {
      model_id: 'claude-fable-5.2',
      input_tokens: 20000,
      output_tokens: 2000,
      prompt_hash: 'loop-hash-fable-01',
      status_code: 200,
    },
  },
  {
    id: 'jan1_price_hike',
    name: 'Jan 1 Price Hike',
    description: 'Same workload comparing gemini-3.8-flash-2026 vs gemini-3.8-flash-2027.',
    ticks_total: 60,
    model_id: 'gemini-3.8-flash-2027',
    compare_model_id: 'gemini-3.8-flash-2026',
    tick_template: {
      model_id: 'gemini-3.8-flash-2027',
      input_tokens: 40000,
      output_tokens: 10000,
      prompt_hash: 'hike-hash-flash-01',
      status_code: 200,
    },
  },
  {
    id: 'retry_storm',
    name: 'Retry Storm (429s)',
    description: 'Upstream 429 rate-limit responses triggering repeated retries.',
    ticks_total: 35,
    model_id: 'gpt-6.2-sol',
    tick_template: {
      model_id: 'gpt-6.2-sol',
      input_tokens: 12000,
      output_tokens: 0,
      prompt_hash: 'retry-hash-sol-429',
      status_code: 429,
    },
  },
];
