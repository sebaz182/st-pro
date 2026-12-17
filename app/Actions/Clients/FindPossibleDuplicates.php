<?php

namespace App\Actions\Clients;

use App\Enums\DocumentType;
use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Clients that share the normalized mobile (E.164), the normalized document
 * or the email with the given data. When editing, the client itself is
 * excluded. Soft deleted clients do not count.
 */
class FindPossibleDuplicates
{
    /**
     * @param  array<string, mixed>  $data  mobile_phone, document_type, document_number, email
     * @return Collection<int, Client>
     */
    public function handle(array $data, ?Client $ignoring = null): Collection
    {
        $mobile = Client::toE164($data['mobile_phone'] ?? null);
        $type = $data['document_type'] ?? null;
        $document = Client::normalizeDocumentNumber(
            $data['document_number'] ?? null,
            $type instanceof DocumentType ? $type : DocumentType::tryFrom((string) $type),
        );
        $email = filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;

        if ($mobile === null && $document === null && $email === null) {
            return new Collection;
        }

        return Client::query()
            ->when($ignoring, fn (Builder $query, Client $client) => $query->whereKeyNot($client->getKey()))
            ->where(function (Builder $query) use ($mobile, $document, $email) {
                $query->when($mobile, fn (Builder $q, string $value) => $q->orWhere('mobile_e164', $value))
                    ->when($document, fn (Builder $q, string $value) => $q->orWhere('document_number', $value))
                    ->when($email, fn (Builder $q, string $value) => $q->orWhere('email', $value));
            })
            ->orderBy('name_normalized')
            ->limit(10)
            ->get();
    }
}
