# Provider Retry & Model Fallback Specification

**Issue:** [#123](https://github.com/digitalelvis/neuronai-studio/issues/123)

## Problem Statement

Transient provider errors (`429`, `5xx`, `529`, network failures) reach end users directly and fail the entire chat turn or workflow execution. Neither `ProviderRegistry` nor `EmbeddingsFactory` nor Neuron's default `GuzzleHttpClient` performs automatic retries. Additionally, host apps need an extension point to customize or decorate HTTP clients without overriding `ProviderRegistry::makeProvider()`, and optional per-provider model fallback with accurate usage/cost attribution.

## Goals

- Retry transient HTTP and network failures automatically with exponential backoff, equal jitter, and `Retry-After` support across all chat, media, and embeddings providers.
- Keep streaming safe by retrying only when opening the stream, never after body chunks begin streaming.
- Expose an extensible `HttpClientFactory` seam so host apps can replace the base HTTP client or append decorators without duplicating provider wiring.
- Support optional per-provider model fallbacks (`FallbackAIProvider`) that preserve accurate tracing and usage cost attribution.

## Out of Scope

| Feature | Reason |
| --- | --- |
| Mid-stream retry after body consumption starts | Reopening mid-stream would duplicate partial text or tool calls |
| Retrying non-replayable PHP stream resources (`fopen`) | Multipart file handles (STT) are closed after first send by Guzzle PSR-7 streams |
| Standalone exported PHP agents (`AgentExporter`) | Exported classes instantiate Neuron providers directly outside `ProviderRegistry` |
| Circuit-breaker persistence across requests | Host apps can layer one via `HttpClientFactory::extend()` |

---

## Requirements

- **RTY-01 (Retryable failures):** `RetryingHttpClient` decorates `NeuronAI\HttpClient\HttpClientInterface` and retries configured transient status codes (default `[408, 429, 500, 502, 503, 504, 529]`) and network errors (`HttpException` with `response === null` when `retry_network_errors` is true). Client errors (`400`, `401`, `403`, `404`, `422`) fail immediately on attempt 1.
- **RTY-02 (Backoff, jitter & `Retry-After`):** Delay uses exponential backoff (`base_delay_ms * 2^(attempt - 1)`) with equal jitter (`[delay/2, delay]`) or RFC 9110 `Retry-After` (numeric seconds or HTTP-date, case-insensitive header lookup), always capped at `max_delay_ms`. Sleep integrates with Amp Fibers (`Amp\delay`) when inside a fiber and falls back to `usleep` otherwise.
- **RTY-03 (Stream & body safety):** `stream()` retries only when opening the stream fails before `StreamInterface` is returned; errors while reading the stream propagate without retry. Requests with non-replayable PHP `resource` bodies (multipart `fopen`) skip retries. Non-throwing `HttpClientInterface` implementations (e.g., `AmpHttpClient`) returning retryable status codes in `HttpResponse` are also retried in `request()`.
- **RTY-04 (Configuration):** `config/neuronai-studio.php` defines `retry` with `enabled` (true), `max_attempts` (3), `base_delay_ms` (600), `max_delay_ms` (5000), `status_codes`, `retry_network_errors` (true), `log_channel`, `fallback_max_attempts` (1), and `fallbacks`.
- **RTY-05 (Extensible `HttpClientFactory`):** Registered as a container singleton with `createUsing()` (replace base client factory) and `extend()` (append client decorator), plus pass-through methods on `ProviderRegistry`. Explicit `$config['httpClient']` takes precedence untouched. Mutable `GuzzleHttpClient` instances are never shared across providers.
- **RTY-06 (Full provider coverage):** `HttpClientFactory` wires into all 18 chat and media providers in `ProviderRegistry::makeProvider()` and all 6 embeddings providers in `EmbeddingsFactory`.
- **RTY-07 (Optional model fallback):** `FallbackAIProvider` (`AIProviderInterface`) wraps the resolved provider in `ProviderRegistry::resolve()` only when `retry.fallbacks[provider][model]` is configured. It falls back lazily after primary retries exhaust on retryable `HttpException` across `chat()`, `stream()` (only before yielding the first chunk), and `structured()`, preventing self-cycles.
- **RTY-08 (Telemetry & cost attribution):** Fallback responses carry `studio_fallback` metadata. `TelemetryTracker` and `LlmNodeExecutor` attribute `llm_inference` spans/usage costs to the effective fallback provider/model, and `TelemetryTracker` records a zero-cost `model_fallback` span (`type: 'fallback'`).
- **RTY-09 (Safe structured logging):** Retries and fallbacks emit structured warning logs containing provider, method/operation, query-stripped URI, status code, attempt/models, delay, and truncated error message, without leaking API keys or authorization headers.

---

## Acceptance Criteria

1. WHEN a request returns HTTP `503` followed by `200` THEN `RetryingHttpClient` SHALL succeed with 2 calls and 1 backoff wait.
2. WHEN a request returns HTTP `400`, `401`, or `403` THEN `RetryingHttpClient` SHALL fail immediately with 1 call and 0 waits.
3. WHEN transient failures persist THEN `RetryingHttpClient` SHALL throw the last `HttpException` after `max_attempts` calls.
4. WHEN `stream()` succeeds on open and fails mid-body THEN zero retries SHALL occur.
5. WHEN resolving `gemini`, `openai`, `anthropic`, `ollama`, or any configured provider/embeddings driver THEN the injected HTTP client SHALL enforce the retry policy unless overridden explicitly.
6. WHEN a model fallback succeeds THEN telemetry and usage spans SHALL reflect the fallback model and record a `model_fallback` span.
