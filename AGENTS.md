# Project Rules: Agent Circuit Breaker (R0 MVP)
- Stack: PHP 8.3 (no heavy framework, PSR-4, PDO), MySQL 8 / TiDB-compatible (NO triggers, NO stored procedures), Vue 3 + TypeScript + Vite, Docker Compose.
- Layout: `pricing.json`, `db/schema.sql`, `proxy/{src,public,tests}`, `web/src/{data,engine,components}`.
- Rules: Keep responses concise (no long prose or tutorials). Edit/create ONLY the exact files named in the prompt. Do NOT scan unrelated folders (especially `web/node_modules` or `proxy/vendor`). Do NOT install unrequested packages. Output micro-diffs on edits. Never run auto-fix retry loops—run a command once, stop, and report errors.
- Paid AI APIs: OFF by default. Default upstream is deterministic MockUpstream (`UPSTREAM_MODE=mock`).
