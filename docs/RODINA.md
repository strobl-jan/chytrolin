# Rodinná appka v mobilu (`/rodina/`)

Webová aplikace (PWA) pro rodinu: zprávy pro mámu, její kalendář a fotky do galerie na tabletu.
Bez App Storu a bez Macu. Funguje na iPhonu i Androidu.

## Instalace do telefonu
1. Jan v adminu → **Rodina** založí účet (jméno, které uvidí máma, přihlašovací jméno, heslo, co smí).
2. V telefonu otevřít `https://chytrolin.vaswebar.cz/rodina/` a přihlásit se.
3. **iPhone:** Safari → Sdílet → *Přidat na plochu*. **Android:** Chrome → ⋮ → *Přidat na plochu* / *Instalovat aplikaci*.
   Appka pak má vlastní ikonu a otevírá se přes celou obrazovku. Přihlášení vydrží 180 dní od posledního použití.

## Co umí (verze R1)
- **Zprávy:** hlasová zpráva (ťuknout, namluvit, poslechnout si, poslat; nejvýš 3 min) nebo textový vzkaz.
  Tablet zazvoní, Chytrolín řekne „Jan ti posílá hlasovou zprávu“ a hned ji sám přehraje (vzkaz přečte).
  Okno zůstane otevřené s tlačítky *Přehrát znovu* a *Rozumím*. Po *Přehrát znovu* nebo *Rozumím* se
  v appce u zprávy ukáže „✓ Slyšela dnes v 14:05“ (samotné automatické přehrání nestačí – máma nemusela být u tabletu).
  Starší zprávy si máma najde na tabletu v *Rodina → Zprávy od rodiny* a může si je přehrát znovu. Když zrovna zvoní budík nebo je otevřená připomínka, zpráva počká.
- **Kalendář:** události na 60 dní dopředu, přidání, úprava, smazání, připomínka, roční opakování.
  Tablet je uvidí do minuty. U události je vidět, kdo ji přidal.
- **Fotky:** výběr jedné nebo víc fotek z telefonu. Server je hned pošle na OneDrive do `Fotky/<jméno>/`
  a zařadí je do galerie, takže je máma uvidí jako „Nová fotka · Jan“. Na serveru fotka zůstane jen
  na pár sekund. Smazat jde jen vlastní fotka (smaže se i z OneDrivu).
  Na tabletu si je máma prohlíží v *Rodina → Fotky* (mřížka, ťuknutím na celou obrazovku, Předchozí/Další nebo
  přejetí prstem); dál běží i ve spořiči.

## Soukromí a bezpečnost
- Účty jsou oddělené od adminu (tabulka `family_users`, heslo přes `password_hash`).
- Přihlášení je náhodný token v cookie (HttpOnly, Secure, SameSite=Lax). V DB je jen jeho sha256.
  Zápisy vyžadují hlavičku `X-Chytrolin` (ochrana proti CSRF). Pokusy o přihlášení mají stejné omezení jako admin.
- Oprávnění (*Kalendář*, *Fotky*, *Zprávy*) nastavuje Jan u každého účtu. *Odhlásit všude* a změna hesla
  zruší všechna přihlášení.
- Hlasové zprávy leží na serveru v `storage/messages/` (malé, soukromé) a po 60 dnech se samy smažou.
- Mikrofon v telefonu nahrává jen po ťuknutí na tlačítko. Na tabletu se nic nenahrává.

## Plán dál (R2, po Vánocích)
- **Odpověď od mámy:** na tabletu *Odpovědět* → namluví odpověď (nahrává se jen po ťuknutí).
- **Notifikace do telefonu** (Web Push, VAPID; na iPhonu od iOS 16.4 pro appku přidanou na plochu):
  máma odpověděla, tablet je dlouho offline, slabá baterie.
- **Nouzové „pomoc“** (dřív fáze 5 přes ntfy) jako notifikace rodině.
- Stav tabletu v appce (baterie, kdy byl naposledy online).
