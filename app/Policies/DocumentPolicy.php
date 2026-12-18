<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * A document is seen by whoever can see its parent (the work order today, the
 * quote from Step 5).
 */
class DocumentPolicy
{
    public function view(User $actor, Document $document): bool
    {
        $parent = $document->documentable;

        return $parent !== null && $actor->can('view', $parent);
    }
}
