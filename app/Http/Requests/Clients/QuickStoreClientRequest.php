<?php

namespace App\Http\Requests\Clients;

/**
 * Quick-add dialog (work order intake, Agenda): same rules as the CRUD
 * form, always answered as JSON (422 with "errors" and, for duplicates, "duplicates").
 */
class QuickStoreClientRequest extends StoreClientRequest
{
    protected function alwaysJson(): bool
    {
        return true;
    }
}
