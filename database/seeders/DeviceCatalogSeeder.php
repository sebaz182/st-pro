<?php

namespace Database\Seeders;

use App\Models\CommonFault;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Support\ClientNameNormalizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Activitylog\Facades\Activity;

/**
 * Initial device catalog (docs/proyecto.md section 6): types with accessories
 * and intake checklist, common brands and models, and frequent faults.
 *
 * Idempotent: types are found by name, brands and models by normalized name,
 * faults by name and type. What exists is never updated, so whatever the
 * business edited (or deactivated) is kept. Runs without activity log: it is
 * base data, not a user action.
 */
class DeviceCatalogSeeder extends Seeder
{
    private const PHONE_CHECKLIST = ['Enciende', 'Pantalla', 'Táctil', 'Cámara trasera', 'Cámara frontal', 'Carga', 'Audio', 'Micrófono', 'Wifi', 'Señal', 'Botones', 'Biometría'];

    /** @return array<string, array{accessories: list<string>, checklist: list<string>, imei: bool}> */
    private function types(): array
    {
        $tablet = array_values(array_diff(self::PHONE_CHECKLIST, ['Señal']));
        $desktop = ['Enciende', 'Video', 'Puertos', 'Red', 'Audio'];
        $screen = ['Enciende', 'Imagen', 'Sonido', 'Entradas', 'Control remoto'];

        return [
            'Celular' => ['accessories' => ['Chip', 'Tarjeta SD', 'Funda', 'Cargador', 'Cable'], 'checklist' => self::PHONE_CHECKLIST, 'imei' => true],
            'Tablet' => ['accessories' => ['Chip', 'Tarjeta SD', 'Funda', 'Cargador', 'Cable', 'Lápiz'], 'checklist' => $tablet, 'imei' => false],
            'Notebook' => ['accessories' => ['Cargador', 'Funda', 'Mouse', 'Batería extra'], 'checklist' => ['Enciende', 'Pantalla', 'Teclado', 'Touchpad', 'Carga y batería', 'Puertos USB', 'Wifi', 'Audio', 'Cámara', 'Bisagras'], 'imei' => false],
            'PC' => ['accessories' => ['Cable de poder', 'Teclado', 'Mouse', 'Monitor'], 'checklist' => $desktop, 'imei' => false],
            'All in one' => ['accessories' => ['Cable de poder', 'Teclado', 'Mouse'], 'checklist' => $desktop, 'imei' => false],
            'Consola' => ['accessories' => ['Cable de poder', 'Cable HDMI', 'Joystick', 'Juego en la lectora'], 'checklist' => ['Enciende', 'Video', 'Joysticks', 'Lectora', 'Red'], 'imei' => false],
            'Impresora' => ['accessories' => ['Cable de poder', 'Cable USB', 'Cartuchos', 'Bandeja'], 'checklist' => ['Enciende', 'Imprime', 'Escanea', 'Conexión'], 'imei' => false],
            'Monitor' => ['accessories' => ['Cable de poder', 'Cable de video', 'Base'], 'checklist' => $screen, 'imei' => false],
            'TV' => ['accessories' => ['Cable de poder', 'Control remoto', 'Base'], 'checklist' => $screen, 'imei' => false],
            'Otro' => ['accessories' => ['Cable de poder', 'Cargador'], 'checklist' => ['Enciende'], 'imei' => false],
        ];
    }

