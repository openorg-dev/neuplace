# Auto-Tagging

Auto-tagging assigns at most one `topic` and one `purpose` from closed lists defined in `config/tagging.php` to each shared `Source`.

## How It Works

1. **Dispatching:** `App\Services\Tagging\SourceClassificationDispatcher` queues `App\Jobs\ClassifySourceJob` on the `low` queue when:
   - A classifier is configured (Google Gemini or Ollama in **Settings > AI**, or `GEMINI_API_KEY` for Gemini).
   - The source has not already been successfully classified (`status_tagging !== 'success'`).
   - A triggering or subscribing user has opted in (`preferences['auto_tagging'] === true`) and accepted the active provider (`preferences['auto_tagging_provider']`).
2. **Classification:** `App\Services\Tagging\PrismSourceClassifier` uses Prism structured output (`EnumSchema` built from `TaggingVocabulary`) with the active provider and model configured in **Settings > AI** (or `config/tagging.php` `TAGGING_MODEL` for Gemini). If evidence is insufficient, the model returns `unknown` rather than guessing.
3. **Configuration & Consent Check at Execution:** `ClassifySourceJob` resolves the active provider configuration once and re-checks the triggering user's opt-in and accepted provider before making any external request. Switching providers pauses new classifications for a user until they accept the new provider in **Settings > Content**.

## Describing Sources Again

A described source is not sent again by itself. The owner (`ce-admin`) can start a new run with **Describe again** in **Settings > Content**, or with a box while accepting a new provider. `App\Services\Tagging\SourceRedescription` runs it as one job batch (`describe-sources-again`) over the described sources the owner follows:

- One run at a time on an install; a run with no end after 6 hours no longer blocks a new one.
- The current topic, kind and status stay until a new answer is stored, also when a request fails. An answer without a topic replaces the old topic.
- If the provider is switched during a run, the remaining jobs end without sending anything.

`php artisan tagging:reclassify --user=` does the same from the command line, without the batch.

## Privacy Guardrails

- Only public publisher metadata (source kind, display name, primary domain, and description) is sent to the active AI provider. Email bodies and user data are never sent.
- For newsletter platforms where the resolved domain is the platform itself (`substack.com`, `mail.beehiiv.com`), `App\Services\Tagging\NewsletterPlatformPage` fetches only the public publication page description. Other domains are never queried this way, and the sender's local-part and constructed URL are never stored or logged.

## Local Ollama

When running Neuplace in Docker Desktop and Ollama on the host machine, use `http://host.docker.internal:11434` as the address in **Settings > AI** and ensure Ollama is listening on a reachable interface (`OLLAMA_HOST`).

In **Settings > AI**, the Ollama Connect and Edit windows query `{address}/api/tags` via `App\Services\Ai\OllamaModels` so you can pick from the models installed on that server. If the list cannot be fetched or no models are installed, the Model field falls back to manual text entry with a short status note.

Requests to Ollama turn off model "thinking" (`think: false`): reasoning models could otherwise think past the 55-second timeout before picking a topic and kind.

## Connection Health

AI-dependent settings (such as **Describe my sources** in **Settings > Content**) read the stored connection state from `App\Services\Ai\AiConnectionHealth` without sending requests on page load.

- **States:** `NotConfigured` (no usable key/address), `Untested` (configured, or configuration changed since the last check), `Failed` (last non-temporary check failed with an `AiConnectionProblem`), and `Healthy` (last check succeeded, or `services.source_classifier` is not `gemini`).
- **When it is tested:** Connecting or editing a provider in **Settings > AI** tests the values before storing them, and switching with **Use** tests the saved values before activating the provider (all subject to the `ai_connection_test` rate limit). Running **Test connection** tests only the currently saved configuration and updates the stored state. Background classification jobs (`ClassifySourceJob`) also record successes (when the provider answered) and connection-wide failures (`KeyRejected`, `ModelNotFound`, `OutOfCredit`, `Unreachable`, `WrongAddress`); per-source errors (such as timeouts or unexpected responses) and temporary errors (`RateLimited`, `Overloaded`) leave the stored state unchanged.
- **What is stored:** `ai_connection_checks` stores one row per provider with `provider`, `ok`, nullable `problem`, `checked_at`, and an HMAC-SHA256 `fingerprint` (keyed with `APP_KEY`) over the resolved provider, key, URL, and model. The API key itself is never stored in `ai_connection_checks` or logged.
- **Job blocking:** Only `Failed` with a rejection (`KeyRejected`, `ModelNotFound`, `OutOfCredit`) blocks `ClassifySourceJob`, `BackfillSourceClassificationJob`, and `tagging:reclassify`. `Untested` and transient failures such as `Unreachable` do not block jobs.

## Worker Configuration Note

`config/tagging.php` is loaded when queue workers boot. After adding or modifying topics or purposes, restart the `worker` service so running workers pick up the updated enum schema.
