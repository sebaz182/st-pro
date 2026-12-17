<?php

namespace App\Support;

use App\Models\BusinessProfile;
use Illuminate\Support\Facades\Lang;

/**
 * Printable business data with the rule "what is not filled in is not
 * printed": empty items and empty blocks are never returned, so views just
 * iterate what they receive. Pure class: no request, no session. It never
 * includes audit columns or internal data.
 */
final class BusinessDetails
{
    public const BLOCKS = ['address', 'contact', 'fiscal'];

    private function __construct(private readonly BusinessProfile $business) {}

    public static function for(BusinessProfile $business): self
    {
        return new self($business);
    }

    /**
     * @param  list<string>|null  $only  Block keys to include (all when null).
     * @return list<array{key: string, title: string, items: list<array{key: string, label: string, value: string, href: string|null}>}>
     */
    public function blocks(?array $only = null): array
    {
        $blocks = [];

        foreach (self::BLOCKS as $key) {
            if ($only !== null && ! in_array($key, $only, true)) {
                continue;
            }

            $items = array_values(array_filter(
                $this->items($key),
                fn (array $item) => $item['value'] !== '',
            ));

            if ($items !== []) {
                $blocks[] = [
                    'key' => $key,
                    'title' => __("business.sections.{$key}"),
                    'items' => $items,
                ];
            }
        }

        return $blocks;
    }

    /**
     * Footer text of the printed documents (plain text), or null.
     */
    public function footer(): ?string
    {
        return $this->clean($this->business->document_footer);
    }

    /**
     * @return list<array{key: string, label: string, value: string, href: string|null}>
     */
    private function items(string $block): array
    {
        $w = $this->business;

        return match ($block) {
            'address' => [
                $this->item('address', $this->address()),
            ],
            'contact' => [
                $this->item('phone', $w->phone, $this->telHref($w->phone)),
                $this->item('whatsapp', $w->whatsapp, $this->whatsappHref($w->whatsapp)),
                $this->item('email', $w->email, $this->clean($w->email) ? 'mailto:'.trim($w->email) : null),
                $this->item('website', $w->website, $this->clean($w->website)),
                $this->item('social_media', $this->socialMedia()),
                $this->item('opening_hours_text', $w->opening_hours_text),
            ],
            'fiscal' => [
                $this->item('legal_name', $w->legal_name),
                $this->item('tax_id', $w->formattedTaxId()),
                $this->item('tax_condition', $w->tax_condition?->label()),
            ],
            default => [],
        };
    }

    /**
     * @return array{key: string, label: string, value: string, href: string|null}
     */
    private function item(string $key, ?string $value, ?string $href = null): array
    {
        $value = $this->clean($value) ?? '';

        return [
            'key' => $key,
            'label' => __("business.fields.{$key}"),
            'value' => $value,
            'href' => $value === '' ? null : $href,
        ];
    }

    /**
     * "Av. San Martín 123, Rosario (2000), Santa Fe", only with what is loaded.
     */
    private function address(): ?string
    {
        $w = $this->business;
        $city = $this->clean($w->city);
        $postal = $this->clean($w->postal_code);

        $locality = match (true) {
            $city !== null && $postal !== null => "{$city} ({$postal})",
            $city !== null => $city,
            $postal !== null => "({$postal})",
            default => null,
        };

        $parts = array_filter([$this->clean($w->street), $locality, $w->province?->label()]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * "Instagram: @taller · Facebook: taller", only the networks that are loaded.
     */
    private function socialMedia(): ?string
    {
        $networks = is_array($this->business->social_media) ? $this->business->social_media : [];
        $parts = [];

        foreach ($networks as $network => $handle) {
            $handle = is_string($handle) ? $this->clean($handle) : null;

            if ($handle !== null) {
                $label = is_string($network) && Lang::has("business.social_networks.{$network}")
                    ? __("business.social_networks.{$network}")
                    : (string) $network;
                $parts[] = "{$label}: {$handle}";
            }
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function telHref(?string $phone): ?string
    {
        $phone = $this->clean($phone);

        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        return $digits === '' ? null : 'tel:'.(str_starts_with($phone, '+') ? '+' : '').$digits;
    }

    private function whatsappHref(?string $whatsapp): ?string
    {
        $whatsapp = $this->clean($whatsapp);

        if ($whatsapp === null || ! str_starts_with($whatsapp, '+')) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $whatsapp);

        return $digits === '' ? null : 'https://wa.me/'.$digits;
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }
}
