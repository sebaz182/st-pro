<?php

use App\Enums\DefaultRole;
use App\Enums\QuoteKind;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\QuoteLine;
use App\Models\Role;
use App\Models\WorkOrder;
use Database\Seeders\DefaultRolesSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

function runQuotePermissionMigration(): void
{
    (require database_path('migrations/2026_12_22_100002_grant_work_orders_quote_permission_to_default_roles.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

test('la migración del permiso lo otorga a Administrador y Técnico buscando por key', function () {
    seedPermissions();
    app(DefaultRolesSeeder::class)->run();

    runQuotePermissionMigration();

    $has = fn (DefaultRole $key) => Role::findByKey($key)->permissions()->where('name', 'work_orders.quote')->exists();

    expect($has(DefaultRole::Admin))->toBeTrue()
        ->and($has(DefaultRole::Technician))->toBeTrue()
        ->and($has(DefaultRole::Reception))->toBeFalse();
});

test('la migración del permiso es idempotente y no repone lo que el administrador quitó', function () {
    seedPermissions();
    app(DefaultRolesSeeder::class)->run();
    runQuotePermissionMigration();
    runQuotePermissionMigration();

    expect(DB::table('permissions')->where('name', 'work_orders.quote')->count())->toBe(1);

    Role::findByKey(DefaultRole::Technician)->revokePermissionTo('work_orders.quote');
    app(DefaultRolesSeeder::class)->run();

    expect(Role::findByKey(DefaultRole::Technician)->fresh()->hasPermissionTo('work_orders.quote'))->toBeFalse();
});

test('la factory tiene un estado por cada estado del presupuesto', function (string $state, string $status) {
    $quote = Quote::factory()->{$state}()->create();

    expect($quote->fresh()->status)->toBe(QuoteStatus::from($status));
})->with([
    ['draft', 'draft'],
    ['sent', 'sent'],
    ['accepted', 'accepted'],
    ['rejected', 'rejected'],
    ['superseded', 'superseded'],
    ['expired', 'expired'],
]);

test('un borrador no tiene número ni snapshot y un enviado sí', function () {
    $draft = Quote::factory()->draft()->create();
    $sent = Quote::factory()->sent()->create();

    expect($draft->number)->toBeNull()->and($draft->snapshot)->toBeNull()->and($draft->code)->toBeNull()
        ->and($sent->number)->not->toBeNull()->and($sent->snapshot)->not->toBeNull()
        ->and($sent->sent_at)->not->toBeNull()->and($sent->valid_until)->not->toBeNull();
});

test('los modos de IVA calculan los montos de la factory', function () {
    $included = Quote::factory()->included()->withDeduction('5000.00')->withLines()->create()->fresh();
    $itemized = Quote::factory()->itemized('21.00')->withLines()->create()->fresh();

    expect($included->subtotal)->toBe('12469.12')->and($included->vat_amount)->toBe('0.00')
        ->and($included->total)->toBe('12469.12')->and($included->amount_due)->toBe('7469.12')
        ->and($included->vat_rate)->toBeNull()
        ->and($itemized->subtotal)->toBe('12469.12')->and($itemized->vat_amount)->toBe('2618.52')
        ->and($itemized->total)->toBe('15087.64')->and($itemized->vat_rate)->toBe('21.00')
        ->and($itemized->lines)->toHaveCount(2);
});

test('una ampliación no lleva deducción y una revisión copia el número', function () {
    $extension = Quote::factory()->extension()->create();
    $first = Quote::factory()->rejected()->create();
    $second = Quote::factory()->revisionOf($first)->create();

    expect($extension->kind)->toBe(QuoteKind::Extension)->and($extension->deduction_amount)->toBe('0.00')
        ->and($second->number)->toBe($first->number)->and($second->revision)->toBe(2)
        ->and($second->previous->is($first))->toBeTrue()
        ->and($first->code)->toBe('P-'.str_pad((string) $first->number, 6, '0', STR_PAD_LEFT))
        ->and($second->code)->toBe($first->code.'/2');
});

test('el número y la revisión son únicos juntos y varios borradores sin número conviven', function () {
    $sent = Quote::factory()->sent()->create();

    expect(fn () => Quote::factory()->sent()->create(['number' => $sent->number, 'revision' => 1]))->toThrow(QueryException::class);

    Quote::factory()->create(['number' => $sent->number, 'revision' => 2]);
    Quote::factory()->draft()->count(2)->create();

    expect(Quote::query()->whereNull('number')->count())->toBe(2);
});

test('el presupuesto vencido y el enviado fuera de término se detectan', function () {
    expect(Quote::factory()->expired()->make()->isEffectivelyExpired())->toBeTrue()
        ->and(Quote::factory()->sentPastValidity()->make()->isEffectivelyExpired())->toBeTrue()
        ->and(Quote::factory()->sent()->make()->isEffectivelyExpired())->toBeFalse()
        ->and(Quote::factory()->accepted()->make()->isEffectivelyExpired())->toBeFalse();
});

test('los scopes y las relaciones de la OT distinguen borrador, pendiente y aceptado', function () {
    $order = WorkOrder::factory()->awaitingApproval()->create();
    $accepted = Quote::factory()->forWorkOrder($order)->accepted()->create();
    $draft = Quote::factory()->forWorkOrder($order)->draft()->create();
    $pending = Quote::factory()->forWorkOrder($order)->expired()->create();

    expect($order->draftQuote->is($draft))->toBeTrue()
        ->and($order->pendingQuote->is($pending))->toBeTrue()
        ->and($order->acceptedQuotes->pluck('id')->all())->toBe([$accepted->id])
        ->and($order->quotes)->toHaveCount(3)
        ->and(Quote::pending()->pluck('id')->all())->toBe([$pending->id])
        ->and(Quote::drafts()->pluck('id')->all())->toBe([$draft->id])
        ->and($draft->isDraft())->toBeTrue()->and($pending->isPending())->toBeTrue();
});

test('los montos, el estado y la numeración no son asignables en masa y el snapshot no se serializa', function () {
    $quote = Quote::factory()->sent()->withLines()->create();
    $quote->fill(['status' => 'accepted', 'total' => '1.00', 'number' => 1, 'revision' => 9, 'kind' => 'extension', 'snapshot' => ['x' => 1]]);

    expect($quote->status)->toBe(QuoteStatus::Sent)->and($quote->total)->not->toBe('1.00')
        ->and($quote->revision)->toBe(1)->and($quote->kind)->toBe(QuoteKind::Initial)
        ->and($quote->toArray())->not->toHaveKeys(['snapshot', 'decision_ip']);
});

test('no se puede borrar una OT con presupuestos y las líneas se borran con el presupuesto', function () {
    $quote = Quote::factory()->withLines()->create();

    expect(fn () => DB::table('work_orders')->where('id', $quote->work_order_id)->delete())->toThrow(QueryException::class)
        ->and(QuoteLine::query()->where('quote_id', $quote->id)->count())->toBe(2);

    $quote->delete();

    expect(QuoteLine::query()->count())->toBe(0);
});

test('un presupuesto no se puede borrar mientras otro es su revisión', function () {
    $first = Quote::factory()->rejected()->create();
    Quote::factory()->revisionOf($first)->create();

    expect(fn () => $first->delete())->toThrow(QueryException::class);
});

test('el presupuesto se asocia a sus documentos por el alias quote', function () {
    $quote = Quote::factory()->sent()->create();

    expect($quote->getMorphClass())->toBe('quote');
});

test('el DemoSeeder crea presupuestos enviado, aceptado y vencido y deja la secuencia al día', function () {
    app(DemoSeeder::class)->run();

    expect(Quote::query()->pluck('status')->map(fn ($status) => $status->value)->unique()->sort()->values()->all())->toBe(['accepted', 'expired', 'sent'])
        ->and((int) DB::table('sequences')->where('name', 'quotes')->value('last_value'))->toBe((int) Quote::max('number'));
});
