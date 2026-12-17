<?php

use App\Models\Client;
use App\Models\User;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('rechaza datos inválidos en el alta y en la edición', function (array $override, string $field) {
    $client = Client::factory()->create();

    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload($override))->assertSessionHasErrors($field);
    $this->actingAs($this->admin)->put(route('clients.update', $client), clientPayload($override))->assertSessionHasErrors($field);

    expect(Client::query()->count())->toBe(1);
})->with([
    'sin nombre' => [['name' => ''], 'name'],
    'sin medio de contacto' => [['mobile_phone' => null, 'email' => null], 'mobile_phone'],
    'sin medio de contacto (mail)' => [['mobile_phone' => null, 'email' => null], 'email'],
    'mail inválido' => [['email' => 'no-es-un-mail'], 'email'],
    'celular inválido' => [['mobile_phone' => '123'], 'mobile_phone'],
    'celular con letras' => [['mobile_phone' => 'abc'], 'mobile_phone'],
    'CUIT inválido' => [['document_type' => 'cuit', 'document_number' => '20123456780'], 'document_number'],
    'CUIL inválido' => [['document_type' => 'cuil', 'document_number' => '1234'], 'document_number'],
    'DNI con letras' => [['document_type' => 'dni', 'document_number' => 'abc'], 'document_number'],
    'documento sin tipo' => [['document_type' => null, 'document_number' => '30123456'], 'document_type'],
    'tipo inexistente' => [['type' => 'otro'], 'type'],
    'condición de IVA inexistente' => [['tax_condition' => 'otra'], 'tax_condition'],
    'notas de más de 2000 caracteres' => [['notes' => str_repeat('a', 2001)], 'notes'],
    'nombre con caracteres de control' => [['name' => "Juan\x00Pérez"], 'name'],
    'dirección con caracteres de control' => [['address' => "Calle\x07 1"], 'address'],
    'ciudad con caracteres de control' => [['city' => "Rosa\x1Frio"], 'city'],
]);

test('acepta un CUIT válido, notas de 2000 caracteres y el mensaje de contacto está en español', function () {
    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload([
        'type' => 'business', 'document_type' => 'cuit', 'document_number' => '20-12345678-6', 'notes' => str_repeat('a', 2000),
    ]))->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('clients.store'), clientPayload(['mobile_phone' => null, 'email' => null]))
        ->assertSessionHasErrors(['mobile_phone' => __('clients.validation.contact_required')]);
});

test('guarda el tipo y la condición de IVA por defecto', function () {
    $this->actingAs($this->admin)->post(route('clients.store'), ['name' => 'Mínimo', 'email' => 'minimo@example.com'])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('clients', ['name' => 'Mínimo', 'type' => 'individual', 'tax_condition' => 'final_consumer']);
});
