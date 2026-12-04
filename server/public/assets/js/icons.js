// Sada tahových ikon (24×24, tah 2 px, zakulacené konce). Barva se dědí z textu (currentColor).
// Vlastní kresba v jednotném stylu – žádná emoji, která na každém zařízení vypadají jinak.

const PATHS = {
  home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
  weather: '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>',
  calendar: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 17.5h.01M12 17.5h.01"/>',
  recipes: '<path d="M4 19.5V5a2 2 0 0 1 2-2h13v15H6a2 2 0 0 0-2 2Zm0 0A2 2 0 0 0 6 21.5h13"/><path d="M9 7.5h6M9 11h4"/>',
  news: '<rect x="3" y="4" width="14" height="16" rx="2"/><path d="M17 8h2.5a1.5 1.5 0 0 1 1.5 1.5V18a2 2 0 0 1-2 2H5"/><path d="M7 8.5h6M7 12h6M7 15.5h4"/>',
  photos: '<rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="9" cy="9.5" r="1.8"/><path d="m21 15.5-5-5L5 20"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  minus: '<path d="M5 12h14"/>',
  check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
  x: '<path d="M6 6l12 12M18 6 6 18"/>',
  'chevron-left': '<path d="m14.5 5.5-6.5 6.5 6.5 6.5"/>',
  'chevron-right': '<path d="m9.5 5.5 6.5 6.5-6.5 6.5"/>',
  'chevron-up': '<path d="m5.5 14.5 6.5-6.5 6.5 6.5"/>',
  'chevron-down': '<path d="m5.5 9.5 6.5 6.5 6.5-6.5"/>',
  'arrow-left': '<path d="M19 12H5M11 5.5 4.5 12l6.5 6.5"/>',
  speaker: '<path d="M4 9.5v5h3.5L12 19V5L7.5 9.5H4Z"/><path d="M15.5 9a4.2 4.2 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11"/>',
  search: '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/>',
  mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M8.5 21h7"/>',
  clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  bell: '<path d="M6 16V11a6 6 0 1 1 12 0v5l1.5 2h-15L6 16Z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>',
  list: '<path d="M9 6.5h11M9 12h11M9 17.5h11"/><path d="M4.5 6.5h.01M4.5 12h.01M4.5 17.5h.01"/>',
  play: '<path d="M7 4.5v15l12-7.5-12-7.5Z"/>',
  cake: '<path d="M4 20.5h16M5 20.5v-6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v6"/><path d="M5 16c1.5 1 3 1 4.5 0s3-1 4.5 0 3 1 5 0M12 12.5V9M12 6.5c.8-.8.8-1.7 0-3-.8 1.3-.8 2.2 0 3Z"/>',
  'wifi-off': '<path d="M3 3l18 18M8.5 16a5 5 0 0 1 7 0M5 12.5a10 10 0 0 1 5-2.6M14.5 10a10 10 0 0 1 4.5 2.5M2 9a15 15 0 0 1 4.5-2.8M11 5.5A15 15 0 0 1 22 9"/><path d="M12 19.5h.01"/>',
  sparkle: '<path d="M12 3.5c.6 3.9 2.6 5.9 6.5 6.5-3.9.6-5.9 2.6-6.5 6.5-.6-3.9-2.6-5.9-6.5-6.5 3.9-.6 5.9-2.6 6.5-6.5Z"/><path d="M19 15.5c.3 1.6 1 2.3 2.5 2.5-1.5.2-2.2 1-2.5 2.5-.3-1.5-1-2.3-2.5-2.5 1.5-.2 2.2-.9 2.5-2.5Z"/>',
  ingredients: '<path d="M8 3.5h8M9 3.5v5.2L4.6 17a2.5 2.5 0 0 0 2.2 3.5h10.4a2.5 2.5 0 0 0 2.2-3.5L15 8.7V3.5"/><path d="M6.5 14h11"/>',
  timer: '<circle cx="12" cy="13.5" r="7.5"/><path d="M12 9.5v4l2.5 1.5M10 2.5h4"/>',
  users: '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.2A6 6 0 0 1 21 20"/>',
  refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7L20 8.5"/><path d="M20 3.5v5h-5"/>',
  'w-sun': '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.8v2.1M12 19.1v2.1M2.8 12h2.1M19.1 12h2.1M5.5 5.5l1.5 1.5M17 17l1.5 1.5M5.5 18.5 7 17M17 7l1.5-1.5"/>',
  'w-moon': '<path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10Z"/>',
  'w-partly-day': '<circle cx="8.5" cy="8.5" r="3"/><path d="M8.5 2.5v1.3M2.5 8.5h1.3M4.3 4.3l.9.9M12.7 4.3l-.9.9"/><path d="M10 19h7.5a3.2 3.2 0 0 0 .3-6.4 4.6 4.6 0 0 0-8.6.8A2.9 2.9 0 0 0 10 19Z"/>',
  'w-partly-night': '<path d="M12.4 6.9A4.6 4.6 0 0 1 6.6 3a4.6 4.6 0 1 0 5.8 3.9Z"/><path d="M10 19h7.5a3.2 3.2 0 0 0 .3-6.4 4.6 4.6 0 0 0-8.6.8A2.9 2.9 0 0 0 10 19Z"/>',
  'w-cloudy': '<path d="M7.5 18h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 11.3a3.4 3.4 0 0 0 .9 6.7Z"/>',
  'w-fog': '<path d="M4 9h16M3 13h14M6 17h15"/>',
  'w-drizzle': '<path d="M7.5 14.5h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 7.8a3.4 3.4 0 0 0 .9 6.7Z"/><path d="M8.5 18.5h.01M12 20h.01M15.5 18.5h.01"/>',
  'w-rain': '<path d="M7.5 14.5h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 7.8a3.4 3.4 0 0 0 .9 6.7Z"/><path d="m9 17.5-1.2 3M12.5 17.5l-1.2 3M16 17.5l-1.2 3"/>',
  'w-freezing': '<path d="M7.5 14.5h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 7.8a3.4 3.4 0 0 0 .9 6.7Z"/><path d="m8.5 17.5-1 2.5M15.5 17.5l-1 2.5M12 17v4M10.3 18l3.4 2M13.7 18l-3.4 2"/>',
  'w-snow': '<path d="M7.5 14.5h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 7.8a3.4 3.4 0 0 0 .9 6.7Z"/><path d="M8 17.5v3M6.7 18.2l2.6 1.6M9.3 18.2l-2.6 1.6M16 17.5v3M14.7 18.2l2.6 1.6M17.3 18.2l-2.6 1.6"/>',
  'w-showers': '<path d="M6 3.5v1.2M2.5 7h1.2M3.5 4.5l.8.8"/><path d="M7.5 14.5h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 7.8a3.4 3.4 0 0 0 .9 6.7Z"/><path d="m10 17.5-1.2 3M14 17.5l-1.2 3"/>',
  'w-thunder': '<path d="M7.5 14.5h9.5a3.8 3.8 0 0 0 .4-7.6A5.6 5.6 0 0 0 6.6 7.8a3.4 3.4 0 0 0 .9 6.7Z"/><path d="m12.8 15-2.3 3.4h3l-2.2 3.6"/>',
  'settings': '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
  radar: '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><path d="M12 12 18 6"/><circle cx="16" cy="15" r="1" fill="currentColor"/>',
  ideas: '<path d="M4 11h16a8 8 0 0 1-16 0Z"/><path d="M12 19v2M8 21h8M9 7c0-1.5 1-1.5 1-3M13 7c0-1.5 1-1.5 1-3"/>',
  radio: '<rect x="3" y="8" width="18" height="12.5" rx="2.5"/><path d="m7 8 9-4.5"/><circle cx="15.5" cy="14.2" r="2.8"/><path d="M6.5 12.5h4M6.5 16h4"/>',
  tv: '<rect x="2.5" y="5" width="19" height="13" rx="2.5"/><path d="M8 21h8M10 9.5v5l4.5-2.5L10 9.5Z"/>',
  pause: '<path d="M8 5v14M16 5v14"/>',
  stop: '<rect x="6" y="6" width="12" height="12" rx="2"/>',
  expand: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
  shuffle: '<path d="M3 7h3.5c4.5 0 6.5 10 11 10H21M3 17h3.5c1.6 0 2.8-1.3 3.8-3M14 9.5c1-1.5 2.1-2.5 3.5-2.5H21"/><path d="m18.5 4.5 2.5 2.5-2.5 2.5M18.5 14.5l2.5 2.5-2.5 2.5"/>',
  music: '<path d="M9 18.5V5.5l11-2v12"/><circle cx="6.5" cy="18.5" r="2.5"/><circle cx="17.5" cy="15.5" r="2.5"/>',
  heart: '<path d="M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 5.4-7.5 10-7.5 10Z"/>',
  'square-stop': '<rect x="6" y="6" width="12" height="12" rx="2.5"/>',
  trash: '<path d="M4 7h16M9.5 7V4.5h5V7M6 7l1 13a1.5 1.5 0 0 0 1.5 1.4h7A1.5 1.5 0 0 0 17 20l1-13M10 11v6M14 11v6"/>',
  send: '<path d="M21 3 10.5 13.5M21 3l-6.5 18-4-7.5L3 9.5 21 3Z"/>',
  upload: '<path d="M12 15V3.5M7 8.5l5-5 5 5"/><path d="M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/>',
  logout: '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3.5"/>',
  message: '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-5 4.5V16h-.5A.5.5 0 0 1 4 15.5Z"/>',
};

const SVG_NS = 'http://www.w3.org/2000/svg';

/** Vrátí <svg> ikonu. Neznámé jméno → prázdná ikona (nikdy chyba). */
export function icon(name, { size = 28, cls = '' } = {}) {
  const svg = document.createElementNS(SVG_NS, 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('width', size);
  svg.setAttribute('height', size);
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', '2');
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('class', `icon ${cls}`.trim());
  // Pevná sada cest výše – žádná data od uživatele
  const tpl = document.createElementNS(SVG_NS, 'g');
  tpl.innerHTML = PATHS[name] || '';
  svg.append(...tpl.childNodes);
  return svg;
}
