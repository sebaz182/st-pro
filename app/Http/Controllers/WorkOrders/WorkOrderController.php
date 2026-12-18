<?php

namespace App\Http\Controllers\WorkOrders;

use App\Actions\Catalog\BuildCatalogOptions;
use App\Actions\WorkOrders\CreateWorkOrder;
use App\Actions\WorkOrders\FilterWorkOrders;
use App\Actions\WorkOrders\ListClientDevices;
use App\Actions\WorkOrders\UpdateWorkOrderIntake;
use App\Enums\QuoteDecisionChannel;
use App\Enums\WorkOrderStatus;
use App\Http\Concerns\PresentsQuotes;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\StoreWorkOrderRequest;
use App\Http\Requests\WorkOrders\UpdateWorkOrderIntakeRequest;
use App\Models\Client;
use App\Models\Device;
use App\Models\Document;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use App\Support\AppSettings;
use App\Support\AppUrl;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Work orders: list, intake, card and edit of the intake data. The state
 * changes live in WorkOrderStatusController and friends. There is no delete:
 * a work order with an error is cancelled.
 *
 * Only what the screens need goes to the front end: never the device
 * password, the pickup code nor the public token.
 */
class WorkOrderController extends Controller
{
    use PresentsQuotes;

    private const PER_PAGE = 15;

    private const SORTS = ['number', 'received_at'];

    public function index(Request $request, FilterWorkOrders $filter): Response
    {
        $this->authorize('viewAny', WorkOrder::class);

        $actor = $request->user();
        $filters = $this->filters($request);

        $orders = $filter->handle($actor, $filters)
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (WorkOrder $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'code' => $order->code,
                'url' => route('work-orders.show', $order),
                'client' => $order->client?->name,
                'client_mobile' => $order->client?->mobile_phone,
                'device' => $order->device?->name,
                'device_type' => $order->device?->type?->name,
                'technician' => $order->technician?->name,
                'quote_expired' => $order->status === WorkOrderStatus::AwaitingApproval && $order->pendingQuote?->isEffectivelyExpired() === true,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'outcome' => $order->outcome?->value,
                'outcome_label' => $order->outcome?->label(),
                'received_at' => $order->received_at?->toIso8601String(),
                'estimated_delivery_on' => $order->estimated_delivery_on?->toDateString(),
                'overdue' => $order->isOverdue(),
                'days_in_status' => (int) floor($order->status_changed_at?->diffInDays(now()) ?? 0),
            ]);

