<?php

namespace App\Actions\WorkOrders;

use App\Enums\ActivityEvent;
use App\Models\Document;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\SecurityActivity;

/**
 * "Regenerate": a new document with the current data. The previous one stays
 * (immutable); the latest of the kind is the valid one.
 */
class RegenerateIntakeReceipt
{
    public function __construct(private readonly GenerateIntakeReceipt $generate) {}

    public function handle(User $actor, WorkOrder $order): Document
    {
        $document = $this->generate->handle($actor, $order);

        SecurityActivity::log(ActivityEvent::DocumentRegenerated, $order, ['document_id' => $document->id], $actor);

        return $document;
    }
}
