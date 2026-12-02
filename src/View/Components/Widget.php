<?php

declare(strict_types=1);

namespace LivingWeb\Connector\View\Components;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;
use LivingWeb\Connector\Tools\IdentityToken;
use Throwable;

/**
 * <x-livingweb-widget /> prints the async script tag that loads the
 * assistant. It never blocks rendering and does nothing if the widget key
 * is not configured, so a misconfigured deploy degrades to a normal site.
 *
 * For a signed-in user it also carries an identity token (identity.md), so
 * the assistant can use the application's tools for them. Pass `identity`
 * explicitly, or let the component mint one from the authenticated user
 * when config('livingweb.identity.auto') is on.
 */
class Widget extends Component
{
    public function __construct(
        public ?string $keyId = null,
        public ?string $src = null,
        public ?string $locale = null,
        public ?string $identity = null,
    ) {
        $this->keyId ??= config('livingweb.widget_key_id');
        $this->src ??= config('livingweb.widget_url') ?: rtrim((string) config('livingweb.base_url'), '/').'/widget.js';
        $this->locale ??= app()->getLocale();
        $this->identity ??= $this->autoIdentity();
    }

    /** A token for the authenticated user, or null; never an exception into the page. */
    private function autoIdentity(): ?string
    {
        if (! config('livingweb.identity.auto', true) || ! config('livingweb.key_id') || ! config('livingweb.secret')) {
            return null;
        }
        try {
            $user = Auth::guard(config('livingweb.identity.guard'))->user();
            if ($user === null) {
                return null;
            }
            $attr = fn (string $name): ?string => is_string($v = $user->{$name} ?? null) ? $v : null;

            return app(IdentityToken::class)->mint((string) $user->getAuthIdentifier(), [
                'email' => $attr((string) config('livingweb.identity.email_attribute', 'email')),
                'name' => $attr((string) config('livingweb.identity.name_attribute', 'name')),
                'site' => config('livingweb.site_id') ?: null,
                'ttl' => (int) config('livingweb.identity.ttl', 3600),
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    public function render(): View
    {
        return view('livingweb::components.widget');
    }
}
