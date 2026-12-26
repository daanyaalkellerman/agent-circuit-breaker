# Agent Circuit Breaker

A pre-call LLM proxy and live simulator that halts runaway AI agent loops before they burn through your token budget.

> **R0 Live Playground:** The web UI runs an in-browser simulation engine with deterministic mock traces so you can test all 5 breaker rules without an API key or backend.

## Docker Quickstart

```bash
docker compose up --build -d
curl -s http://localhost:8080/health
open http://localhost:5173
```

## Circuit Breaker Rules

| Rule | Trigger | Action |
| :--- | :--- | :--- |
| **Max Calls** | `call_count >= max_calls` | Trip (`429`) |
| **Budget Cap** | `total_cost_usd >= max_cost_usd` | Trip (`429`) |
| **Loop Detection** | Identical prompt/tool hash repeated `>= N` times | Trip (`429`) |
| **Token Spike** | Single request tokens `> max_tokens_per_call` | Trip (`429`) |
| **Error Streak** | Consecutive upstream `4xx`/`5xx` `>= max_errors` | Trip (`429`) |

## Architecture Decision Notes

1. **Decoupled `pricing.json`:** Model rates live in a single root `pricing.json` consumed by both the PHP proxy and the Vue simulator, keeping cost math identical without code duplication or DB migrations.
2. **Pre-call circuit breaking:** Every request is evaluated against session state *before* forwarding upstream, ensuring zero wasted spend once a threshold is crossed.
3. **Deterministic `MockUpstream`:** `UPSTREAM_MODE=mock` (default) returns reproducible token counts, latencies, and failure modes so CI and local testing never require paid AI APIs.
