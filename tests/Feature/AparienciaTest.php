<?php

use App\Http\Middleware\HandleAppearance;
use Illuminate\Testing\TestResponse;

function etiquetaHtml(TestResponse $response): string
{
    preg_match('/<html[^>]*>/', $response->getContent(), $coincidencia);

    return $coincidencia[0];
}

it('renders the dark theme for whoever has not chosen one', function () {
    $response = $this->get(route('login'))->assertOk();

    expect(HandleAppearance::DEFAULT)->toBe('dark')
        ->and(etiquetaHtml($response))->toContain('class="dark"')
        ->and($response->getContent())->toContain("const appearance = 'dark';");
});

it('renders the theme stored in the appearance cookie', function (string $tema, bool $oscuro) {
    $response = $this->withUnencryptedCookie('appearance', $tema)->get(route('login'))->assertOk();

    expect(str_contains(etiquetaHtml($response), 'class="dark"'))->toBe($oscuro)
        ->and($response->getContent())->toContain("const appearance = '{$tema}';");
})->with([
    'claro' => ['light', false],
    'oscuro' => ['dark', true],
    'sistema' => ['system', false],
]);

it('falls back to the dark theme when the cookie holds something else', function () {
    $response = $this->withUnencryptedCookie('appearance', "azul';alert(1);'")->get(route('login'))->assertOk();

    expect(etiquetaHtml($response))->toContain('class="dark"')
        ->and($response->getContent())->toContain("const appearance = 'dark';")
        ->not->toContain('alert(1)');
});