    /** @return array<string, array<string, list<string>>> brand => type => models */
    private function catalog(): array
    {
        $laptop = fn (array $models) => ['Notebook' => $models];

        return [
            'Samsung' => [
                'Celular' => ['Galaxy A15', 'Galaxy A25', 'Galaxy A35', 'Galaxy A55', 'Galaxy S23', 'Galaxy S24'],
                'Tablet' => ['Galaxy Tab A9', 'Galaxy Tab S9'],
                'TV' => ['Crystal UHD 43"', 'Crystal UHD 50"'],
                'Monitor' => ['Odyssey G5', 'S24C'],
            ],
            'Motorola' => ['Celular' => ['Moto G24', 'Moto G34', 'Moto G54', 'Moto E14', 'Edge 40']],
            'Xiaomi' => ['Celular' => ['Redmi Note 13', 'Redmi 13C', 'Poco X6']],
            'Apple' => [
                'Celular' => ['iPhone 11', 'iPhone 12', 'iPhone 13', 'iPhone 14', 'iPhone 15'],
                'Tablet' => ['iPad 10'],
                'Notebook' => ['MacBook Air M1', 'MacBook Air M2', 'MacBook Pro 14"'],
            ],
            'TCL' => [
                'Celular' => ['TCL 40 SE', 'TCL 30'],
                'TV' => ['L43P635', 'L50P635'],
                'Monitor' => ['24S5400'],
            ],
            'Nokia' => ['Celular' => ['C21', 'G21']],
            'Lenovo' => $laptop(['IdeaPad 3', 'IdeaPad Slim 3', 'ThinkPad E14']),
            'HP' => [
                'Notebook' => ['Pavilion 15', '250 G8', '14-dq'],
                'Impresora' => ['DeskJet 2775', 'Smart Tank 530', 'LaserJet M111'],
                'Monitor' => ['M24f'],
            ],
            'Dell' => $laptop(['Inspiron 15 3520', 'Vostro 3510', 'Latitude 5420']),
            'Asus' => $laptop(['VivoBook 15', 'TUF Gaming F15', 'ZenBook 14']),
            'Acer' => $laptop(['Aspire 3', 'Aspire 5', 'Nitro 5']),
            'Exo' => $laptop(['Smart R35', 'Smart N36']),
            'BGH' => $laptop(['B-Book']),
            'Noblex' => [
                'Notebook' => ['Notebook 14"'],
                'TV' => ['DK43X5100', 'DM50X7500'],
                'Monitor' => ['MN24'],
            ],
            'Sony' => ['Consola' => ['PlayStation 4', 'PlayStation 5']],
            'Microsoft' => ['Consola' => ['Xbox One', 'Xbox Series S', 'Xbox Series X']],
            'Nintendo' => ['Consola' => ['Switch', 'Switch Lite']],
            'Epson' => ['Impresora' => ['L3210', 'L3250', 'L4260', 'L805']],
            'Brother' => ['Impresora' => ['DCP-T520W', 'DCP-T720DW', 'HL-1212W']],
            'LG' => [
                'TV' => ['UR7800 43"', 'UR8750 50"'],
                'Monitor' => ['24MK430H', '27MP400'],
            ],
            'Philips' => [
                'TV' => ['6900 43"', '6900 50"'],
                'Monitor' => ['221V8', '243V7'],
            ],
        ];
    }

    /** @return array<string, list<string>> type name (or '*' for general) => faults */
    private function faults(): array
    {
        return [
            '*' => ['No enciende', 'Se mojó', 'Golpe o caída', 'Lento', 'Se reinicia solo', 'Mantenimiento o limpieza'],
            'Celular' => $phone = ['Pantalla rota', 'Táctil no responde', 'No carga', 'Batería dura poco', 'Sin señal', 'Cámara no funciona', 'Micrófono o parlante', 'Pin de carga', 'Liberación o software'],
            'Tablet' => $phone,
            'Notebook' => $pc = ['No da imagen', 'Virus o software', 'Teclado', 'Bisagra rota', 'Disco o almacenamiento', 'Recalienta'],
            'PC' => $pc,
            'Consola' => ['No lee discos', 'Joystick', 'Recalienta', 'HDMI'],
            'Impresora' => ['No imprime', 'Atasca papel', 'Cartuchos o tinta'],
        ];
    }

    public function run(): void
    {
        Activity::withoutLogs(function () {
            $types = $this->seedTypes();
            $this->seedCatalog($types);
            $this->seedFaults($types);
        });
    }

    /** @return array<string, int> name => id */
    private function seedTypes(): array
    {
        $ids = [];
        $order = 0;

        foreach ($this->types() as $name => $data) {
            $order += 10;

            $type = DeviceType::query()->where('name', $name)->first() ?? DeviceType::create([
                'name' => $name,
                'accessory_options' => $data['accessories'],
                'intake_checklist' => array_map(
                    fn (string $label) => ['key' => Str::slug($label, '_'), 'label' => $label],
                    $data['checklist'],
                ),
                'requires_imei' => $data['imei'],
                'sort_order' => $order,
                'is_active' => true,
            ]);

            $ids[$name] = $type->id;
        }

        return $ids;
    }

    /** @param array<string, int> $types */
    private function seedCatalog(array $types): void
    {
        foreach ($this->catalog() as $brandName => $byType) {
            $brand = DeviceBrand::query()->where('name_normalized', ClientNameNormalizer::normalize($brandName))->first()
                ?? DeviceBrand::create(['name' => $brandName, 'is_active' => true]);

            foreach ($byType as $typeName => $models) {
                foreach ($models as $modelName) {
                    $exists = DeviceModel::query()
                        ->where('device_brand_id', $brand->id)
                        ->where('device_type_id', $types[$typeName])
                        ->where('name_normalized', ClientNameNormalizer::normalize($modelName))
                        ->exists();

                    if (! $exists) {
                        DeviceModel::create([
                            'device_brand_id' => $brand->id,
                            'device_type_id' => $types[$typeName],
                            'name' => $modelName,
                            'is_active' => true,
                        ]);
                    }
                }
            }
        }
    }

    /** @param array<string, int> $types */
    private function seedFaults(array $types): void
    {
        foreach ($this->faults() as $typeName => $names) {
            $typeId = $typeName === '*' ? null : $types[$typeName];

            foreach ($names as $i => $name) {
                $exists = CommonFault::query()->where('name', $name)->where('device_type_id', $typeId)->exists();

                if (! $exists) {
                    CommonFault::create(['name' => $name, 'device_type_id' => $typeId, 'sort_order' => ($i + 1) * 10, 'is_active' => true]);
                }
            }
        }
    }
}
