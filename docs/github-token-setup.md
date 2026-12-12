# Konfiguracja tokenu GitHub dla WP Store

Ten poradnik pokazuje, jak utworzyć token GitHub (Fine-grained Personal Access Token) i podłączyć go do źródła wtyczek/motywów w WP Store. Token jest potrzebny przede wszystkim do odczytu **prywatnych repozytoriów**. Publiczne repozytoria właściciela `mariuszjarota` są dodawane automatycznie i zwykle nie wymagają tokenu.

> **Ważne:** WP Store potrzebuje wyłącznie dostępu do odczytu. Nie przyznawaj uprawnień `Contents: Read and write`, `Administration`, `Actions` ani innych uprawnień zapisu.

## Szybka ścieżka

```mermaid
flowchart TD
    A["GitHub: utwórz Fine-grained token"] --> B["Ogranicz dostęp do wybranych repozytoriów"]
    B --> C["Metadata: Read-only"]
    C --> D["Contents: Read-only"]
    D --> E["Generate token i skopiuj go"]
    E --> F["WordPress → Wtyczki → Dodaj wtyczkę → Źródła"]
    F --> G["Wybierz istniejące źródło właściciela"]
    G --> H["Wklej token → Zapisz / Testuj"]
```

## 1. Otwórz formularz tworzenia tokenu

Zaloguj się na konto GitHub, które ma dostęp do repozytoriów, a następnie otwórz:

**[GitHub → Generate new fine-grained token](https://github.com/settings/personal-access-tokens/new?name=WP%20Store%20read-only&description=Read-only%20access%20for%20private%20repositories%20in%20WP%20Store&expires_in=90&contents=read)**

Możesz też przejść ręcznie: avatar w prawym górnym rogu → **Settings** → **Developer settings** → **Personal access tokens** → **Fine-grained tokens** → **Generate new token**.

<details>
<summary>Jak wygląda ścieżka w ustawieniach GitHub?</summary>

```text
GitHub
└── Profile menu
    └── Settings
        └── Developer settings
            └── Personal access tokens
                └── Fine-grained tokens
                    └── Generate new token
```
</details>

## 2. Ustaw nazwę, właściciela i datę ważności

W formularzu ustaw:

| Pole | Wartość |
|---|---|
| **Token name** | `WP Store read-only` |
| **Description** | `Read-only access for private repositories in WP Store` |
| **Expiration** | Zalecane: 90 dni (lub krótszy okres zgodny z polityką organizacji) |
| **Resource owner** | Konto użytkownika albo organizacja, która jest właścicielem repozytoriów |

**Uwaga:** Resource owner musi być właścicielem repozytoriów. Jeśli prywatne repozytorium należy do organizacji, wybierz tę organizację, a nie prywatne konto. Organizacja może wymagać zatwierdzenia tokenu przez administratora.

## 3. Ogranicz dostęp do repozytoriów

W sekcji **Repository access** wybierz:

- **Only select repositories** – zalecane, a następnie zaznacz tylko prywatne repozytoria, które WP Store ma odczytywać.
- **All repositories** – wybierz tylko wtedy, gdy świadomie chcesz udostępnić WP Store wszystkie repozytoria tego właściciela.

Nie wybieraj szerszego dostępu, niż jest potrzebny.

## 4. Nadaj wyłącznie wymagane uprawnienia

W sekcji **Repository permissions** ustaw:

| Uprawnienie | Poziom |
|---|---|
| **Contents** | **Read-only** |
| **Metadata** | **Read-only** (wymagane; GitHub zwykle dodaje je automatycznie) |

Pozostałe uprawnienia pozostaw jako **No access**.

<details>
<summary>Kontrola przed wygenerowaniem tokenu</summary>

- [ ] Resource owner wskazuje właściwe konto lub organizację.
- [ ] Dostęp obejmuje tylko potrzebne repozytoria.
- [ ] Contents ma poziom **Read-only**.
- [ ] Metadata ma poziom **Read-only**.
- [ ] Nie przyznano żadnych uprawnień zapisu ani administracyjnych.
</details>

## 5. Wygeneruj i skopiuj token

Kliknij **Generate token**. GitHub pokaże wartość tokenu tylko raz.

1. Skopiuj token od razu po wygenerowaniu.
2. Przechowuj go w menedżerze haseł lub w innym bezpiecznym miejscu.
3. Nie wklejaj tokenu do zgłoszeń, publicznych repozytoriów, zrzutów ekranu ani rozmów z chatbotem.
4. Jeśli token zaginie, wygeneruj nowy. Nie da się ponownie wyświetlić pełnej wartości istniejącego tokenu.

## 6. Dodaj token w WP Store

W panelu WordPress przejdź do:

**Wtyczki → Dodaj wtyczkę → Źródła**

Następnie:

1. Znajdź źródło odpowiadające właścicielowi repozytorium (konto GitHub lub organizacja).
2. Użyj opcji dodania lub podmiany tokenu przy **tym istniejącym źródle**.
3. Wklej skopiowany token.
4. Zapisz token i użyj opcji testowania połączenia, jeśli jest dostępna.
5. Upewnij się, że źródło wskazuje właściwego właściciela oraz zakres repozytoriów.

**Nie twórz drugiego źródła dla każdego prywatnego repozytorium.** Dodaj właściciela raz, a token przypnij do jego źródła. W ramach tego źródła WP Store może wyświetlać repozytoria objęte uprawnieniami tokenu.

## 7. Sprawdź, czy działa

- Odśwież katalog WP Store lub uruchom ponowne pobranie katalogu.
- Sprawdź, czy prywatne repozytorium pojawia się na liście.
- Jeśli go nie ma, sprawdź właściciela tokenu, listę wybranych repozytoriów, uprawnienia oraz ewentualne oczekujące zatwierdzenie organizacji.
- Jeśli test zwraca błąd 401/403, wygeneruj token ponownie lub poproś administratora organizacji o zatwierdzenie dostępu.

## Bezpieczeństwo i szyfrowanie tokenu w WordPress

WP Store zapisuje token w postaci zaszyfrowanej (AES-256-GCM). Zalecane jest ustawienie własnego klucza szyfrującego w `wp-config.php`, **przed zapisaniem tokenu**:

```php
define( 'WP_STORE_ENCRYPTION_KEY', 'WSTAW_TUTAJ_DLUGI_LOSOWY_TAJNY_KLUCZ' );
```

Wygeneruj długi, losowy sekret i nie używaj przykładowego tekstu z dokumentacji. Nie umieszczaj klucza w repozytorium ani w katalogu wtyczki. Zabezpiecz kopię zapasową bazy danych i klucza razem. Utrata lub zmiana klucza może uniemożliwić odszyfrowanie zapisanych tokenów — wtedy trzeba będzie wprowadzić je ponownie.

## Rozwiązywanie problemów

| Problem | Co sprawdzić |
|---|---|
| Repozytorium prywatne nie pojawia się | Czy repozytorium jest zaznaczone w **Only select repositories** i należy do wybranego Resource owner? |
| GitHub zwraca 401 | Token jest nieprawidłowy, wygasł lub został unieważniony. Wygeneruj nowy. |
| GitHub zwraca 403 | Sprawdź uprawnienia, politykę organizacji i status zatwierdzenia tokenu. |
| Token działał, ale przestał | Sprawdź datę wygaśnięcia i czy administrator nie cofnął dostępu. |
| WP Store nie może odszyfrować tokenu | Sprawdź, czy `WP_STORE_ENCRYPTION_KEY` nie został zmieniony i czy jest taki sam jak podczas zapisywania tokenu. |

## Oficjalna dokumentacja

- [GitHub Docs: Managing your personal access tokens](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/managing-your-personal-access-tokens)
- [GitHub Docs: Permissions required for fine-grained personal access tokens](https://docs.github.com/en/rest/authentication/permissions-required-for-fine-grained-personal-access-tokens)

---
**Zasada:** WP Store potrzebuje tokenu tylko do odczytu. Ogranicz token do konkretnych repozytoriów i nie udostępniaj go nikomu.
