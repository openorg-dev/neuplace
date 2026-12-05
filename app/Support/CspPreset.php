<?php

namespace App\Support;

use Spatie\Csp\Directive;
use Spatie\Csp\Keyword;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;

class CspPreset implements Preset
{
    public function configure(Policy $policy): void
    {
        if (request()->is('horizon*')) {
            $policy
                ->add(Directive::DEFAULT, Keyword::SELF)
                ->add(Directive::SCRIPT, Keyword::SELF)
                ->add(Directive::SCRIPT, Keyword::UNSAFE_INLINE)
                ->add(Directive::SCRIPT, Keyword::UNSAFE_EVAL)
                ->add(Directive::STYLE, Keyword::SELF)
                ->add(Directive::STYLE, Keyword::UNSAFE_INLINE)
                ->add(Directive::STYLE, 'https://fonts.googleapis.com')
                ->add(Directive::STYLE, 'https://fonts.bunny.net')
                ->add(Directive::IMG, Keyword::SELF)
                ->add(Directive::IMG, 'data:')
                ->add(Directive::FONT, Keyword::SELF)
                ->add(Directive::FONT, 'data:')
                ->add(Directive::FONT, 'https://fonts.gstatic.com')
                ->add(Directive::FONT, 'https://fonts.bunny.net')
                ->add(Directive::CONNECT, Keyword::SELF);

            return;
        }

        $policy
            ->add(Directive::DEFAULT, Keyword::SELF)
            ->add(Directive::SCRIPT, Keyword::SELF)
            ->addNonce(Directive::SCRIPT)
            ->add(Directive::SCRIPT, Keyword::STRICT_DYNAMIC)
            ->add(Directive::SCRIPT, Keyword::UNSAFE_EVAL);

        $policy
            ->add(Directive::STYLE, Keyword::SELF)
            ->add(Directive::STYLE, Keyword::UNSAFE_INLINE)            // Re-added due to Alpine.js x-show / infinite scroll bug
            ->add(Directive::IMG, Keyword::SELF)
            ->add(Directive::IMG, 'data:')
            ->add(Directive::IMG, 'https:')
            ->add(Directive::IMG, 'blob:')
            ->add(Directive::FONT, Keyword::SELF)
            ->add(Directive::FONT, 'data:')
            ->add(Directive::CONNECT, Keyword::SELF)
            ->add(Directive::CONNECT, $this->reverbConnectSources());

        $policy
            ->add(Directive::FRAME, Keyword::SELF)
            ->add(Directive::FRAME, 'data:');

        $policy
            ->add(Directive::FRAME, config('services.render_domain'))
            ->add(Directive::FRAME, 'https://www.youtube-nocookie.com')
            ->add(Directive::FRAME_ANCESTORS, Keyword::SELF)
            ->add(Directive::FORM_ACTION, Keyword::SELF)
            ->add(Directive::FORM_ACTION, 'https://accounts.google.com');

        $policy
            ->add(Directive::OBJECT, Keyword::NONE)
            ->add(Directive::BASE, Keyword::SELF);
    }

    /**
     * @return array<int, string>
     */
    private function reverbConnectSources(): array
    {
        $sources = [];

        $host = config('reverb.apps.apps.0.options.host')
            ?: parse_url((string) config('app.url'), PHP_URL_HOST);
        $scheme = config('reverb.apps.apps.0.options.scheme', 'https') === 'https' ? 'wss' : 'ws';
        $port = (int) config('reverb.apps.apps.0.options.port', 443);

        if (is_string($host) && $host !== '') {
            $isDefaultPort = ($scheme === 'wss' && $port === 443) || ($scheme === 'ws' && $port === 80) || $port <= 0;
            $sources[] = $isDefaultPort ? "{$scheme}://{$host}" : "{$scheme}://{$host}:{$port}";
        }

        if (app()->environment('local')) {
            $sources[] = 'ws://localhost:8080';
            $sources[] = 'ws://127.0.0.1:8080';
            $sources[] = 'ws://localhost:5173';
            $sources[] = 'ws://127.0.0.1:5173';
            $sources[] = 'http://localhost:5173';
            $sources[] = 'http://127.0.0.1:5173';
        }

        return array_values(array_unique($sources));
    }
}
