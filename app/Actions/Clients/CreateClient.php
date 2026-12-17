<?php

namespace App\Actions\Clients;

use App\Models\Client;

/**
 * Creates a client. The same action serves the CRUD form and the quick-add
 * dialog (work order intake, Agenda). The duplicates notice is validated in
 * the Form Request (FindPossibleDuplicates); the audit columns and the
 * activity log are filled by the model.
 */
class CreateClient
{
    /**
     * @param  array<string, mixed>  $data  validated fields (fillable)
     */
    public function handle(array $data): Client
    {
        return Client::create($data);
    }
}
