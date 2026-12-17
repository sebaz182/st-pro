<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\FindPossibleDuplicates;
use App\Enums\ClientType;
use App\Enums\DocumentType;
use App\Enums\TaxCondition;
use App\Models\Client;
use App\Rules\Cuit;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Validation of a new client (CRUD form). UpdateClientRequest and
 * QuickStoreClientRequest extend it. Possible duplicates are a notice, not a
 * block: without confirm_duplicate=1 the request fails with an error on
 * "duplicates" (and the list); with it the client is saved.
 */
class StoreClientRequest extends FormRequest
{
    private const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/';

    /** @var list<array<string, mixed>>|null */
    private ?array $duplicates = null;

    public function authorize(): bool
    {
        return $this->user()->can('create', Client::class);
    }

    /**
     * The client being edited (null when creating).
     */
    protected function ignoredClient(): ?Client
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['name', 'mobile_phone', 'phone', 'email', 'address', 'city', 'document_number'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);
                $merge[$field] = $value === '' ? null : $value;
            }
        }

        if (is_string($merge['email'] ?? null)) {
            $merge['email'] = mb_strtolower($merge['email']);
        }

        // Accepts 20-12345678-3 and similar: stores the normalized document;
        // if nothing is left the original is kept so the validation rejects it.
        $type = DocumentType::tryFrom((string) $this->input('document_type'));

        if (is_string($merge['document_number'] ?? null)) {
            $merge['document_number'] = Client::normalizeDocumentNumber($merge['document_number'], $type) ?? $merge['document_number'];
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $numeric = DocumentType::tryFrom((string) $this->input('document_type'))?->isNumeric() ?? false;
        $cuit = in_array($this->input('document_type'), [DocumentType::Cuit->value, DocumentType::Cuil->value], true);

        return [
            'type' => ['nullable', Rule::enum(ClientType::class)],
            'name' => ['required', 'string', 'max:150', self::NO_CONTROL],
            'document_type' => ['nullable', Rule::enum(DocumentType::class), 'required_with:document_number'],
            'document_number' => [
                'nullable', 'string', 'max:20',
                Rule::when($numeric, ['regex:/^\d+$/']),
                Rule::when($cuit, [new Cuit]),
                Rule::when($this->input('document_type') === DocumentType::Dni->value, ['digits_between:6,9']),
            ],
            'tax_condition' => ['nullable', Rule::enum(TaxCondition::class)],
            'mobile_phone' => ['nullable', 'string', 'max:30', 'required_without:email', $this->validMobile(...)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[\d\s+()\-]+$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', 'required_without:mobile_phone'],
            'address' => ['nullable', 'string', 'max:150', self::NO_CONTROL],
            'city' => ['nullable', 'string', 'max:100', self::NO_CONTROL],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || $this->boolean('confirm_duplicate')) {
                    return;
                }

                $found = app(FindPossibleDuplicates::class)->handle($validator->validated(), $this->ignoredClient());

                if ($found->isEmpty()) {
                    return;
                }

                // Names and contacts only for who may see clients; the others just get the notice.
                $canView = $this->user()->can('view', Client::class);
                $this->duplicates = $canView ? $found->map(fn (Client $client) => [
                    'id' => $client->id,
                    'name' => $client->name,
                    'mobile_phone' => $client->mobile_phone,
                    'document' => $client->document_number === null ? null : trim($client->document_type?->label().' '.$client->document_number),
                    'email' => $client->email,
                    'url' => route('clients.show', $client),
                ])->values()->all() : [];

                $validator->errors()->add('duplicates', __('clients.validation.duplicates'));
            },
        ];
    }

    /**
     * Whether validation failures are always answered as JSON (quick-add).
     */
    protected function alwaysJson(): bool
    {
        return false;
    }

    protected function failedValidation($validator): void
    {
        if ($this->duplicates === null && ! $this->alwaysJson()) {
            parent::failedValidation($validator);
        }

        if ($this->alwaysJson() || $this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()->messages(),
                'duplicates' => $this->duplicates ?? [],
            ], 422));
        }

        // Inertia errors are plain strings: the list travels in the flash
        // (the controller of the form sends it as the "duplicates" prop).
        $this->session()->flash('duplicates', $this->duplicates);

        throw (new ValidationException($validator))
            ->errorBag($this->errorBag)
            ->redirectTo($this->getRedirectUrl());
    }

    /**
     * Fields to save (without the confirm_duplicate flag).
     *
     * @return array<string, mixed>
     */
    public function clientData(): array
    {
        return $this->safe()->except('confirm_duplicate');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile_phone.required_without' => __('clients.validation.contact_required'),
            'email.required_without' => __('clients.validation.contact_required'),
            'document_type.required_with' => __('clients.validation.document_type_required'),
            'name.not_regex' => __('clients.validation.no_control'),
            'address.not_regex' => __('clients.validation.no_control'),
            'city.not_regex' => __('clients.validation.no_control'),
            'document_number.digits_between' => __('validation.digits_between', ['attribute' => __('clients.attributes.document_number'), 'min' => 6, 'max' => 9]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('clients.attributes');
    }

    private function validMobile(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && Client::toE164($value) === null) {
            $fail(__('clients.validation.mobile_invalid'));
        }
    }
}
