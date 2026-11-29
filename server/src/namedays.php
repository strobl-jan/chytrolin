<?php
/**
 * Jmeniny podle českého občanského kalendáře (tabulka namedays).
 */
declare(strict_types=1);

/**
 * Vrací ['names' => 'Zdeňka', 'note' => null] nebo null, když tabulka chybí.
 * names může být prázdné (dny bez jména, např. Nový rok), pak je vyplněná note.
 */
function nameday_on(DateTimeInterface $date): ?array
{
    try {
        $row = db_one('SELECT names, note FROM namedays WHERE month = ? AND day = ?',
            [(int) $date->format('n'), (int) $date->format('j')]);
    } catch (Throwable $e) {
        app_log('error', 'Jmeniny: ' . $e->getMessage());
        return null;
    }
    return $row ?: null;
}

/** Souhrn dne pro tablet: datum, jmeniny, státní svátek. */
function day_info(DateTimeImmutable $date): array
{
    $nd = nameday_on($date);
    return [
        'date'    => $date->format('Y-m-d'),
        'weekday' => cz_weekday($date),
        'label'   => cz_date($date),
        'names'   => $nd['names'] ?? '',
        'note'    => $nd['note'] ?? null,
        'holiday' => cz_holiday_on($date),
    ];
}