        return Inertia::render('work-orders/Index', [
            'orders' => $orders,
            'filters' => $filters,
            'tabs' => collect(array_keys(FilterWorkOrders::tabs()))
                ->map(fn (string $tab) => ['value' => $tab, 'label' => __("work_orders.tabs.{$tab}")])
                ->all(),
            'technicians' => User::query()->assignableTechnicians()->orderBy('name')->get(['id', 'name']),
            'sorts' => self::SORTS,
            'can' => [
                'create' => $actor->can('create', WorkOrder::class),
                'create_url' => $actor->can('create', WorkOrder::class) ? route('work-orders.create') : null,
            ],
        ]);
    }

    public function create(Request $request, BuildCatalogOptions $options, ListClientDevices $listDevices): Response
    {
        $this->authorize('create', WorkOrder::class);

        $client = $this->idParam($request, 'client') === null ? null : Client::query()->find($this->idParam($request, 'client'));
        $device = $client === null || $this->idParam($request, 'device') === null
            ? null
            : Device::query()->where('client_id', $client->id)->find($this->idParam($request, 'device'));
        $actor = $request->user();

        return Inertia::render('work-orders/Create', [
            'client' => $client ? ['id' => $client->id, 'name' => $client->name, 'mobile_phone' => $client->mobile_phone] : null,
            'devices' => $client ? $listDevices->handle($client) : [],
            'device_id' => $device?->id,
            'options' => $options->handle(),
            'defaults' => [
                'diagnosis_fee' => (float) AppSettings::instance()->get('workshop.diagnosis_fee', 0),
                'checklist_required' => AppSettings::instance()->bool('workshop.intake_checklist_required'),
                'notify_client' => true,
            ],
            'duplicates' => session('duplicates', []),
            'can' => [
                'create_client' => $actor->can('create', Client::class),
            ],
        ]);
    }

    public function store(StoreWorkOrderRequest $request, CreateWorkOrder $createWorkOrder): RedirectResponse
    {
        $order = $createWorkOrder->handle($request->user(), $request->workOrderData());

        return to_route('work-orders.show', ['workOrder' => $order, 'print' => 'intake'])
            ->with('success', __('work_orders.flash.created', ['code' => $order->code]));
    }

    public function show(Request $request, WorkOrder $workOrder): Response
    {
        $this->authorize('view', $workOrder);

        $actor = $request->user();
        $workOrder->load([
            'client' => fn ($q) => $q->withTrashed()->select('id', 'name', 'mobile_phone', 'mobile_e164', 'email', 'deleted_at'),
            'device' => fn ($q) => $q->withTrashed()->with(['type:id,name,requires_imei', 'brand:id,name', 'deviceModel:id,name']),
            'technician:id,name',
            'diagnosedBy:id,name',
            'creator:id,name',
            'statusChanges.changedBy:id,name',
            'documents.creator:id,name',
            'quotes.lines',
            'quotes.sentBy:id,name',
            'quotes.decidedBy:id,name',
        ]);

        $actions = $workOrder->availableActions($actor);
        $client = $workOrder->client;
        $device = $workOrder->device;
        $canViewClient = $actor->can('view', Client::class);

        return Inertia::render('work-orders/Show', [
            'work_order' => [
                'id' => $workOrder->id,
                'number' => $workOrder->number,
                'code' => $workOrder->code,
                'status' => $workOrder->status->value,
                'status_label' => $workOrder->status->label(),
                'outcome' => $workOrder->outcome?->value,
                'outcome_label' => $workOrder->outcome?->label(),
                'overdue' => $workOrder->isOverdue(),
                'status_changed_at' => $workOrder->status_changed_at?->toIso8601String(),
                'received_at' => $workOrder->received_at?->toIso8601String(),
                'received_by' => $workOrder->creator?->name,
                'brought_by_name' => $workOrder->brought_by_name,
                'brought_by_phone' => $workOrder->brought_by_phone,
                'problem_description' => $workOrder->problem_description,
                'reported_faults' => $workOrder->reported_faults ?? [],
                'intake_checklist' => $workOrder->intake_checklist ?? [],
                'accessories' => $workOrder->accessories ?? [],
                'accessories_other' => $workOrder->accessories_other,
                'physical_condition' => $workOrder->physical_condition,
                'data_backup_authorized' => $workOrder->data_backup_authorized,
                // Never the value: only that there is one (and how to ask for it).
                'has_password' => $workOrder->hasDevicePassword(),
                'password_type' => $workOrder->hasDevicePassword() ? $workOrder->device_password_type?->value : null,
                'password_erased_at' => $workOrder->device_password_erased_at?->toIso8601String(),
                'diagnosis_fee' => (float) $workOrder->diagnosis_fee,
                'diagnosis_fee_note' => $workOrder->diagnosis_fee_note,
                'diagnosis' => $workOrder->diagnosis,
                'diagnosed_at' => $workOrder->diagnosed_at?->toIso8601String(),
                'diagnosed_by' => $workOrder->diagnosedBy?->name,
                'estimated_delivery_on' => $workOrder->estimated_delivery_on?->toDateString(),
                'work_performed' => $workOrder->work_performed,
                'ready_at' => $workOrder->ready_at?->toIso8601String(),
                'cancelled_at' => $workOrder->cancelled_at?->toIso8601String(),
                'cancel_reason' => $workOrder->cancel_reason,
                'notify_client' => $workOrder->notify_client,
                'technician' => $workOrder->technician ? ['id' => $workOrder->technician->id, 'name' => $workOrder->technician->name] : null,
            ],
            'client' => [
                'id' => $canViewClient ? $client?->id : null,
                'name' => $client?->name,
                'mobile_phone' => $client?->mobile_phone,
                'whatsapp_url' => $client?->mobile_e164 ? 'https://wa.me/'.preg_replace('/\D/', '', $client->mobile_e164) : null,
                'deleted' => (bool) $client?->trashed(),
                'url' => $canViewClient && $client && ! $client->trashed() ? route('clients.show', $client) : null,
            ],
            'device' => [
                'id' => $device?->id,
                'name' => $device?->name,
                'type' => $device?->type?->name,
                'variant' => $device?->variant,
                'serial_label' => __($device?->type?->requires_imei ? 'devices.attributes.imei' : 'devices.attributes.serial_number'),
                'serial_number' => $device?->serial_number,
                'url' => $device && $actor->can('view', Device::class) ? route('devices.show', $device) : null,
            ],
            'previous_orders' => $workOrder->device->workOrders()
                ->where('id', '!=', $workOrder->id)
                ->limit(10)
                ->get(['id', 'number', 'status', 'received_at'])
                ->map(fn (WorkOrder $other) => [
                    'code' => $other->code,
                    'status_label' => $other->status->label(),
                    'received_at' => $other->received_at?->toIso8601String(),
                    'url' => route('work-orders.show', $other),
                ])
                ->all(),
            'timeline' => $workOrder->statusChanges->map(fn ($change) => [
                'id' => $change->id,
                'from' => $change->from_status,
                'to' => $change->to_status,
                'to_label' => __('work_orders.statuses.'.$change->to_status),
                'outcome_label' => $change->outcome ? __('work_orders.outcomes.'.$change->outcome) : null,
                'reason' => $change->reason,
                'by' => $change->changedBy?->name,
                'at' => $change->created_at?->toIso8601String(),
            ])->all(),
            'notes' => $workOrder->notes()->with('creator:id,name')->latest('id')->get()
                ->map(fn (WorkOrderNote $note) => [
                    'id' => $note->id,
                    'body' => $note->body,
                    'by' => $note->creator?->name,
                    'created_at' => $note->created_at?->toIso8601String(),
                    'updated_at' => $note->updated_at?->toIso8601String(),
                    'can_update' => $actor->can('update', $note),
                    'can_delete' => $actor->can('delete', $note),
                ])->all(),
            'technicians' => $actions['assign']
                ? User::query()->assignableTechnicians()->orderBy('name')->get(['id', 'name'])
                : [],
            'outcomes' => $this->outcomesFor($workOrder),
            'can' => $actions,
            'quotes' => $workOrder->quotes->sortByDesc('id')->values()
                ->map(fn (Quote $quote) => $this->presentQuote($quote, $workOrder, $actor))->all(),
            'quote_channels' => QuoteDecisionChannel::staffOptions(),
            'quote_urls' => [
                'store' => $actions['create_quote'] || $actions['create_extension'] ? route('work-orders.quotes.store', $workOrder) : null,
            ],
            // Latest document of each kind first; the latest of a kind is the valid one.
            'documents' => $this->documents($workOrder),
            'urls' => [
                'edit' => $actions['update'] ? route('work-orders.edit', $workOrder) : null,
                'history' => $actions['history'] ? route('work-orders.history', $workOrder) : null,
                // One thermal label per print: HTML (default) or PDF.
                'label' => route('work-orders.label', $workOrder),
                'label_pdf' => route('work-orders.label', ['workOrder' => $workOrder, 'format' => 'pdf']),
                'regenerate_receipt' => $actions['update'] ? route('work-orders.intake-receipt.regenerate', $workOrder) : null,
                // Only the URL built: the token is never sent as a prop on its own.
                'public_link' => $workOrder->public_token ? AppUrl::route('public-status.show', ['token' => $workOrder->public_token]) : null,
                'regenerate_public_link' => $actions['update'] ? route('work-orders.public-link.regenerate', $workOrder) : null,
                'internal' => AppUrl::route('work-orders.short', ['number' => $workOrder->number]),
            ],
            'today' => BusinessClock::today()->toDateString(),
            // The screen opens the print dialog after the intake (?print=intake).
            'print' => $request->query('print') === 'intake' ? 'intake' : null,
        ]);
    }

    public function edit(Request $request, WorkOrder $workOrder, BuildCatalogOptions $options, ListClientDevices $listDevices): Response
    {
        $this->authorize('update', $workOrder);

        $workOrder->load([
            'client' => fn ($q) => $q->withTrashed()->select('id', 'name', 'mobile_phone', 'deleted_at'),
            'device.type:id,name',
        ]);

        return Inertia::render('work-orders/Edit', [
            'work_order' => [
                'id' => $workOrder->id,
                'number' => $workOrder->number,
                'code' => $workOrder->code,
                'status' => $workOrder->status->value,
                'editable' => $workOrder->canBeEdited(),
                'client' => ['id' => $workOrder->client?->id, 'name' => $workOrder->client?->name],
                'device_id' => $workOrder->device_id,
                'device_type_id' => $workOrder->device?->device_type_id,
                'problem_description' => $workOrder->problem_description,
                'reported_faults' => $workOrder->reported_faults ?? [],
                'intake_checklist' => $workOrder->intake_checklist ?? [],
                'accessories' => $workOrder->accessories ?? [],
                'accessories_other' => $workOrder->accessories_other,
                'physical_condition' => $workOrder->physical_condition,
                'data_backup_authorized' => $workOrder->data_backup_authorized,
                'brought_by_name' => $workOrder->brought_by_name,
                'brought_by_phone' => $workOrder->brought_by_phone,
                'notify_client' => $workOrder->notify_client,
                // Never the value: "Cargada: reemplazar o quitar".
                'has_password' => $workOrder->hasDevicePassword(),
                'password_type' => $workOrder->hasDevicePassword() ? $workOrder->device_password_type?->value : null,
            ],
            'devices' => $workOrder->client ? $listDevices->handle($workOrder->client) : [],
            'options' => $options->handle(),
            'duplicates' => session('duplicates', []),
        ]);
    }

    public function update(UpdateWorkOrderIntakeRequest $request, WorkOrder $workOrder, UpdateWorkOrderIntake $updateIntake): RedirectResponse
    {
        $updateIntake->handle($request->user(), $workOrder, $request->workOrderData());

        return to_route('work-orders.show', $workOrder)->with('success', __('work_orders.flash.updated'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documents(WorkOrder $order): array
    {
        $seen = [];

        return $order->documents->sortByDesc('id')->values()->take(20)->map(function (Document $document) use ($order, &$seen) {
            $current = ! isset($seen[$document->type->value]);
            $seen[$document->type->value] = true;

            return [
                'id' => $document->id,
                'type' => $document->type->value,
                'label' => $document->type->label(),
                'current' => $current,
                'created_at' => $document->created_at?->toIso8601String(),
                'by' => $document->creator?->name,
                'size' => $document->size,
                'url' => route('work-orders.documents.show', [$order, $document]),
                'download_url' => route('work-orders.documents.show', ['workOrder' => $order, 'document' => $document, 'download' => 1]),
            ];
        })->all();
    }

    /**
     * Outcomes the "mark ready" dialog offers for the current state.
     *
     * @return list<array{value: string, label: string}>
     */
    private function outcomesFor(WorkOrder $order): array
    {
        $values = match ($order->status->value) {
            'in_diagnosis' => ['not_repairable', 'no_fault_found'],
            'in_repair', 'waiting_parts' => ['repaired', 'not_repairable'],
            default => [],
        };

        return array_map(fn (string $value) => ['value' => $value, 'label' => __("work_orders.outcomes.{$value}")], $values);
    }

    private function idParam(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && ctype_digit($value) && $value !== '' && strlen($value) < 10 ? (int) $value : null;
    }

    /**
     * Query string filters, sanitized against whitelists (invalid values are ignored).
     *
     * @return array{q: string, tab: string, technician_id: int|null, mine: bool, overdue: bool, quote_expired: bool, from: string|null, to: string|null, sort: string, direction: string}
     */
    private function filters(Request $request): array
    {
        $tab = $request->query('tab');
        $sort = $request->query('sort');
        $direction = $request->query('direction');
        $q = $request->query('q');

        return [
            'q' => is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            'tab' => is_string($tab) && array_key_exists($tab, FilterWorkOrders::tabs()) ? $tab : FilterWorkOrders::DEFAULT_TAB,
            'technician_id' => $this->idParam($request, 'technician'),
            'mine' => $request->boolean('mine'),
            'overdue' => $request->boolean('overdue'),
            'quote_expired' => $request->boolean('quote_expired'),
            'from' => $this->dateParam($request->query('from')),
            'to' => $this->dateParam($request->query('to')),
            'sort' => is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'number',
            'direction' => in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc',
        ];
    }

    private function dateParam(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }
}
