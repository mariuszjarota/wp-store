# WP-Store

[![CI](https://github.com/mariuszjarota/wp-store/actions/workflows/ci.yml/badge.svg)](https://github.com/mariuszjarota/wp-store/actions/workflows/ci.yml) [![Release](https://img.shields.io/github/v/release/mariuszjarota/wp-store)](https://github.com/mariuszjarota/wp-store/releases)

Menedżer źródeł dla wtyczek i motywów WordPressa, projektowany z myślą o natywnym interfejsie kokpitu.

> **Status 0.1.0 — fundament deweloperski, niekompletny produkt.** Obecna wersja rejestruje źródła GitHub, szyfruje tokeny i udostępnia podstawową integrację aktualizacji dla zasobów jawnie przypisanych w opcjach `wp_store_plugin_map` i `wp_store_theme_map`. Nie udostępnia jeszcze pełnego katalogu ani instalatora ZIP. Nie włączaj przejęcia katalogów na produkcji.

## Instalacja
Gotowe paczki będą publikowane w [GitHub Releases](https://github.com/mariuszjarota/wp-store). Pobierz `wp-store-X.Y.Z.zip` i wgraj przez **Wtyczki → Dodaj nową → Wyślij wtyczkę na serwer**. ZIP release zawiera folder główny `wp-store/`.

## Źródła
Domyślnym źródłem jest GitHub `mariuszjarota`. Dodatkowe konta i organizacje dodaje się w panelu WP-Store. Identyfikator `github-{owner}` deduplikuje konto: podłączenie tokenu rozszerza istniejący wpis, zamiast tworzyć kolejne źródło.

Token GitHub z minimalnym dostępem odczytu repozytoriów jest szyfrowany AES-256-GCM. W `wp-config.php` ustaw własny długi losowy sekret:

```php
define( 'WP_STORE_ENCRYPTION_KEY', 'WSTAW_DLUGI_LOSOWY_SEKRET' );
```

Wymagany jest OpenSSL. Zmiana klucza lub saltów WordPressa może uniemożliwić odszyfrowanie tokenu. Nie zapisuj sekretów w repozytorium.

## Aktualizacje i WordPress.org
WP-Store integruje się z transientami `update_plugins` i `update_themes`. Nie blokuje globalnie `api.wordpress.org`: mogłoby to uszkodzić natywne aktualizacje motywów, tłumaczenia i inne funkcje. Opcja ukrywania zakładek katalogu dotyczy tylko przeglądania i nie wyłącza aktualizacji. Adapter pełnego katalogu WP.org oraz instalacja z katalogu są w roadmapie.

## Bezpieczeństwo
Nonce, kontrola uprawnień, sanityzacja formularzy, escapowanie wyjścia, HTTPS, bezpieczne żądania HTTP i szyfrowanie tokenów. Obsługa ZIP w pełnym instalatorze wymaga dodatkowej walidacji wpisów archiwum, traversal, symlinków i mapowania katalogu — ten moduł nie jest jeszcze dostarczony.

## Rozwój
PHP 7.4+, WordPress 6.5+. Workflow CI uruchamia kontrole jakości. Release uruchamiany tagiem `vX.Y.Z` buduje paczkę produkcyjną, skanuje ClamAV i dołącza ZIP do GitHub Release.

## Roadmap
- [x] Rejestr kont GitHub i deduplikacja.
- [x] Szyfrowanie tokenów AES-256-GCM.
- [x] Podstawowa obsługa transientów aktualizacji pluginów i themes.
- [ ] Pełny katalog i instalator wtyczek oraz motywów.
- [ ] Manifest repozytorium z typem zasobu, slugiem i plikiem ZIP.
- [ ] Paginacja prywatnych repozytoriów i test uprawnień tokenu.
- [ ] Pełny adapter WP.org jako opcjonalne źródło.
- [ ] Testy integracyjne upgradera i twarda walidacja ZIP.
- [ ] Testy PHPUnit i zgodność WPCS/Plugin Check bez ostrzeżeń.

## Współtworzenie
Zgłaszaj problemy w GitHub Issues i zmiany w Pull Requests. Nie umieszczaj tokenów ani danych produkcyjnych w repozytorium.

## Licencja
GPL-2.0-or-later.
