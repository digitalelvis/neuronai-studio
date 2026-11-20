# Provider Retry & Model Fallback Design

**Spec:** `.specs/features/provider-retry-fallback/spec.md`

## Architecture Overview

Resilience is split into two orthogonal layers so HTTP transport remains agnostic of provider payload formats while model fallback preserves telemetry, pricing, and stream integrity.

```mermaid
flowchart LR
  PR["ProviderRegistry / EmbeddingsFactory"] --> HCF["HttpClientFactory"]
  HCF -->|"createUsing or new GuzzleHttpClient"| Base["Base HttpClientInterface"]
  HCF -->|"wrap when retry.enabled and max_attempts > 1"| RHC["RetryingHttpClient"]
  HCF -->|"extend decorators"| Ext["Host Decorators"]
  RHC --> Base
  PR -->|"resolve when fallbacks configured"| FBP["FallbackAIProvider"]
  FBP -->|"primary + lazy fallback providers"| Providers["Neuron AIProviderInterface"]
  Providers --> RHC
  FBP -->|"studio_fallback metadata"| Tel["TelemetryTracker & LlmNodeExecutor"]
```

## Components

| Component | Role |
| --- | --- |
| `Runtime\Http\RetryConfig` | Immutable value object parsing `config('neuronai-studio.retry')`, status sets, backoff bounds, and fallback chains. |
| `Runtime\Http\RetryingHttpClient` | `HttpClientInterface` decorator handling transient retries, equal-jitter backoff, `Retry-After` parsing, Fiber-safe sleep, stream-open-only retry, multipart resource guard, and safe warning logs. |
| `Runtime\Http\HttpClientFactory` | Container singleton building fresh per-provider base clients, wrapping with `RetryingHttpClient`, and applying host `createUsing` / `extend` hooks. |
| `Runtime\Http\FallbackAIProvider` | `AIProviderInterface` decorator lazily instantiating fallback models on retryable failures and stamping `studio_fallback` metadata onto returned `Message` objects. |
| `Registry\ProviderRegistry` | Injects `httpClient` via `HttpClientFactory` across all 18 providers in `makeProvider()` and wraps `resolve()` in `FallbackAIProvider` only when fallbacks are defined. |
| `Runtime\Rag\EmbeddingsFactory` | Injects `httpClient` via `HttpClientFactory` into all 6 default embeddings providers. |
| `Runtime\TelemetryTracker` & `LlmNodeExecutor` | Reads `studio_fallback` metadata to attribute LLM usage/cost to the effective fallback model and record `model_fallback` spans. |

## Sequence: Stream Request with Retry & Fallback

```mermaid
sequenceDiagram
  participant Caller as Agent / Node
  participant FBP as FallbackAIProvider
  participant Prim as Primary Provider
  participant RHC as RetryingHttpClient
  participant Inner as GuzzleHttpClient

  Caller->>FBP: stream(messages)
  FBP->>Prim: stream(messages)
  Prim->>RHC: stream(HttpRequest)
  RHC->>Inner: stream(HttpRequest)
  Inner-->>RHC: HttpException 503 (before body)
  RHC->>RHC: sleep(backoff + jitter)
  RHC->>Inner: stream(HttpRequest)
  alt Retry succeeds before body
    Inner-->>RHC: StreamInterface
    RHC-->>Prim: StreamInterface
    Prim-->>FBP: yields StreamChunk (yielded = true)
    FBP-->>Caller: yields StreamChunk
  else Primary retries exhausted before first chunk
    RHC-->>Prim: HttpException 503
    Prim-->>FBP: HttpException 503
    FBP->>FBP: log warning + resolve fallback model
    FBP-->>Caller: yields fallback StreamChunk + stamps studio_fallback
  end
```

## Design Pitfalls Addressed

1. **Fluent mutator unwrapping:** Providers chain `($httpClient)->withBaseUri(...)->withHeaders(...)->withTimeout(...)` in their constructors. `RetryingHttpClient` clones itself around the updated inner client so the retry decorator is never dropped.
2. **Mutable `GuzzleHttpClient` state:** `GuzzleHttpClient::withBaseUri()` and `withHeaders()` mutate `$this` in-place. `HttpClientFactory` creates a fresh client instance per provider resolution so `Authorization` / `x-goog-api-key` headers never bleed across providers.
3. **Closed multipart resources (STT):** `OpenAISpeechToText` and `ElevenLabsSpeechToText` pass `fopen()` handles that `GuzzleHttp\Psr7\Stream::__destruct()` closes after attempt 1. `RetryingHttpClient` detects `resource` entries in `HttpRequest::$body` and disables retries for non-replayable bodies.
4. **Amp Fiber concurrency:** `ConcurrentBranchScheduler` runs parallel workflow branches in Amp fibers. `RetryingHttpClient` uses `Amp\delay()` inside fibers and `usleep()` outside, plus accepts an injectable sleeper closure for instant tests.
5. **Conditional `FallbackAIProvider` wrapping:** `ProviderRegistry::resolve()` returns the concrete provider class (e.g. `Gemini`) untouched whenever no fallback is configured for `(provider, model)`, preserving existing `instanceof` contracts and callers.
