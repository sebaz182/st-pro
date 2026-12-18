<?php

namespace App\Enums;

/**
 * State of a work order (docs/proyecto.md 7.2, docs/modulos/ordenes-de-trabajo.md 4.1).
 * canTransitionTo() is the whole transition table; each action then adds its
 * own conditions (permission, data, outcome).
 */
enum WorkOrderStatus: string
{
    case Received = 'received';
    case InDiagnosis = 'in_diagnosis';
    case AwaitingApproval = 'awaiting_approval';
    case InRepair = 'in_repair';
    case WaitingParts = 'waiting_parts';
    case ReadyForPickup = 'ready_for_pickup';
    case Delivered = 'delivered';
    case Abandoned = 'abandoned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('work_orders.statuses.'.$this->value);
    }

    /**
     * Text the client sees (public link, notices). Defaults live in lang/es.
     */
    public function clientText(): string
    {
        return __('work_orders.client_texts.'.$this->value);
    }

    /**
     * Everything but delivered and cancelled.
     */
    public function isOpen(): bool
    {
        return ! $this->isFinal();
    }

    public function isFinal(): bool
    {
        return $this === self::Delivered || $this === self::Cancelled;
    }

    /**
     * States the work order can move to from this one.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Received => [self::InDiagnosis, self::ReadyForPickup, self::Cancelled],
            self::InDiagnosis => [self::AwaitingApproval, self::InRepair, self::ReadyForPickup, self::Cancelled],
            self::AwaitingApproval => [self::InRepair, self::ReadyForPickup],
            self::InRepair => [self::AwaitingApproval, self::WaitingParts, self::ReadyForPickup],
            self::WaitingParts => [self::InRepair, self::ReadyForPickup],
            self::ReadyForPickup => [self::AwaitingApproval, self::Delivered, self::Abandoned],
            self::Abandoned => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->nextStatuses(), true);
    }

    /**
     * Open states in which the work order counts as overdue past its estimated date.
     *
     * @return list<self>
     */
    public static function overdueCandidates(): array
    {
        return [self::Received, self::InDiagnosis, self::AwaitingApproval, self::InRepair, self::WaitingParts];
    }

    /**
     * @return list<self>
     */
    public static function openCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isOpen()));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function valuesOf(array $statuses): array
    {
        return array_map(fn (self $status) => $status->value, $statuses);
    }
}
