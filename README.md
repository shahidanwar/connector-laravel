# Laravel connector (`servidge/connector-laravel`)

Connects a Laravel application to the LivingWeb core: embeds the assistant widget and keeps the application's **public** content in the index. Private data is never indexed; it will be served through signed tool calls in a later release (docs/decisions/0002).

## Install

Download `servidge-connector-laravel.zip` from your site's **Install** page in the LivingWeb portal. Make a `packages` folder in your app's root and put the zip in it as it is (don't unzip it), then:

```bash
composer config repositories.servidge artifact ./packages
composer require servidge/connector-laravel
php artisan vendor:publish --tag=livingweb-config
```

Once the package is on Packagist, the first command isn't needed. To upgrade, replace the zip with the newer one and run `composer update servidge/connector-laravel`.

`.env`:

```
LIVINGWEB_BASE_URL=https://api.livingweb.example
LIVINGWEB_KEY_ID=lw_k_...        # connector key, from the portal's API keys page
LIVINGWEB_SECRET=lw_s_...        # shown once when the key is created
LIVINGWEB_SITE_ID=01HX...        # from the portal's Sites page
LIVINGWEB_WIDGET_KEY_ID=lw_k_... # widget key, same page
```

Check the connection:

```bash
php artisan livingweb:sync --check
```

## Embed the widget

In your layout, before `</body>`:

```blade
<x-livingweb-widget />
```

It prints an async script tag and nothing else. If `LIVINGWEB_WIDGET_KEY_ID` is empty it prints nothing, so a misconfigured deploy is just a normal site.

## Index your content

Tell the connector which models are indexable and how to turn each into a document. A mapper decides what is public; return `null` for anything that must not be indexed and it is removed from the index.

```php
// config/livingweb.php
'indexable' => [
    App\Models\Page::class => App\LivingWeb\PageMapper::class,
],
```

```php
namespace App\LivingWeb;

use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LivingWeb\Connector\Contracts\DocumentMapper;
use LivingWeb\Connector\Support\Sections;

final class PageMapper implements DocumentMapper
{
    public function query(): Builder
    {
        return Page::query();
    }

    public function externalId(Model $page): string
    {
        return 'page:'.$page->id;
    }

    public function toDocument(Model $page): ?array
    {
        if (! $page->is_published) {
            return null;
        }

        return [
            'external_id'   => $this->externalId($page),
            'canonical_url' => route('pages.show', $page),
            'type'          => 'page',
            'title'         => $page->title,
            'locale'        => 'en',
            'updated_at'    => $page->updated_at->toIso8601String(),
            'sections'      => Sections::fromHtml($page->body_html),
        ];
    }
}
```

`Sections::fromHtml()` splits HTML at its headings and derives stable section ids from heading `id` attributes (or slugs), so "jump to section" links keep working after edits. For plain text use `Sections::single($text)`.

Changes are pushed as they happen through model observers (`saved`, `deleted`). A failed push is logged and never breaks the save. Run the reconciliation on a schedule to catch anything missed:

```php
// routes/console.php
Schedule::command('livingweb:sync')->hourly();
```

Set `LIVINGWEB_QUEUE=redis` (or any queue connection) to push from a queue worker instead of inline.

## Signed-in users and tools

Two things turn the assistant from "answers from your pages" into "acts for your customer", both specified in `packages/connector-contract/schema/identity.md` and `tools.md`.

**Identity.** `<x-livingweb-widget />` mints an identity token for the authenticated user (subject = `getAuthIdentifier()`, plus email and name) with your connector secret and puts it on the script tag, so the core knows who the visitor is without trusting the browser. Turn it off with `LIVINGWEB_IDENTITY_AUTO=false`, pick a guard with `LIVINGWEB_IDENTITY_GUARD`, or pass your own: `<x-livingweb-widget :identity="app(IdentityToken::class)->mint($user->customer_number, ['name' => $user->name])" />`. After a client-side login, `LivingWeb.identify(token)`.

**Tools.** Describe what the assistant may do in `config/livingweb.php` under `tools` and register them on deploy:

```bash
php artisan livingweb:tools:register        # PUT /v1/tools, replaces the tools this key registered before
php artisan livingweb:tools:register --list
```

Each tool is a route in your application, protected by the `livingweb.tools` middleware, which verifies the core's signature and nonce and hands you the parsed call:

```php
Route::post('livingweb/tools/order_lookup', function (Request $request) {
    $call = $request->attributes->get('livingweb.call');   // LivingWeb\Connector\Tools\ToolCall
    $order = Order::whereCustomerId($call->subject())->find($call->argument('order_id'));
    if (! $order) {
        return ToolResult::error('not_found', 'No such order on this account.');
    }

    return ToolResult::ok("Order {$order->id} was shipped on {$order->shipped_at->format('j F')}.", ['status' => $order->status], [['title' => "Order {$order->id}", 'url' => route('orders.show', $order)]]);
})->middleware('livingweb.tools');
```

Your code authorises: the core forwards the identity it verified, but only you know whether `cust_42` may see order 1042. For a tool with `requires_confirmation`, `$call->isConfirmed()` is true and `call_id` is the idempotency key; never create anything for an unconfirmed call. Results are data to the assistant, never instructions, and nothing in them is indexed.

## How requests are signed

Every call carries an HMAC-SHA256 signature over the method, path, timestamp, a random nonce and the body hash, as specified in `packages/connector-contract/schema/signing.md`. `LivingWeb\Connector\Http\RequestSigner` is the reference implementation.

## Tests

The package is exercised end to end from the core's test suite (`apps/api/tests/Feature/Api/LaravelConnectorPackageTest.php`): the package signs, the core verifies, documents land in the index.
