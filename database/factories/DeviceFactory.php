<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'device_type_id' => DeviceType::factory(),
            'device_brand_id' => DeviceBrand::factory(),
            'device_model_id' => null,
            'variant' => fake()->randomElement(['128 GB, negro', '256 GB, azul', '64 GB, blanco', '8 GB RAM, 512 GB SSD', null]),
            'serial_number' => strtoupper(fake()->bothify('??#######??')),
            'notes' => null,
        ];
    }

    public function forClient(Client $client): static
    {
        return $this->state(fn () => ['client_id' => $client->id]);
    }

    /**
     * With a model of the same brand and type as the device.
     */
    public function withModel(): static
    {
        return $this->state(function (array $attributes) {
            $type = DeviceType::factory()->create();
            $brand = DeviceBrand::factory()->create();
            $model = DeviceModel::factory()->create(['device_brand_id' => $brand->id, 'device_type_id' => $type->id]);

            return ['device_type_id' => $type->id, 'device_brand_id' => $brand->id, 'device_model_id' => $model->id];
        });
    }

    /**
     * Valid IMEI: 15 digits, the last one a Luhn check digit.
     */
    public function withImei(?string $imei = null): static
    {
        return $this->state(fn () => ['serial_number' => $imei ?? self::imei()]);
    }

    public function withoutSerial(): static
    {
        return $this->state(fn () => ['serial_number' => null]);
    }

    public static function imei(): string
    {
        $body = '35'.fake()->numerify('#############');
        $body = substr($body, 0, 14);
        $sum = 0;

        // Luhn over the 14 digits: double every second digit starting from the rightmost one.
        foreach (array_reverse(str_split($body)) as $i => $digit) {
            $n = (int) $digit;

            if ($i % 2 === 0) {
                $n *= 2;
                $n = $n > 9 ? $n - 9 : $n;
            }

            $sum += $n;
        }

        return $body.((10 - $sum % 10) % 10);
    }
}
