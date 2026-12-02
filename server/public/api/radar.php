<?php
/** GET: snímky meteoradaru ČHMÚ (poslední hodina) a výřez mapy. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
json_out(radar_frames() + ['basemap' => ['light' => '/api/radar_img.php?basemap=light', 'dark' => '/api/radar_img.php?basemap=dark'],
    'cz' => RADAR_CZ, 'attribution' => 'Radar © ČHMÚ · mapa © přispěvatelé OpenStreetMap']);
