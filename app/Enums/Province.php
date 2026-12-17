<?php

namespace App\Enums;

/**
 * The 24 Argentine jurisdictions. Labels live in lang/<locale>/business.php.
 */
enum Province: string
{
    case BuenosAires = 'buenos_aires';
    case Caba = 'caba';
    case Catamarca = 'catamarca';
    case Chaco = 'chaco';
    case Chubut = 'chubut';
    case Cordoba = 'cordoba';
    case Corrientes = 'corrientes';
    case EntreRios = 'entre_rios';
    case Formosa = 'formosa';
    case Jujuy = 'jujuy';
    case LaPampa = 'la_pampa';
    case LaRioja = 'la_rioja';
    case Mendoza = 'mendoza';
    case Misiones = 'misiones';
    case Neuquen = 'neuquen';
    case RioNegro = 'rio_negro';
    case Salta = 'salta';
    case SanJuan = 'san_juan';
    case SanLuis = 'san_luis';
    case SantaCruz = 'santa_cruz';
    case SantaFe = 'santa_fe';
    case SantiagoDelEstero = 'santiago_del_estero';
    case TierraDelFuego = 'tierra_del_fuego';
    case Tucuman = 'tucuman';

    public function label(): string
    {
        return __('business.provinces.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $province) => ['value' => $province->value, 'label' => $province->label()],
            self::cases(),
        );
    }
}
