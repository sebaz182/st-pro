<?php

namespace App\Http\Requests\WorkOrders;

use App\Models\WorkOrder;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Edit of the intake data of an open work order: same rules as the intake,
 * but the client is fixed, the fee does not change and the password can be
 * replaced (a new value), kept (empty) or removed (remove_device_password).
 */
class UpdateWorkOrderIntakeRequest extends StoreWorkOrderRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('workOrder'));
    }

    protected function currentOrder(): ?WorkOrder
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder ? $order : null;
    }

    protected function clientId(): ?int
    {
        return $this->currentOrder()?->client_id;
    }

    protected function clientRules(): array
    {
        return [];
    }

    protected function feeRules(): array
    {
        return [];
    }

    protected function checklistRequired(): bool
    {
        return false;
    }

    protected function deviceRequiredRules(string $other): array
    {
        return [];
    }

    protected function passwordRequired(): bool
    {
        return false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'remove_device_password' => ['sometimes', 'boolean']];
    }

    public function workOrderData(): array
    {
        $data = parent::workOrderData();
        $data['remove_device_password'] = $this->boolean('remove_device_password');

        return $data;
    }
}
