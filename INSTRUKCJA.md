# APCON — instrukcja użytkownika

**Wersja:** 1.0.0 · **GLPI:** 11.x · **Menu:** Narzędzia → APCON

APCON (API Connector) łączy sprzęt w GLPI z zewnętrznymi API REST/JSON. Pozwala:

- **pobierać** dane o sprzęcie (np. koniec gwarancji, data produkcji, model) z API producenta (Lenovo, Dell, HP… dowolne API),
- **zapisywać** pobrane wartości wprost do pól GLPI (np. do daty gwarancji w „Zarządzaniu”),
- **wysyłać** dane sprzętu do API (POST/PUT),
- robić to **na żądanie** (przycisk na sprzęcie) albo **cyklicznie** (zadanie CRON),
- **powiadamiać** (alert w GLPI + opcjonalny e-mail), np. gdy gwarancja kończy się za X dni.

---

## 1. Pojęcia

| Pojęcie | Co to jest |
|---|---|
| **Konektor** | Jedno połączenie z API: bazowy URL, sposób logowania, lista typów sprzętu, e-mail do powiadomień. |
| **Zapytanie** | Pojedyncze wywołanie w obrębie konektora: metoda (GET/POST/PUT), ścieżka ze zmiennymi, mapowanie odpowiedzi, cache, CRON, reguła powiadomień. |
| **Mapowanie** | Reguła „ścieżka w JSON → etykieta → (opcjonalnie) pole GLPI”. |
| **Wynik (cache)** | Ostatnio pobrane wartości dla danego sprzętu i zapytania. |
| **Dziennik / alerty** | Historia wywołań i powiadomień. |

---

## 2. Szybki start (przykład: gwarancja Lenovo)

> **Masz już gotowe konektory Lenovo** (Narzędzia → APCON):
> - **„Lenovo — Gwarancja i dane (publiczne, bez klucza)"** — działa od ręki, bez żadnego klucza. Wejdź w komputer Lenovo → zakładka **APCON → Pobierz**. Zwraca koniec gwarancji (zapis do pola „Gwarancja"), datę produkcji, datę wysyłki, model i typ maszyny — po samym numerze seryjnym. CRON i alert (≤30 dni) są włączone.
> - **„Lenovo — Gwarancja (oficjalne API)"** — wersja oficjalna (Komputery + Monitory). Wymaga klucza **ClientID** od przedstawiciela Lenovo — wklej go w polu „Klucz / token" konektora.
>
> Poniższe kroki pokazują, jak zbudować taki konektor samodzielnie (np. dla innego API).

1. **Narzędzia → APCON → Nowy konektor.**
2. Wypełnij:
   - **Nazwa:** `Lenovo`
   - **Bazowy URL:** `https://supportapi.lenovo.com`
   - **Typy sprzętu:** zaznacz `Komputer` (Ctrl = kilka)
   - **Uwierzytelnianie:** `Klucz API (nagłówek)`; **Nazwa nagłówka:** `ClientID`; **Klucz / token:** wklej swój klucz
   - **E-mail do powiadomień:** np. `it@example.com`
   - Zapisz.
3. Wejdź w konektor → zakładka **Zapytania → Dodaj zapytanie**:
   - **Nazwa:** `Gwarancja`
   - **Metoda:** `GET`
   - **Ścieżka:** `/warranty?serial={{serial}}`
   - **Mapowanie:**
     | Ścieżka JSON | Etykieta | Zapis do pola | Format |
     |---|---|---|---|
     | `Warranty.0.End` | `Koniec gwarancji` | `infocom:warranty_date` | data |
     | `Product.Name` | `Model` | *(puste)* | tekst |
   - **Pamięć podręczna:** `1 dzień`
   - **CRON:** Tak (jeśli ma się odświeżać automatycznie)
   - **Powiadomienia:** Tak; **Reguła:** `data ≤ X dni do końca`; **Pole do sprawdzenia:** `Koniec gwarancji`; **Wartość:** `30`
   - Zapisz.
4. Wejdź w dowolny **Komputer → zakładka APCON → Pobierz**. Dane pojawią się w tabeli, a koniec gwarancji zostanie zapisany do pola „Gwarancja” w zakładce „Zarządzanie”.

---

## 3. Zmienne w ścieżce i treści

W polu **Ścieżka** oraz **Treść (body)** możesz używać zmiennych ze sprzętu:

`{{serial}}` · `{{otherserial}}` (nr inwentarzowy) · `{{name}}` · `{{model}}` · `{{manufacturer}}` · `{{uuid}}`
oraz **dowolnej kolumny** sprzętu, np. `{{locations_id}}`, `{{users_id}}`.

- W **ścieżce** wartości są automatycznie kodowane do URL.
- W **treści** wstawiane są dosłownie (przygotuj poprawny JSON, np. `{"serial":"{{serial}}"}`).

---

## 4. Mapowanie odpowiedzi (JSON / XML → pole)

APCON obsługuje odpowiedzi **JSON i XML**. W zapytaniu wybierz **Format odpowiedzi**:
- **automatycznie** — wykrywa po nagłówku `Content-Type` lub treści (domyślne),
- **JSON** / **XML** — wymusza dany format.

- **Ścieżka** — ta sama składnia dla JSON i XML: kropki i indeksy: `Warranty.0.End` lub `Warranty[0].End`, zagnieżdżenia: `data.items.0.name`.
  - **XML:** atrybuty są dostępne pod `@attributes`, np. `Warranty.Item.0.@attributes.type`. Powtarzające się elementy stają się listą (indeksy `.0`, `.1`…); pojedynczy element nie ma indeksu. Jeśli ścieżka nie zwraca wartości, podejrzyj surową odpowiedź w **Dzienniku** i dostosuj.
