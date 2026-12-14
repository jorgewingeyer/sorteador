<?php

use App\Actions\Sorteo\SorteoEnVivo;
use App\Enums\DisenoPantalla;
use App\Models\AjustesPantalla;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;

it('asks for a session', function () {
    $this->get(route('pantalla.edit'))->assertRedirect(route('login'));
});

it('shows the current settings and what is on screen', function () {
    $this->actingAs(User::factory()->create());
    crearSorteo()->sorteo->update(['diseno' => DisenoPantalla::NavidadRegalo]);

    $this->get(route('pantalla.edit'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('pantalla/ajustes')
        ->where('ajustes', ['diseno' => 'clasico', 'sonido' => true])
        ->where('enPantalla', ['sorteo' => 'Sorteo Test', 'diseno' => 'navidad-regalo', 'origen' => 'sorteo'])
        ->has('disenosPantalla', count(DisenoPantalla::cases())));
});

it('says the general design is on screen when there is no active sorteo', function () {
    $this->actingAs(User::factory()->create());
    AjustesPantalla::factory()->create(['diseno' => DisenoPantalla::NavidadLuces]);

    $this->get(route('pantalla.edit'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('enPantalla', ['sorteo' => null, 'diseno' => 'navidad-luces', 'origen' => 'general']));
});

it('saves the general design and the sound and logs who changed them', function () {
    Log::spy();
    $this->actingAs($user = User::factory()->create());

    $this->put(route('pantalla.update'), ['diseno' => 'navidad-luces', 'sonido' => false])->assertSessionHasNoErrors();

    expect(AjustesPantalla::sole()->diseno)->toBe(DisenoPantalla::NavidadLuces)
        ->and(AjustesPantalla::sole()->sonido)->toBeFalse();
    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $contexto = []) => $mensaje === 'Ajustes de la pantalla modificados'
        && $contexto['user_id'] === $user->id
        && $contexto['antes'] === ['diseno' => 'clasico', 'sonido' => true]
        && $contexto['despues'] === ['diseno' => 'navidad-luces', 'sonido' => false]);
});

it('keeps a single row of settings', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('pantalla.update'), ['diseno' => 'navidad-luces', 'sonido' => false]);
    $this->put(route('pantalla.update'), ['diseno' => 'navidad-esferas', 'sonido' => true]);

    expect(AjustesPantalla::count())->toBe(1)
        ->and(AjustesPantalla::sole()->diseno)->toBe(DisenoPantalla::NavidadEsferas);
});

it('rejects an unknown design', function () {
    $this->actingAs(User::factory()->create());

    $this->put(route('pantalla.update'), ['diseno' => 'carnaval', 'sonido' => true])
        ->assertSessionHasErrors(['diseno' => 'Elige un diseño de la lista.']);
    $this->put(route('pantalla.update'), ['diseno' => 'clasico'])
        ->assertSessionHasErrors(['sonido' => 'Indica si la pantalla tiene sonido.']);
});

it('shares the design list only with signed-in users', function () {
    $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page->where('disenosPantalla', []));
});

it('opens the preview of a design only with a session', function () {
    $this->get(route('pantalla.vista-previa', 'navidad-esferas'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('pantalla.vista-previa', 'navidad-esferas'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('welcome/vista-previa')->where('diseno', 'navidad-esferas'));
    $this->get('/pantalla/vista-previa/carnaval')->assertNotFound();
});

it('does not touch the live screen when previewing', function () {
    $caso = crearSorteo();
    $this->actingAs(User::factory()->create())->get(route('pantalla.vista-previa', 'navidad-regalo'))->assertOk();
    expect(SorteoEnVivo::estado($caso->sorteo->id))->toBeNull();
});

it('saves any design as the general one', function (DisenoPantalla $diseno) {
    $this->actingAs(User::factory()->create());

    $this->put(route('pantalla.update'), ['diseno' => $diseno->value, 'sonido' => true])->assertSessionHasNoErrors();

    expect(AjustesPantalla::sole()->diseno)->toBe($diseno);
})->with(fn () => DisenoPantalla::cases());

it('opens the preview of every design', function (DisenoPantalla $diseno) {
    $this->actingAs(User::factory()->create());

    $this->get(route('pantalla.vista-previa', $diseno->value))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('welcome/vista-previa')->where('diseno', $diseno->value));
})->with(fn () => DisenoPantalla::cases());
