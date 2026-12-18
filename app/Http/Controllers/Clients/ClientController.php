<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Clients\CreateClient;
use App\Actions\Clients\DeleteClient;
use App\Actions\Clients\UpdateClient;
use App\Actions\WorkOrders\BuildWorkOrdersTab;
use App\Enums\ClientType;
use App\Enums\DocumentType;
use App\Enums\Module;
use App\Enums\TaxCondition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\QuickStoreClientRequest;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Models\Client;
use App\Models\Device;
use App\Models\User;
use App\Support\Modules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ClientController extends Controller
{
    /**
     * Sortable columns (whitelist) => [column, default direction].
     */
    private const SORTS = [
        'name' => ['name_normalized', 'asc'],
        'created_at' => ['created_at', 'desc'],
    ];

    private const PER_PAGE = 15;

    private const HISTORY_PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Client::class);

        $filters = $this->filters($request);
        [$column] = self::SORTS[$filters['sort']];

        $clients = Client::query()
            ->when($filters['q'] !== '', fn ($query) => $query->search($filters['q']))
            ->when($filters['type'], fn ($query, string $type) => $query->ofType($type))
            ->orderBy($column, $filters['direction'])
            ->orderBy('id', $filters['direction'])
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Client $client) => [
                'id' => $client->id,
                'name' => $client->name,
                'type' => $client->type->value,
                'type_label' => $client->type->label(),
                'mobile_phone' => $client->mobile_phone,
                'email' => $client->email,
                'document' => $this->document($client),
                'city' => $client->city,
                'created_at' => $client->created_at?->toIso8601String(),
            ]);

        return Inertia::render('clients/Index', [
            'clients' => $clients,
            'filters' => $filters,
            'types' => ClientType::options(),
            'sorts' => array_keys(self::SORTS),
            'can' => [
                'create' => $request->user()->can('create', Client::class),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Client::class);

        return Inertia::render('clients/Create', [
            'options' => $this->options(),
            'defaults' => ['type' => ClientType::Individual->value, 'tax_condition' => TaxCondition::FinalConsumer->value],
            'duplicates' => session('duplicates', []),
        ]);
    }

    public function store(StoreClientRequest $request, CreateClient $createClient): RedirectResponse
    {
        $client = $createClient->handle($request->clientData());

        return to_route('clients.show', $client)->with('success', __('clients.flash.created'));
    }

    /**
     * Quick-add dialog (intake, Agenda): same action and duplicate check, JSON answer.
     */
    public function quickStore(QuickStoreClientRequest $request, CreateClient $createClient): JsonResponse
    {
        $client = $createClient->handle($request->clientData());

        return response()->json(['client' => [
            'id' => $client->id,
            'name' => $client->name,
            'mobile_phone' => $client->mobile_phone,
            'email' => $client->email,
            'document' => $this->document($client),
        ]], 201);
    }

    public function show(Request $request, Client $client, BuildWorkOrdersTab $workOrdersTab): Response
    {
        $this->authorize('view', $client);

        $actor = $request->user();
        $client->load(['creator:id,name', 'updater:id,name']);

        // Quotes (Step 5) and the Agenda module fill the other tabs. Until
        // then they are empty ("pending") so the screen keeps its final structure.
        $pending = ['status' => 'pending', 'items' => []];

        return Inertia::render('clients/Show', [
            'client' => [
                ...$this->fields($client),
                'id' => $client->id,
                'type_label' => $client->type->label(),
                'document_type_label' => $client->document_type?->label(),
                'tax_condition_label' => $client->tax_condition?->label(),
                'created_at' => $client->created_at?->toIso8601String(),
                'updated_at' => $client->updated_at?->toIso8601String(),
                'created_by' => $client->creator?->name,
                'updated_by' => $client->updater?->name,
            ],
            'whatsapp_url' => $client->mobile_e164 ? 'https://wa.me/'.preg_replace('/\D/', '', $client->mobile_e164) : null,
            'tel_url' => $this->telUrl($client),
            'tabs' => [
                'equipment' => $this->equipmentTab($client, $actor),
                'work_orders' => $workOrdersTab->handle($client->workOrders(), $actor, route('work-orders.create', ['client' => $client->id])),
                'appointments' => Modules::enabled(Module::Agenda) ? $pending : null,
            ],
            'open_work_orders_count' => $client->openWorkOrdersCount(),
            'history_url' => $actor->can('history', Client::class) ? route('clients.history', $client) : null,
            'can' => [
                'update' => $actor->can('update', Client::class),
                'delete' => $actor->can('delete', Client::class),
                'history' => $actor->can('history', Client::class),
                'create_device' => $actor->can('create', Device::class),
            ],
        ]);
    }

    /**
     * Devices of the client. The link to each one only for who may see devices.
     *
     * @return array<string, mixed>
     */
    private function equipmentTab(Client $client, User $actor): array
    {
        $canView = $actor->can('viewAny', Device::class);

        return [
            'status' => 'ready',
            'items' => $client->devices()
                ->with(['type:id,name,requires_imei', 'brand:id,name', 'deviceModel:id,name'])
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (Device $device) => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'type' => $device->type?->name,
                    'variant' => $device->variant,
                    'serial_label' => __($device->type?->requires_imei ? 'devices.attributes.imei' : 'devices.attributes.serial_number'),
                    'serial_number' => $device->serial_number,
                    'url' => $canView ? route('devices.show', $device) : null,
                ])
                ->all(),
            'create_url' => $actor->can('create', Device::class) ? route('clients.devices.create', $client) : null,
        ];
    }

    public function edit(Client $client): Response
    {
        $this->authorize('update', Client::class);

        return Inertia::render('clients/Edit', [
            'client' => ['id' => $client->id, ...$this->fields($client)],
            'options' => $this->options(),
            'duplicates' => session('duplicates', []),
        ]);
    }

    public function update(UpdateClientRequest $request, Client $client, UpdateClient $updateClient): RedirectResponse
    {
        $updateClient->handle($client, $request->clientData());

        return to_route('clients.show', $client)->with('success', __('clients.flash.updated'));
    }

    public function destroy(Client $client, DeleteClient $deleteClient): RedirectResponse
    {
        $this->authorize('delete', Client::class);

        $open = $deleteClient->handle($client);

        return to_route('clients.index')->with('success', $open > 0
            ? __('clients.flash.deleted_with_open_orders', ['count' => $open])
            : __('clients.flash.deleted'));
    }

    /**
     * Change history of the client, from the activity log.
     */
    public function history(Client $client): Response
    {
        $this->authorize('history', Client::class);

        $activities = $client->activities()
            ->with('causer:id,name')
            ->latest('id')
            ->paginate(self::HISTORY_PER_PAGE)
            ->withQueryString()
            ->through(fn (Activity $activity) => [
                'id' => $activity->id,
                'event' => $activity->event,
                'event_label' => $this->eventLabel($activity->event),
                'created_at' => $activity->created_at?->toIso8601String(),
                'causer' => $activity->causer?->name,
                'changes' => $this->changes($activity),
            ]);

        return Inertia::render('clients/History', [
            'client' => ['id' => $client->id, 'name' => $client->name],
            'activities' => $activities,
        ]);
    }

    /**
     * Fields of the client the forms and the card need (never the whole model).
     *
     * @return array<string, mixed>
     */
    private function fields(Client $client): array
    {
        return [
            'type' => $client->type->value,
            'name' => $client->name,
            'document_type' => $client->document_type?->value,
            'document_number' => $client->document_number,
            'tax_condition' => $client->tax_condition?->value ?? TaxCondition::FinalConsumer->value,
            'mobile_phone' => $client->mobile_phone,
            'phone' => $client->phone,
            'email' => $client->email,
            'address' => $client->address,
            'city' => $client->city,
            'notes' => $client->notes,
        ];
    }

    /**
     * @return array{types: list<array<string, string>>, document_types: list<array<string, string>>, tax_conditions: list<array<string, string>>}
     */
    private function options(): array
    {
        return [
            'types' => ClientType::options(),
            'document_types' => DocumentType::options(),
            'tax_conditions' => TaxCondition::options(),
        ];
    }

    private function document(Client $client): ?string
    {
        return $client->document_number === null
            ? null
            : trim($client->document_type?->label().' '.$client->document_number);
    }

    private function telUrl(Client $client): ?string
    {
        $number = $client->mobile_e164 ?? ($client->phone === null ? null : preg_replace('/[^\d+]/', '', $client->phone));

        return blank($number) ? null : 'tel:'.$number;
    }

    private function eventLabel(?string $event): ?string
    {
        if ($event === null) {
            return null;
        }

        return Lang::has("activity.descriptions.client.{$event}")
            ? __("activity.descriptions.client.{$event}")
            : (Lang::has("activity.events.{$event}") ? __("activity.events.{$event}") : $event);
    }

    /**
     * @return list<array{field: string, label: string, old: mixed, new: mixed}>
     */
    private function changes(Activity $activity): array
    {
        $old = (array) ($activity->properties['old'] ?? []);
        $new = (array) ($activity->properties['attributes'] ?? []);

        return collect(array_unique([...array_keys($old), ...array_keys($new)]))
            ->map(fn (string $field) => [
                'field' => $field,
                'label' => Lang::has("activity.fields.{$field}") ? __("activity.fields.{$field}") : $field,
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Query string filters, sanitized against whitelists (invalid values are ignored).
     *
     * @return array{q: string, type: string|null, sort: string, direction: string}
     */
    private function filters(Request $request): array
    {
        $q = $request->query('q');
        $type = $request->query('type');
        $sort = $request->query('sort');
        $direction = $request->query('direction');

        $sort = is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : 'name';

        return [
            'q' => is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            'type' => is_string($type) && ClientType::tryFrom($type) !== null ? $type : null,
            'sort' => $sort,
            'direction' => in_array($direction, ['asc', 'desc'], true) ? $direction : self::SORTS[$sort][1],
        ];
    }
}
