<?php

namespace Database\Factories;

use App\Models\BusinessProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessProfile>
 */
class BusinessProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement(['Servicio Técnico', 'Tecno Service', 'Electrónica', 'PC Center', 'Cel Fix']).' '.fake()->lastName();

        return [
            'name' => $name,
            'legal_name' => $name.' S.R.L.',
            'tax_id' => '30'.fake()->numerify('########').fake()->randomDigit(),
            'tax_condition' => fake()->randomElement(['responsable_inscripto', 'monotributo']),
            'street' => fake()->streetAddress(),
            'city' => fake()->city(),
            'province' => fake()->randomElement(['buenos_aires', 'cordoba', 'santa_fe', 'mendoza']),
            'postal_code' => fake()->numerify('####'),
            'phone' => fake()->numerify('+54 11 ####-####'),
            'whatsapp' => fake()->numerify('+54911########'),
            'email' => fake()->unique()->safeEmail(),
            'website' => 'https://www.'.fake()->domainName(),
            'social_media' => ['instagram' => '@'.fake()->userName()],
            'opening_hours_text' => 'Lunes a viernes de 9 a 18 hs. Sábados de 9 a 13 hs.',
            'brand_color' => '#'.fake()->randomElement(['1d4ed8', '15803d', 'c2410c', '9f1239', '0f766e']),
            'theme' => null,
            'theme_enabled' => false,
            'timezone' => 'America/Argentina/Buenos_Aires',
            'currency_code' => 'ARS',
            'currency_symbol' => '$',
            'document_footer' => 'Gracias por confiar en nosotros.',
        ];
    }
}
