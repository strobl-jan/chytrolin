# Rodinná appka v mobilu (`/rodina/`)

Webová aplikace (PWA) pro rodinu: zprávy pro mámu, její kalendář a fotky do galerie na tabletu.
Bez App Storu a bez Macu. Funguje na iPhonu i Androidu.

## Instalace do telefonu
1. Jan v adminu → **Rodina** založí účet (jméno, které uvidí máma, přihlašovací jméno, heslo, co smí).
2. V telefonu otevřít `https://chytrolin.vaswebar.cz/rodina/` a přihlásit se.
3. **iPhone:** Safari → Sdílet → *Přidat na plochu*. **Android:** doporučená je appka **Rodina** (APK, upozornění přes
   Firebase) – viz [RODINA_ANDROID.md](RODINA_ANDROID.md). Jinak jde i Chrome → ⋮ → *Přidat na plochu*.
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

- **Odpověď mámy:** u zprávy na tabletu *Odpovědět* → rychlá odpověď jedním ťuknutím („Děkuju!“,
  „Zavolej mi, prosím“…) nebo namluvená odpověď (nahrává se jen po ťuknutí na *Nahrát odpověď*, odejde až po *Poslat*).
  Odpovědi z tabletu (WebM) server převede ffmpegem na M4A, aby šly přehrát na iPhonu. V appce „Máma odpověděla“.
- **Srdíčko u fotky:** v galerii na tabletu *Líbí se mi*. Kdo fotku poslal, dostane upozornění a v appce vidí ❤.
- **Nákupní seznam:** společný – máma přidává na tabletu, hlasem („Chytrolíne, přidej na nákup mléko“)
  nebo z receptu (*Na nákup*), rodina v appce vidí, přidává a odškrtává.
- **Upozornění do mobilu** (zvoneček vpravo nahoře): máma odpověděla, dala srdíčko fotce;
  s oprávněním *Hlídání tabletu* i „tablet se 30 min neozývá“ (v noci se čeká do rána), „zase online“,
  „baterie pod 15 % a nenabíjí se“. Na iPhonu jen v appce přidané na plochu (iOS 16.4+).
  V hlavičce appky je u *Hlídání tabletu* vidět stav tabletu (online, baterie).

## Soukromí a bezpečnost
- Účty jsou oddělené od adminu (tabulka `family_users`, heslo přes `password_hash`).
- Přihlášení je náhodný token v cookie (HttpOnly, Secure, SameSite=Lax). V DB je jen jeho sha256.
  Zápisy vyžadují hlavičku `X-Chytrolin` (ochrana proti CSRF). Pokusy o přihlášení mají stejné omezení jako admin.
- Oprávnění (*Kalendář*, *Fotky*, *Zprávy*, *Nákup*, *Hlídání tabletu*) nastavuje Jan u každého účtu. *Odhlásit všude* a změna hesla
  zruší všechna přihlášení.
- Hlasové zprávy leží na serveru v `storage/messages/` (malé, soukromé) a po 60 dnech se samy smažou.
- Mikrofon v telefonu nahrává jen po ťuknutí na tlačítko. Na tabletu se odpověď nahrává jen po ťuknutí
  na *Nahrát odpověď* (poslech oslovení se mezitím vypne) a odejde až po *Poslat*.
- Upozornění: Web Push s VAPID a šifrováním obsahu (RFC 8291) přímo z PHP, bez cizí služby kromě push serveru
  prohlížeče (Apple / Google). Klíč VAPID se vytvoří sám v `storage/vapid.pem` (jde přesunout přes `VAPID_KEY_FILE`).
  Server posílá jen na známé push služby (Apple, Google, Mozilla, Microsoft).

## Plán dál (po Vánocích)
- **Nouzové „pomoc“** jako upozornění rodině.
- **Videohovory** (vlastní WebRTC + coturn na VPS).
