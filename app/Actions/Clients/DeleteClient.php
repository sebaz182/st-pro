<?php

namespace App\Actions\Clients;

use App\Models\Client;

/**
 * Soft delete. A client with open work orders can be removed (docs 5): the
 * caller shows a notice using the returned count (0 until Step 4).
 */
class DeleteClient
{
    /**
     * @return int open work orders the client had
     */
    public function handle(Client $client): int
    {
        $open = $client->openWorkOrdersCount();

        $client->delete();

        return $open;
    }
}