- **Etykieta** — nazwa pokazywana na sprzęcie i używana w regule powiadomień.
- **Zapis do pola** (opcjonalnie):
  - kolumna sprzętu, np. `comment`,
  - pole „Zarządzania” (Infocom) z przedrostkiem `infocom:`, np. `infocom:warranty_date`, `infocom:buy_date`, `infocom:warranty_duration`.
  - puste = tylko pokaż, nie zapisuj.
- **Format** — `tekst`, `data` (zapisze `RRRR-MM-DD`), `data+czas`.

> Wysyłanie (POST/PUT) też może być w XML — wpisz treść XML w polu „Treść (body)” i ustaw Format = XML (albo zostaw automatycznie — treść zaczynająca się od `<` jest wysyłana jako `application/xml`).

---

## 5. Uwierzytelnianie

| Typ | Pola do wypełnienia |
|---|---|
| **Brak** | — |
| **Klucz API (nagłówek)** | *Nazwa nagłówka* (np. `X-API-Key`, `ClientID`) + *Klucz / token* |
| **Token Bearer** | *Klucz / token* (wysyłany jako `Authorization: Bearer …`) |
| **Basic** | *Login* + *Hasło* |

Klucze i hasła są **szyfrowane** w bazie (kluczem instancji GLPI). W formularzu nie są pokazywane — pole zostaw puste, aby zachować zapisaną wartość, albo wpisz nową, aby ją zmienić.

---

## 6. Tryby uruchamiania

- **Na żądanie** — przycisk na zakładce APCON sprzętu: **Pobierz** dla zapytań, które mają mapowanie (pobierają dane — także metodą POST, jak gwarancja Lenovo), albo **Wyślij** dla zapytań bez mapowania (tylko wysyłają dane).
- **CRON** — włącz „CRON” w zapytaniu. Zadanie **APCON: cykliczne odpytywanie API** (Ustawienia → Akcje automatyczne → `apconRefresh`) odświeża wszystkie zapytania z włączonym CRON. **Częstotliwość ustawiasz tam** (co ile ma się wykonywać). Odświeżane są tylko wpisy starsze niż „Pamięć podręczna”, z limitem bezpieczeństwa na jedno uruchomienie.

> **Pamięć podręczna (cache TTL):** świeży wynik (młodszy niż TTL) jest pokazywany bez wywołania API. Przycisk **Pobierz** zawsze wymusza świeże pobranie.

---

## 7. Powiadomienia / alerty

W zapytaniu włącz **Powiadomienia** i wybierz **regułę**:

- **data ≤ X dni do końca** — porównuje pole wskazane w „Pole do sprawdzenia” (etykieta z mapowania) z dzisiejszą datą; alert, gdy zostało ≤ *X* dni (lub już minęła). Idealne do gwarancji.
- **błąd zapytania** — alert, gdy wywołanie zwróci błąd.
- **po każdym pobraniu** — alert po każdym udanym pobraniu.

Każdy alert trafia do **Narzędzia → APCON → Alerty / log** oraz, jeśli konektor ma podany **e-mail**, jest wysyłany mailem. Alerty są **odporne na duplikaty** — ten sam warunek nie powiadomi dwa razy.

---

## 8. Gdzie co znaleźć

- **Narzędzia → APCON** — lista konektorów, przycisk „Nowy konektor”, zakładka „Alerty / log”.
- **Konektor** → zakładki: *Zapytania*, *Dziennik*, *Historia*.
- **Sprzęt** (Komputer/Monitor/…) → zakładka **APCON** — przyciski, ostatnie wartości, ostatnie zdarzenia.

---

## 9. Uprawnienia (profile)

W **Administracja → Profile → APCON**:

- **Konektory i zapytania (konfiguracja)** — tworzenie/edycja konektorów i zapytań.
- **Uruchamianie (pobierz / wyślij na sprzęcie)** — *Odczyt wyników* i *Wykonywanie* przycisków na sprzęcie.

---

## 10. Najczęstsze problemy

| Objaw | Przyczyna / rozwiązanie |
|---|---|
| Brak zakładki APCON na sprzęcie | Żaden aktywny konektor nie obejmuje tego typu sprzętu — dodaj typ w konektorze. |
| „Pobierz” zwraca błąd HTTP | Sprawdź bazowy URL, ścieżkę, klucz API i typ uwierzytelniania; szczegóły w *Dzienniku*. |
| Wartość się nie zapisała do pola | Sprawdź kolumnę w „Zapis do pola” (dla gwarancji: `infocom:warranty_date`) i format `data`. |
| CRON nie odświeża | Włącz „CRON” w zapytaniu i sprawdź akcję `apconRefresh` w Akcjach automatycznych (musi być aktywna). |
| Nie przychodzą maile | Uzupełnij „E-mail do powiadomień” w konektorze i skonfiguruj pocztę wychodzącą w GLPI. |

---

## 11. Bezpieczeństwo

- Sekrety (klucze/hasła) są szyfrowane w bazie i nie są zwracane do formularza.
- Wywołania mają limity czasu (połączenie 10 s, całość 20 s) i nigdy nie przerywają działania GLPI — błędy trafiają do dziennika.
- Zapytania uruchamiają tylko użytkownicy z prawem „Uruchamianie”.
