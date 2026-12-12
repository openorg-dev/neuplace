# Auto-Tagging

Auto-tagging assigns at most one `topic` and one `purpose` from closed lists defined in `config/tagging.php` to each shared `Source`.

## How It Works

1. **Dispatching:** `App\Services\Tagging\SourceClassificationDispatcher` queues `App\Jobs\ClassifySourceJob` on the `low` queue when:
   - A classifier is configured (a Gemini API key is set in Settings > AI or via `GEMINI_API_KEY` when using the default `gemini` driver).
   - The source has not already been successfully classified (`status_tagging !== 'success'`).
   - A triggering or subscribing user has opted in (`preferences['auto_tagging'] === true`).
2. **Classification:** `App\Services\Tagging\GeminiSourceClassifier` uses Prism structured output (`EnumSchema` built from `TaggingVocabulary`) at temperature `0` with the model configured in Settings > AI or `config/tagging.php` (`TAGGING_MODEL`). If evidence is insufficient, the model returns `unknown` rather than guessing.
3. **Configuration & Consent Check at Execution:** `ClassifySourceJob` re-checks the triggering user's opt-in and verifies AI is still configured before making any external request.

## Privacy Guardrails

- Only public publisher metadata (source kind, display name, primary domain, and description) is sent to Gemini. Email bodies and user data are never sent.
- For newsletter platforms where the resolved domain is the platform itself (`substack.com`, `mail.beehiiv.com`), `App\Services\Tagging\NewsletterPlatformPage` fetches only the public publication page description. Other domains are never queried this way, and the sender's local-part and constructed URL are never stored or logged.

## Worker Configuration Note

`config/tagging.php` is loaded when queue workers boot. After adding or modifying topics or purposes, restart the `worker` service so running workers pick up the updated enum schema.
