<?php

use App\Models\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

/**
 * Names listed by clients.index, in order.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedClientNames(array $query = []): array
{
    $names = [];

    test()->actingAs(test()->admin)->get(route('clients.index', $query))->assertOk()
        ->assertInertia(function (Assert $page) use (&$names) {
            $names = collect($page->toArray()['props']['clients']['data'])->pluck('name')->all();
        });

    return $names;
}

test('lista los clientes con filtros y opciones', function () {
    Client::factory()->create(['name' => 'Ana']);

    $this->actingAs($this->admin)->get(route('clients.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Index')
            ->has('clients.data', 1)
            ->where('clients.data.0.name', 'Ana')
            ->missing('clients.data.0.name_normalized')
            ->where('filters', ['q' => '', 'type' => null, 'sort' => 'name', 'direction' => 'asc'])
            ->has('types', 2)
            ->where('can.create', true));
});

test('busca por nombre con y sin acentos', function () {
    Client::factory()->create(['name' => 'José Ñandú']);
    Client::factory()->create(['name' => 'Otra Persona']);

    expect(listedClientNames(['q' => 'jose nandu']))->toBe(['José Ñandú'])
        ->and(listedClientNames(['q' => 'JOSÉ']))->toBe(['José Ñandú']);
});

test('busca por celular en distintos formatos', function (string $term) {
    Client::factory()->create(['name' => 'Con Celular', 'mobile_phone' => '11 2345-6789']);
    Client::factory()->create(['name' => 'Otro', 'mobile_phone' => '11 5555-0000']);

    expect(listedClientNames(['q' => $term]))->toBe(['Con Celular']);
})->with(['11 2345-6789', '1123456789', '+54 9 11 2345 6789', '2345-6789', '5491123456789']);

test('busca por documento y por mail', function () {
    Client::factory()->create(['name' => 'Por Doc', 'document_number' => '30123456', 'email' => 'a@x.com']);
    Client::factory()->create(['name' => 'Por Mail', 'document_number' => '99999999', 'email' => 'maria@taller.com']);

    expect(listedClientNames(['q' => '30.123.456']))->toBe(['Por Doc'])
        ->and(listedClientNames(['q' => 'maria@taller']))->toBe(['Por Mail']);
});

test('filtra por tipo e ignora un tipo inválido', function () {
    Client::factory()->create(['name' => 'Particular']);
    Client::factory()->business()->create(['name' => 'Empresa SA']);

    expect(listedClientNames(['type' => 'business']))->toBe(['Empresa SA'])
        ->and(listedClientNames(['type' => 'individual']))->toBe(['Particular'])
        ->and(listedClientNames(['type' => 'x']))->toHaveCount(2);
});

test('ordena por nombre o por fecha de alta', function () {
    Client::factory()->create(['name' => 'Beto', 'created_at' => now()->subDays(2)]);
    Client::factory()->create(['name' => 'Ana', 'created_at' => now()->subDay()]);
    Client::factory()->create(['name' => 'Carlos', 'created_at' => now()]);

    expect(listedClientNames())->toBe(['Ana', 'Beto', 'Carlos'])
        ->and(listedClientNames(['sort' => 'name', 'direction' => 'desc']))->toBe(['Carlos', 'Beto', 'Ana'])
        ->and(listedClientNames(['sort' => 'created_at']))->toBe(['Carlos', 'Ana', 'Beto'])
        ->and(listedClientNames(['sort' => 'created_at', 'direction' => 'asc']))->toBe(['Beto', 'Ana', 'Carlos']);
});

test('pagina de a 15 y conserva los filtros en los links', function () {
    Client::factory()->count(17)->create();

    $this->actingAs($this->admin)->get(route('clients.index', ['q' => 'a', 'page' => 2]))->assertOk();
    $this->actingAs($this->admin)->get(route('clients.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients.data', 2)
            ->where('clients.current_page', 2)
            ->where('clients.per_page', 15)
            ->where('clients.total', 17));

    $this->actingAs($this->admin)->get(route('clients.index', ['type' => 'individual']))
        ->assertInertia(fn (Assert $page) => $page->where('clients.next_page_url', fn ($url) => str_contains($url, 'type=individual')));
});

test('no lista los clientes dados de baja', function () {
    Client::factory()->create(['name' => 'Baja'])->delete();

    expect(listedClientNames())->toBe([]);
});
