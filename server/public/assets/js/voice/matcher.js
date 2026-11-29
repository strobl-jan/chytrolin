// Fuzzy porovnání průběžného přepisu s oslovením („Hej Chytrolíne“).
// Malý český model slovo „Chytrolín“ nezná, takže přepis bývá např. „hej chytrý líně“.
// Porovnáváme proto text bez diakritiky a mezer přes Levenshteinovu vzdálenost.

const MAP = { á: 'a', č: 'c', ď: 'd', é: 'e', ě: 'e', í: 'i', ň: 'n', ó: 'o', ř: 'r', š: 's', ť: 't', ú: 'u', ů: 'u', ý: 'y', ž: 'z' };

export function fold(text) {
  return String(text || '').toLowerCase().replace(/[áčďéěíňóřšťúůýž]/g, (c) => MAP[c]).replace(/[^a-z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim();
}

export function levenshtein(a, b) {
  if (a === b) return 0;
  if (!a.length) return b.length;
  if (!b.length) return a.length;
  let prev = Array.from({ length: b.length + 1 }, (_, i) => i);
  for (let i = 1; i <= a.length; i++) {
    const cur = [i];
    for (let j = 1; j <= b.length; j++) {
      cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    }
    prev = cur;
  }
  return prev[b.length];
}

/**
 * Skóre 0–1, jak moc text obsahuje některé z oslovení.
 * Zkouší všechna okna 1–5 po sobě jdoucích slov; „chytr…“ na začátku okna dostane bonus.
 */
export function scoreWake(text, phrases) {
  const words = fold(text).split(' ').filter(Boolean);
  let best = { score: 0, window: '', phrase: '' };
  if (!words.length) return best;
  for (const phraseRaw of phrases) {
    const phrase = fold(phraseRaw).replace(/ /g, '');
    if (!phrase) continue;
    for (let i = 0; i < words.length; i++) {
      for (let n = 1; n <= 5 && i + n <= words.length; n++) {
        const win = words.slice(i, i + n).join('');
        if (win.length < phrase.length * 0.6) continue;
        if (win.length > phrase.length * 1.5) break;
        let score = 1 - levenshtein(win, phrase) / Math.max(win.length, phrase.length);
        if (/chytr/.test(win)) score += 0.12;
        score = Math.min(1, score);
        if (score > best.score) best = { score, window: words.slice(i, i + n).join(' '), phrase: phraseRaw };
      }
    }
  }
  return best;
}

/** Krátké povely bez oslovení (vaření, potvrzení). Vrací název povelu nebo null. */
export function matchCommand(text, commands) {
  const words = fold(text).split(' ').filter(Boolean);
  if (!words.length || words.length > 4) return null; // jen krátké promluvy, ne věty z televize
  for (const [name, variants] of Object.entries(commands)) {
    for (const v of variants) {
      const target = fold(v);
      if (words.join(' ') === target || words.includes(target)) return name;
    }
  }
  return null;
}
