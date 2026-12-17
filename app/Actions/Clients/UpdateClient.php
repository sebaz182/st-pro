<?php

namespace App\Actions\Clients;

use App\Models\Client;

class UpdateClient
{
    /**
     * @param  array<string, mixed>  $data  validated fields (fillable)
     */
    public function handle(Client $client, array $data): Client
    {
        $client->update($data);

        return $client;
    }
}
