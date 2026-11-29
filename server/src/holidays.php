<?php
/**
 * Státní a ostatní svátky ČR podle zákona č. 245/2000 Sb. (§ 1 a § 2),
 * ověřeno proti aktuálnímu znění (verze 12, 13. 5. 2026).
 */
declare(strict_types=1);

/**
 * Velikonoční neděle (gregoriánský kalendář, anonymní algoritmus Meeus/Jones/Butcher).
 * Nepoužíváme easter_date(), protože rozšíření calendar nemusí být nainstalované.
 */
function easter_sunday(int $year): DateTimeImmutable
{
    $a = $year % 19;
    $b = intdiv($year, 100);
    $c = $year % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
}

/** Svátky v roce: ['Y-m-d' => 'název'], seřazené podle data. */
function cz_holidays(int $year): array
{
    static $cache = [];
    if (isset($cache[$year])) {
        return $cache[$year];
    }
    $fixed = [
        '01-01' => 'Nový rok, Den obnovy samostatného českého státu',
        '05-01' => 'Svátek práce',
        '05-08' => 'Den vítězství',
        '07-05' => 'Den slovanských věrozvěstů Cyrila a Metoděje',
        '07-06' => 'Den upálení mistra Jana Husa',
        '09-28' => 'Den české státnosti',
        '10-28' => 'Den vzniku samostatného československého státu',
        '11-17' => 'Den boje za svobodu a demokracii a Mezinárodní den studentstva',
        '12-24' => 'Štědrý den',
        '12-25' => '1. svátek vánoční',
        '12-26' => '2. svátek vánoční',
    ];
    $list = [];
    foreach ($fixed as $md => $name) {
        $list["$year-$md"] = $name;
    }
    $easter = easter_sunday($year);
    $list[$easter->modify('-2 days')->format('Y-m-d')] = 'Velký pátek';
    $list[$easter->modify('+1 day')->format('Y-m-d')] = 'Velikonoční pondělí';
    ksort($list);
    return $cache[$year] = $list;
}

function cz_holiday_on(DateTimeInterface $date): ?string
{
    return cz_holidays((int) $date->format('Y'))[$date->format('Y-m-d')] ?? null;
}
