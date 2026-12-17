<?php

namespace App\Http\Requests\Clients;

use App\Models\Client;

class UpdateClientRequest extends StoreClientRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Client::class);
    }

    protected function ignoredClient(): ?Client
    {
        $client = $this->route('client');

        return $client instanceof Client ? $client : null;
    }
}
